<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use kim\present\bignumber\BigNumber;

use function floor;

/** A row of the ranking, as the islands were last saved */
final readonly class RankEntry{
    /**
     * @param string $ownerName empty if the owner never opened the island since the ranking came
     * @param float  $score     log10(1 + coins earned in every run), see {@link IslandRepository::score()}
     */
    public function __construct(
        public int $islandId,
        public string $owner,
        public string $ownerName,
        public int $prestige,
        public float $score
    ){}

    /** Coins earned in every run, back from the score (about 15 significant digits) */
    public function getEarned() : BigNumber{
        if($this->score <= 0.0){
            return BigNumber::zero();
        }
        $exponent = floor($this->score);
        return BigNumber::of(10.0 ** ($this->score - $exponent), (int) $exponent)->subtract(1);
    }
}
