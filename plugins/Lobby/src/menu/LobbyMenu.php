<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use pocketmine\player\Player;

/** Shows the menu entries to a player; choosing one runs its command as the player */
interface LobbyMenu{
    /** @param list<MenuEntry> $entries */
    public function open(Player $player, MenuPage $page, array $entries) : void;
}
