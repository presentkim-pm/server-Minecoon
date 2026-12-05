<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests;

use kim\present\configreader\ConfigReader;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeConfig;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\prestige\Prestige;
use kim\present\minecoon\prestige\PrestigeConfig;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use kim\present\minecoon\tools\Simulator;
use PHPUnit\Framework\TestCase;

/**
 * Guards the balance of the default files: about 30 minutes of play for the first ring, and four to seven hours for the
 * whole tree (ring 3 is gated by 1M coins sold), which leaves the first rebirth at six to ten hours. Run
 * `composer simulate` to see the whole timeline when changing facilities.yml or nodes.yml.
 */
final class SimulatorTest extends TestCase{

    public function testFirstRingTakesAboutHalfAnHour() : void{
        $production = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), array_keys($production->facilities)));
        $simulator = new Simulator(new Production($production, $tree), $tree);

        $done = $simulator->run(new Island(0, "simulator", 0, 0), 2 * 60 * 60, 1);
        self::assertNotNull($done, "the first ring is not done in two hours");
        self::assertGreaterThanOrEqual(20 * 60, $done, "the first ring is done too fast");
        self::assertLessThanOrEqual(45 * 60, $done, "the first ring takes too long");

        $first = $simulator->getEvents()[0] ?? null;
        self::assertNotNull($first);
        self::assertLessThanOrEqual(60, $first[0], "nothing to buy in the first minute");
    }

    public function testThirdRingOpensAfterAboutTwoHours() : void{
        $production = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), array_keys($production->facilities)));
        $simulator = new Simulator(new Production($production, $tree), $tree);

        $simulator->run(new Island(0, "simulator", 0, 0), 5 * 60 * 60);
        $gold = null;
        foreach($simulator->getEvents() as [$second, $kind, $id]){
            if($kind === "node" && $id === "gold"){
                $gold = $second;
                break;
            }
        }
        self::assertNotNull($gold, "the gate of the third ring does not open in five hours");
        self::assertGreaterThanOrEqual(90 * 60, $gold, "the third ring opens too early");
        self::assertLessThanOrEqual(3 * 60 * 60, $gold, "the third ring opens too late");
    }

    public function testWholeTreeTakesHours() : void{
        $production = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), array_keys($production->facilities)));
        $simulator = new Simulator(new Production($production, $tree), $tree);

        $done = $simulator->run(new Island(0, "simulator", 0, 0), 10 * 60 * 60);
        self::assertNotNull($done, "the tree is not done in ten hours");
        self::assertGreaterThanOrEqual(4 * 60 * 60, $done, "the tree is done too fast");
        self::assertLessThanOrEqual(7 * 60 * 60, $done, "the tree takes too long");
    }

    public function testRebirthSpeedsUpTheNextRun() : void{
        $production = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS));
        $facilities = array_keys($production->facilities);
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), $facilities)
            ->with(NodeConfig::load(ConfigReader::fromArray(NodeConfig::SEED_DEFAULTS), $facilities, true), ConfigReader::fromArray([])));
        $simulation = new Production($production, $tree);
        $prestige = new Prestige(new PrestigeConfig(), $simulation, $tree);
        $island = new Island(0, "simulator", 0, 0);

        // the first run: until the whole tree is bought, about six hours
        $firstRun = (new Simulator($simulation, $tree))->run($island, 10 * 60 * 60);
        self::assertNotNull($firstRun);
        $earned = $island->get(Currencies::EARNED);
        $seeds = $prestige->rebirth($island);
        self::assertNotNull($seeds);
        self::assertGreaterThanOrEqual(5, $seeds->toFloat(), "the first rebirth gives too few seeds");
        self::assertLessThanOrEqual(20, $seeds->toFloat(), "the first rebirth gives too many seeds");

        $simulator = new Simulator($simulation, $tree);
        self::assertNotSame([], $simulator->spendSeeds($island));
        $second = 0;
        while($island->get(Currencies::EARNED)->lessThan($earned) && $second < $firstRun){
            $simulator->run($island, 10 * 60);
            $second += 10 * 60;
        }
        self::assertLessThanOrEqual($firstRun * 0.6, $second, "the second run is not much faster");
    }
}
