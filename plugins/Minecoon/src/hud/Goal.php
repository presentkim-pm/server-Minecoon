<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\hud;

use kim\present\bignumber\BigNumber;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeState;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\prestige\Prestige;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\tutorial\TutorialStep;

/**
 * What the players of an island should do next, shown on the sidebar and in the menu: the next step of the tutorial,
 * then the cheapest node they can buy, the coins a gate needs, or the rebirth.
 */
final readonly class Goal{
    /** Sell the resources (tutorial) */
    public const string SELL = "sell";
    /** Buy one more of the first facility (tutorial) */
    public const string FIRST_FACILITY = "firstFacility";
    /** Buy a node (tutorial) */
    public const string FIRST_NODE = "firstNode";
    /** Buy the node $subject */
    public const string NODE = "node";
    /** Earn coins by selling, up to $target: the gate of the node $subject */
    public const string GATE = "gate";
    /** Buy one more facility $subject: every node is bought or locked */
    public const string FACILITY = "facility";
    /** Rebirth */
    public const string REBIRTH = "rebirth";
    /** Earn coins by selling, up to $target: the requirement of the rebirth */
    public const string EARN = "earn";

    /**
     * @param string          $kind    one of the constants
     * @param string          $subject id of the node or facility of the goal, empty for none
     * @param BigNumber|null  $have    progress towards $target
     * @param BigNumber|null  $target  price or coins to reach
     */
    public function __construct(
        public string $kind,
        public string $subject = "",
        public ?BigNumber $have = null,
        public ?BigNumber $target = null
    ){}

    public static function of(Island $island, NodeTree $tree, Production $production, Prestige $prestige) : self{
        $coins = $island->get(Currencies::COIN);
        $first = null;
        foreach($production->getConfig()->facilities as $facility){
            $first = $facility;
            break;
        }
        switch($island->getTutorial()){
            case 0:
            case TutorialStep::CREATED->value:
                return new self(self::SELL);
            case TutorialStep::SOLD->value:
                return new self(self::FIRST_FACILITY, $first !== null ? $first->id : "", $coins, $first !== null ? $production->getNextCost($island, $first) : null);
            case TutorialStep::FACILITY->value:
                return new self(self::FIRST_NODE);
        }
        if($prestige->canRebirth($island)){
            return new self(self::REBIRTH);
        }

        $node = null;
        $nodeCost = null;
        $gate = null;
        foreach($tree->getConfig()->nodes as $candidate){
            if($candidate->permanent){
                continue;
            }
            $state = $tree->getState($island, $candidate);
            if($state === NodeState::AVAILABLE){
                $cost = $tree->getNextCost($island, $candidate);
                if($nodeCost === null || $cost->lessThan($nodeCost)){
                    $node = $candidate;
                    $nodeCost = $cost;
                }
            }elseif($state === NodeState::GATED && ($gate === null || $candidate->gate < $gate->gate)){
                $gate = $candidate;
            }
        }
        if($node !== null && $nodeCost !== null){
            return new self(self::NODE, $node->id, $coins, $nodeCost);
        }
        if($gate !== null){
            return new self(self::GATE, $gate->id, $island->get(Currencies::EARNED), BigNumber::of($gate->gate));
        }

        $facility = null;
        $facilityCost = null;
        foreach($production->getConfig()->facilities as $candidate){
            if(!$production->isUnlocked($island, $candidate)){
                continue;
            }
            $cost = $production->getNextCost($island, $candidate);
            if($facilityCost === null || $cost->lessThan($facilityCost)){
                $facility = $candidate;
                $facilityCost = $cost;
            }
        }
        $requirement = BigNumber::of($prestige->getConfig()->requirement);
        if($facility !== null && $facilityCost !== null && $facilityCost->lessThan($requirement)){
            return new self(self::FACILITY, $facility->id, $coins, $facilityCost);
        }
        return new self(self::EARN, "", $island->get(Currencies::EARNED), $requirement);
    }
}
