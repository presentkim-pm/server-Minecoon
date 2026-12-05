<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\node;

use kim\present\configreader\ConfigReader;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeBuyResult;
use kim\present\minecoon\node\NodeConfig;
use kim\present\minecoon\node\NodeDefinition;
use kim\present\minecoon\node\NodeState;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\production\BuyResult;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class NodeTreeTest extends TestCase{
    private const array FACILITIES = ["oak_lumber", "stone_mine", "coal_mine", "birch_lumber", "copper_mine", "iron_mine", "gold_mine"];

    private static function tree() : NodeTree{
        return new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), self::FACILITIES));
    }

    private static function island() : Island{
        return new Island(1, "owner", 0, 0);
    }

    public function testDefaultFileMatchesDefaults() : void{
        $data = Yaml::parseFile(__DIR__ . "/../../resources/" . NodeConfig::FILE);
        self::assertSame(NodeConfig::DEFAULTS, $data);

        $reader = ConfigReader::fromArray($data);
        $config = NodeConfig::load($reader, self::FACILITIES);
        self::assertSame([], $reader->getWarnings());
        $ring1 = array_filter($config->nodes, static fn(NodeDefinition $node) : bool => $node->ring <= 1);
        self::assertCount(11, $ring1);
    }

    public function testDefaultFacilitiesUnlockWithDefaultNodes() : void{
        $nodes = NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), self::FACILITIES)->nodes;
        foreach(ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS))->facilities as $facility){
            self::assertTrue($facility->unlock === "" || isset($nodes[$facility->unlock]), $facility->id);
        }
    }

    public function testBrokenTreeIsWarnedAndPruned() : void{
        $reader = ConfigReader::fromArray(["nodes" => [
            "root" => ["type" => "unlock"],
            "child" => ["type" => "additive", "requires" => ["root", "ghost"], "targets" => ["nothing"]],
            "island" => ["type" => "additive", "requires" => ["island2"]],
            "island2" => ["type" => "additive", "requires" => ["island"]],
            "wrong" => ["type" => "teleport"]
        ]]);
        $config = NodeConfig::load($reader, self::FACILITIES);
        self::assertSame(["root", "child", "wrong"], array_keys($config->nodes));
        self::assertSame(["root"], $config->nodes["child"]->requires);
        self::assertCount(4, $reader->getWarnings()); // ghost, nothing, the cycle, teleport
    }

    public function testInitializeAndStates() : void{
        $tree = self::tree();
        $island = self::island();
        $tree->initialize($island);
        self::assertSame(1, $island->getNodeLevel("clearing"));

        $config = $tree->getConfig();
        self::assertSame(NodeState::MAXED, $tree->getState($island, $config->nodes["clearing"]));
        self::assertSame(NodeState::AVAILABLE, $tree->getState($island, $config->nodes["oak_growth"]));
        self::assertSame(NodeState::LOCKED, $tree->getState($island, $config->nodes["sharp_axe"]));
    }

    public function testBuy() : void{
        $tree = self::tree();
        $island = self::island();
        self::assertSame(NodeBuyResult::NOT_CONNECTED, $tree->buy($island, "oak_growth"));
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "clearing")); // free root
        self::assertSame(NodeBuyResult::MAXED, $tree->buy($island, "clearing"));
        self::assertSame(NodeBuyResult::UNKNOWN, $tree->buy($island, "ghost"));
        self::assertSame(NodeBuyResult::NOT_ENOUGH, $tree->buy($island, "oak_growth"));

        $node = $tree->getConfig()->nodes["oak_growth"];
        $island->add(Currencies::COIN, 100);
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "oak_growth")); // cost
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "oak_growth")); // cost × growth
        self::assertSame(2, $island->getNodeLevel("oak_growth"));
        self::assertEqualsWithDelta(100 - ceil($node->cost) - ceil($node->cost * $node->costGrowth), $island->get(Currencies::COIN)->toFloat(), 1e-9); // whole coins
        // one connection is enough: hard_pickaxe requires stone_growth OR coal_growth
        $island->setNodeLevel("stone_growth", 1);
        self::assertSame(NodeState::AVAILABLE, $tree->getState($island, $tree->getConfig()->nodes["hard_pickaxe"]));
    }

    public function testBonusesDriveProduction() : void{
        $tree = self::tree();
        $production = new Production(ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS)), $tree);
        $island = self::island();
        $base = ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS))->facilities["oak_lumber"]->base;
        $island->setFacility("oak_lumber", new FacilityState(2, 1));
        self::assertEqualsWithDelta($base * 2, $production->getRates($island)["oak_log"]->toFloat(), 1e-9);

        $island->setNodeLevel("clearing", 1);
        $island->setNodeLevel("oak_growth", 5);   // +50%
        $island->setNodeLevel("sharp_axe", 1);    // ×2
        self::assertEqualsWithDelta($base * 2 * 1.5 * 2, $production->getRates($island)["oak_log"]->toFloat(), 1e-9);

        $island->setNodeLevel("synergy", 1);      // +1% × (1 + 5 + 1 + 1) levels
        self::assertEqualsWithDelta($base * 2 * 1.58 * 2, $production->getRates($island)["oak_log"]->toFloat(), 1e-9);

        $island->setNodeLevel("trade", 2);        // +10% price
        $island->add(Currencies::resource("oak_log"), 10);
        self::assertEqualsWithDelta(11.0, $production->sellAll($island)->toFloat(), 1e-9);
    }

    public function testUnlockNodeOpensFacility() : void{
        $tree = self::tree();
        $production = new Production(ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS)), $tree);
        $island = self::island();
        $island->add(Currencies::COIN, 1000);
        self::assertSame(BuyResult::LOCKED, $production->buy($island, "stone_mine"));
        $tree->buy($island, "clearing");
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "mining"));
        self::assertSame(BuyResult::BOUGHT, $production->buy($island, "stone_mine"));
    }

    public function testAreaSize() : void{
        $tree = self::tree();
        $island = self::island();
        self::assertSame(16, $tree->getAreaSize($island, 16));
        $island->setNodeLevel("area_3", 1);
        $island->setNodeLevel("area_2", 1);
        self::assertSame(48, $tree->getAreaSize($island, 16));
        self::assertSame(64, $tree->getAreaSize($island, 64));
    }

    public function testFusionNeedsEveryBranch() : void{
        $reader = ConfigReader::fromArray(["nodes" => [
            "root" => ["type" => "unlock", "start" => true],
            "left" => ["type" => "unlock", "requires" => ["root"], "cost" => 0],
            "right" => ["type" => "unlock", "requires" => ["root"], "cost" => 0],
            "fusion" => ["type" => "unlock", "requires-all" => ["left", "right"], "cost" => 0],
            "orphan" => ["type" => "unlock", "requires" => ["root"], "requires-all" => ["ghost", "nowhere"]],
            "nowhere" => ["type" => "unlock", "requires" => ["nowhere2"]],
            "nowhere2" => ["type" => "unlock", "requires" => ["nowhere"]]
        ]]);
        $config = NodeConfig::load($reader, self::FACILITIES);
        // ghost is not a node, nowhere is unreachable and so orphan is too
        self::assertSame(["root", "left", "right", "fusion"], array_keys($config->nodes));
        self::assertCount(2, $reader->getWarnings());

        $tree = new NodeTree($config);
        $island = self::island();
        $tree->initialize($island);
        self::assertSame(NodeState::LOCKED, $tree->getState($island, $config->nodes["fusion"]));
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "left"));
        self::assertSame(NodeBuyResult::NOT_CONNECTED, $tree->buy($island, "fusion"));
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "right"));
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "fusion"));
    }

    public function testGateOpensWithEarnedCoins() : void{
        $tree = self::tree();
        $production = new Production(ProductionConfig::load(ConfigReader::fromArray(ProductionConfig::DEFAULTS)), $tree);
        $island = self::island();
        $tree->initialize($island);
        foreach(["deep_mining", "lumber_mastery"] as $id){
            $island->setNodeLevel($id, 1);
        }
        $gold = $tree->getConfig()->nodes["gold"];
        self::assertGreaterThan(0.0, $gold->gate);

        $island->add(Currencies::COIN, $gold->gate * 10); // coins that were not earned by selling do not count
        self::assertSame(NodeState::GATED, $tree->getState($island, $gold));
        self::assertSame(NodeBuyResult::GATED, $tree->buy($island, "gold"));

        $island->add(Currencies::resource("gold"), $gold->gate); // sells for more than the gate
        $production->sellAll($island);
        self::assertTrue($island->get(Currencies::EARNED)->greaterThanOrEqual($gold->gate));
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "gold"));
    }

    public function testSeedFileMatchesDefaults() : void{
        $data = Yaml::parseFile(__DIR__ . "/../../resources/" . NodeConfig::SEED_FILE);
        self::assertSame(NodeConfig::SEED_DEFAULTS, $data);

        $reader = ConfigReader::fromArray($data);
        $seeds = NodeConfig::load($reader, self::FACILITIES, permanent: true);
        self::assertSame([], $reader->getWarnings());
        foreach($seeds->nodes as $node){
            self::assertTrue($node->permanent);
            self::assertSame(Currencies::SEED, $node->currency());
        }

        $merged = NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), self::FACILITIES)->with($seeds, $reader);
        self::assertSame([], $reader->getWarnings(), "the ids of seeds.yml must not be ids of nodes.yml");
        self::assertSame(array_keys($seeds->nodes), array_keys($merged->filter(true)));
    }

    public function testOtherTreeCannotTakeAnId() : void{
        $regular = NodeConfig::load(ConfigReader::fromArray(["nodes" => ["root" => ["type" => "unlock"]]]), self::FACILITIES);
        $reader = ConfigReader::fromArray(["nodes" => ["root" => ["type" => "unlock"], "seed" => ["type" => "unlock"]]]);
        $merged = $regular->with(NodeConfig::load($reader, self::FACILITIES, permanent: true), $reader);
        self::assertFalse($merged->nodes["root"]->permanent);
        self::assertTrue($merged->nodes["seed"]->permanent);
        self::assertCount(1, $reader->getWarnings());
    }

    public function testSeedNodesCostSeedsAndDiscountCoinNodes() : void{
        $tree = new NodeTree(NodeConfig::load(ConfigReader::fromArray(NodeConfig::DEFAULTS), self::FACILITIES)
            ->with(NodeConfig::load(ConfigReader::fromArray(NodeConfig::SEED_DEFAULTS), self::FACILITIES, true), ConfigReader::fromArray([])));
        $island = self::island();
        $tree->initialize($island);
        self::assertSame(1, $island->getNodeLevel("sprout"));

        $island->add(Currencies::COIN, 1000);
        self::assertSame(NodeBuyResult::NOT_ENOUGH, $tree->buy($island, "haggling"), "coins do not buy seed nodes");
        $island->add(Currencies::SEED, 2);
        $trade = $tree->get("trade");
        self::assertNotNull($trade);
        $before = $tree->getNextCost($island, $trade);
        self::assertSame(NodeBuyResult::BOUGHT, $tree->buy($island, "haggling"));
        self::assertTrue($island->get(Currencies::SEED)->isZero());
        self::assertEqualsWithDelta(ceil($before->toFloat() * 0.95), $tree->getNextCost($island, $trade)->toFloat(), 1e-9); // whole coins

        $island->setNodeLevel("trade", 3);
        $tree->reset($island);
        self::assertSame(0, $island->getNodeLevel("trade"));
        self::assertSame(1, $island->getNodeLevel("clearing"));
        self::assertSame(1, $island->getNodeLevel("haggling"), "seed nodes are kept");
    }
}
