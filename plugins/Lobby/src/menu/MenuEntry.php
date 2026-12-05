<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use function is_array;
use function is_string;

/** One choice of the lobby menu: what it shows, and the command the player runs by choosing it */
final readonly class MenuEntry{
    public function __construct(
        public string $name,
        public string $icon,
        public string $command
    ){}

    /**
     * Reads the entries of the `menu.entries` list of config.yml. Entries without a name or a command are skipped.
     *
     * @return list<self>
     */
    public static function listOf(mixed $entries) : array{
        $list = [];
        foreach(is_array($entries) ? $entries : [] as $entry){
            if(!is_array($entry)){
                continue;
            }
            $name = $entry["name"] ?? null;
            $command = $entry["command"] ?? null;
            $icon = $entry["icon"] ?? "paper";
            if(is_string($name) && is_string($command) && $command !== ""){
                $list[] = new self($name, is_string($icon) ? $icon : "paper", $command);
            }
        }
        return $list;
    }
}
