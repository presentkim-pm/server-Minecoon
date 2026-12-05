<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\node;

/** What a node does. The value of a node is per level. */
enum NodeType : string{
    /** Opens something: a facility whose `unlock` is the node. No value. */
    case UNLOCK = "unlock";
    /** Production of the target facilities +value (0.1 is +10%), summed with the other additive bonuses */
    case ADDITIVE = "additive";
    /** Production of the target facilities ×value, multiplied with the other multipliers */
    case MULTIPLIER = "multiplier";
    /** Production of the target facilities +value for each level of node the island has */
    case SYNERGY = "synergy";
    /** Sell price of every resource +value */
    case PRICE = "price";
}
