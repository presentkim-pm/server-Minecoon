<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

/**
 * What a player may do on an island. Members and managers are stored with the island; the owner is the owner of the
 * island and everyone else is a visitor (only on a public island, or not at all).
 */
enum IslandRole : string{
    /** Looks around only: no building, breaking or harvesting */
    case VISITOR = "visitor";
    /** Plays the save with the owner: harvests, sells, buys facilities and builds */
    case MEMBER = "member";
    /** A member who also opens the island, buys nodes and invites */
    case MANAGER = "manager";
    case OWNER = "owner";

    private function rank() : int{
        return match($this){
            self::VISITOR => 0,
            self::MEMBER => 1,
            self::MANAGER => 2,
            self::OWNER => 3
        };
    }

    public function isAtLeast(self $role) : bool{
        return $this->rank() >= $role->rank();
    }

    /** Builds, breaks, harvests, sells and buys facilities */
    public function canPlay() : bool{
        return $this->isAtLeast(self::MEMBER);
    }

    /** Opens the island, buys nodes, invites and kicks members */
    public function canManage() : bool{
        return $this->isAtLeast(self::MANAGER);
    }
}
