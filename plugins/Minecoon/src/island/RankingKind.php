<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

/** What the ranking orders the islands by */
enum RankingKind{
    /** Coins earned by selling in every run */
    case EARNED;
    /** Rebirths */
    case PRESTIGE;
}
