<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\bignumber\BigNumber;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\node\NodeType;

use function max;
use function min;

/**
 * Gives an island what it made while it was closed, at once: `rate × seconds × efficiency`, the seconds capped. The
 * blocks are never run. Nodes raise the cap and the efficiency, and the auto-sell node sells the result.
 */
final readonly class OfflineProgress{
    public function __construct(
        private Production $production,
        private NodeTree $tree
    ){}

    public function getMaxSeconds(Island $island) : int{
        return (int) (($this->production->getConfig()->offlineHours + $this->tree->sum($island, NodeType::OFFLINE_HOURS)) * 3600);
    }

    public function getEfficiency(Island $island) : float{
        return min(1.0, $this->production->getConfig()->offlineEfficiency + $this->tree->sum($island, NodeType::OFFLINE_EFFICIENCY));
    }

    /**
     * @param int $now unix time the island opens
     *
     * @return OfflineReport|null null when nothing was made
     */
    public function settle(Island $island, int $now) : ?OfflineReport{
        $away = max(0, $now - $island->getSavedAt());
        $seconds = min($away, $this->getMaxSeconds($island));
        $efficiency = $this->getEfficiency($island);
        if($seconds <= 0 || $efficiency <= 0.0){
            return null;
        }
        $produced = [];
        foreach($this->production->getRates($island) as $resource => $rate){
            $produced[$resource] = $rate->multiply($seconds * $efficiency);
        }
        if($produced === []){
            return null;
        }
        $this->production->addResources($island, $produced);
        $sold = $this->tree->has($island, NodeType::AUTO_SELL) ? $this->production->sellAll($island) : BigNumber::zero();
        return new OfflineReport($seconds, $away, $efficiency, $produced, $sold);
    }
}
