<?php

/**
 * Balance simulator: plays an island with facilities.yml and nodes.yml and prints when each purchase happens.
 *
 *   composer simulate -- [--minutes=120] [--sell=30] [--harvest=0] [--config=resources] [--ring=1]
 *
 * --minutes  how long to play at most
 * --sell     seconds between two sells (and the purchases after them)
 * --harvest  resources a second harvested by hand, of the resource of the first facility
 * --config   folder with facilities.yml and nodes.yml, e.g. the plugin data folder of a server
 * --ring     stop once every node up to this ring is maxed (default: all)
 *
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use kim\present\configreader\ConfigReader;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\node\NodeConfig;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use kim\present\minecoon\tools\Simulator;
use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__) . "/vendor/autoload.php";

$options = getopt("", ["minutes:", "sell:", "harvest:", "config:", "ring:"]);
$option = static function(string $key, string $default) use ($options) : string{
    $value = is_array($options) ? ($options[$key] ?? null) : null;
    return is_string($value) ? $value : $default;
};
$minutes = (int) $option("minutes", "120");
$sell = max(1, (int) $option("sell", "30"));
$harvest = (float) $option("harvest", "0");
$ring = (int) $option("ring", (string) PHP_INT_MAX);
$folder = rtrim($option("config", dirname(__DIR__) . "/resources"), "/");

$read = static function(string $file) use ($folder) : ConfigReader{
    $data = Yaml::parseFile("$folder/$file");
    return ConfigReader::fromArray(is_array($data) ? $data : [], $file);
};
$productionReader = $read(ProductionConfig::FILE);
$productionConfig = ProductionConfig::load($productionReader);
$nodeReader = $read(NodeConfig::FILE);
$tree = new NodeTree(NodeConfig::load($nodeReader, array_keys($productionConfig->facilities)));
foreach([...$productionReader->getWarnings(), ...$nodeReader->getWarnings()] as $warning){
    fwrite(STDERR, "Warning: $warning\n");
}

$simulator = new Simulator(new Production($productionConfig, $tree), $tree, $sell, $harvest);
$island = new Island(0, "simulator", 0, 0);
$done = $simulator->run($island, $minutes * 60, $ring);

$time = static fn(int $second) : string => sprintf("%3d:%02d", intdiv($second, 60), $second % 60);
echo "Nodes (sell every {$sell}s, harvest {$harvest}/s)\n";
$levels = [];
foreach($simulator->getEvents() as [$second, $kind, $id, $income]){
    if($kind === "node"){
        $levels[$id] = ($levels[$id] ?? 0) + 1;
        printf("%s  %-14s level %-3d income %s/s\n", $time($second), $id, $levels[$id], $income);
    }
}
echo "\nEvery 5 minutes\n";
foreach($simulator->getIncomes() as $second => $income){
    if(intdiv($second, 60) % 5 === 0 || $second === 60){
        printf("%s  income %s/s  facilities %s\n", $time($second), $income, $simulator->getFacilitiesAt($second));
    }
}
echo "\n", $done === null
    ? "Not every node was maxed in $minutes minutes\n"
    : "Every node maxed at " . trim($time($done)) . "\n";
