<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests;

use kim\present\configreader\ConfigReader;
use kim\present\minecoon\config\Settings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class SettingsTest extends TestCase{

    public function testDefaultConfigLoadsWithoutWarnings() : void{
        $data = Yaml::parseFile(__DIR__ . "/../resources/config.yml");
        self::assertIsArray($data);
        $reader = ConfigReader::fromArray($data);
        $settings = Settings::load($reader);

        self::assertSame([], $reader->getWarnings());
        self::assertSame(300 * 20, $settings->autosaveTicks);
        self::assertSame("sqlite", $settings->database["type"]);
    }

    public function testMissingValuesUseDefaults() : void{
        $reader = ConfigReader::fromArray([]);
        $settings = Settings::load($reader);

        self::assertSame((int) (Settings::DEFAULT_AUTOSAVE_SECONDS * 20), $settings->autosaveTicks);
        self::assertSame(Settings::DEFAULT_DATABASE_CONFIG["type"], $settings->database["type"]);
    }

    public function testTooShortAutosaveIsClamped() : void{
        $reader = ConfigReader::fromArray(["autosave-interval" => 0.1]);
        $settings = Settings::load($reader);

        self::assertSame(20, $settings->autosaveTicks);
        self::assertCount(1, $reader->getWarnings());
    }

    public function testLocaleFilesHaveTheSameKeys() : void{
        // the same scanner mode as libmultilingual's Language::fromFile()
        $eng = parse_ini_file(__DIR__ . "/../resources/locale/eng.ini", false, INI_SCANNER_RAW);
        $kor = parse_ini_file(__DIR__ . "/../resources/locale/kor.ini", false, INI_SCANNER_RAW);
        self::assertIsArray($eng);
        self::assertIsArray($kor);
        self::assertSame(array_keys($eng), array_keys($kor));
    }
}
