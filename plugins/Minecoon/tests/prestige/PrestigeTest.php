<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\prestige;

use kim\present\configreader\ConfigReader;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeConfig;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\prestige\Prestige;
use kim\present\minecoon\prestige\PrestigeConfig;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function array_keys;

final class PrestigeTest extends TestCase{
    private static function prestige(?PrestigeConfig $config = null) : Prestige{
        $production = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
        $facilities = array_keys($production->facilities);
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), $facilities)
            ->with(NodeConfig::load(ConfigReader::fromArray(NodeConfig::SEED_DEFAULTS), $facilities, true), ConfigReader::fromArray([])));
        return new Prestige($config ?? new PrestigeConfig(), new Production($production, $tree), $tree);
    }

    private static function island() : Island{
        return new Island(1, "owner", 0, 0);
    }

    public function testDefaultFile() : void{
        $data = Yaml::parseFile(__DIR__ . "/../../resources/" . PrestigeConfig::FILE);
        self::assertIsArray($data);
        $reader = ConfigReader::fromArray($data);
        $config = PrestigeConfig::load($reader);
        self::assertSame([], $reader->getWarnings());
        self::assertEquals(new PrestigeConfig(), $config);
    }

    public function testPreview() : void{
        $prestige = self::prestige(new PrestigeConfig(1000.0, 2.0, 0.5));
        $island = self::island();
        $island->add(Currencies::EARNED, 999);
        self::assertFalse($prestige->canRebirth($island));
        self::assertTrue($prestige->getPreview($island)->isZero());

        $island->add(Currencies::EARNED, 1);
        self::assertTrue($prestige->canRebirth($island));
        self::assertTrue($prestige->getPreview($island)->equals(2)); // 2 × 1^0.5

        $island->set(Currencies::EARNED, $island->get(Currencies::EARNED)->multiply(10)); // 2 × √10 = 6.32
        self::assertTrue($prestige->getPreview($island)->equals(6));
    }

    public function testRebirthStartsTheRunOverAndKeepsSeeds() : void{
        $prestige = self::prestige(new PrestigeConfig(100.0));
        $island = self::island();
        self::assertNull($prestige->rebirth($island));

        $island->add(Currencies::COIN, 5000);
        $island->add(Currencies::EARNED, 400);
        $island->add(Currencies::resource("oak_log"), 10);
        $island->add(Currencies::SEED, 3);
        $island->setFacility("oak_lumber", new FacilityState(7, 2));
        $island->setFacility("stone_mine", new FacilityState(4, 1));
        $island->setNodeLevel("clearing", 1);
        $island->setNodeLevel("mining", 1);
        $island->setNodeLevel("sprout", 1);
        $island->setNodeLevel("head_start", 2);

        $seeds = $prestige->rebirth($island);
        self::assertNotNull($seeds);
        self::assertTrue($seeds->equals(2)); // √4
        self::assertSame(1, $island->getPrestige());
        self::assertTrue($island->get(Currencies::SEED)->equals(5));
        self::assertTrue($island->get(Currencies::EARNED)->isZero());
        self::assertTrue($island->get(Currencies::resource("oak_log"))->isZero());
        self::assertTrue($island->get(Currencies::COIN)->equals(2000), "head start gives 1000 coins a level");
        self::assertSame(["oak_lumber"], array_keys($island->getFacilities()));
        self::assertSame(1, $island->getFacility("oak_lumber")->count);
        self::assertSame(0, $island->getNodeLevel("mining"));
        self::assertSame(1, $island->getNodeLevel("clearing"));
        self::assertSame(2, $island->getNodeLevel("head_start"));
    }
}
