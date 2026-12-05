<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\prestige;

use kim\present\bignumber\BigNumber;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\node\NodeType;
use kim\present\minecoon\production\Production;

use function array_keys;

/**
 * The rebirth of an island: the run (coins, resources, facilities and the nodes bought with coins) starts over, and
 * the island gets seeds for the seed tree, which it keeps with the seeds and the coins earned in every run.
 */
final readonly class Prestige{
    public function __construct(
        private PrestigeConfig $config,
        private Production $production,
        private NodeTree $tree
    ){}

    public function getConfig() : PrestigeConfig{
        return $this->config;
    }

    /** Whether the island has earned the coins of the requirement in this run. */
    public function canRebirth(Island $island) : bool{
        return $island->get(Currencies::EARNED)->greaterThanOrEqual($this->config->requirement);
    }

    /** Seeds a rebirth would give now: `base × (earned / requirement)^exponent`, rounded down; zero below it. */
    public function getPreview(Island $island) : BigNumber{
        if(!$this->canRebirth($island)){
            return BigNumber::zero();
        }
        $ratio = $island->get(Currencies::EARNED)->divide($this->config->requirement);
        return $ratio->pow($this->config->seedExponent)->multiply($this->config->seedBase)->floor();
    }

    /**
     * Starts the run over and gives the seeds.
     *
     * @return BigNumber|null the seeds given, null if the island cannot be reborn yet
     */
    public function rebirth(Island $island) : ?BigNumber{
        if(!$this->canRebirth($island)){
            return null;
        }
        $seeds = $this->getPreview($island);
        foreach(array_keys($island->getWallet()) as $currency){
            if($currency !== Currencies::SEED && $currency !== Currencies::EARNED_TOTAL){
                $island->set((string) $currency, BigNumber::zero());
            }
        }
        foreach(array_keys($island->getFacilities()) as $facility){
            $island->setFacility((string) $facility, new FacilityState(0, 1));
        }
        $this->tree->reset($island);
        $this->production->initialize($island);
        $island->add(Currencies::SEED, $seeds);
        $island->setPrestige($island->getPrestige() + 1);
        $this->giveStartCoins($island);
        return $seeds;
    }

    /** Coins of the start-coins nodes, for a run that starts. */
    public function giveStartCoins(Island $island) : void{
        $coins = $this->tree->sum($island, NodeType::START_COINS);
        if($coins > 0.0){
            $island->add(Currencies::COIN, $coins);
        }
    }
}
