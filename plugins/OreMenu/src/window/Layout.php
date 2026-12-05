<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu\window;

use Closure;
use kim\present\oremenu\page\Button;
use kim\present\oremenu\page\Page;
use kim\present\oremenu\page\Tab;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;

use function array_slice;

/**
 * Where the window is written in the slots of its container. The resource pack (resources/pack/ui/ore_menu.json) reads
 * the names of the slot items at these indexes: texts are names of paper items, an empty slot hides its part. Buttons
 * (tabs, rows, the primary button) are full stacks: a press drops one item.
 */
final class Layout{
    public const int SIZE = 54;
    /** Tabs shown in the navigation */
    public const int MAX_TABS = 8;
    /** A tab in slot SLOT_TAB + i, or in SLOT_TAB_SELECTED + i when its page is shown; its section in SLOT_SECTION + i */
    public const int SLOT_TAB = 0;
    public const int SLOT_SECTION = 8;
    public const int SLOT_TAB_SELECTED = 16;
    public const int SLOT_TITLE = 24;
    public const int SLOT_BANNER = 25;
    public const int SLOT_HEADING = 26;
    public const int SLOT_BODY = 27;
    public const int SLOT_PRIMARY = 28;
    /** Row i of the page in SLOT_ROW + i */
    public const int SLOT_ROW = 29;

    /**
     * Writes the window for the player: its title, the tabs (the one with $selected id drawn as chosen) and the page.
     *
     * @param list<Tab>                            $tabs
     * @param Closure(Tab) : (Closure(MenuSession) : void) $choose what choosing a tab does
     */
    public static function fill(MenuInventory $inventory, Player $player, string $title, array $tabs, ?string $selected, Page $page, Closure $choose) : void{
        $items = [];
        $actions = [];
        $section = "";
        foreach(array_slice($tabs, 0, self::MAX_TABS) as $i => $tab){
            $slot = ($tab->id === $selected ? self::SLOT_TAB_SELECTED : self::SLOT_TAB) + $i;
            $items[$slot] = self::stack(self::icon($tab->icon, $tab->nameFor($player)));
            $actions[$slot] = $choose($tab);
            $tabSection = $tab->sectionFor($player);
            if($tabSection !== $section){
                $section = $tabSection;
                $items[self::SLOT_SECTION + $i] = self::text($section);
            }
        }
        $items[self::SLOT_TITLE] = self::text($title);
        $items[self::SLOT_BANNER] = self::text($page->banner);
        $items[self::SLOT_HEADING] = self::text($page->heading);
        $items[self::SLOT_BODY] = self::text($page->body);
        if($page->primary !== null){
            self::button($items, $actions, self::SLOT_PRIMARY, $page->primary, false);
        }
        foreach($page->rows as $i => $row){
            self::button($items, $actions, self::SLOT_ROW + $i, $row, true);
        }

        $contents = [];
        foreach($items as $slot => $item){
            if(!$item->isNull()){
                $contents[$slot] = $item;
            }
        }
        $inventory->setContents($contents);
        $inventory->actions = $actions;
    }

    /**
     * @param array<int, Item>                       $items
     * @param array<int, Closure(MenuSession) : void> $actions
     */
    private static function button(array &$items, array &$actions, int $slot, Button $button, bool $icon) : void{
        $items[$slot] = $icon ? self::icon($button->icon, $button->name) : self::text($button->name);
        if($items[$slot]->isNull()){
            $items[$slot] = VanillaItems::PAPER()->setCustomName(" ");
        }
        $items[$slot] = self::stack($items[$slot]);
        if($button->action !== null){
            $actions[$slot] = $button->action;
        }
    }

    /**
     * A press drops one item of the slot (button.drop_one): a full stack keeps the slot filled while the server
     * answers, so the button does not vanish and the layout does not move. An item that does not stack (a tool) is
     * not a good icon for that.
     */
    private static function stack(Item $item) : Item{
        return $item->setCount($item->getMaxStackSize());
    }

    private static function icon(string $icon, string $name) : Item{
        $item = StringToItemParser::getInstance()->parse($icon) ?? VanillaItems::PAPER();
        return $item->setCount(1)->setCustomName($name === "" ? " " : $name);
    }

    private static function text(string $text) : Item{
        return $text === "" ? VanillaItems::AIR() : VanillaItems::PAPER()->setCustomName($text);
    }
}
