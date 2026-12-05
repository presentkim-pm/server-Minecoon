<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use pocketmine\inventory\SimpleInventory;

/** The slots of a menu window: one icon per entry, in the order of the entries */
final class MenuInventory extends SimpleInventory{
    /**
     * @param int             $actorId runtime id of the client-side entity the window belongs to
     * @param list<MenuEntry> $entries
     */
    public function __construct(
        int $size,
        public readonly int $actorId,
        public readonly array $entries
    ){
        parent::__construct($size);
    }
}
