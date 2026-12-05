<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\menu;

use function array_map;
use function implode;
use function is_array;
use function is_scalar;
use function is_string;
use function str_replace;

/**
 * The texts of the menu around its entries (the `menu` section of config.yml). Empty texts are not shown. `{player}`
 * in the banner, heading and body is the name of the player who opens the menu.
 */
final readonly class MenuPage{
    public function __construct(
        public string $title,
        public string $home = "",
        public string $banner = "",
        public string $heading = "",
        public string $body = "",
        public ?MenuEntry $primary = null
    ){}

    /** @param array<mixed> $menu */
    public static function fromConfig(array $menu) : self{
        $text = static fn(string $key) : string => is_string($menu[$key] ?? null) ? $menu[$key] : "";
        $body = $menu["body"] ?? "";
        return new self(
            $text("title"),
            $text("home"),
            $text("banner"),
            $text("heading"),
            is_array($body) ? implode("\n", array_map(static fn(mixed $line) : string => is_scalar($line) ? (string) $line : "", $body)) : $text("body"),
            MenuEntry::of($menu["primary"] ?? null)
        );
    }

    public function forPlayer(string $name) : self{
        $fill = static fn(string $text) : string => str_replace("{player}", $name, $text);
        return new self($this->title, $this->home, $fill($this->banner), $fill($this->heading), $fill($this->body), $this->primary);
    }
}
