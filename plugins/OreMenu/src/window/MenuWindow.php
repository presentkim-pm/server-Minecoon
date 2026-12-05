<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu\window;

use Closure;
use kim\present\oremenu\page\Page;
use kim\present\oremenu\page\Tab;
use pocketmine\entity\Entity;
use pocketmine\event\inventory\InventoryCloseEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\ContainerOpenPacket;
use pocketmine\network\mcpe\protocol\NetworkStackLatencyPacket;
use pocketmine\network\mcpe\protocol\RemoveActorPacket;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\inventory\WindowTypes;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\scheduler\ClosureTask;
use Throwable;

use function array_map;
use function intdiv;
use function mt_rand;
use function spl_object_id;

/**
 * The menu as an inventory window (InvUI, see presentkim/bedrock-research "엔티티 인벤토리로 메뉴 화면 만들기"): an
 * invisible client-side entity with a container is sent to the player, and its container window is opened with the
 * window written in its slots (Layout). Pressing a slot runs its action; nothing can be moved in or out. Another page
 * is shown by writing the slots again, in the same window.
 *
 * The pack of this plugin (resources/pack/ui/ore_menu.json) draws the window of the entity named MARKER. Without the
 * pack the client shows a plain chest.
 */
final class MenuWindow implements Listener{
    /** Identifier of the menu entity, added to the actor identifiers the clients get when they join */
    public const string ACTOR_ID = "oremenu:window";
    /** Name of the menu entity, the title of its container: the pack draws the window of the containers named so */
    public const string MARKER = "§o§m§n§u";
    /**
     * Name of the menu entity when the inventory of the player is full: its buttons drop one item instead of
     * quick-moving the stack to the inventory, which the client does not send without room. A drop makes the client
     * skip drawing the window for a moment, so it is only the fallback
     */
    public const string MARKER_DROP = "§o§m§n§d";
    /** Ticks to wait for the client to confirm the entity before the window is opened anyway */
    private const int OPEN_TIMEOUT = 10;

    /** @var array<int, true> spl_object_id of the sessions that know how to open a menu window */
    private array $sessions = [];
    /** @var array<int, array{int, Closure() : void}> player id => [latency timestamp, open] */
    private array $pending = [];
    /** @var array<int, MenuSession> player id => open menu */
    private array $menus = [];

    /**
     * @param Closure(Player) : list<Tab> $tabs the tabs the player sees, in order
     */
    public function __construct(
        private readonly Plugin $plugin,
        private readonly string $title,
        private readonly Closure $tabs
    ){
        $identifiers = StaticPacketCache::getInstance()->getAvailableActorIdentifiers()->identifiers->getRoot();
        if($identifiers instanceof CompoundTag){
            $identifiers->getListTag("idlist")?->push(CompoundTag::create()
                ->setString("bid", "")
                ->setByte("hasspawnegg", 0)
                ->setString("id", self::ACTOR_ID)
                ->setByte("summonable", 0)
            );
        }
    }

    public function getPlugin() : Plugin{
        return $this->plugin;
    }

    /** The open menu of the player, null when they have none */
    public function getSession(Player $player) : ?MenuSession{
        $session = $this->menus[$player->getId()] ?? null;
        return $session !== null && $session->isOpen() ? $session : null;
    }

    /** The visible tab with the id, or the first one the player prefers, or the first one */
    public function findTab(Player $player, ?string $id) : ?Tab{
        $tabs = ($this->tabs)($player);
        foreach($tabs as $tab){
            if($tab->id === $id){
                return $tab;
            }
        }
        foreach($tabs as $tab){
            if($tab->page !== null && $tab->isPreferredBy($player)){
                return $tab;
            }
        }
        foreach($tabs as $tab){
            if($tab->page !== null){
                return $tab;
            }
        }
        return null;
    }

    /**
     * Opens the menu on the tab with the id (see findTab). When the menu is open already, the tab is shown in it.
     */
    public function open(Player $player, ?string $tab = null) : void{
        $open = $this->getSession($player);
        if($open !== null){
            $chosen = $this->findTab($player, $tab);
            if($chosen !== null){
                $open->show($chosen);
            }
            return;
        }
        $inventory = new MenuInventory(Entity::nextRuntimeId());
        $session = new MenuSession($this, $player, $inventory);
        $chosen = $this->findTab($player, $tab);
        if($chosen !== null){
            $session->show($chosen);
        }else{
            $session->showPage(new Page());
        }
        $this->menus[$player->getId()] = $session;

        $network = $player->getNetworkSession();
        $this->registerSession($network);
        $network->sendDataPacket(self::addActor($inventory->actorId, $player));

        // the window opens once the client has the entity: a latency packet sent after it comes back after it
        $timestamp = mt_rand(1, 0x7fffffff) * 1000;
        $openWindow = function() use ($player, $inventory, $session) : void{
            unset($this->pending[$player->getId()]);
            if(!$player->isConnected()){
                return;
            }
            if(!$session->isOpen()){ // closed before the client had the entity
                $player->getNetworkSession()->sendDataPacket(RemoveActorPacket::create($inventory->actorId));
                return;
            }
            if(!$player->setCurrentWindow($inventory)){
                $session->markClosed();
                $player->getNetworkSession()->sendDataPacket(RemoveActorPacket::create($inventory->actorId));
            }
        };
        $this->pending[$player->getId()] = [$timestamp, $openWindow];
        $network->sendDataPacket(NetworkStackLatencyPacket::request($timestamp));
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $timestamp) : void{
            $pending = $this->pending[$player->getId()] ?? null;
            if($pending !== null && $pending[0] === $timestamp){
                ($pending[1])();
            }
        }), self::OPEN_TIMEOUT);
    }

    /** @internal writes the window of the session: its tabs and its page */
    public function draw(MenuSession $session) : void{
        $player = $session->getPlayer();
        Layout::fill(
            $session->inventory,
            $this->title,
            array_map(static fn(Tab $tab) : array => [$tab, $tab->nameFor($player), $tab->sectionFor($player)], ($this->tabs)($player)),
            $session->getTab(),
            $session->getPage(),
            static fn(Tab $tab) : Closure => static fn(MenuSession $session) => $session->show($tab)
        );
    }

    /** The name of the window for the player: MARKER_DROP while no slot of the inventory is empty */
    public static function markerFor(Player $player) : string{
        return $player->getInventory()->firstEmpty() === -1 ? self::MARKER_DROP : self::MARKER;
    }

    /** The invisible entity whose container is the window */
    private static function addActor(int $actorId, Player $player) : AddActorPacket{
        $metadata = new EntityMetadataCollection();
        $metadata->setGenericFlag(EntityMetadataFlags::INVISIBLE, true);
        $metadata->setGenericFlag(EntityMetadataFlags::IMMOBILE, true);
        $metadata->setString(EntityMetadataProperties::NAMETAG, self::markerFor($player));
        $metadata->setByte(EntityMetadataProperties::CONTAINER_TYPE, WindowTypes::INVENTORY);
        $metadata->setInt(EntityMetadataProperties::CONTAINER_BASE_SIZE, Layout::SIZE);
        return AddActorPacket::create(
            $actorId,
            $actorId,
            self::ACTOR_ID,
            $player->getPosition()->add(0, -1, 0),
            null,
            0.0,
            0.0,
            0.0,
            0.0,
            [],
            $metadata->getAll(),
            new PropertySyncData([], []),
            [],
            null
        );
    }

    /** Teaches the session to open a MenuInventory as the container of its entity */
    private function registerSession(NetworkSession $session) : void{
        if(isset($this->sessions[spl_object_id($session)])){
            return;
        }
        $this->sessions[spl_object_id($session)] = true;
        $session->getInvManager()?->getContainerOpenCallbacks()->add(
            static fn(int $windowId, Inventory $inventory) : ?array => $inventory instanceof MenuInventory
                ? [ContainerOpenPacket::entityInv($windowId, WindowTypes::CONTAINER, $inventory->actorId)]
                : null
        );
    }

    public function onReceive(DataPacketReceiveEvent $event) : void{
        $packet = $event->getPacket();
        $player = $event->getOrigin()->getPlayer();
        if(!$packet instanceof NetworkStackLatencyPacket || $player === null){
            return;
        }
        $pending = $this->pending[$player->getId()] ?? null;
        // clients have answered with the timestamp as sent and divided by 1000
        if($pending !== null && ($packet->timestamp === $pending[0] || $packet->timestamp === intdiv($pending[0], 1000))){
            $this->plugin->getScheduler()->scheduleTask(new ClosureTask($pending[1]));
            unset($this->pending[$player->getId()]);
        }
    }

    /** Pressing a slot runs its action. Nothing moves: every change of the menu is cancelled */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        $transaction = $event->getTransaction();
        foreach($transaction->getActions() as $action){
            if(!$action instanceof SlotChangeAction || !$action->getInventory() instanceof MenuInventory){
                continue;
            }
            $event->cancel();
            $inventory = $action->getInventory();
            $run = $inventory->actions[$action->getSlot()] ?? null;
            $session = $this->getSession($transaction->getSource());
            if($run !== null && $session !== null && $session->inventory === $inventory && !$action->getSourceItem()->isNull()){
                $this->plugin->getScheduler()->scheduleTask(new ClosureTask(function() use ($run, $session) : void{
                    if(!$session->isOpen()){
                        return;
                    }
                    try{
                        $run($session);
                    }catch(Throwable $e){
                        $this->plugin->getLogger()->logException($e);
                    }
                }));
            }
            return;
        }
    }

    public function onClose(InventoryCloseEvent $event) : void{
        $inventory = $event->getInventory();
        if(!$inventory instanceof MenuInventory){
            return;
        }
        $player = $event->getPlayer();
        $player->getNetworkSession()->sendDataPacket(RemoveActorPacket::create($inventory->actorId));
        $session = $this->menus[$player->getId()] ?? null;
        if($session !== null && $session->inventory === $inventory){
            $session->markClosed();
            unset($this->menus[$player->getId()]);
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $player = $event->getPlayer();
        unset($this->pending[$player->getId()], $this->menus[$player->getId()], $this->sessions[spl_object_id($player->getNetworkSession())]);
    }
}
