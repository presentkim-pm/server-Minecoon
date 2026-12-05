<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\hud;

use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\Main;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;

/**
 * The sidebar of the players on an island: what to do next (Goal) in a box at the right, and the coins and each
 * resource with what the facilities make of it per second as small chips at the top (the pack draws the two parts,
 * resources/pack/ui/scoreboards.json). Hidden when the player leaves the island.
 */
final class IslandHud implements Listener{
    /** @var array<int, Sidebar> player id => sidebar shown */
    private array $sidebars = [];

    public function __construct(private readonly Main $plugin){}

    /** Shows the island to the player, or updates what changed */
    public function show(Player $player, Island $island) : void{
        $sidebar = $this->sidebars[$player->getId()] ??= new Sidebar($player);
        $sidebar->show($this->plugin->translate("hud.title", [], $player), $this->lines($island, $player));
    }

    /**
     * Hides the sidebar of the players who are not in $keep (the players on an island)
     *
     * @param array<int, true> $keep player ids
     */
    public function hideOthers(array $keep) : void{
        foreach($this->sidebars as $id => $sidebar){
            if(!isset($keep[$id])){
                $sidebar->hide();
                unset($this->sidebars[$id]);
            }
        }
    }

    /**
     * The goal lines (the box at the right), then one chip per value (the row at the top, Sidebar::CHIP)
     *
     * @return list<string>
     */
    public function lines(Island $island, Player $player) : array{
        $plugin = $this->plugin;
        $goal = $plugin->getGoal($island);
        $lines = [$plugin->goalText($goal, $player)];
        $progress = $plugin->goalProgress($goal, $player);
        if($progress !== ""){
            $lines[] = $progress;
        }
        $lines[] = $plugin->translate("hud.goal.hint." . $goal->kind, [], $player);
        $lines[] = Sidebar::CHIP . $plugin->translate("hud.coin", [$island->get(Currencies::COIN)->floor()->format()], $player);
        $rates = $plugin->getProduction()->getRates($island);
        foreach($plugin->getProduction()->getConfig()->resources as $resource){
            $amount = $island->get(Currencies::resource($resource->id));
            $rate = $rates[$resource->id] ?? null;
            if($amount->isZero() && $rate === null){
                continue;
            }
            $name = $plugin->resourceName($resource->id, $player);
            $lines[] = Sidebar::CHIP . ($rate === null
                ? $plugin->translate("hud.resource", [$name, $amount->floor()->format()], $player)
                : $plugin->translate("hud.resource.producing", [$name, $amount->floor()->format(), $rate->format()], $player));
        }
        $seeds = $island->get(Currencies::SEED);
        if(!$seeds->isZero()){
            $lines[] = Sidebar::CHIP . $plugin->translate("hud.seed", [$seeds->format()], $player);
        }
        return $lines;
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        unset($this->sidebars[$event->getPlayer()->getId()]);
    }
}
