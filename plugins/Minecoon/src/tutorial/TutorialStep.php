<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\tutorial;

/**
 * The steps of the tutorial, in order. Reaching a step shows the hint for the next thing to do. The value is saved
 * with the island (0: not started).
 */
enum TutorialStep : int{
    /** The island was made: sell what the lumber yard makes */
    case CREATED = 1;
    /** Sold for the first time: buy a facility */
    case SOLD = 2;
    /** Bought a facility: open the upgrade tree */
    case FACILITY = 3;
    /** Bought a node: the tutorial is over, the rest is told by the tree */
    case NODE = 4;

    public static function last() : self{
        return self::NODE;
    }

    /** Key of the messages of the step in the locale files: tutorial.<key>.title, .subtitle, .message */
    public function key() : string{
        return match($this){
            self::CREATED => "created",
            self::SOLD => "sold",
            self::FACILITY => "facility",
            self::NODE => "node"
        };
    }
}
