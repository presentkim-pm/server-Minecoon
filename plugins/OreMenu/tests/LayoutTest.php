<?php

declare(strict_types=1);

namespace kim\present\oremenu\tests;

use kim\present\oremenu\Main;
use kim\present\oremenu\page\Button;
use kim\present\oremenu\page\Page;
use kim\present\oremenu\page\Tab;
use kim\present\oremenu\window\Layout;
use kim\present\oremenu\window\MenuInventory;
use kim\present\oremenu\window\MenuSession;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_keys;
use function ksort;

final class LayoutTest extends TestCase{
    public function testPageKeepsTheRowsTheWindowShows() : void{
        $page = new Page("", "", array_fill(0, Page::MAX_ROWS + 3, new Button("Row")));
        self::assertCount(Page::MAX_ROWS, $page->rows);
        self::assertSame("Done", $page->withBanner("Done")->banner);
        self::assertSame($page->rows, $page->withBanner("Done")->rows);
    }

    public function testTabOfTheConfig() : void{
        self::assertNull(Main::tabOfConfig(["icon" => "book"], "a"));

        $command = Main::tabOfConfig(["name" => "Shop", "command" => "shop"], "b");
        self::assertNotNull($command);
        self::assertNull($command->page);
        self::assertNotNull($command->action);
        self::assertSame(100, $command->order);

        $page = Main::tabOfConfig([
            "name" => "Rules",
            "icon" => "book",
            "section" => "Server",
            "order" => 5,
            "heading" => "Hi {player}",
            "body" => ["one", "two"],
            "buttons" => [["name" => "Discord", "command" => "discord"], ["name" => "No command"]],
            "primary" => ["name" => "Spawn", "command" => "spawn"]
        ], "c");
        self::assertNotNull($page);
        self::assertNotNull($page->page);
        self::assertSame(["c", "Rules", "book", "Server", 5], [$page->id, $page->name, $page->icon, $page->section, $page->order]);
    }

    #[RequiresPhpExtension("encoding")]
    public function testSlotsOfTheWindow() : void{
        $noop = static fn(MenuSession $session) => null;
        $tabs = [
            new Tab("island", "Island", "grass", "Mine", page: static fn(MenuSession $s) : Page => new Page()),
            new Tab("shop", "Shop", "emerald", "Mine", page: static fn(MenuSession $s) : Page => new Page()),
            new Tab("help", "Help", "book", "Help", page: static fn(MenuSession $s) : Page => new Page())
        ];
        $page = new Page("Heading", "Body", [new Button("Sell", "emerald", $noop), new Button("Info")], new Button("Go", "paper", $noop), "Sold");
        $inventory = new MenuInventory(1);
        $labeled = [[$tabs[0], "Island", "Mine"], [$tabs[1], "Shop", "Mine"], [$tabs[2], "Help", "Help"]];
        Layout::fill($inventory, "Title", $labeled, "shop", $page, static fn(Tab $tab) => $noop);

        $names = [];
        foreach($inventory->getContents() as $slot => $item){
            $names[$slot] = $item->getCustomName();
        }
        // the navigation is compact: a section heading takes a row before its first tab
        $expected = [
            Layout::SLOT_SECTION => "Mine",
            Layout::SLOT_TAB + 1 => "Island",
            Layout::SLOT_TAB + 2 => "Shop" . Layout::SELECTED,
            Layout::SLOT_SECTION + 3 => "Help",
            Layout::SLOT_TAB + 4 => "Help",
            Layout::SLOT_TITLE => "Title",
            Layout::SLOT_BANNER => "Sold",
            Layout::SLOT_HEADING => "Heading",
            Layout::SLOT_BODY => "Body",
            Layout::SLOT_PRIMARY => "Go",
            Layout::SLOT_ROW => "Sell",
            Layout::SLOT_ROW + 1 => "Info"
        ];
        ksort($expected);
        self::assertSame($expected, $names);
        // the tabs, the row with an action and the primary button can be pressed; the row without one cannot
        $pressable = array_keys($inventory->actions);
        self::assertEqualsCanonicalizing([1, 2, 4, Layout::SLOT_PRIMARY, Layout::SLOT_ROW], $pressable);
        // buttons are full stacks: a press drops one item and the slot stays
        self::assertGreaterThan(1, $inventory->getItem(Layout::SLOT_ROW)->getCount());
        self::assertGreaterThan(1, $inventory->getItem(Layout::SLOT_TAB + 1)->getCount());
    }
}
