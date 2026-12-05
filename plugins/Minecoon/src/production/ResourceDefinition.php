<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

/** A resource that facilities make and players harvest, sold for coins. */
final readonly class ResourceDefinition{
    /**
     * @param string       $id     key in facilities.yml and in the storage
     * @param list<string> $blocks names of the blocks that give one of it when a player breaks them on the island
     * @param float        $price  coins for one
     */
    public function __construct(
        public string $id,
        public array $blocks,
        public float $price
    ){}
}
