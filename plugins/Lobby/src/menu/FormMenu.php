<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use pocketmine\form\Form;
use pocketmine\player\Player;

use function array_map;
use function is_int;

/** The menu as a plain form with one button per entry, under the body of the page */
final class FormMenu implements LobbyMenu{
    public function open(Player $player, MenuPage $page, array $entries) : void{
        $player->sendForm(new class($page->forPlayer($player->getName()), $entries) implements Form{
            /** @param list<MenuEntry> $entries */
            public function __construct(
                private readonly MenuPage $page,
                private readonly array $entries
            ){}

            /** @return array<string, mixed> */
            public function jsonSerialize() : array{
                return [
                    "type" => "form",
                    "title" => $this->page->title,
                    "content" => $this->page->body,
                    "buttons" => array_map(static fn(MenuEntry $entry) : array => ["text" => $entry->name], $this->entries)
                ];
            }

            public function handleResponse(Player $player, mixed $data) : void{
                if(is_int($data) && isset($this->entries[$data])){
                    MenuItem::run($player, $this->entries[$data]);
                }
            }
        });
    }
}
