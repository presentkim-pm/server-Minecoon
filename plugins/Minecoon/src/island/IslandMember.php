<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

/** A player let into an island by its owner or a manager */
final readonly class IslandMember{
    /**
     * @param string     $player uuid
     * @param string     $name   the name when they were added or last seen
     * @param IslandRole $role   MEMBER or MANAGER
     * @param int        $addedAt unix time
     */
    public function __construct(
        public string $player,
        public string $name,
        public IslandRole $role,
        public int $addedAt
    ){}

    public function withRole(IslandRole $role) : self{
        return new self($this->player, $this->name, $role, $this->addedAt);
    }
}
