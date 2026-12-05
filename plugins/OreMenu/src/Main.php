<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu;

use InvalidArgumentException;
use kim\present\oremenu\page\Button;
use kim\present\oremenu\page\Page;
use kim\present\oremenu\page\Tab;
use kim\present\oremenu\window\MenuSession;
use kim\present\oremenu\window\MenuWindow;
use kim\present\register\resourcepack\ResourcePackRegister;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\world\World;

use function array_filter;
use function array_map;
use function array_values;
use function implode;
use function is_array;
use function is_int;
use function is_scalar;
use function is_string;
use function str_replace;
use function usort;

/**
 * A menu item that opens a menu window. Other plugins add its tabs with addTab(); config.yml adds pages of text and
 * commands.
 */
final class Main extends PluginBase{
    /** @var array<string, array{Tab, int}> id => [tab, the order it was added in] */
    private array $tabs = [];
    private int $added = 0;
    private ?MenuWindow $window = null;
    private ?MenuItem $menuItem = null;

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $config = $this->getConfig();
        $title = $config->get("title", "");
        $this->window = new MenuWindow($this, is_string($title) ? $title : "", $this->getTabsOf(...), $config->get("press", "drop") === "quick-move");
        $this->getServer()->getPluginManager()->registerEvents($this->window, $this);
        try{
            ResourcePackRegister::bindFromResource($this, "pack", required: true);
        }catch(ResourcePackException|InvalidArgumentException $e){
            $this->getLogger()->warning("The menu window is shown as a plain chest: the resource pack could not be registered: " . $e->getMessage());
        }

        $pages = $config->get("pages", []);
        foreach(is_array($pages) ? $pages : [] as $i => $page){
            $tab = self::tabOfConfig(is_array($page) ? $page : [], "config-$i");
            if($tab !== null){
                $this->addTab($tab);
            }
        }

        $item = $config->get("menu-item", []);
        $item = is_array($item) ? $item : [];
        if(($item["enabled"] ?? true) !== false){
            $slot = $item["slot"] ?? 8;
            $kind = $item["item"] ?? "compass";
            $name = $item["name"] ?? "Menu";
            $holdDefault = ($item["hold-in-default-world"] ?? true) !== false;
            $this->menuItem = new MenuItem(
                fn(Player $player) => $this->open($player),
                fn(World $world) : bool => $holdDefault && $world === $this->getServer()->getWorldManager()->getDefaultWorld(),
                MenuItem::makeItem(is_string($kind) ? $kind : "compass", is_string($name) ? $name : "Menu"),
                is_int($slot) && $slot >= 0 && $slot <= 8 ? $slot : 8
            );
            $this->getServer()->getPluginManager()->registerEvents($this->menuItem, $this);
        }
    }

    /**
     * A page of config.yml: name, icon, section, order, heading, body (a list of lines), primary ({name, command}) and
     * buttons (a list of {name, icon, command}). With only a command, the tab runs it. {player} in the texts is the
     * name of the player.
     *
     * @param array<mixed> $page
     */
    public static function tabOfConfig(array $page, string $id) : ?Tab{
        $text = static fn(string $key) : string => is_scalar($page[$key] ?? null) ? (string) $page[$key] : "";
        if($text("name") === ""){
            return null;
        }
        $icon = $text("icon") !== "" ? $text("icon") : "paper";
        $order = is_int($page["order"] ?? null) ? $page["order"] : 100;
        $command = $text("command");
        if($command !== "" && !isset($page["heading"]) && !isset($page["body"])){
            return new Tab($id, $text("name"), $icon, $text("section"), $order, action: static fn(MenuSession $session) => $session->runCommand($command));
        }
        $body = $page["body"] ?? "";
        $body = is_array($body) ? implode("\n", array_map(static fn(mixed $line) : string => is_scalar($line) ? (string) $line : "", $body)) : $text("body");
        $button = static function(mixed $entry) : ?Button{
            if(!is_array($entry) || !is_string($entry["name"] ?? null) || !is_string($entry["command"] ?? null) || $entry["command"] === ""){
                return null;
            }
            $icon = $entry["icon"] ?? "paper";
            return Button::command($entry["name"], is_string($icon) ? $icon : "paper", $entry["command"]);
        };
        $rows = array_values(array_filter(array_map($button, is_array($page["buttons"] ?? null) ? $page["buttons"] : [])));
        $primary = $button($page["primary"] ?? null);
        $heading = $text("heading");
        return new Tab($id, $text("name"), $icon, $text("section"), $order, page: static function(MenuSession $session) use ($heading, $body, $rows, $primary) : Page{
            $name = $session->getPlayer()->getName();
            return new Page(str_replace("{player}", $name, $heading), str_replace("{player}", $name, $body), $rows, $primary);
        });
    }

    /** Adds a tab to the menu, or replaces the tab with the same id */
    public function addTab(Tab $tab) : void{
        $this->tabs[$tab->id] = [$tab, $this->tabs[$tab->id][1] ?? $this->added++];
    }

    public function removeTab(string $id) : void{
        unset($this->tabs[$id]);
    }

    /** @return list<Tab> every tab, in order */
    public function getTabs() : array{
        $tabs = array_values($this->tabs);
        usort($tabs, static fn(array $a, array $b) : int => [$a[0]->order, $a[1]] <=> [$b[0]->order, $b[1]]);
        return array_map(static fn(array $entry) : Tab => $entry[0], $tabs);
    }

    /** @return list<Tab> the tabs the player sees, in order */
    public function getTabsOf(Player $player) : array{
        return array_values(array_filter($this->getTabs(), static fn(Tab $tab) : bool => $tab->isVisibleTo($player)));
    }

    /** Opens the menu on the tab with the id, or on the tab the player prefers. Shows the tab when it is open */
    public function open(Player $player, ?string $tab = null) : void{
        $this->window?->open($player, $tab);
    }

    public function getWindow() : ?MenuWindow{
        return $this->window;
    }

    /** The menu item, null when config.yml turns it off */
    public function getMenuItem() : ?MenuItem{
        return $this->menuItem;
    }
}
