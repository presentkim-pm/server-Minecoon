<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\node;

use kim\present\configreader\ConfigReader;

use function count;
use function implode;
use function in_array;
use function is_array;

/** The upgrade tree of nodes.yml. */
final readonly class NodeConfig{
    public const string FILE = "nodes.yml";

    /** The content of resources/nodes.yml, used when the file of the server has no nodes at all. */
    public const array DEFAULTS = [
        "nodes" => [
            "clearing" => ["ring" => 0, "type" => "unlock", "requires" => [], "max-level" => 1, "cost" => 0, "start" => true],
            "oak_growth" => ["ring" => 1, "type" => "additive", "requires" => ["clearing"], "targets" => ["oak_lumber"], "value" => 0.1, "max-level" => 10, "cost" => 10, "cost-growth" => 1.35],
            "trade" => ["ring" => 1, "type" => "price", "requires" => ["clearing"], "value" => 0.05, "max-level" => 10, "cost" => 50, "cost-growth" => 1.4],
            "mining" => ["ring" => 1, "type" => "unlock", "requires" => ["clearing"], "max-level" => 1, "cost" => 80],
            "sharp_axe" => ["ring" => 1, "type" => "multiplier", "requires" => ["oak_growth"], "targets" => ["oak_lumber"], "value" => 2, "max-level" => 1, "cost" => 300],
            "stone_growth" => ["ring" => 1, "type" => "additive", "requires" => ["mining"], "targets" => ["stone_mine"], "value" => 0.1, "max-level" => 10, "cost" => 60, "cost-growth" => 1.35],
            "coal" => ["ring" => 1, "type" => "unlock", "requires" => ["mining"], "max-level" => 1, "cost" => 600],
            "coal_growth" => ["ring" => 1, "type" => "additive", "requires" => ["coal"], "targets" => ["coal_mine"], "value" => 0.1, "max-level" => 10, "cost" => 400, "cost-growth" => 1.35],
            "hard_pickaxe" => ["ring" => 1, "type" => "multiplier", "requires" => ["stone_growth", "coal_growth"], "targets" => ["stone_mine", "coal_mine"], "value" => 2, "max-level" => 1, "cost" => 2000],
            "synergy" => ["ring" => 1, "type" => "synergy", "requires" => ["sharp_axe", "hard_pickaxe"], "targets" => ["*"], "value" => 0.01, "max-level" => 1, "cost" => 5000],
            "auto_sell" => ["ring" => 2, "type" => "auto-sell", "requires" => ["trade"], "max-level" => 1, "cost" => 8000],
            "long_shift" => ["ring" => 2, "type" => "offline-hours", "requires" => ["trade"], "value" => 2, "max-level" => 4, "cost" => 4000, "cost-growth" => 1.5],
            "night_shift" => ["ring" => 2, "type" => "offline-efficiency", "requires" => ["long_shift"], "value" => 0.1, "max-level" => 5, "cost" => 6000, "cost-growth" => 1.5],
            "bulk_trade" => ["ring" => 2, "type" => "price", "requires" => ["auto_sell"], "value" => 0.1, "max-level" => 5, "cost" => 15000, "cost-growth" => 1.5],
            "birch" => ["ring" => 2, "type" => "unlock", "requires" => ["sharp_axe"], "max-level" => 1, "cost" => 6000],
            "birch_growth" => ["ring" => 2, "type" => "additive", "requires" => ["birch"], "targets" => ["birch_lumber"], "value" => 0.1, "max-level" => 10, "cost" => 4000, "cost-growth" => 1.45],
            "lumber_mastery" => ["ring" => 2, "type" => "multiplier", "requires" => ["birch_growth"], "targets" => ["oak_lumber", "birch_lumber"], "value" => 2, "max-level" => 1, "cost" => 60000],
            "copper" => ["ring" => 2, "type" => "unlock", "requires" => ["hard_pickaxe"], "max-level" => 1, "cost" => 10000],
            "copper_growth" => ["ring" => 2, "type" => "additive", "requires" => ["copper"], "targets" => ["copper_mine"], "value" => 0.1, "max-level" => 10, "cost" => 6000, "cost-growth" => 1.45],
            "iron" => ["ring" => 2, "type" => "unlock", "requires" => ["copper"], "max-level" => 1, "cost" => 50000],
            "iron_growth" => ["ring" => 2, "type" => "additive", "requires" => ["iron"], "targets" => ["iron_mine"], "value" => 0.1, "max-level" => 10, "cost" => 25000, "cost-growth" => 1.45],
            "deep_mining" => ["ring" => 2, "type" => "multiplier", "requires" => ["iron_growth"], "targets" => ["stone_mine", "coal_mine", "copper_mine", "iron_mine"], "value" => 2, "max-level" => 1, "cost" => 200000],
            "area_2" => ["ring" => 1, "type" => "area", "requires" => ["clearing"], "value" => 32, "max-level" => 1, "cost" => 500],
            "area_3" => ["ring" => 2, "type" => "area", "requires" => ["area_2"], "value" => 48, "max-level" => 1, "cost" => 20000]
        ]
    ];

    /** @param array<string, NodeDefinition> $nodes in the order of the file */
    public function __construct(
        public array $nodes
    ){}

    /**
     * @param list<string> $facilities ids of the facilities, to check the targets
     */
    public static function load(ConfigReader $reader, array $facilities) : self{
        if(!is_array($reader->get("nodes"))){
            $reader = ConfigReader::fromArray(self::DEFAULTS, $reader->getPath());
        }
        $section = $reader->section("nodes");
        $types = [];
        foreach(NodeType::cases() as $case){
            $types[] = $case->value;
        }

        $nodes = [];
        foreach($section->getKeys() as $id){
            $node = $section->section($id);
            $type = NodeType::from($node->choice("type", $types, NodeType::UNLOCK->value));
            $targets = $node->stringList("targets");
            foreach($targets as $target){
                if($target !== NodeDefinition::ALL && !in_array($target, $facilities, true)){
                    $node->warn("targets", "has \"$target\" that is not a facility");
                }
            }
            $nodes[$id] = new NodeDefinition(
                $id,
                $node->int("ring", 1, min: 0),
                $type,
                $node->stringList("requires"),
                $targets,
                $node->float("value", 0.0, min: 0.0),
                $node->int("max-level", 1, min: 1),
                $node->float("cost", 10.0, min: 0.0),
                $node->float("cost-growth", 1.15, min: 1.0),
                $node->bool("start", false)
            );
        }

        // requirements must name nodes, and every node must be reachable from a root
        foreach($nodes as $id => $node){
            $known = [];
            foreach($node->requires as $required){
                if(isset($nodes[$required]) && $required !== $id){
                    $known[] = $required;
                }else{
                    $section->section($id)->warn("requires", "has \"$required\" that is not another node, ignoring it");
                }
            }
            if(count($known) !== count($node->requires)){
                $nodes[$id] = new NodeDefinition(
                    $node->id, $node->ring, $node->type, $known, $node->targets, $node->value,
                    $node->maxLevel, $node->cost, $node->costGrowth, $node->start
                );
            }
        }
        $unreachable = self::findUnreachable($nodes);
        if($unreachable !== []){
            $section->warn(implode(", ", $unreachable), "cannot be reached from a node without requirements, ignoring");
            foreach($unreachable as $id){
                unset($nodes[$id]);
            }
        }
        return new self($nodes);
    }

    /**
     * @param array<string, NodeDefinition> $nodes
     *
     * @return list<string>
     */
    private static function findUnreachable(array $nodes) : array{
        $reached = [];
        foreach($nodes as $id => $node){
            if($node->requires === []){
                $reached[$id] = true;
            }
        }
        do{
            $changed = false;
            foreach($nodes as $id => $node){
                if(isset($reached[$id])){
                    continue;
                }
                foreach($node->requires as $required){
                    if(isset($reached[$required])){
                        $reached[$id] = true;
                        $changed = true;
                        break;
                    }
                }
            }
        }while($changed);

        $unreachable = [];
        foreach($nodes as $id => $node){
            if(!isset($reached[$id])){
                $unreachable[] = (string) $id;
            }
        }
        return $unreachable;
    }
}
