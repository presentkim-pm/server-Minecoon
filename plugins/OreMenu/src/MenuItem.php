<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu;

use Closure;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemHeldEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\world\World;

use function array_filter;
use function array_values;
use function microtime;

/**
 * The menu item: kept in its hotbar slot in every world (it cannot be dropped, moved or put away, and it stays after a
 * death). In the worlds where it is held, the held slot stays on it. Using it opens the menu.
 */
final class MenuItem implements Listener{
    /** Tag of the item, so that it is told apart from a normal item of the same kind */
    public const string TAG = "ore_menu";
    /** Seconds between two openings: a tap fires both the use and the interact event */
    private const float COOLDOWN = 0.5;

    /** @var array<int, float> player id => time of the last opening */
    private array $opened = [];

    /**
     * @param Closure(Player) : void $open opens the menu
     * @param Closure(World) : bool  $held whether the hand stays on the item in the world
     * @param int                    $slot hotbar slot of the item
     */
    public function __construct(
        private readonly Closure $open,
        private readonly Closure $held,
        private readonly Item $item,
        private readonly int $slot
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

    public function getSlot() : int{
        return $this->slot;
    }

    /** Puts the item in its slot, and the hand on it where it is held */
    public function give(Player $player, ?World $world = null) : void{
        $inventory = $player->getInventory();
        foreach($inventory->getContents() as $slot => $item){
            if(self::isMenuItem($item) && $slot !== $this->slot){
                $inventory->clear($slot);
            }
        }
        $current = $inventory->getItem($this->slot);
        if(!self::isMenuItem($current)){
            if(!$current->isNull()){
                $player->getInventory()->clear($this->slot);
                // what was in the slot goes elsewhere, or to the ground when the inventory is full
                foreach($inventory->addItem($current) as $left){
                    $player->getWorld()->dropItem($player->getPosition(), $left);
                }
            }
            $inventory->setItem($this->slot, clone $this->item);
        }
        if(($this->held)($world ?? $player->getWorld())){
            $inventory->setHeldItemIndex($this->slot);
        }
    }

    public function open(Player $player) : void{
        $now = microtime(true);
        if($now - ($this->opened[$player->getId()] ?? 0.0) < self::COOLDOWN){
            return;
        }
        $this->opened[$player->getId()] = $now;
        ($this->open)($player);
    }

    /** @priority MONITOR */
    public function onJoin(PlayerJoinEvent $event) : void{
        $this->give($event->getPlayer());
    }

    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        $player = $event->getEntity();
        $to = $event->getTo()->getWorld();
        if($player instanceof Player && $event->getFrom()->getWorld() !== $to){
            $this->give($player, $to);
        }
    }

    /** The item does not drop on death; it is given back on respawn */
    public function onDeath(PlayerDeathEvent $event) : void{
        $event->setDrops(array_values(array_filter($event->getDrops(), static fn(Item $item) : bool => !self::isMenuItem($item))));
    }

    /** @priority MONITOR */
    public function onRespawn(PlayerRespawnEvent $event) : void{
        $this->give($event->getPlayer(), $event->getRespawnPosition()->getWorld());
    }

    /**
     * Before the plugins that cancel the use, such as a protection
     *
     * @priority LOWEST
     */
    public function onUse(PlayerItemUseEvent $event) : void{
        if(self::isMenuItem($event->getItem())){
            $event->cancel();
            $this->open($event->getPlayer());
        }
    }

    /**
     * A tap on a block; a hit (left click) breaks blocks as usual. Before the protections
     *
     * @priority LOWEST
     */
    public function onInteract(PlayerInteractEvent $event) : void{
        if($event->getAction() === PlayerInteractEvent::RIGHT_CLICK_BLOCK && self::isMenuItem($event->getItem())){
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

    /** Where the item is held, the hand stays on it */
    public function onHeld(PlayerItemHeldEvent $event) : void{
        $player = $event->getPlayer();
        if($event->getSlot() !== $this->slot && ($this->held)($player->getWorld())
            && self::isMenuItem($player->getInventory()->getItem($this->slot))){
            $event->cancel();
        }
    }
}
