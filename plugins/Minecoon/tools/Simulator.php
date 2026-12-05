<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\tools;

use kim\present\bignumber\BigNumber;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeBuyResult;
use kim\present\minecoon\node\NodeDefinition;
use kim\present\minecoon\node\NodeState;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\production\BuyResult;
use kim\present\minecoon\production\Production;

use function implode;
use function max;

use const INF;
use const PHP_INT_MAX;

/**
 * Plays an island with the balance of facilities.yml and nodes.yml, out of the game, to see how fast coins and nodes
 * come. The player sells every `sellInterval` seconds and then buys, while they can afford it, what pays back its cost
 * the fastest: a facility, a node, or an unlock node together with the first facility it opens.
 */
final class Simulator{
    /** Share of the income a node that adds none is treated as adding */
    private const float NO_INCOME_WORTH = 0.02;

    /** @var list<array{int, string, string, string}> second, kind ("facility" | "node"), id, income after it */
    private array $events = [];
    /** @var array<int, string> second => income, sampled every minute */
    private array $incomes = [];
    /** @var array<int, string> second => facility counts, sampled every minute */
    private array $facilities = [];
    private int $second = 0;

    public function __construct(
        private readonly Production $production,
        private readonly NodeTree $tree,
        private readonly int $sellInterval = 30,
        private readonly float $harvestPerSecond = 0.0
    ){}

    /**
     * Runs until every node of the ring and the inner rings is at its max level, or the time is up.
     *
     * @return int|null the second those nodes were maxed, null if not in time
     */
    public function run(Island $island, int $seconds, int $ring = PHP_INT_MAX) : ?int{
        $this->tree->initialize($island);
        $this->production->initialize($island);
        $harvested = $this->firstResource();
        for($this->second = 1; $this->second <= $seconds; ++$this->second){
            $this->production->produce($island, 1.0);
            if($harvested !== null && $this->harvestPerSecond > 0){
                $island->add(Currencies::resource($harvested), $this->harvestPerSecond);
            }
            if($this->second % 60 === 0){
                $this->incomes[$this->second] = $this->income($island)->format();
                $counts = [];
                foreach($island->getFacilities() as $id => $state){
                    $counts[] = "{$id}×{$state->count}";
                }
                $this->facilities[$this->second] = implode(" ", $counts);
            }
            if($this->second % $this->sellInterval !== 0){
                continue;
            }
            $this->production->sellAll($island);
            while($this->buyBest($island)){
                // keep buying while the best choice is affordable
            }
            if($this->allMaxed($island, $ring)){
                return $this->second;
            }
        }
        return null;
    }

    /** @return list<array{int, string, string, string}> */
    public function getEvents() : array{
        return $this->events;
    }

    /** @return array<int, string> */
    public function getIncomes() : array{
        return $this->incomes;
    }

    /** Facility counts at the minute sample of the second, "" if none */
    public function getFacilitiesAt(int $second) : string{
        return $this->facilities[$second] ?? "";
    }

    /** Coins a second the island makes, if it sold everything it makes. */
    public function income(Island $island) : BigNumber{
        $income = BigNumber::zero();
        $resources = $this->production->getConfig()->resources;
        foreach($this->production->getRates($island) as $id => $rate){
            $resource = $resources[$id] ?? null;
            if($resource !== null){
                $income = $income->add($rate->multiply($resource->price * $this->tree->getPriceMultiplier($island, $resource)));
            }
        }
        return $income;
    }

    private function firstResource() : ?string{
        foreach($this->production->getConfig()->facilities as $facility){
            return $facility->resource;
        }
        return null;
    }

    /**
     * Spends the seeds of the island on the seed tree, the best gain for the cost first, for the run after a rebirth.
     *
     * @return list<string> the ids of the bought levels, in order
     */
    public function spendSeeds(Island $island) : array{
        $bought = [];
        while(true){
            $income = $this->income($island)->toFloat();
            $best = null;
            $bestScore = 0.0;
            foreach($this->tree->getConfig()->filter(true) as $node){
                if($this->tree->getState($island, $node) !== NodeState::AVAILABLE){
                    continue;
                }
                $cost = $this->tree->getNextCost($island, $node);
                if($cost->greaterThan($island->get(Currencies::SEED))){
                    continue;
                }
                $score = $this->nodeGain($island, $node, max($income, 1.0), $cost->toFloat()) / max($cost->toFloat(), 1e-9);
                if($best === null || $score > $bestScore){
                    $best = $node;
                    $bestScore = $score;
                }
            }
            if($best === null || $this->tree->buy($island, $best->id) !== NodeBuyResult::BOUGHT){
                return $bought;
            }
            $bought[] = $best->id;
        }
    }

    private function allMaxed(Island $island, int $ring) : bool{
        foreach($this->tree->getConfig()->filter(false) as $node){
            if($node->ring <= $ring && $this->tree->getState($island, $node) !== NodeState::MAXED){
                return false;
            }
        }
        return true;
    }

    /** Buys the choice that pays back the fastest, if it is affordable. */
    private function buyBest(Island $island) : bool{
        $best = null;
        $bestPayback = INF;
        foreach($this->choices($island) as [$kind, $id, $cost, $gain]){
            $payback = $gain > 0 ? $cost / $gain : ($cost <= 0 ? 0.0 : INF);
            if($payback < $bestPayback){
                $best = [$kind, $id, $cost];
                $bestPayback = $payback;
            }
        }
        if($best === null || $island->get(Currencies::COIN)->lessThan($best[2])){
            return false;
        }
        [$kind, $id] = $best;
        $bought = $kind === "facility"
            ? $this->production->buy($island, $id) === BuyResult::BOUGHT
            : $this->tree->buy($island, $id) === NodeBuyResult::BOUGHT;
        if($bought){
            $this->events[] = [$this->second, $kind, $id, $this->income($island)->format()];
        }
        return $bought;
    }

    /**
     * @return list<array{string, string, float, float}> kind, id, cost, gain of income
     */
    private function choices(Island $island) : array{
        $choices = [];
        $income = $this->income($island)->toFloat();
        foreach($this->production->getConfig()->facilities as $facility){
            if(!$this->production->isUnlocked($island, $facility)){
                continue;
            }
            $cost = $this->production->getNextCost($island, $facility)->toFloat();
            $choices[] = ["facility", $facility->id, $cost, $this->facilityGain($island, $facility->id, $income)];
        }
        foreach($this->tree->getConfig()->filter(false) as $node){
            if($this->tree->getState($island, $node) !== NodeState::AVAILABLE){
                continue;
            }
            $cost = $this->tree->getNextCost($island, $node)->toFloat();
            $choices[] = ["node", $node->id, $cost, $this->nodeGain($island, $node, $income, $cost)];
        }
        return $choices;
    }

    private function facilityGain(Island $island, string $id, float $income) : float{
        $state = $island->getFacility($id);
        $island->setFacility($id, new FacilityState($state->count + 1, $state->level));
        $gain = $this->income($island)->toFloat() - $income;
        $island->setFacility($id, $state);
        return $gain;
    }

    /** The gain of a node; for an unlock node, the gain of the first facility it opens, spread over both costs. */
    private function nodeGain(Island $island, NodeDefinition $node, float $income, float $cost) : float{
        $level = $island->getNodeLevel($node->id);
        $island->setNodeLevel($node->id, $level + 1);
        $gain = $this->income($island)->toFloat() - $income;
        foreach($this->production->getConfig()->facilities as $facility){
            if($facility->unlock === $node->id){
                $facilityCost = $this->production->getNextCost($island, $facility)->toFloat();
                $facilityGain = $this->facilityGain($island, $facility->id, $income);
                // pays back like buying both: scale the gain so that gain / cost matches
                $gain = max($gain, $facilityGain * $cost / max($cost + $facilityCost, 1e-9));
            }
        }
        $island->setNodeLevel($node->id, $level);
        // a node that adds no income (offline, auto-sell) is worth a little: it is bought once it is cheap enough
        return $gain > 0 ? $gain : $income * self::NO_INCOME_WORTH;
    }
}
