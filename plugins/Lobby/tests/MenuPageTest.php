<?php

declare(strict_types=1);

namespace kim\present\lobby\tests;

use kim\present\lobby\menu\ChestMenu;
use kim\present\lobby\menu\MenuEntry;
use kim\present\lobby\menu\MenuPage;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class MenuPageTest extends TestCase{
    public function testPageOfTheConfig() : void{
        $page = MenuPage::fromConfig([
            "title" => "Title",
            "heading" => "Hello {player}",
            "body" => ["one", "two"],
            "primary" => ["name" => "Go", "command" => "island"],
        ]);
        self::assertEquals(
            new MenuPage("Title", "", "", "Hello {player}", "one\ntwo", new MenuEntry("Go", "paper", "island")),
            $page
        );
        self::assertSame("Hello Steve", $page->forPlayer("Steve")->heading);
    }

    public function testWrongTypesAreEmpty() : void{
        self::assertEquals(new MenuPage(""), MenuPage::fromConfig(["title" => 1, "body" => null, "primary" => "go"]));
    }

    #[RequiresPhpExtension("encoding")]
    public function testSlotsOfTheWindow() : void{
        $entries = [new MenuEntry("Island", "grass", "island", "Mine"), new MenuEntry("Help", "book", "island help")];
        $primary = new MenuEntry("Go", "paper", "island");
        $inventory = ChestMenu::fill(new MenuPage("Title", "Home", "", "Hi", "Body", $primary), $entries);

        self::assertSame([0 => $entries[0], 1 => $entries[1], ChestMenu::SLOT_PRIMARY => $primary], $inventory->entries);
        $names = [];
        foreach($inventory->getContents() as $slot => $item){
            $names[$slot] = $item->getCustomName();
        }
        self::assertSame([
            0 => "Island",
            1 => "Help",
            ChestMenu::SLOT_SECTION => "Mine",
            ChestMenu::SLOT_TITLE => "Title",
            ChestMenu::SLOT_HOME => "Home",
            ChestMenu::SLOT_HEADING => "Hi",
            ChestMenu::SLOT_BODY => "Body",
            ChestMenu::SLOT_PRIMARY => "Go",
        ], $names);
    }

    public function testPackDrawsTheWindowOfTheMarker() : void{
        $ui = file_get_contents(__DIR__ . "/../resources/pack/ui/lobby_menu.json");
        self::assertIsString($ui);
        self::assertStringContainsString("'" . ChestMenu::MARKER . "'", $ui);
        foreach(["ui/lobby_menu.json", "ui/chest_screen.json", "ui/pocket_containers.json", "ui/_ui_defs.json", "manifest.json"] as $file){
            $text = file_get_contents(__DIR__ . "/../resources/pack/" . $file);
            self::assertIsString($text);
            $json = preg_replace('~^\s*//.*$~m', "", $text);
            self::assertIsString($json);
            self::assertIsArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR), $file);
        }
    }
}
