<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use kim\present\minecoon\Main;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\World;
use SOFe\AwaitGenerator\Await;
use Throwable;

use function intdiv;

final readonly class IslandListener implements Listener{
    public function __construct(private Main $plugin){}

    /** A player new to the server is told how to start */
    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        if(!$player->hasPlayedBefore()){
            $this->plugin->getTutorial()->welcome($player);
        }
    }

    /**
     * An island closes when the last of its owner and managers leaves the server. Its members and visitors cannot stay
     * on a closed island.
     */
    public function onQuit(PlayerQuitEvent $event) : void{
        $leaving = $event->getPlayer();
        foreach($this->plugin->getIslands()->getAll() as $opened){
            $island = $opened->island;
            if(!$island->getRole($leaving->getUniqueId()->toString())->canManage() || $this->hasManagerOnline($island, $leaving)){
                continue;
            }
            $owner = $island->getOwner();
            Await::f2c(function() use ($owner) : \Generator{
                try{
                    yield from $this->plugin->getIslands()->close($owner);
                }catch(Throwable $e){
                    $this->plugin->getLogger()->logException($e);
                }
            });
        }
    }

    /** Whether someone other than the leaving player who can keep the island open is on the server */
    private function hasManagerOnline(Island $island, Player $leaving) : bool{
        foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
            if($player !== $leaving && $island->getRole($player->getUniqueId()->toString())->canManage()){
                return true;
            }
        }
        return false;
    }

    /** @priority LOW */
    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->canBuild($event->getPlayer(), $event->getBlock()->getPosition()->getWorld(), $event->getBlock()->getPosition())){
            $event->cancel();
        }
    }

    /** @priority LOW */
    public function onPlace(BlockPlaceEvent $event) : void{
        foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
            if(!$this->canBuild($event->getPlayer(), $event->getPlayer()->getWorld(), new Vector3($x, $y, $z))){
                $event->cancel();
                return;
            }
        }
    }

    /** The owner, managers and members build on an island (not visitors), and only inside the usable area. */
    private function canBuild(Player $player, World $world, Vector3 $pos) : bool{
        $opened = $this->plugin->getIslands()->getByWorld($world);
        if($opened === null){
            return true; // not an island
        }
        if(!$opened->island->getRole($player->getUniqueId()->toString())->canPlay()){
            return false;
        }
        $half = intdiv($this->plugin->getAreaSize($opened->island), 2);
        $x = $pos->getFloorX();
        $z = $pos->getFloorZ();
        if($x < -$half || $x >= $half || $z < -$half || $z >= $half){
            $player->sendTip($this->plugin->translate("island.outside", [], $player));
            return false;
        }
        return true;
    }
}
