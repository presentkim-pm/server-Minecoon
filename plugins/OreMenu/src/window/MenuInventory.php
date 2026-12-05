<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu\window;

use Closure;
use pocketmine\inventory\SimpleInventory;

/** The slots of a menu window (see Layout), and what pressing each one does */
final class MenuInventory extends SimpleInventory{
    /** @var array<int, Closure(MenuSession) : void> slot => action */
    public array $actions = [];
    /** @var array<int, int> slot => stack id the client has, for the slots MenuWindow::draw sent itself */
    public array $stackIds = [];

    /** @param int $actorId runtime id of the client-side entity the window belongs to */
    public function __construct(public readonly int $actorId){
        parent::__construct(Layout::SIZE);
    }
}
