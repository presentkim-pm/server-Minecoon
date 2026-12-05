<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\minecoon\Main;
use kim\present\minecoon\node\NodeType;
use pocketmine\scheduler\Task;

/** Runs every second: adds the production of the open islands and shows the sidebar to the players on them. */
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
        $shown = [];
        foreach($this->plugin->getIslands()->getAll() as $opened){
            $this->production->produce($opened->island, self::PERIOD / 20);
            if($sell && $this->plugin->getNodeTree()->has($opened->island, NodeType::AUTO_SELL)){
                $this->production->sellAll($opened->island);
            }
            foreach($opened->world->getPlayers() as $player){
                $this->plugin->getHud()->show($player, $opened->island);
                $shown[$player->getId()] = true;
            }
        }
        $this->plugin->getHud()->hideOthers($shown);
        $this->plugin->getSites()->syncAll($this->plugin->getIslands()->getAll());
    }
}
