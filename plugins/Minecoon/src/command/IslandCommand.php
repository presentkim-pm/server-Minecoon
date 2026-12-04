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
use kim\present\minecoon\island\OpenIsland;
use kim\present\minecoon\Main;
use kim\present\minecoon\world\IslandWorlds;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\Position;
use SOFe\AwaitGenerator\Await;
use Throwable;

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
            $opened->island->get("coin")->format()
        ], $sender));
        return true;
    }
}
