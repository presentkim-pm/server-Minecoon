<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use pocketmine\entity\Entity;
use pocketmine\event\inventory\InventoryCloseEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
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

use function array_filter;
use function array_slice;
use function intdiv;
use function mt_rand;
use function spl_object_id;

/**
 * The menu as an inventory window (InvUI, see presentkim/bedrock-research "엔티티 인벤토리로 메뉴 화면 만들기"): an
 * invisible client-side entity with a container is sent to the player, and its container window is opened with the
 * icons of the entries in its slots. Taking an icon chooses its entry; nothing can be moved in or out.
 *
 * The pack of this plugin (resources/pack/ui/lobby_menu.json) draws the window of the entity named MARKER: the texts of
 * the page are the names of paper items in the SLOT_ slots. Without the pack the client shows a plain 27 slot chest.
 */
final class ChestMenu implements LobbyMenu, Listener{
    /** Identifier of the menu entity, added to the actor identifiers the clients get when they join */
    public const string ACTOR_ID = "lobby:menu";
    /** Name of the menu entity, the title of its container: the pack draws the window of the containers named so */
    public const string MARKER = "§b§w§l§m";
    public const int SIZE = 27;
    /** Entries shown: slots 0 to 8, with the section heading of entry i in slot SLOT_SECTION + i */
    public const int MAX_ENTRIES = 9;
    public const int SLOT_SECTION = 9;
    public const int SLOT_TITLE = 18;
    public const int SLOT_HOME = 19;
    public const int SLOT_BANNER = 20;
    public const int SLOT_HEADING = 21;
    public const int SLOT_BODY = 22;
    public const int SLOT_PRIMARY = 23;
    /** Ticks to wait for the client to confirm the entity before the window is opened anyway */
    private const int OPEN_TIMEOUT = 10;

    /** @var array<int, true> spl_object_id of the sessions that know how to open a menu window */
    private array $sessions = [];
    /** @var array<int, array{int, \Closure() : void}> player id => [latency timestamp, open] */
    private array $pending = [];

    public function __construct(private readonly Plugin $plugin){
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

    public function open(Player $player, MenuPage $page, array $entries) : void{
        $inventory = self::fill($page->forPlayer($player->getName()), $entries);

        $session = $player->getNetworkSession();
        $this->registerSession($session);
        $session->sendDataPacket(self::addActor($inventory->actorId, $player));

        // the window opens once the client has the entity: a latency packet sent after it comes back after it
        $timestamp = mt_rand(1, 0x7fffffff) * 1000;
        $open = function() use ($player, $inventory) : void{
            unset($this->pending[$player->getId()]);
            if($player->isConnected() && !$player->setCurrentWindow($inventory)){
                $player->getNetworkSession()->sendDataPacket(RemoveActorPacket::create($inventory->actorId));
            }
        };
        $this->pending[$player->getId()] = [$timestamp, $open];
        $session->sendDataPacket(NetworkStackLatencyPacket::request($timestamp));
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $timestamp) : void{
            $pending = $this->pending[$player->getId()] ?? null;
            if($pending !== null && $pending[0] === $timestamp){
                ($pending[1])();
            }
        }), self::OPEN_TIMEOUT);
    }

    /**
     * The slots of the window: the icon of each entry, the heading of its section, and the texts of the page as names
     * of paper items. Empty texts leave their slot empty, which hides them.
     *
     * @param list<MenuEntry> $entries
     */
    public static function fill(MenuPage $page, array $entries) : MenuInventory{
        $actions = [];
        $items = [];
        foreach(array_slice($entries, 0, self::MAX_ENTRIES) as $slot => $entry){
            $icon = StringToItemParser::getInstance()->parse($entry->icon) ?? VanillaItems::PAPER();
            $items[$slot] = $icon->setCount(1)->setCustomName($entry->name);
            $actions[$slot] = $entry;
            $items[self::SLOT_SECTION + $slot] = self::text($entry->section);
        }
        $items[self::SLOT_TITLE] = self::text($page->title);
        $items[self::SLOT_HOME] = self::text($page->home);
        $items[self::SLOT_BANNER] = self::text($page->banner);
        $items[self::SLOT_HEADING] = self::text($page->heading);
        $items[self::SLOT_BODY] = self::text($page->body);
        if($page->primary !== null){
            $items[self::SLOT_PRIMARY] = self::text($page->primary->name);
            $actions[self::SLOT_PRIMARY] = $page->primary;
        }

        $inventory = new MenuInventory(self::SIZE, Entity::nextRuntimeId(), $actions);
        $inventory->setContents(array_filter($items, static fn(Item $item) : bool => !$item->isNull()));
        return $inventory;
    }

    private static function text(string $text) : Item{
        return $text === "" ? VanillaItems::AIR() : VanillaItems::PAPER()->setCustomName($text);
    }

    /** The invisible entity whose container is the window */
    private static function addActor(int $actorId, Player $player) : AddActorPacket{
        $metadata = new EntityMetadataCollection();
        $metadata->setGenericFlag(EntityMetadataFlags::INVISIBLE, true);
        $metadata->setGenericFlag(EntityMetadataFlags::IMMOBILE, true);
        $metadata->setString(EntityMetadataProperties::NAMETAG, self::MARKER);
        $metadata->setByte(EntityMetadataProperties::CONTAINER_TYPE, WindowTypes::INVENTORY);
        $metadata->setInt(EntityMetadataProperties::CONTAINER_BASE_SIZE, self::SIZE);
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

    /** Taking an icon chooses its entry. Nothing moves: every change of the menu is cancelled */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        $transaction = $event->getTransaction();
        foreach($transaction->getActions() as $action){
            if(!$action instanceof SlotChangeAction || !$action->getInventory() instanceof MenuInventory){
                continue;
            }
            $event->cancel();
            $inventory = $action->getInventory();
            $entry = $inventory->entries[$action->getSlot()] ?? null;
            if($entry !== null && !$action->getSourceItem()->isNull()){
                $player = $transaction->getSource();
                $player->removeCurrentWindow();
                $this->plugin->getScheduler()->scheduleTask(new ClosureTask(static fn() => MenuItem::run($player, $entry)));
            }
            return;
        }
    }

    public function onClose(InventoryCloseEvent $event) : void{
        $inventory = $event->getInventory();
        if($inventory instanceof MenuInventory){
            $event->getPlayer()->getNetworkSession()->sendDataPacket(RemoveActorPacket::create($inventory->actorId));
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $player = $event->getPlayer();
        unset($this->pending[$player->getId()], $this->sessions[spl_object_id($player->getNetworkSession())]);
    }
}
