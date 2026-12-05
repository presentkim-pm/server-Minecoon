<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby;

use InvalidArgumentException;
use kim\present\lobby\menu\ChestMenu;
use kim\present\lobby\menu\FormMenu;
use kim\present\lobby\menu\MenuEntry;
use kim\present\lobby\menu\MenuItem;
use kim\present\lobby\menu\MenuPage;
use kim\present\lobby\world\LobbyGenerator;
use kim\present\register\resourcepack\ResourcePackRegister;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerExhaustEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\world\WorldLoadEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\World;

use function array_map;
use function array_values;
use function implode;
use function is_array;
use function is_int;
use function is_scalar;
use function is_string;

final class Main extends PluginBase implements Listener{
    /** Below this height a player in the lobby is brought back to the spawn */
    private const int VOID_Y = 0;
    /** Ticks between two action bar messages: a message stays about 3 seconds */
    private const int ACTION_BAR_PERIOD = 40;
    /** Ticks after the join before the floating text: the client is still loading the world at the join */
    private const int JOIN_DELAY = 60;
    /** Blocks between the spawn and the floating text, towards south (where new players look) */
    private const int FLOATING_TEXT_DISTANCE = 4;

    private string $worldName = "";
    private bool $spawnOnJoin = true;
    private bool $protect = true;
    private string $actionBar = "";
    /** @var list<string> */
    private array $floatingText = [];
    private ?MenuItem $menuItem = null;

    protected function onLoad() : void{
        GeneratorManager::getInstance()->addGenerator(
            LobbyGenerator::class,
            LobbyGenerator::NAME,
            static fn(string $preset) : ?InvalidGeneratorOptionsException => null,
            true
        );
    }

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $config = $this->getConfig();
        $world = $config->get("world", "");
        $this->worldName = is_string($world) ? $world : "";
        $this->spawnOnJoin = $config->get("spawn-on-join", true) !== false;
        $this->protect = $config->get("protect", true) !== false;
        $actionBar = $config->get("action-bar", "");
        $this->actionBar = is_string($actionBar) ? $actionBar : "";
        $lines = $config->get("floating-text", []);
        $this->floatingText = is_array($lines)
            ? array_values(array_map(static fn(mixed $line) : string => is_scalar($line) ? (string) $line : "", $lines))
            : [];
        $this->registerMenu($config->get("menu-item", []), $config->get("menu", []));
        if($this->actionBar !== ""){
            $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
                $lobby = $this->getLobby();
                foreach($lobby?->getPlayers() ?? [] as $player){
                    $player->sendActionBarMessage($this->actionBar);
                }
            }), self::ACTION_BAR_PERIOD);
        }
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
    }

    /** The menu item and its menu, see config.yml */
    private function registerMenu(mixed $item, mixed $menu) : void{
        $item = is_array($item) ? $item : [];
        $menu = is_array($menu) ? $menu : [];
        if(($item["enabled"] ?? true) === false){
            return;
        }
        $entries = MenuEntry::listOf($menu["entries"] ?? []);
        if($entries === []){
            return;
        }
        $slot = $item["slot"] ?? 4;
        $kind = $item["item"] ?? "compass";
        $name = $item["name"] ?? "Menu";
        if(($menu["type"] ?? "chest") === "form"){
            $window = new FormMenu();
        }else{
            $window = new ChestMenu($this);
            $this->getServer()->getPluginManager()->registerEvents($window, $this);
            try{
                ResourcePackRegister::bindFromResource($this, "pack", required: true);
            }catch(ResourcePackException|InvalidArgumentException $e){
                $this->getLogger()->warning("The menu window is shown as a plain chest: the resource pack could not be registered: " . $e->getMessage());
            }
        }
        $this->menuItem = new MenuItem(
            $this->isLobby(...),
            $window,
            MenuItem::makeItem(is_string($kind) ? $kind : "compass", is_string($name) ? $name : "Menu"),
            is_int($slot) && $slot >= 0 && $slot <= 8 ? $slot : 4,
            MenuPage::fromConfig($menu),
            $entries
        );
        $this->getServer()->getPluginManager()->registerEvents($this->menuItem, $this);
    }

    /** The menu item, null when config.yml turns it off */
    public function getMenuItem() : ?MenuItem{
        return $this->menuItem;
    }

    /** The lobby world, null while it is not loaded */
    public function getLobby() : ?World{
        $manager = $this->getServer()->getWorldManager();
        return $this->worldName === "" ? $manager->getDefaultWorld() : $manager->getWorldByName($this->worldName);
    }

    public function isLobby(World $world) : bool{
        return $world === $this->getLobby();
    }

    /** Sends the player to the spawn of the lobby */
    public function sendToLobby(Player $player) : bool{
        $lobby = $this->getLobby();
        return $lobby !== null && $player->teleport($lobby->getSpawnLocation());
    }

    /**
     * A new world of the generator spawns the players in the middle of the platform, not at the default spawn of
     * PocketMine-MP (256, 70, 256), which is in the void.
     */
    public function onWorldLoad(WorldLoadEvent $event) : void{
        $world = $event->getWorld();
        if($world->getProvider()->getWorldData()->getGenerator() !== LobbyGenerator::NAME){
            return;
        }
        $spawn = $world->getSpawnLocation();
        $platform = LobbyGenerator::spawn();
        if($spawn->x * $spawn->x + $spawn->z * $spawn->z > LobbyGenerator::RADIUS * LobbyGenerator::RADIUS){
            $world->setSpawnLocation($platform);
        }
    }

    /** @priority LOW */
    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        if($this->spawnOnJoin){
            $this->sendToLobby($player);
        }
        $this->showFloatingText($player, self::JOIN_DELAY);
    }

    /** A player who comes back to the lobby from another world gets the floating text again */
    public function onTeleport(EntityTeleportEvent $event) : void{
        $entity = $event->getEntity();
        $to = $event->getTo()->getWorld();
        if($entity instanceof Player && $event->getFrom()->getWorld() !== $to && $this->isLobby($to)){
            $this->showFloatingText($entity, 5);
        }
    }

    /**
     * Sends the floating text to the player once they are in the lobby. The client drops it when it leaves the world,
     * so it is sent again on every arrival.
     */
    private function showFloatingText(Player $player, int $delay) : void{
        if($this->floatingText === []){
            return;
        }
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player) : void{
            $lobby = $this->getLobby();
            if($lobby === null || !$player->isConnected() || $player->getWorld() !== $lobby){
                return;
            }
            $spawn = $lobby->getSpawnLocation();
            $lobby->addParticle(
                $spawn->add(0, 1.8, self::FLOATING_TEXT_DISTANCE),
                new FloatingTextParticle(implode("\n", $this->floatingText)),
                [$player]
            );
        }), $delay);
    }

    /** @priority LOW */
    public function onBreak(BlockBreakEvent $event) : void{
        if($this->isProtected($event->getPlayer())){
            $event->cancel();
        }
    }

    /** @priority LOW */
    public function onPlace(BlockPlaceEvent $event) : void{
        if($this->isProtected($event->getPlayer())){
            $event->cancel();
        }
    }

    /** @priority LOW */
    public function onDamage(EntityDamageEvent $event) : void{
        $entity = $event->getEntity();
        if(!$entity instanceof Player || !$this->isProtected($entity)){
            return;
        }
        $event->cancel();
        if($event->getCause() === EntityDamageEvent::CAUSE_VOID){
            $this->sendToLobby($entity);
        }
    }

    /** @priority LOW */
    public function onExhaust(PlayerExhaustEvent $event) : void{
        $player = $event->getPlayer();
        if($player instanceof Player && $this->protect && $this->isLobby($player->getWorld())){
            $event->cancel();
        }
    }

    /** @priority MONITOR */
    public function onMove(PlayerMoveEvent $event) : void{
        $player = $event->getPlayer();
        if($this->protect && $event->getTo()->y < self::VOID_Y && $this->isLobby($player->getWorld())){
            $this->sendToLobby($player);
        }
    }

    /** Whether the lobby protects the world the player is in, against them */
    private function isProtected(Player $player) : bool{
        return $this->protect && $this->isLobby($player->getWorld()) && !$player->hasPermission("lobby.build");
    }
}
