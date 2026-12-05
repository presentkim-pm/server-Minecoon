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


/**
 * Where the window is written in the slots of its container. The resource pack (resources/pack/ui/ore_menu.json) reads
 * the names of the slot items at these indexes (tools/ore_menu_ui.py makes it from them): texts are names of paper
 * items, an empty slot hides its part. Buttons (tabs, rows, the primary button) are full stacks: a press drops one item.
 */
final class Layout{
    public const int SIZE = 54;
    /** Rows of the navigation: each one is a tab or the heading of a section */
    public const int NAV_ROWS = 9;
    /** Row r of the navigation: a tab in slot SLOT_TAB + r, or a section heading in SLOT_SECTION + r */
    public const int SLOT_TAB = 0;
    public const int SLOT_SECTION = 9;
    public const int SLOT_TITLE = 18;
    public const int SLOT_BANNER = 19;
    public const int SLOT_HEADING = 20;
    public const int SLOT_BODY = 21;
    public const int SLOT_PRIMARY = 22;
    /** Row i of the page in SLOT_ROW + i */
    public const int SLOT_ROW = 23;
    /** Ends the name of the tab whose page is shown: the pack draws it as chosen and does not show the code */
    public const string SELECTED = "§q";

    /**
     * Writes the window: its title, the tabs (the one with $selected id drawn as chosen, under the heading of its
     * section when it differs from the one before) and the page. Tabs that do not fit are left out.
     *
     * @param list<array{Tab, string, string}>             $tabs   the tabs with their name and section for the player
     * @param Closure(Tab) : (Closure(MenuSession) : void) $choose what choosing a tab does
     */
    public static function fill(MenuInventory $inventory, string $title, array $tabs, ?string $selected, Page $page, Closure $choose) : void{
        $items = [];
        $actions = [];
        $section = "";
        $row = 0;
        foreach($tabs as [$tab, $name, $tabSection]){
            if($tabSection !== $section){
                $section = $tabSection;
                if($section !== "" && $row + 1 < self::NAV_ROWS){
                    $items[self::SLOT_SECTION + $row++] = self::text($section);
                }
            }
            if($row >= self::NAV_ROWS){
                break;
            }
            $items[self::SLOT_TAB + $row] = self::stack(self::icon($tab->icon, $tab->id === $selected ? $name . self::SELECTED : $name));
            $actions[self::SLOT_TAB + $row] = $choose($tab);
            ++$row;
        }
        $items[self::SLOT_TITLE] = self::text($title);
        $items[self::SLOT_BANNER] = self::text($page->banner);
        $items[self::SLOT_HEADING] = self::text($page->heading);
        $items[self::SLOT_BODY] = self::text($page->body);
        if($page->primary !== null){
            self::button($items, $actions, self::SLOT_PRIMARY, $page->primary, false);
        }
        foreach($page->rows as $i => $button){
            self::button($items, $actions, self::SLOT_ROW + $i, $button, true);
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
