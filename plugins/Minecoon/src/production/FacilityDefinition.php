<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

/** A kind of facility: it makes one resource every second. */
final readonly class FacilityDefinition{
    /**
     * @param string $id         key in facilities.yml and in the facilities table
     * @param string $resource   id of the resource it makes
     * @param float  $base       resources one facility of level 1 makes in a second
     * @param float  $levelBonus extra production of each level above 1, 0.25 is +25%
     * @param float  $cost       coins for the first one
     * @param float  $costGrowth the cost is multiplied by it for each one owned
     * @param int    $start      how many a new island has
     * @param string $unlock     node that must be bought before it can be bought, "" for none
     */
    public function __construct(
        public string $id,
        public string $resource,
        public float $base,
        public float $levelBonus,
        public float $cost,
        public float $costGrowth,
        public int $start,
        public string $unlock
    ){}
}
