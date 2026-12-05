<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\production;

use kim\present\configreader\ConfigReader;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeConfig;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\production\OfflineProgress;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use PHPUnit\Framework\TestCase;

final class OfflineProgressTest extends TestCase{
    private const int NOW = 1_800_000_000;

    private Production $production;
    private OfflineProgress $offline;

    protected function setUp() : void{
        $config = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), array_keys($config->facilities)));
        $this->production = new Production($config, $tree);
        $this->offline = new OfflineProgress($this->production, $tree);
    }

    private function island(int $away) : Island{
        $island = new Island(1, "owner", 0, self::NOW - $away);
        $island->setFacility("oak_lumber", new FacilityState(1, 1));
        return $island;
    }

    private function rate(Island $island) : float{
        return $this->production->getRates($island)["oak_log"]->toFloat();
    }

    public function testHalfOfAnHour() : void{
        $island = $this->island(3600);
        $report = $this->offline->settle($island, self::NOW);
        self::assertNotNull($report);
        self::assertSame(3600, $report->seconds);
        self::assertEqualsWithDelta($this->rate($island) * 3600 * 0.5, $island->get(Currencies::resource("oak_log"))->toFloat(), 1e-6);
        self::assertTrue($report->sold->isZero());
    }

    public function testCappedAtEightHours() : void{
        $report = $this->offline->settle($this->island(20 * 3600), self::NOW);
        self::assertNotNull($report);
        self::assertSame(8 * 3600, $report->seconds);
        self::assertSame(20 * 3600, $report->away);
    }

    public function testNodesRaiseCapAndEfficiencyAndSell() : void{
        $island = $this->island(20 * 3600);
        $island->setNodeLevel("long_shift", 2);  // +4 hours
        $island->setNodeLevel("night_shift", 3); // +30%
        $island->setNodeLevel("auto_sell", 1);
        $rate = $this->rate($island);
        $report = $this->offline->settle($island, self::NOW);
        self::assertNotNull($report);
        self::assertSame(12 * 3600, $report->seconds);
        self::assertEqualsWithDelta(0.8, $report->efficiency, 1e-9);
        self::assertTrue($island->get(Currencies::resource("oak_log"))->isZero());
        self::assertEqualsWithDelta($rate * 12 * 3600 * 0.8, $island->get(Currencies::COIN)->toFloat(), 1e-3);
    }

    public function testNothingToReport() : void{
        self::assertNull($this->offline->settle($this->island(0), self::NOW));
        self::assertNull($this->offline->settle(new Island(1, "owner", 0, self::NOW - 100), self::NOW));
    }
}
