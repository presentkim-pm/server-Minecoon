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
    /** @param string $section heading shown above the entry in the menu window, empty for none */
    public function __construct(
        public string $name,
        public string $icon,
        public string $command,
        public string $section = ""
    ){}

    /** Reads one entry of config.yml, null without a name or a command */
    public static function of(mixed $entry) : ?self{
        if(!is_array($entry)){
            return null;
        }
        $name = $entry["name"] ?? null;
        $command = $entry["command"] ?? null;
        $icon = $entry["icon"] ?? "paper";
        $section = $entry["section"] ?? "";
        if(!is_string($name) || !is_string($command) || $command === ""){
            return null;
        }
        return new self($name, is_string($icon) ? $icon : "paper", $command, is_string($section) ? $section : "");
    }

    /**
     * Reads the entries of the `menu.entries` list of config.yml. Entries without a name or a command are skipped.
     *
     * @return list<self>
     */
    public static function listOf(mixed $entries) : array{
        $list = [];
        foreach(is_array($entries) ? $entries : [] as $entry){
            $read = self::of($entry);
            if($read !== null){
                $list[] = $read;
            }
        }
        return $list;
    }
}
