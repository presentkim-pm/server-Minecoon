<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\Main;
use kim\present\minecoon\node\NodeType;
use pocketmine\player\Player;
use pocketmine\scheduler\Task;

use function implode;

/** Runs every second: adds the production of the open islands and shows the storage to the players on them. */
final class ProductionTicker extends Task{
    public const int PERIOD = 20;

    private int $seconds = 0;

    public function __construct(
        private readonly Main $plugin,
        private readonly Production $production
    ){}

    public function onRun() : void{
        ++$this->seconds;
        $sell = $this->seconds % $this->production->getConfig()->autoSellSeconds === 0;
        foreach($this->plugin->getIslands()->getAll() as $opened){
            $this->production->produce($opened->island, self::PERIOD / 20);
            if($sell && $this->plugin->getNodeTree()->has($opened->island, NodeType::AUTO_SELL)){
                $this->production->sellAll($opened->island);
            }
            foreach($opened->world->getPlayers() as $player){
                $player->sendActionBarMessage($this->status($opened->island, $player));
            }
        }
    }

    private function status(Island $island, Player $player) : string{
        $rates = $this->production->getRates($island);
        $parts = [];
        foreach($this->production->getConfig()->resources as $resource){
            $amount = $island->get(Currencies::resource($resource->id));
            $rate = $rates[$resource->id] ?? null;
            if($amount->isZero() && $rate === null){
                continue;
            }
            $parts[] = $rate === null
                ? $this->plugin->translate("production.status.resource", [$this->plugin->resourceName($resource->id, $player), $amount->floor()->format()], $player)
                : $this->plugin->translate("production.status.producing", [$this->plugin->resourceName($resource->id, $player), $amount->floor()->format(), $rate->format()], $player);
        }
        return $this->plugin->translate("production.status", [$island->get(Currencies::COIN)->format(), implode("  ", $parts)], $player);
    }
}
