<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\tutorial;

use kim\present\minecoon\island\Island;
use kim\present\minecoon\Main;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;

/**
 * Leads a new owner through the first loop of the game: open the island, sell, buy a facility, buy a node. Each step
 * is reached once, in order; its hint (a title and a chat message) tells what to do next.
 */
final class Tutorial{
    /** The hint follows the message of the action that reached the step */
    private const int HINT_DELAY = 20;
    /** Ticks after the join before the welcome: the client is still loading the world at the join */
    private const int WELCOME_DELAY = 80;

    public function __construct(
        private readonly Main $plugin,
        private readonly bool $enabled
    ){}

    /**
     * Marks the step as reached if it is the next one of the island, and shows its hint to the player who did it.
     *
     * @return bool whether the step was reached now
     */
    public function reach(Island $island, TutorialStep $step, ?Player $player) : bool{
        if(!self::advance($island, $step)){
            return false;
        }
        if($player !== null && $this->enabled){
            $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $step) : void{
                if($player->isConnected()){
                    $this->show($player, $step);
                }
            }), self::HINT_DELAY);
        }
        return true;
    }

    /** Moves the island to the step if it is the next one */
    public static function advance(Island $island, TutorialStep $step) : bool{
        if($island->getTutorial() !== $step->value - 1){
            return false;
        }
        $island->setTutorial($step->value);
        return true;
    }

    /**
     * Greets a player who joins the server for the first time. The client still shows the loading screen at the join,
     * so the title is sent a few seconds later.
     */
    public function welcome(Player $player) : void{
        if(!$this->enabled){
            return;
        }
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player) : void{
            if(!$player->isConnected()){
                return;
            }
            $player->sendTitle(
                $this->plugin->translate("tutorial.welcome.title", [], $player),
                $this->plugin->translate("tutorial.welcome.subtitle", [], $player),
                10,
                100,
                20
            );
            $player->sendMessage($this->plugin->translate("tutorial.welcome.message", [], $player));
        }), self::WELCOME_DELAY);
    }

    private function show(Player $player, TutorialStep $step) : void{
        $key = "tutorial." . $step->key();
        $player->sendTitle(
            $this->plugin->translate("$key.title", [], $player),
            $this->plugin->translate("$key.subtitle", [], $player)
        );
        $player->sendMessage($this->plugin->translate("$key.message", [], $player));
    }
}
