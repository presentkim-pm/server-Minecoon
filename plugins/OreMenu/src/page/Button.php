<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu\page;

use Closure;
use kim\present\oremenu\window\MenuSession;

/** A button of a page: a row of its list, or its primary button */
final readonly class Button{
    /**
     * @param string                          $icon   item name of the icon (StringToItemParser), paper when unknown
     * @param (Closure(MenuSession) : void)|null $action run when the button is pressed, null for a button that does nothing
     */
    public function __construct(
        public string $name,
        public string $icon = "paper",
        public ?Closure $action = null
    ){}

    /** A button that runs a command as the player, like typing it, after closing the window */
    public static function command(string $name, string $icon, string $command) : self{
        return new self($name, $icon, static fn(MenuSession $session) => $session->runCommand($command));
    }
}
