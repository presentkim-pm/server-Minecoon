<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\command;

use kim\present\lib\command\BaseCommand;
use kim\present\lib\command\config\CommandConfigData;
use kim\present\lib\command\constraint\InGameConstraint;
use kim\present\lib\command\overload\NamedOverload;
use kim\present\lib\command\overload\Overload;
use kim\present\lib\command\translator\ClosureMessageTranslator;
use kim\present\lib\command\parameter\defaults\StringParameter;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\OpenIsland;
use kim\present\minecoon\production\BuyResult;
use kim\present\minecoon\Main;
use kim\present\minecoon\world\IslandWorlds;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\Position;
use SOFe\AwaitGenerator\Await;
use Throwable;

use function implode;
use function intdiv;
use function is_string;
use function round;

/**
 * `/island` (name and aliases come from config.yml): go to your island, leave it, show its state.
 * The label "island" is fixed: it is the prefix of the permissions (`island.cmd.*`) and of the messages.
 */
final class IslandCommand extends BaseCommand{
    public const string LABEL = "island";

    public function __construct(
        private readonly Main $plugin,
        CommandConfigData $config
    ){
        parent::__construct(
            self::LABEL,
            $plugin,
            $config,
            new ClosureMessageTranslator(
                static function(string $id, array $params, ?CommandSender $sender) use ($plugin) : ?string{
                    $translated = $plugin->translate($id, $params, $sender);
                    return $translated === $id ? null : $translated; // null falls back to libcommand's English
                }
            )
        );
        $this->addConstraint(new InGameConstraint());

        // /island: go to your island
        $this->addOverload((new Overload($this))->setHandler($this->executeGo(...)));
        // /island go
        $this->addOverload((new NamedOverload($this, "go"))->setHandler($this->executeGo(...)));
        // /island leave
        $this->addOverload((new NamedOverload($this, "leave"))->setHandler($this->executeLeave(...)));
        // /island info
        $this->addOverload((new NamedOverload($this, "info"))->setHandler($this->executeInfo(...)));
        // /island sell
        $this->addOverload((new NamedOverload($this, "sell"))->setHandler($this->executeSell(...)));
        // /island facilities
        $this->addOverload((new NamedOverload($this, "facilities"))->setHandler($this->executeFacilities(...)));
        // /island buy <facility>
        $this->addOverload((new NamedOverload($this, "buy"))
            ->addParameter(new StringParameter("facility"))
            ->setHandler($this->executeBuy(...)));
        // /island nodes: the upgrade tree
        $this->addOverload((new NamedOverload($this, "nodes"))->setHandler($this->executeNodes(...)));
        $this->enableHelp();
    }

    /** @param array<int|string, mixed> $args */
    private function executeGo(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $owner = $sender->getUniqueId()->toString();
        if($this->plugin->getIslands()->get($owner) === null){
            $sender->sendMessage($this->plugin->translate("island.opening", [], $sender));
        }
        Await::f2c(function() use ($sender, $owner) : \Generator{
            try{
                /** @var OpenIsland $opened */
                $opened = yield from $this->plugin->getIslands()->open($owner);
            }catch(Throwable $e){
                $this->plugin->getLogger()->logException($e);
                if($sender->isConnected()){
                    $sender->sendMessage($this->plugin->translate("island.open.failed", [], $sender));
                }
                return;
            }
            if(!$sender->isConnected()){
                return; // the quit listener closes it
            }
            $sender->teleport(Position::fromObject(IslandWorlds::getSpawn(), $opened->world));
            $sender->sendMessage($this->plugin->translate("island.welcome", [], $sender));
            $report = $this->plugin->takeOfflineReport($owner);
            if($report !== null){
                $produced = [];
                foreach($report->produced as $resource => $amount){
                    $produced[] = $this->plugin->resourceName($resource, $sender) . " " . $amount->floor()->format();
                }
                $sender->sendMessage($this->plugin->translate("island.offline", [
                    (string) intdiv($report->seconds, 3600),
                    (string) intdiv($report->seconds % 3600, 60),
                    implode(", ", $produced),
                    (string) (int) round($report->efficiency * 100)
                ], $sender));
                if(!$report->sold->isZero()){
                    $sender->sendMessage($this->plugin->translate("island.offline.sold", [$report->sold->format()], $sender));
                }
            }
        });
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeLeave(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        if($this->plugin->getIslands()->getByWorld($sender->getWorld()) === null){
            $sender->sendMessage($this->plugin->translate("island.notOnIsland", [], $sender));
            return true;
        }
        $default = $this->plugin->getServer()->getWorldManager()->getDefaultWorld();
        if($default !== null){
            $sender->teleport($default->getSafeSpawn());
        }
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeInfo(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->plugin->getIslands()->getByWorld($sender->getWorld())
            ?? $this->plugin->getIslands()->get($sender->getUniqueId()->toString());
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $sender->sendMessage($this->plugin->translate("island.info", [
            (string) $opened->island->getId(),
            $opened->island->get(Currencies::COIN)->format(),
            (string) $this->plugin->getAreaSize($opened->island)
        ], $sender));
        return true;
    }
    /** The island the player is on, or their own open island. */
    private function getIsland(Player $player) : ?OpenIsland{
        return $this->plugin->getIslands()->getByWorld($player->getWorld())
            ?? $this->plugin->getIslands()->get($player->getUniqueId()->toString());
    }

    /** @param array<int|string, mixed> $args */
    private function executeSell(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $earned = $this->plugin->getProduction()->sellAll($opened->island);
        $sender->sendMessage($earned->isZero()
            ? $this->plugin->translate("production.sell.empty", [], $sender)
            : $this->plugin->translate("production.sell.done", [$earned->format(), $opened->island->get(Currencies::COIN)->format()], $sender));
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeFacilities(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $production = $this->plugin->getProduction();
        $island = $opened->island;
        $sender->sendMessage($this->plugin->translate("production.facilities.header", [$island->get(Currencies::COIN)->format()], $sender));
        foreach($production->getConfig()->facilities as $facility){
            $name = $this->plugin->facilityName($facility->id, $sender);
            if(!$production->isUnlocked($island, $facility)){
                $sender->sendMessage($this->plugin->translate("production.facilities.locked", [$name, $facility->id], $sender));
                continue;
            }
            $sender->sendMessage($this->plugin->translate("production.facilities.entry", [
                $name,
                $facility->id,
                (string) $island->getFacility($facility->id)->count,
                $production->getRate($island, $facility)->format(),
                $this->plugin->resourceName($facility->resource, $sender),
                $production->getNextCost($island, $facility)->format()
            ], $sender));
        }
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeBuy(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $id = $args["facility"] ?? "";
        if(!is_string($id)){
            return false;
        }
        $production = $this->plugin->getProduction();
        $facility = $production->getConfig()->facilities[$id] ?? null;
        $name = $this->plugin->facilityName($id, $sender);
        $cost = $facility !== null ? $production->getNextCost($opened->island, $facility)->format() : "";
        $sender->sendMessage(match($production->buy($opened->island, $id)){
            BuyResult::BOUGHT => $this->plugin->translate("production.buy.done", [
                $name,
                (string) $opened->island->getFacility($id)->count,
                $opened->island->get(Currencies::COIN)->format()
            ], $sender),
            BuyResult::UNKNOWN => $this->plugin->translate("production.buy.unknown", [$id], $sender),
            BuyResult::LOCKED => $this->plugin->translate("production.buy.locked", [$name], $sender),
            BuyResult::NOT_ENOUGH => $this->plugin->translate("production.buy.notEnough", [$name, $cost], $sender)
        });
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeNodes(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        Await::f2c(function() use ($sender, $opened) : \Generator{
            yield from $this->plugin->getNodeForm()->open($sender, $opened);
        });
        return true;
    }
}
