<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\bignumber\BigNumber;

/** What an island made while it was closed. */
final readonly class OfflineReport{
    /**
     * @param int                      $seconds    seconds that counted, after the cap
     * @param int                      $away       seconds the island was closed
     * @param float                    $efficiency share of the production that was made
     * @param array<string, BigNumber> $produced   resource id => amount
     * @param BigNumber                $sold       coins of the automatic sale, zero without it
     */
    public function __construct(
        public int $seconds,
        public int $away,
        public float $efficiency,
        public array $produced,
        public BigNumber $sold
    ){}
}
