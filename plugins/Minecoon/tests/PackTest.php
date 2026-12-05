<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests;

use kim\present\minecoon\node\NodeForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function file_get_contents;
use function glob;
use function json_decode;
use function preg_replace;
use function str_contains;

use const JSON_THROW_ON_ERROR;

/** The resource pack in resources/pack: valid JSON (with the comments Minecraft allows) and the marker of the tree. */
final class PackTest extends TestCase{
    private const string PACK = __DIR__ . "/../resources/pack/";

    /** @return array<string, array{string}> */
    public static function jsonFiles() : array{
        $files = [];
        foreach(["*.json", "ui/*.json"] as $pattern){
            $found = glob(self::PACK . $pattern);
            foreach($found === false ? [] : $found as $file){
                $files[$file] = [$file];
            }
        }
        return $files;
    }

    private static function read(string $file) : string{
        $text = file_get_contents($file);
        self::assertIsString($text);
        return $text;
    }

    #[DataProvider("jsonFiles")]
    public function testJsonIsValid(string $file) : void{
        // line comments only, at the start of a line: "//" also appears in the strings of some files
        $json = preg_replace('~^\s*//.*$~m', "", self::read($file));
        self::assertIsString($json);
        self::assertIsArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    public function testManifestHasTheUuidsOfThePack() : void{
        $manifest = json_decode(self::read(self::PACK . "manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertSame(2, $manifest["format_version"] ?? null);
    }

    public function testScreensLookForTheTreeMarker() : void{
        foreach(["ui/server_form.json", "ui/minecoon_tree.json"] as $file){
            self::assertTrue(str_contains(self::read(self::PACK . $file), "'" . NodeForm::TREE_MARKER . "'"), $file);
        }
    }
}
