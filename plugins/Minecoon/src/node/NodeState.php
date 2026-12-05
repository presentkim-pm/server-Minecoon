<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\node;

/** How a node looks to an island. */
enum NodeState{
    /** Bought to the max level */
    case MAXED;
    /** Can be bought (connected), maybe not affordable */
    case AVAILABLE;
    /** None of the nodes it requires is bought, or not all of the nodes of its requires-all */
    case LOCKED;
    /** Connected, but the island has not earned the coins of its gate yet */
    case GATED;
}
