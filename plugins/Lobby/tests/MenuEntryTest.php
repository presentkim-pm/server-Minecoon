<?php

declare(strict_types=1);

namespace kim\present\lobby\tests;

use kim\present\lobby\menu\MenuEntry;
use PHPUnit\Framework\TestCase;

final class MenuEntryTest extends TestCase{
    public function testEntriesOfTheConfig() : void{
        $entries = MenuEntry::listOf([
            ["name" => "Island", "icon" => "grass", "command" => "island"],
            ["name" => "No icon", "command" => "island help"],
            ["name" => "No command"],
            ["command" => "no name"],
            ["name" => "Empty command", "command" => ""],
            "not an entry",
        ]);
        self::assertEquals([
            new MenuEntry("Island", "grass", "island"),
            new MenuEntry("No icon", "paper", "island help"),
        ], $entries);
    }

    public function testNotAList() : void{
        self::assertSame([], MenuEntry::listOf(null));
        self::assertSame([], MenuEntry::listOf("menu"));
    }

    public function testTheDefaultMenuHasEntries() : void{
        $config = yaml_parse_file(__DIR__ . "/../resources/config.yml");
        self::assertIsArray($config);
        self::assertIsArray($config["menu"] ?? null);
        self::assertCount(4, MenuEntry::listOf($config["menu"]["entries"] ?? null));
    }
}
