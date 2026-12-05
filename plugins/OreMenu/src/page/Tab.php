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
use pocketmine\player\Player;

/**
 * An entry of the navigation on the left of the window. Choosing it shows its page in the same window, or runs its
 * action when it has no page.
 */
final readonly class Tab{
    /**
     * @param string                              $id        unique among the tabs of the menu
     * @param string|(Closure(Player) : string)    $name      the name, or what it is for the player (a translation)
     * @param string|(Closure(Player) : string)    $section   heading shown above the tab, empty for none. Shown only
     *                                                       when it differs from the section of the tab before it
     * @param int                                 $order     tabs are sorted by it, then by the order they were added
     * @param (Closure(MenuSession) : Page)|null  $page      builds the page of the tab each time it is shown
     * @param (Closure(MenuSession) : void)|null  $action    run instead when the tab has no page
     * @param (Closure(Player) : bool)|null       $visible   whether the player sees the tab, always when null
     * @param (Closure(Player) : bool)|null       $preferred whether the menu opens on this tab for the player
     */
    public function __construct(
        public string $id,
        public string|Closure $name,
        public string $icon = "paper",
        public string|Closure $section = "",
        public int $order = 0,
        public ?Closure $page = null,
        public ?Closure $action = null,
        public ?Closure $visible = null,
        public ?Closure $preferred = null
    ){}

    public function nameFor(Player $player) : string{
        return $this->name instanceof Closure ? ($this->name)($player) : $this->name;
    }

    public function sectionFor(Player $player) : string{
        return $this->section instanceof Closure ? ($this->section)($player) : $this->section;
    }

    public function isVisibleTo(Player $player) : bool{
        return $this->visible === null || ($this->visible)($player);
    }

    public function isPreferredBy(Player $player) : bool{
        return $this->preferred !== null && ($this->preferred)($player);
    }
}
