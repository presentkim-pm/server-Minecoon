<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use pocketmine\world\World;

/** An island that is open: its save and the world it is played in. */
final readonly class OpenIsland{
    public function __construct(
        public Island $island,
        public World $world
    ){}
}
