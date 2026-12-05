<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\production;

use kim\present\bignumber\BigNumber;
use kim\present\configreader\ConfigReader;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\production\BuyResult;
use kim\present\minecoon\production\FacilityDefinition;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use kim\present\minecoon\production\ProductionModifier;
use kim\present\minecoon\production\ResourceDefinition;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ProductionTest extends TestCase{

    private static function config() : ProductionConfig{
        return ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
    }

    private static function island() : Island{
        return new Island(1, "owner", 0, 0);
    }

    public function testDefaultFileMatchesDefaults() : void{
        $data = Yaml::parseFile(__DIR__ . "/../../resources/" . ProductionConfig::FILE);
        self::assertSame(ProductionConfig::DEFAULTS, $data);

        $reader = ConfigReader::fromArray($data);
        $config = ProductionConfig::load($reader);
        self::assertSame([], $reader->getWarnings());
        self::assertSame(["oak_log", "stone", "coal", "birch_log", "copper", "iron", "gold"], array_keys($config->resources));
        self::assertSame(["oak_lumber", "stone_mine", "coal_mine", "birch_lumber", "copper_mine", "iron_mine", "gold_mine"], array_keys($config->facilities));
        self::assertSame(100, $config->regrowTicks);
    }

    public function testEmptyFileUsesDefaults() : void{
        $config = ProductionConfig::load(ConfigReader::fromArray([]));
        self::assertCount(count(ProductionConfig::DEFAULTS["facilities"]), $config->facilities);
    }

    public function testFacilityOfUnknownResourceIsSkipped() : void{
        $reader = ConfigReader::fromArray([
            "resources" => ["oak_log" => ["price" => 1, "blocks" => ["oak_log"]]],
            "facilities" => ["broken" => ["resource" => "nothing"], "ok" => ["resource" => "oak_log"]]
        ]);
        $config = ProductionConfig::load($reader);
        self::assertSame(["ok"], array_keys($config->facilities));
        self::assertCount(1, $reader->getWarnings());
    }

    public function testInitializeGivesStartingFacilities() : void{
        $island = self::island();
        (new Production(self::config()))->initialize($island);
        self::assertSame(1, $island->getFacility("oak_lumber")->count);
        self::assertSame(0, $island->getFacility("stone_mine")->count);
    }

    public function testRateAndProduce() : void{
        $production = new Production(self::config());
        $island = self::island();
        $base = self::config()->facilities["oak_lumber"]->base;
        $island->setFacility("oak_lumber", new FacilityState(4, 3)); // base × 4 × (1 + 0.25 × 2)
        self::assertEqualsWithDelta($base * 6, $production->getRates($island)["oak_log"]->toFloat(), 1e-9);

        $production->produce($island, 2.0);
        self::assertEqualsWithDelta($base * 12, $island->get(Currencies::resource("oak_log"))->toFloat(), 1e-9);
        self::assertTrue($island->get(Currencies::resource("stone"))->isZero());
    }

    public function testModifiers() : void{
        $modifier = new class implements ProductionModifier{
            public function getAdditive(Island $island, FacilityDefinition $facility) : float{
                return 0.5;
            }

            public function getMultiplier(Island $island, FacilityDefinition $facility) : float{
                return 2.0;
            }

            public function getPriceMultiplier(Island $island, ResourceDefinition $resource) : float{
                return 1.0;
            }
        };
        $production = new Production(self::config(), $modifier);
        $island = self::island();
        $island->setFacility("oak_lumber", new FacilityState(2, 1)); // base × 2 × 1.5 × 2
        self::assertEqualsWithDelta(self::config()->facilities["oak_lumber"]->base * 6, $production->getRates($island)["oak_log"]->toFloat(), 1e-9);
    }

    public function testBuy() : void{
        $production = new Production(self::config());
        $island = self::island();
        self::assertSame(BuyResult::NOT_ENOUGH, $production->buy($island, "oak_lumber"));
        self::assertSame(BuyResult::UNKNOWN, $production->buy($island, "nothing"));
        self::assertSame(BuyResult::LOCKED, $production->buy($island, "stone_mine"));

        $oak = self::config()->facilities["oak_lumber"];
        $island->add(Currencies::COIN, 100);
        self::assertSame(BuyResult::BOUGHT, $production->buy($island, "oak_lumber")); // cost
        self::assertSame(BuyResult::BOUGHT, $production->buy($island, "oak_lumber")); // cost × growth
        self::assertSame(2, $island->getFacility("oak_lumber")->count);
        self::assertEqualsWithDelta(100 - ceil($oak->cost) - ceil($oak->cost * $oak->costGrowth), $island->get(Currencies::COIN)->toFloat(), 1e-9); // whole coins
        self::assertEqualsWithDelta(ceil($oak->cost * $oak->costGrowth ** 2), $production->getNextCost($island, $oak)->toFloat(), 1e-9);

        $island->setNodeLevel("mining", 1);
        $island->add(Currencies::COIN, 1000);
        self::assertSame(BuyResult::BOUGHT, $production->buy($island, "stone_mine"));
    }

    public function testSellAll() : void{
        $production = new Production(self::config());
        $island = self::island();
        self::assertTrue($production->sellAll($island)->isZero());

        $island->add(Currencies::resource("oak_log"), 10); // 10
        $island->add(Currencies::resource("coal"), 2.5);   // 10
        $island->add(Currencies::COIN, 1);
        self::assertTrue($production->sellAll($island)->equals(20));
        self::assertTrue($island->get(Currencies::COIN)->equals(21));
        self::assertTrue($island->get(Currencies::resource("oak_log"))->isZero());
        self::assertSame([Currencies::COIN, Currencies::EARNED, Currencies::EARNED_TOTAL], array_keys($island->getWallet()));
        self::assertTrue($island->get(Currencies::EARNED)->equals(20)); // the coin that was not sold is not earned
    }

    public function testHarvest() : void{
        $config = self::config();
        $production = new Production($config);
        $island = self::island();
        $production->harvest($island, $config->resources["coal"]);
        self::assertTrue($island->get(Currencies::resource("coal"))->equals(1));
    }

    public function testHugeNumbers() : void{
        $production = new Production(self::config());
        $island = self::island();
        $island->setFacility("oak_lumber", new FacilityState(1000, 1));
        $island->add(Currencies::COIN, BigNumber::of(1, 400));
        self::assertSame(BuyResult::BOUGHT, $production->buy($island, "oak_lumber"));
        self::assertTrue($production->getNextCost($island, self::config()->facilities["oak_lumber"])->greaterThan(BigNumber::of(1, 60)));
    }
}
