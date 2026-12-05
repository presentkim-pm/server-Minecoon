<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\node;

use kim\present\bignumber\BigNumber;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\production\FacilityDefinition;
use kim\present\minecoon\production\ProductionModifier;
use kim\present\minecoon\production\ResourceDefinition;

use function max;
use function min;

/**
 * The upgrade tree of the islands: what a node costs, whether an island can buy it, and the bonuses of the nodes an
 * island has, as the {@link ProductionModifier} of the production.
 */
final readonly class NodeTree implements ProductionModifier{
    /** The cost discount nodes take at most this share off */
    public const float MAX_DISCOUNT = 0.9;

    public function __construct(
        private NodeConfig $config
    ){}

    public function getConfig() : NodeConfig{
        return $this->config;
    }

    public function get(string $id) : ?NodeDefinition{
        return $this->config->nodes[$id] ?? null;
    }

    /** Gives a new island the nodes marked `start`. */
    public function initialize(Island $island) : void{
        foreach($this->config->nodes as $node){
            if($node->start && $island->getNodeLevel($node->id) === 0){
                $island->setNodeLevel($node->id, 1);
            }
        }
    }

    public function getState(Island $island, NodeDefinition $node) : NodeState{
        if($island->getNodeLevel($node->id) >= $node->maxLevel){
            return NodeState::MAXED;
        }
        if(!$this->isConnected($island, $node)){
            return NodeState::LOCKED;
        }
        return $this->isGateOpen($island, $node) ? NodeState::AVAILABLE : NodeState::GATED;
    }

    /**
     * Whether the node is a root or one of the nodes it requires is bought, and every node of its requires-all is
     * bought.
     */
    public function isConnected(Island $island, NodeDefinition $node) : bool{
        foreach($node->requiresAll as $required){
            if($island->getNodeLevel($required) === 0){
                return false;
            }
        }
        if($node->requires === []){
            return true;
        }
        foreach($node->requires as $required){
            if($island->getNodeLevel($required) > 0){
                return true;
            }
        }
        return false;
    }

    /** Whether the island has earned the coins of the gate of the node (always for a node without one). */
    public function isGateOpen(Island $island, NodeDefinition $node) : bool{
        return $node->gate <= 0.0 || $island->get(Currencies::EARNED)->greaterThanOrEqual($node->gate);
    }

    /**
     * Price of the next level of the node, in {@link NodeDefinition::currency()}: `cost × costGrowth^level`, less the
     * cost discount of the island for a node bought with coins.
     */
    public function getNextCost(Island $island, NodeDefinition $node) : BigNumber{
        $cost = BigNumber::of($node->cost)->multiply(BigNumber::of($node->costGrowth)->pow($island->getNodeLevel($node->id)));
        if($node->permanent){
            return Currencies::price($cost);
        }
        $discount = min(self::MAX_DISCOUNT, $this->sum($island, NodeType::COST_DISCOUNT));
        return Currencies::price($discount > 0.0 ? $cost->multiply(1.0 - $discount) : $cost);
    }

    /**
     * Takes the nodes bought with coins away for a rebirth, and gives the start nodes again. The nodes of the seed
     * tree are kept.
     */
    public function reset(Island $island) : void{
        foreach($island->getNodes() as $id => $level){
            $node = $this->config->nodes[$id] ?? null;
            if($node !== null && !$node->permanent){
                $island->setNodeLevel($id, 0);
            }
        }
        $this->initialize($island);
    }

    public function buy(Island $island, string $id) : NodeBuyResult{
        $node = $this->get($id);
        if($node === null){
            return NodeBuyResult::UNKNOWN;
        }
        return match($this->getState($island, $node)){
            NodeState::MAXED => NodeBuyResult::MAXED,
            NodeState::LOCKED => NodeBuyResult::NOT_CONNECTED,
            NodeState::GATED => NodeBuyResult::GATED,
            NodeState::AVAILABLE => $this->pay($island, $node)
        };
    }

    private function pay(Island $island, NodeDefinition $node) : NodeBuyResult{
        $cost = $this->getNextCost($island, $node);
        if(!$cost->isZero() && !$island->spend($node->currency(), $cost)){
            return NodeBuyResult::NOT_ENOUGH;
        }
        $island->setNodeLevel($node->id, $island->getNodeLevel($node->id) + 1);
        return NodeBuyResult::BOUGHT;
    }

    /** Sum of the levels of every node the island has, for the synergy nodes. */
    public function getTotalLevels(Island $island) : int{
        $total = 0;
        foreach($island->getNodes() as $id => $level){
            if(isset($this->config->nodes[$id])){
                $total += $level;
            }
        }
        return $total;
    }

    public function getAdditive(Island $island, FacilityDefinition $facility) : float{
        $additive = 0.0;
        $total = null;
        foreach($island->getNodes() as $id => $level){
            $node = $this->config->nodes[$id] ?? null;
            if($node === null || !$node->targets($facility->id)){
                continue;
            }
            if($node->type === NodeType::ADDITIVE){
                $additive += $node->value * $level;
            }elseif($node->type === NodeType::SYNERGY){
                $total ??= $this->getTotalLevels($island);
                $additive += $node->value * $level * $total;
            }
        }
        return $additive;
    }

    public function getMultiplier(Island $island, FacilityDefinition $facility) : float{
        $multiplier = 1.0;
        foreach($island->getNodes() as $id => $level){
            $node = $this->config->nodes[$id] ?? null;
            if($node !== null && $node->type === NodeType::MULTIPLIER && $node->targets($facility->id)){
                $multiplier *= $node->value ** $level;
            }
        }
        return $multiplier;
    }

    public function getPriceMultiplier(Island $island, ResourceDefinition $resource) : float{
        return 1.0 + $this->sum($island, NodeType::PRICE);
    }

    /** Sum of value × level of the nodes of the type the island has */
    public function sum(Island $island, NodeType $type) : float{
        $sum = 0.0;
        foreach($island->getNodes() as $id => $level){
            $node = $this->config->nodes[$id] ?? null;
            if($node !== null && $node->type === $type){
                $sum += $node->value * $level;
            }
        }
        return $sum;
    }

    /** Whether the island has a node of the type */
    public function has(Island $island, NodeType $type) : bool{
        foreach($island->getNodes() as $id => $level){
            $node = $this->config->nodes[$id] ?? null;
            if($node !== null && $node->type === $type && $level > 0){
                return true;
            }
        }
        return false;
    }

    /**
     * Side in blocks of the square area the island can build in: the largest area node it has, at least the base.
     */
    public function getAreaSize(Island $island, int $base) : int{
        $size = $base;
        foreach($island->getNodes() as $id => $level){
            $node = $this->config->nodes[$id] ?? null;
            if($node !== null && $node->type === NodeType::AREA && $level > 0){
                $size = max($size, (int) $node->value);
            }
        }
        return $size;
    }
}
