<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemHeldEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\world\World;

use function ltrim;
use function microtime;

/**
 * The menu item of the lobby: given in the lobby, held in the hand there (it cannot be dropped, moved or put away, and
 * the held slot stays on it), taken away when the player leaves the lobby. Using it opens the menu.
 */
final class MenuItem implements Listener{
    /** Tag of the item, so that it is told apart from a normal item of the same kind */
    public const string TAG = "lobby_menu";
    /** Seconds between two openings: a tap fires both the use and the interact event */
    private const float COOLDOWN = 0.5;

    /** @var array<int, float> player id => time of the last opening */
    private array $opened = [];

    /**
     * @param \Closure(World) : bool $isLobby whether the world is the lobby
     * @param int                    $slot    hotbar slot of the item
     * @param list<MenuEntry>        $entries
     */
    public function __construct(
        private readonly \Closure $isLobby,
        private readonly LobbyMenu $menu,
        private readonly Item $item,
        private readonly int $slot,
        private readonly MenuPage $page,
        private readonly array $entries
    ){}

    /** Makes the item of the config: its kind (an item name, default compass) and its name */
    public static function makeItem(string $kind, string $name) : Item{
        $item = StringToItemParser::getInstance()->parse($kind) ?? VanillaItems::COMPASS();
        $item->setCustomName($name);
        $item->getNamedTag()->setByte(self::TAG, 1);
        return $item;
    }

    public static function isMenuItem(Item $item) : bool{
        return $item->getNamedTag()->getTag(self::TAG) !== null;
    }

    /** Runs the command of the entry as the player, like typing it */
    public static function run(Player $player, MenuEntry $entry) : void{
        if($player->isConnected()){
            $player->getServer()->dispatchCommand($player, ltrim($entry->command, "/"));
        }
    }

    /** Puts the item in its slot and the hand on it */
    public function give(Player $player) : void{
        $this->take($player);
        $inventory = $player->getInventory();
        $inventory->setItem($this->slot, clone $this->item);
        $inventory->setHeldItemIndex($this->slot);
    }

    /** Removes every menu item from the inventory of the player */
    public function take(Player $player) : void{
        $inventory = $player->getInventory();
        foreach($inventory->getContents() as $slot => $item){
            if(self::isMenuItem($item)){
                $inventory->clear($slot);
            }
        }
    }

    public function open(Player $player) : void{
        $now = microtime(true);
        if($now - ($this->opened[$player->getId()] ?? 0.0) < self::COOLDOWN){
            return;
        }
        $this->opened[$player->getId()] = $now;
        $this->menu->open($player, $this->page, $this->entries);
    }

    /** @priority MONITOR */
    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        if(($this->isLobby)($player->getWorld())){
            $this->give($player);
        }else{
            $this->take($player); // saved while in the lobby, joined somewhere else
        }
    }

    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        $player = $event->getEntity();
        $from = $event->getFrom()->getWorld();
        $to = $event->getTo()->getWorld();
        if(!$player instanceof Player || $from === $to){
            return;
        }
        if(($this->isLobby)($to)){
            $this->give($player);
        }elseif(($this->isLobby)($from)){
            $this->take($player);
        }
    }

    public function onUse(PlayerItemUseEvent $event) : void{
        if(self::isMenuItem($event->getItem())){
            $event->cancel();
            $this->open($event->getPlayer());
        }
    }

    public function onInteract(PlayerInteractEvent $event) : void{
        if(self::isMenuItem($event->getItem())){
            $event->cancel();
            $this->open($event->getPlayer());
        }
    }

    /** The item cannot be moved, put in another inventory or thrown out of the inventory window */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        foreach($event->getTransaction()->getActions() as $action){
            if(self::isMenuItem($action->getSourceItem()) || self::isMenuItem($action->getTargetItem())){
                $event->cancel();
                return;
            }
        }
    }

    public function onDrop(PlayerDropItemEvent $event) : void{
        if(self::isMenuItem($event->getItem())){
            $event->cancel();
        }
    }

    /** In the lobby, the hand stays on the menu item */
    public function onHeld(PlayerItemHeldEvent $event) : void{
        $player = $event->getPlayer();
        if($event->getSlot() !== $this->slot && ($this->isLobby)($player->getWorld())
            && self::isMenuItem($player->getInventory()->getItem($this->slot))){
            $event->cancel();
        }
    }
}
