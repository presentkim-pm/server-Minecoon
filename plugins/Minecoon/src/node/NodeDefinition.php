<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\node;

use kim\present\minecoon\island\Currencies;

use function in_array;

/** A node of the upgrade tree, from nodes.yml. */
final readonly class NodeDefinition{
    public const string ALL = "*";

    /**
     * @param list<string> $requires   nodes connected to it on the inner side: it can be bought once one of them is
     *                                  bought. Empty for a root.
     * @param list<string> $targets    facilities the effect applies to, or ["*"] for all
     * @param float        $cost       coins for level 1
     * @param float        $costGrowth the cost of each next level is multiplied by it
     * @param list<string> $requiresAll nodes that must all be bought as well (a fusion node joins branches)
     * @param float        $gate       coins the island must have earned in total (by selling) before it can be bought
     * @param bool         $permanent  a node of the seed tree: bought with seeds and kept by a rebirth
     */
    public function __construct(
        public string $id,
        public int $ring,
        public NodeType $type,
        public array $requires,
        public array $targets,
        public float $value,
        public int $maxLevel,
        public float $cost,
        public float $costGrowth,
        public bool $start,
        public array $requiresAll = [],
        public float $gate = 0.0,
        public bool $permanent = false
    ){}

    /** The currency the node is bought with */
    public function currency() : string{
        return $this->permanent ? Currencies::SEED : Currencies::COIN;
    }

    public function targets(string $facility) : bool{
        return in_array(self::ALL, $this->targets, true) || in_array($facility, $this->targets, true);
    }
}
