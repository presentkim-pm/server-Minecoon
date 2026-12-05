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
use pocketmine\network\mcpe\handler\ItemStackContainerIdTranslator;
use pocketmine\network\mcpe\InventoryManager;
use pocketmine\network\mcpe\protocol\ContainerOpenPacket;
use pocketmine\network\mcpe\protocol\InventorySlotPacket;
use pocketmine\network\mcpe\protocol\ItemStackRequestPacket;
use pocketmine\network\mcpe\protocol\ItemStackResponsePacket;
use pocketmine\network\mcpe\protocol\NetworkStackLatencyPacket;
use pocketmine\network\mcpe\protocol\RemoveActorPacket;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\DropStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequestSlotInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\PlaceStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\TakeStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponse;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponseContainerInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponseSlotInfo;
use pocketmine\network\mcpe\protocol\types\inventory\WindowTypes;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\scheduler\ClosureTask;
use Throwable;

use function array_map;
use function array_values;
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
     * Name of the menu entity whose buttons take a quick move to the inventory: the window the players get. A quick
     * move needs an empty slot in the inventory, so a full inventory gets the window named MARKER, whose buttons
     * take a drop
     */
    public const string MARKER_QUICK_MOVE = "§o§m§n§q";
    /**
     * First stack id of the items this plugin sends to a window itself (draw). Far above the ids the server counts
     * from 1, so that the client never takes one item for another
     */
    private const int STACK_ID_BASE = 0x40000000;
    /** Ticks to wait for the client to confirm the entity before the window is opened anyway */
    private const int OPEN_TIMEOUT = 10;

    /** @var array<int, true> spl_object_id of the sessions that know how to open a menu window */
    private array $sessions = [];
    /** @var array<int, array{int, Closure() : void}> player id => [latency timestamp, open] */
    private array $pending = [];
    /** @var array<int, MenuSession> player id => open menu */
    private array $menus = [];
    private int $nextStackId = self::STACK_ID_BASE;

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
        $network->sendDataPacket($this->addActor($inventory->actorId, $player));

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
        $inventory = $session->inventory;
        $before = $inventory->getContents(true);
        // The server would send each changed slot twice, empty and then filled (a workaround of InventoryManager for
        // items that keep their stack id), and the window would blink on every page. The slots are written without
        // the server knowing, and only the changed ones are sent, once, each with a new stack id.
        $listeners = $inventory->getListeners()->toArray();
        $inventory->getListeners()->clear();
        try{
            $player = $session->getPlayer();
            Layout::fill(
                $session->inventory,
                $this->title,
                array_map(static fn(Tab $tab) : array => [$tab, $tab->nameFor($player), $tab->sectionFor($player)], ($this->tabs)($player)),
                $session->getTab(),
                $session->getPage(),
                static fn(Tab $tab) : Closure => static fn(MenuSession $session) => $session->show($tab)
            );
        }finally{
            $inventory->getListeners()->add(...$listeners);
        }
        $player = $session->getPlayer();
        $network = $player->getNetworkSession();
        $windowId = $network->getInvManager()?->getWindowId($inventory);
        if($windowId === null){ // not open yet: the server sends the whole window when it opens
            return;
        }
        $converter = $network->getTypeConverter();
        foreach($inventory->getContents(true) as $slot => $item){
            if(!$item->equalsExact($before[$slot])){
                $inventory->stackIds[$slot] = $item->isNull() ? 0 : $this->nextStackId++;
                $network->sendDataPacket(InventorySlotPacket::create($windowId, $slot, null, null,
                    new ItemStackWrapper($inventory->stackIds[$slot], $converter->coreItemStackToNet($item))));
            }
        }
    }

    /**
     * The name of the window for the player: quick moves need an empty slot in the inventory, so a full inventory
     * gets the drop window
     */
    public function markerFor(Player $player) : string{
        return $player->getInventory()->firstEmpty() !== -1 ? self::MARKER_QUICK_MOVE : self::MARKER;
    }

    /** The invisible entity whose container is the window */
    private function addActor(int $actorId, Player $player) : AddActorPacket{
        $metadata = new EntityMetadataCollection();
        $metadata->setGenericFlag(EntityMetadataFlags::INVISIBLE, true);
        $metadata->setGenericFlag(EntityMetadataFlags::IMMOBILE, true);
        $metadata->setString(EntityMetadataProperties::NAMETAG, $this->markerFor($player));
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
        if($packet instanceof ItemStackRequestPacket && $player !== null){
            $this->onItemStackRequest($event, $packet, $player);
            return;
        }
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

    /**
     * A press of a button (a drop, or a take or place) answered as a vanilla server does: the server sends the slot
     * again with its item and name, then accepts the request with what every slot of it holds now. Nothing moved, so
     * the client is back where it was. The server of PocketMine would reject the request and send the slots empty
     * and then filled, which makes the window blink. Requests that touch other slots go to the server as usual.
     */
    private function onItemStackRequest(DataPacketReceiveEvent $event, ItemStackRequestPacket $packet, Player $player) : void{
        $session = $this->getSession($player);
        $network = $event->getOrigin();
        $manager = $network->getInvManager();
        if($session === null || $manager === null){
            return;
        }
        $presses = [];
        foreach($packet->getRequests() as $request){
            $press = self::pressOf($request, $manager, $session->inventory);
            if($press === null){
                return;
            }
            $presses[] = $press;
        }
        $event->cancel();

        $inventory = $session->inventory;
        $windowId = $manager->getWindowId($inventory);
        $converter = $network->getTypeConverter();
        $responses = [];
        foreach($presses as [$request, $slot, $slots]){
            if($windowId !== null){
                $item = $inventory->getItem($slot);
                $stackId = self::stackId($manager, $inventory, $slot);
                $network->sendDataPacket(InventorySlotPacket::create($windowId, $slot, null, null,
                    new ItemStackWrapper($stackId, $converter->coreItemStackToNet($item))));
            }
            $containers = [];
            foreach($slots as [$name, $netSlot, $target, $targetSlot]){
                $item = $target->getItem($targetSlot);
                $key = $name->getContainerId() . ":" . ($name->getDynamicId() ?? -1);
                $containers[$key] ??= [$name, []];
                $containers[$key][1][] = new ItemStackResponseSlotInfo(
                    $netSlot,
                    $netSlot,
                    $item->getCount(),
                    $item->isNull() ? 0 : self::stackId($manager, $target, $targetSlot),
                    $item->hasCustomName() ? $item->getCustomName() : "",
                    null,
                    0
                );
            }
            $responses[] = new ItemStackResponse(ItemStackResponse::RESULT_OK, $request->getRequestId(), array_values(array_map(
                static fn(array $container) : ItemStackResponseContainerInfo => new ItemStackResponseContainerInfo($container[0], $container[1]),
                $containers
            )));
            $this->press($session, $slot);
        }
        $network->sendDataPacket(ItemStackResponsePacket::create($responses));
    }

    /**
     * The slot of the menu that the request presses, with every slot it names, or null when it is not a press: an
     * action other than a drop, take or place, or a slot that is neither in the menu nor known to the server
     *
     * @return array{ItemStackRequest, int, list<array{FullContainerName, int, Inventory, int}>}|null
     */
    private static function pressOf(ItemStackRequest $request, InventoryManager $manager, MenuInventory $menu) : ?array{
        $infos = [];
        foreach($request->getActions() as $action){
            if($action instanceof DropStackRequestAction){
                $infos[] = $action->getSource();
            }elseif($action instanceof TakeStackRequestAction || $action instanceof PlaceStackRequestAction){
                $infos[] = $action->getSource();
                $infos[] = $action->getDestination();
            }else{
                return null;
            }
        }
        $pressed = null;
        $slots = [];
        foreach($infos as $info){
            $located = self::locate($info, $manager);
            if($located === null){
                return null;
            }
            [$inventory, $slot] = $located;
            if($inventory === $menu){
                $pressed ??= $slot;
            }
            $slots[] = [$info->getContainerName(), $info->getSlotId(), $inventory, $slot];
        }
        return $pressed !== null ? [$request, $pressed, $slots] : null;
    }

    /** The stack id the client has for the item of the slot */
    private static function stackId(InventoryManager $manager, Inventory $inventory, int $slot) : int{
        if($inventory instanceof MenuInventory && isset($inventory->stackIds[$slot])){
            return $inventory->stackIds[$slot];
        }
        return $manager->getItemStackInfo($inventory, $slot)?->getStackId() ?? 0;
    }

    /** @return array{Inventory, int}|null */
    private static function locate(ItemStackRequestSlotInfo $info, InventoryManager $manager) : ?array{
        try{
            [$windowId, $slot] = ItemStackContainerIdTranslator::translate($info->getContainerName()->getContainerId(), $manager->getCurrentWindowId(), $info->getSlotId());
        }catch(Throwable){
            return null;
        }
        return $manager->locateWindowAndSlot($windowId, $slot);
    }

    /** Runs the action of the slot on the next tick, when the menu is still open */
    private function press(MenuSession $session, int $slot) : void{
        $run = $session->inventory->actions[$slot] ?? null;
        if($run === null || $session->inventory->getItem($slot)->isNull()){
            return;
        }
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

    /**
     * Pressing a slot runs its action. Nothing moves: every change of the menu is cancelled. Presses come through
     * onItemStackRequest; this is for the rest (other kinds of requests, older clients)
     */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        $transaction = $event->getTransaction();
        foreach($transaction->getActions() as $action){
            if(!$action instanceof SlotChangeAction || !$action->getInventory() instanceof MenuInventory){
                continue;
            }
            $event->cancel();
            $session = $this->getSession($transaction->getSource());
            if($session !== null && $session->inventory === $action->getInventory() && !$action->getSourceItem()->isNull()){
                $this->press($session, $action->getSlot());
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
