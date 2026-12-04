<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

/** How many facilities of one kind an island has, and their level. */
final readonly class FacilityState{
    public function __construct(
        public int $count,
        public int $level
    ){}
}
