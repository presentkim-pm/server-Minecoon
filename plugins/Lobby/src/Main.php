<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby;

use kim\present\lobby\world\LobbyGenerator;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerExhaustEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\world\WorldLoadEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use pocketmine\world\World;

use function is_string;

final class Main extends PluginBase implements Listener{
    /** Below this height a player in the lobby is brought back to the spawn */
    private const int VOID_Y = 0;
    /** Ticks between two action bar messages: a message stays about 3 seconds */
    private const int ACTION_BAR_PERIOD = 40;

    private string $worldName = "";
    private bool $spawnOnJoin = true;
    private bool $protect = true;
    private string $actionBar = "";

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
        if($this->spawnOnJoin){
            $this->sendToLobby($event->getPlayer());
        }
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
