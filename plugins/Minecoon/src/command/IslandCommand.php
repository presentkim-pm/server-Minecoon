<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\command;

use kim\present\bignumber\BigNumber;
use kim\present\lib\command\BaseCommand;
use kim\present\lib\command\config\CommandConfigData;
use kim\present\lib\command\constraint\InGameConstraint;
use kim\present\lib\command\overload\NamedOverload;
use kim\present\lib\command\overload\Overload;
use kim\present\lib\command\translator\ClosureMessageTranslator;
use kim\present\lib\command\parameter\defaults\StringParameter;
use kim\present\libasynform\ModalForm;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\island\IslandMember;
use kim\present\minecoon\island\IslandRole;
use kim\present\minecoon\island\OpenIsland;
use kim\present\minecoon\island\RankEntry;
use kim\present\minecoon\island\RankingKind;
use kim\present\minecoon\production\BuyResult;
use kim\present\minecoon\tutorial\TutorialStep;
use kim\present\minecoon\Main;
use kim\present\minecoon\world\IslandWorlds;
use pocketmine\command\CommandSender;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;
use pocketmine\world\Position;
use Ramsey\Uuid\Uuid;
use SOFe\AwaitGenerator\Await;
use Throwable;

use function implode;
use function intdiv;
use function is_string;
use function round;
use function strcasecmp;
use function time;

/**
 * `/island` (name and aliases come from config.yml): go to your island, leave it, show its state.
 * The label "island" is fixed: it is the prefix of the permissions (`island.cmd.*`) and of the messages.
 */
final class IslandCommand extends BaseCommand{
    public const string LABEL = "island";
    /** Rows of each ranking */
    private const int RANKING_SIZE = 5;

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
        // /island seeds: the seed tree
        $this->addOverload((new NamedOverload($this, "seeds"))->setHandler($this->executeSeeds(...)));
        // /island rebirth
        $this->addOverload((new NamedOverload($this, "rebirth"))->setHandler($this->executeRebirth(...)));
        // /island invite <player>, kick <player>, promote <player>, demote <player>
        foreach(["invite" => $this->executeInvite(...), "kick" => $this->executeKick(...), "promote" => $this->executePromote(...), "demote" => $this->executeDemote(...), "visit" => $this->executeVisit(...)] as $name => $handler){
            $this->addOverload((new NamedOverload($this, $name))->addParameter(new StringParameter("player"))->setHandler($handler));
        }
        // /island members, public, list
        $this->addOverload((new NamedOverload($this, "members"))->setHandler($this->executeMembers(...)));
        $this->addOverload((new NamedOverload($this, "public"))->setHandler($this->executePublic(...)));
        $this->addOverload((new NamedOverload($this, "list"))->setHandler($this->executeList(...)));
        // /island ranking
        $this->addOverload((new NamedOverload($this, "ranking"))->setHandler($this->executeRanking(...)));
        $this->enableHelp();
        // /island: go to your island. Registered last: the first overload that fits runs, and libcommand before 3.2.1
        // let an overload without parameters take every "/island <subcommand>"
        $this->addOverload((new Overload($this))->setHandler($this->executeGo(...)));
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
            $opened->island->setOwnerName($sender->getName());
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
            if($opened->island->getOwner() === $owner){
                $this->plugin->getTutorial()->reach($opened->island, TutorialStep::CREATED, $sender);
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
        $island = $opened->island;
        $sender->sendMessage($this->plugin->translate("island.info", [
            (string) $island->getId(),
            $island->get(Currencies::COIN)->format(),
            (string) $this->plugin->getAreaSize($island)
        ], $sender));
        $sender->sendMessage($this->plugin->translate("island.info.prestige", [
            (string) $island->getPrestige(),
            $island->get(Currencies::SEED)->format()
        ], $sender));
        $sender->sendMessage($this->rebirthPreview($island, $sender));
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
        if(!$opened->island->getRole($sender->getUniqueId()->toString())->canPlay()){
            $sender->sendMessage($this->plugin->translate("island.noPermission", [], $sender));
            return true;
        }
        $earned = $this->plugin->getProduction()->sellAll($opened->island);
        $sender->sendMessage($earned->isZero()
            ? $this->plugin->translate("production.sell.empty", [], $sender)
            : $this->plugin->translate("production.sell.done", [$earned->format(), $opened->island->get(Currencies::COIN)->format()], $sender));
        if(!$earned->isZero()){
            $this->plugin->getTutorial()->reach($opened->island, TutorialStep::SOLD, $sender);
        }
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
        if(!$opened->island->getRole($sender->getUniqueId()->toString())->canPlay()){
            $sender->sendMessage($this->plugin->translate("island.noPermission", [], $sender));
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
        $result = $production->buy($opened->island, $id);
        if($result === BuyResult::BOUGHT){
            $this->plugin->getTutorial()->reach($opened->island, TutorialStep::FACILITY, $sender);
        }
        $sender->sendMessage(match($result){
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

    /** @param array<int|string, mixed> $args */
    private function executeSeeds(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        Await::f2c(function() use ($sender, $opened) : \Generator{
            yield from $this->plugin->getNodeForm()->open($sender, $opened, true);
        });
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeRebirth(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        if($opened->island->getOwner() !== $sender->getUniqueId()->toString()){
            $sender->sendMessage($this->plugin->translate("prestige.notOwner", [], $sender));
            return true;
        }
        $prestige = $this->plugin->getPrestige();
        if(!$prestige->canRebirth($opened->island)){
            $sender->sendMessage($this->rebirthPreview($opened->island, $sender));
            return true;
        }
        Await::f2c(function() use ($sender, $opened, $prestige) : \Generator{
            $island = $opened->island;
            try{
                $yes = yield from ModalForm::create(
                    $this->plugin->translate("prestige.form.title", [], $sender),
                    $this->plugin->translate("prestige.form.content", [$prestige->getPreview($island)->format()], $sender)
                    . "\n\n" . $this->plugin->translate("prestige.form.question", [], $sender),
                    $this->plugin->translate("prestige.form.yes", [], $sender),
                    $this->plugin->translate("prestige.form.no", [], $sender)
                )->send($sender);
            }catch(FormValidationException){
                return;
            }
            if($yes !== true || !$opened->world->isLoaded()){
                return;
            }
            $seeds = $prestige->rebirth($island);
            if($seeds === null){
                $sender->sendMessage($this->rebirthPreview($island, $sender));
                return;
            }
            $sender->sendMessage($this->plugin->translate("prestige.done", [
                $seeds->format(),
                (string) $island->getPrestige(),
                $island->get(Currencies::SEED)->format()
            ], $sender));
            try{
                yield from $this->plugin->getIslands()->save($opened);
            }catch(Throwable $e){
                // kept in memory and saved by the next autosave
                $this->plugin->getLogger()->logException($e);
            }
        });
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeRanking(CommandSender $sender, array $args, Overload $overload) : bool{
        Await::f2c(function() use ($sender) : \Generator{
            try{
                yield from $this->plugin->getIslands()->saveDirty(); // the open islands as they are now
                $repository = $this->plugin->getIslandRepository();
                $earned = yield from $repository->top(RankingKind::EARNED, self::RANKING_SIZE);
                $prestige = yield from $repository->top(RankingKind::PRESTIGE, self::RANKING_SIZE);
            }catch(Throwable $e){
                $this->plugin->getLogger()->logException($e);
                $sender->sendMessage($this->plugin->translate("ranking.failed", [], $sender));
                return;
            }
            if($sender instanceof Player && !$sender->isConnected()){
                return;
            }
            $sender->sendMessage($this->plugin->translate("ranking.earned", [], $sender));
            foreach($earned as $rank => $entry){
                $sender->sendMessage($this->plugin->translate("ranking.entry", [
                    (string) ($rank + 1), $this->rankName($entry, $sender), $entry->getEarned()->format()
                ], $sender));
            }
            $sender->sendMessage($this->plugin->translate("ranking.prestige", [], $sender));
            foreach($prestige as $rank => $entry){
                $sender->sendMessage($this->plugin->translate("ranking.entry", [
                    (string) ($rank + 1), $this->rankName($entry, $sender), (string) $entry->prestige
                ], $sender));
            }
        });
        return true;
    }

    private function rankName(RankEntry $entry, CommandSender $sender) : string{
        return $entry->ownerName !== ""
            ? $entry->ownerName
            : $this->plugin->translate("ranking.unknown", [(string) $entry->islandId], $sender);
    }

    /** What a rebirth would give now, or what it needs */
    private function rebirthPreview(Island $island, Player $player) : string{
        $prestige = $this->plugin->getPrestige();
        $earned = $island->get(Currencies::EARNED);
        return $prestige->canRebirth($island)
            ? $this->plugin->translate("prestige.preview", [$prestige->getPreview($island)->format(), $earned->format()], $player)
            : $this->plugin->translate("prestige.notYet", [
                BigNumber::of($prestige->getConfig()->requirement)->format(),
                $earned->format()
            ], $player);
    }

    /**
     * The open island the player can manage: the one they are on, or their own. Tells the player why not and returns
     * null otherwise.
     */
    private function getManagedIsland(Player $player) : ?OpenIsland{
        $opened = $this->getIsland($player);
        if($opened === null){
            $player->sendMessage($this->plugin->translate("island.notOpen", [], $player));
            return null;
        }
        if(!$opened->island->getRole($player->getUniqueId()->toString())->canManage()){
            $player->sendMessage($this->plugin->translate("island.noPermission", [], $player));
            return null;
        }
        return $opened;
    }

    /** @param array<int|string, mixed> $args */
    private function playerArg(array $args) : string{
        $name = $args["player"] ?? "";
        return is_string($name) ? $name : "";
    }

    /** @param array<int|string, mixed> $args */
    private function executeInvite(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player || ($opened = $this->getManagedIsland($sender)) === null){
            return true;
        }
        $target = $this->plugin->getServer()->getPlayerExact($this->playerArg($args));
        if($target === null){
            $sender->sendMessage($this->plugin->translate("member.notOnline", [$this->playerArg($args)], $sender));
            return true;
        }
        $island = $opened->island;
        $uuid = $target->getUniqueId()->toString();
        if($island->getRole($uuid) !== IslandRole::VISITOR){
            $sender->sendMessage($this->plugin->translate("member.already", [$target->getName()], $sender));
            return true;
        }
        $island->setMember(new IslandMember($uuid, $target->getName(), IslandRole::MEMBER, time()));
        $owner = $this->ownerName($island);
        $sender->sendMessage($this->plugin->translate("member.invited", [$target->getName()], $sender));
        $target->sendMessage($this->plugin->translate("member.invitedYou", [$owner], $target));
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeKick(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player || ($opened = $this->getManagedIsland($sender)) === null){
            return true;
        }
        $island = $opened->island;
        $member = $this->findMember($island, $this->playerArg($args));
        if($member === null){
            $sender->sendMessage($this->plugin->translate("member.notMember", [$this->playerArg($args)], $sender));
            return true;
        }
        // a manager kicks members only, the owner kicks anyone
        if($member->role === IslandRole::MANAGER && $island->getRole($sender->getUniqueId()->toString()) !== IslandRole::OWNER){
            $sender->sendMessage($this->plugin->translate("island.noPermission", [], $sender));
            return true;
        }
        $island->removeMember($member->player);
        $sender->sendMessage($this->plugin->translate("member.kicked", [$member->name], $sender));
        $target = $this->plugin->getServer()->getPlayerByUUID(Uuid::fromString($member->player));
        if($target !== null){
            $target->sendMessage($this->plugin->translate("member.kickedYou", [$this->ownerName($island)], $target));
            if($target->getWorld() === $opened->world && !$island->isPublic()){
                $target->teleport($this->plugin->getServer()->getWorldManager()->getDefaultWorld()?->getSpawnLocation() ?? $target->getPosition());
            }
        }
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executePromote(CommandSender $sender, array $args, Overload $overload) : bool{
        return $this->changeRole($sender, $this->playerArg($args), IslandRole::MANAGER);
    }

    /** @param array<int|string, mixed> $args */
    private function executeDemote(CommandSender $sender, array $args, Overload $overload) : bool{
        return $this->changeRole($sender, $this->playerArg($args), IslandRole::MEMBER);
    }

    /** Only the owner promotes and demotes, on their own island */
    private function changeRole(CommandSender $sender, string $name, IslandRole $role) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->plugin->getIslands()->get($sender->getUniqueId()->toString());
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $member = $this->findMember($opened->island, $name);
        if($member === null){
            $sender->sendMessage($this->plugin->translate("member.notMember", [$name], $sender));
            return true;
        }
        $opened->island->setMember($member->withRole($role));
        $sender->sendMessage($this->plugin->translate("member.role", [$member->name, $this->roleName($role, $sender)], $sender));
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeMembers(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->getIsland($sender);
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $island = $opened->island;
        $sender->sendMessage($this->plugin->translate("member.list", [
            $this->ownerName($island),
            $this->plugin->translate($island->isPublic() ? "island.public.on" : "island.public.off", [], $sender)
        ], $sender));
        foreach($island->getMembers() as $member){
            $sender->sendMessage($this->plugin->translate("member.entry", [$member->name, $this->roleName($member->role, $sender)], $sender));
        }
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executePublic(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $opened = $this->plugin->getIslands()->get($sender->getUniqueId()->toString());
        if($opened === null){
            $sender->sendMessage($this->plugin->translate("island.notOpen", [], $sender));
            return true;
        }
        $public = !$opened->island->isPublic();
        $opened->island->setPublic($public);
        $sender->sendMessage($this->plugin->translate($public ? "island.public.opened" : "island.public.closed", [], $sender));
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeList(CommandSender $sender, array $args, Overload $overload) : bool{
        $names = [];
        foreach($this->plugin->getIslands()->getAll() as $opened){
            if($opened->island->isPublic()){
                $names[] = $this->ownerName($opened->island);
            }
        }
        $sender->sendMessage($names === []
            ? $this->plugin->translate("island.list.empty", [], $sender)
            : $this->plugin->translate("island.list", [implode(", ", $names)], $sender));
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function executeVisit(CommandSender $sender, array $args, Overload $overload) : bool{
        if(!$sender instanceof Player){
            return true;
        }
        $name = $this->playerArg($args);
        $me = $sender->getUniqueId()->toString();
        Await::f2c(function() use ($sender, $name, $me) : \Generator{
            $islands = $this->plugin->getIslands();
            $opened = $this->findOpenIsland($name);
            if($opened === null){
                // a manager opens the island of the owner, who may be offline
                $online = $this->plugin->getServer()->getPlayerExact($name);
                try{
                    $owner = $online?->getUniqueId()->toString();
                    if($owner === null){
                        $owner = yield from $this->plugin->getIslandRepository()->findOwnerByName($name);
                    }
                    $island = null;
                    if($owner !== null){
                        $island = yield from $this->plugin->getIslandRepository()->load($owner);
                    }
                    if($owner === null || $island === null || !$island->getRole($me)->canManage()){
                        $sender->sendMessage($this->plugin->translate("island.visit.closed", [$name], $sender));
                        return;
                    }
                    $opened = yield from $islands->open($owner);
                }catch(Throwable $e){
                    $this->plugin->getLogger()->logException($e);
                    $sender->sendMessage($this->plugin->translate("island.open.failed", [], $sender));
                    return;
                }
            }
            $island = $opened->island;
            if(!$island->isPublic() && $island->getRole($me) === IslandRole::VISITOR){
                $sender->sendMessage($this->plugin->translate("island.visit.private", [$this->ownerName($island)], $sender));
                return;
            }
            if(!$sender->isConnected() || !$opened->world->isLoaded()){
                return;
            }
            $member = $island->getMember($me);
            if($member !== null && $member->name !== $sender->getName()){
                $island->setMember(new IslandMember($me, $sender->getName(), $member->role, $member->addedAt));
            }
            $sender->teleport(Position::fromObject(IslandWorlds::getSpawn(), $opened->world));
            $sender->sendMessage($this->plugin->translate("island.visit.welcome", [
                $this->ownerName($island),
                $this->roleName($island->getRole($me), $sender)
            ], $sender));
        });
        return true;
    }

    /** The open island whose owner has the name, ignoring the case */
    private function findOpenIsland(string $name) : ?OpenIsland{
        foreach($this->plugin->getIslands()->getAll() as $opened){
            if(strcasecmp($opened->island->getOwnerName(), $name) === 0){
                return $opened;
            }
        }
        $online = $this->plugin->getServer()->getPlayerExact($name);
        return $online === null ? null : $this->plugin->getIslands()->get($online->getUniqueId()->toString());
    }

    /** The member with the name, ignoring the case */
    private function findMember(Island $island, string $name) : ?IslandMember{
        foreach($island->getMembers() as $member){
            if(strcasecmp($member->name, $name) === 0){
                return $member;
            }
        }
        return null;
    }

    private function ownerName(Island $island) : string{
        return $island->getOwnerName() !== "" ? $island->getOwnerName() : "#" . $island->getId();
    }

    private function roleName(IslandRole $role, CommandSender $sender) : string{
        return $this->plugin->translate("island.role." . $role->value, [], $sender);
    }
}
