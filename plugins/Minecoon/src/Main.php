<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon;

use Generator;
use InvalidArgumentException;
use kim\present\configreader\ConfigReader;
use kim\present\lib\command\completion\CompletionRegistry;
use kim\present\lib\command\config\CommandConfigData;
use kim\present\lib\command\config\CommandConfigException;
use kim\present\libdb\Database;
use kim\present\libdb\DatabaseException;
use kim\present\libmultilingual\traits\MultilingualPluginTrait;
use kim\present\libmultilingual\TranslatorHolder;
use kim\present\minecoon\command\IslandCommand;
use kim\present\minecoon\config\Settings;
use kim\present\minecoon\database\Migrations;
use kim\present\minecoon\database\Tables;
use kim\present\minecoon\hud\Goal;
use kim\present\minecoon\hud\IslandHud;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\island\IslandListener;
use kim\present\minecoon\island\IslandManager;
use kim\present\minecoon\island\IslandRepository;
use kim\present\minecoon\menu\GameMenu;
use kim\present\minecoon\world\FacilitySites;
use kim\present\minecoon\node\NodeConfig;
use kim\present\minecoon\node\NodeForm;
use kim\present\minecoon\node\NodeTree;
use kim\present\minecoon\prestige\Prestige;
use kim\present\minecoon\prestige\PrestigeConfig;
use kim\present\minecoon\tutorial\Tutorial;
use kim\present\minecoon\production\HarvestListener;
use kim\present\minecoon\production\OfflineProgress;
use kim\present\minecoon\production\OfflineReport;
use kim\present\minecoon\production\Production;
use kim\present\minecoon\production\ProductionConfig;
use kim\present\minecoon\production\ProductionTicker;
use kim\present\minecoon\world\IslandGenerator;
use kim\present\minecoon\world\IslandWorlds;
use kim\present\phaseworld\instance\InstanceCloseReason;
use kim\present\phaseworld\PhaseWorld;
use kim\present\register\resourcepack\ResourcePackRegister;
use pocketmine\player\Player;
use pocketmine\command\CommandSender;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;
use pocketmine\world\World;
use SOFe\AwaitGenerator\Await;
use Throwable;

use function array_keys;
use function time;

final class Main extends PluginBase implements TranslatorHolder{
    use MultilingualPluginTrait;

    /** Name of the PhaseWorld plugin, a dependency in plugin.yml */
    private const string PHASE_WORLD = "PhaseWorld";

    private Settings $settings;
    private Database $database;
    private IslandManager $islands;
    private Production $production;
    private NodeTree $nodeTree;
    private Prestige $prestige;
    private IslandRepository $islandRepository;
    private NodeForm $nodeForm;
    private IslandHud $hud;
    private FacilitySites $sites;
    private ?GameMenu $menu = null;
    private IslandCommand $command;
    private Tutorial $tutorial;
    private OfflineProgress $offline;
    /** @var array<string, OfflineReport> owner uuid => what the island made while closed, until shown */
    private array $offlineReports = [];
    private bool $ready = false;

    protected function onLoad() : void{
        // level.dat of the template names the generator, so it must exist before any island world is opened
        IslandWorlds::registerGenerator();
    }

    /** Registers resources/pack (the node tree screen), required or optional by the settings. */
    private function registerResourcePack() : void{
        if($this->settings->resourcePack === Settings::PACK_OFF){
            return;
        }
        try{
            ResourcePackRegister::bindFromResource($this, "pack", required: $this->settings->resourcePack === Settings::PACK_REQUIRED);
        }catch(ResourcePackException|InvalidArgumentException $e){
            // the forms still work without the pack, as plain lists
            $this->getLogger()->warning($this->translate("plugin.pack.failed", [$e->getMessage()]));
        }
    }

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $reader = ConfigReader::fromPlugin($this);
        $this->settings = Settings::load($reader);
        $this->saveResource(ProductionConfig::FILE);
        $productionReader = ConfigReader::fromConfig(new Config($this->getDataFolder() . ProductionConfig::FILE, Config::YAML));
        $productionConfig = ProductionConfig::load($productionReader);
        $this->saveResource(NodeConfig::FILE);
        $nodeReader = ConfigReader::fromConfig(new Config($this->getDataFolder() . NodeConfig::FILE, Config::YAML));
        $this->saveResource(NodeConfig::SEED_FILE);
        $seedReader = ConfigReader::fromConfig(new Config($this->getDataFolder() . NodeConfig::SEED_FILE, Config::YAML));
        $facilities = array_keys($productionConfig->facilities);
        $this->nodeTree = new NodeTree(NodeConfig::load($nodeReader, $facilities)
            ->with(NodeConfig::load($seedReader, $facilities, permanent: true), $seedReader));
        $this->tutorial = new Tutorial($this, $this->settings->tutorial);
        $this->nodeForm = new NodeForm($this, $this->nodeTree);
        $this->production = new Production($productionConfig, $this->nodeTree);
        $this->offline = new OfflineProgress($this->production, $this->nodeTree);
        $this->saveResource(PrestigeConfig::FILE);
        $prestigeReader = ConfigReader::fromConfig(new Config($this->getDataFolder() . PrestigeConfig::FILE, Config::YAML));
        $this->prestige = new Prestige(PrestigeConfig::load($prestigeReader), $this->production, $this->nodeTree);
        // before Database::create(), so the warnings are logged even if it throws
        $reader->logWarnings($this->getLogger());
        $productionReader->logWarnings($this->getLogger());
        $nodeReader->logWarnings($this->getLogger());
        $seedReader->logWarnings($this->getLogger());
        $prestigeReader->logWarnings($this->getLogger());

        $phaseWorld = $this->getServer()->getPluginManager()->getPlugin(self::PHASE_WORLD);
        if(!$phaseWorld instanceof PhaseWorld){
            $this->getLogger()->error($this->translate("plugin.dependency.missing", [self::PHASE_WORLD]));
            $this->getServer()->getPluginManager()->disablePlugin($this);
            return;
        }
        $this->registerResourcePack();
        try{
            $command = new CommandConfigData(IslandCommand::LABEL, $this->settings->command);
        }catch(CommandConfigException $e){
            $this->getLogger()->warning($this->translate("command.config.invalid", [$e->getMessage()]));
            $command = new CommandConfigData(IslandCommand::LABEL, Settings::DEFAULT_COMMAND);
        }

        try{
            $this->database = Database::create($this, $this->settings->database);
        }catch(InvalidArgumentException $e){
            $this->getLogger()->error($this->translate("database.config.invalid", [$e->getMessage()]));
            $this->getServer()->getPluginManager()->disablePlugin($this);
            return;
        }
        // failures that nobody awaits, like the tick flush of entities
        $this->database->onError(function(DatabaseException $e) : void{
            $this->getLogger()->error($this->translate("database.error", [$e->getMessage()]));
        });

        $worlds = new IslandWorlds(
            $phaseWorld,
            $this->getServer()->getWorldManager(),
            $this->settings->islandTemplate,
            $this->getDataFolder() . "template"
        );
        if(!$worlds->prepareTemplate()){
            $this->getLogger()->error($this->translate("island.template.failed", [$this->settings->islandTemplate]));
            $this->getServer()->getPluginManager()->disablePlugin($this);
            return;
        }
        $tables = new Tables();
        $this->islandRepository = new IslandRepository($this->database, $tables);
        $this->islands = new IslandManager(
            $this->getServer(),
            $this->islandRepository,
            $worlds,
            function(Island $island, bool $created) : void{
                if($created){
                    $this->nodeTree->initialize($island);
                    $this->production->initialize($island);
                    return;
                }
                $report = $this->offline->settle($island, time());
                if($report !== null){
                    $this->offlineReports[$island->getOwner()] = $report;
                }
            }
        );

        Await::f2c(function() use ($tables, $phaseWorld, $command) : Generator{
            try{
                $version = yield from $this->database->migrate(Migrations::OWNER, Migrations::steps($tables));
            }catch(DatabaseException $e){
                $this->getLogger()->error($this->translate("database.migrate.failed", [$e->getMessage()]));
                $this->getServer()->getPluginManager()->disablePlugin($this);
                return;
            }
            $this->getLogger()->info($this->translate("database.ready", [$version]));
            if($this->isEnabled()){
                $this->start($phaseWorld, $command);
            }
        });
    }

    /** Runs once the database is ready: islands can be opened from now on. */
    private function start(PhaseWorld $phaseWorld, CommandConfigData $command) : void{
        $this->getServer()->getPluginManager()->registerEvents(new IslandListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new HarvestListener($this, $this->islands, $this->production), $this);
        $this->hud = new IslandHud($this);
        $this->getServer()->getPluginManager()->registerEvents($this->hud, $this);
        $this->sites = new FacilitySites($this, $this->islands);
        $this->getServer()->getPluginManager()->registerEvents($this->sites, $this);
        $this->getScheduler()->scheduleRepeatingTask(new ProductionTicker($this, $this->production), ProductionTicker::PERIOD);

        CompletionRegistry::getInstance()->activate($this);
        $this->command = new IslandCommand($this, $command);
        $this->getServer()->getCommandMap()->register($this->getName(), $this->command);
        $menu = $this->getServer()->getPluginManager()->getPlugin(GameMenu::PLUGIN);
        if($menu !== null && $menu->isEnabled()){
            $this->menu = GameMenu::register($this, $menu);
        }

        $phaseWorld->addInstancePreCloseHook(function(World $world, string $instanceName, InstanceCloseReason $reason) : void{
            Await::f2c(function() use ($world) : Generator{
                try{
                    yield from $this->islands->onWorldClosing($world);
                }catch(Throwable $e){
                    $this->getLogger()->logException($e);
                }
            });
        }, $this);

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            Await::f2c(function() : Generator{
                try{
                    $saved = yield from $this->islands->saveDirty();
                    if($saved > 0){
                        $this->getLogger()->debug("Autosaved $saved islands");
                    }
                }catch(DatabaseException $e){
                    $this->getLogger()->error($this->translate("island.save.failed", [$e->getMessage()]));
                }
            });
        }), $this->settings->autosaveTicks);
        $this->ready = true;
        $this->getLogger()->info($this->translate("plugin.ready", [$this->settings->islandTemplate]));
    }

    protected function onDisable() : void{
        if(!isset($this->database)){
            return;
        }
        if(isset($this->islands)){
            // one transaction for every open island; close() below waits for it
            Await::f2c(function() : Generator{
                try{
                    yield from $this->islands->saveAll();
                }catch(DatabaseException $e){
                    $this->getLogger()->error($this->translate("island.save.failed", [$e->getMessage()]));
                }
            });
        }
        try{
            // writes pending changes, then blocks until they are written
            $this->database->close();
        }catch(DatabaseException $e){
            $this->getLogger()->error($this->translate("database.error", [$e->getMessage()]));
        }
    }

    /** Whether islands can be opened: the database is migrated and the command is registered. */
    public function isReady() : bool{
        return $this->ready;
    }

    public function getSettings() : Settings{
        return $this->settings;
    }

    public function getDatabase() : Database{
        return $this->database;
    }

    public function getIslands() : IslandManager{
        return $this->islands;
    }

    public function getProduction() : Production{
        return $this->production;
    }

    /** The offline report of the island of the owner, once: it is forgotten after this. */
    public function takeOfflineReport(string $owner) : ?OfflineReport{
        $report = $this->offlineReports[$owner] ?? null;
        unset($this->offlineReports[$owner]);
        return $report;
    }

    /** Side in blocks of the square area the island can build in, around the spawn */
    public function getAreaSize(Island $island) : int{
        return $this->nodeTree->getAreaSize($island, IslandGenerator::HALF_SIZE * 2);
    }

    public function getIslandRepository() : IslandRepository{
        return $this->islandRepository;
    }

    public function getPrestige() : Prestige{
        return $this->prestige;
    }

    public function getNodeTree() : NodeTree{
        return $this->nodeTree;
    }

    public function getNodeForm() : NodeForm{
        return $this->nodeForm;
    }

    public function getTutorial() : Tutorial{
        return $this->tutorial;
    }

    /** The name of a node in the language of the sender: `node.<id>` of the locale files, or the id itself. */
    public function nodeName(string $node, ?CommandSender $sender = null) : string{
        $name = $this->translate("node.$node", [], $sender);
        return $name === "node.$node" ? $node : $name;
    }

    /** The description of a node in the language of the sender: `node.<id>.description`, or "". */
    public function nodeDescription(string $node, ?CommandSender $sender = null) : string{
        $description = $this->translate("node.$node.description", [], $sender);
        return $description === "node.$node.description" ? "" : $description;
    }

    /** The name of a resource in the language of the sender: `resource.<id>` of the locale files, or the id itself. */
    public function resourceName(string $resource, ?CommandSender $sender = null) : string{
        $name = $this->translate("resource.$resource", [], $sender);
        return $name === "resource.$resource" ? $resource : $name;
    }

    /** The name of a facility in the language of the sender: `facility.<id>` of the locale files, or the id itself. */
    public function getHud() : IslandHud{
        return $this->hud;
    }

    /** The facilities built in the island worlds */
    public function getSites() : FacilitySites{
        return $this->sites;
    }

    /** Opens the menu on the page of the facility, when the menu plugin is there */
    public function openFacility(Player $player, string $facility) : void{
        $this->menu?->openFacility($player, $facility);
    }

    /** The command, whose actions the menu runs too */
    public function getIslandCommand() : IslandCommand{
        return $this->command;
    }

    /** What the players of the island should do next */
    public function getGoal(Island $island) : Goal{
        return Goal::of($island, $this->nodeTree, $this->production, $this->prestige);
    }

    public function goalText(Goal $goal, ?CommandSender $sender = null) : string{
        $subject = match($goal->kind){
            Goal::NODE, Goal::GATE => $this->nodeName($goal->subject, $sender),
            Goal::FIRST_FACILITY, Goal::FACILITY => $this->facilityName($goal->subject, $sender),
            default => ""
        };
        return $this->translate("goal." . $goal->kind, [$subject], $sender);
    }

    /** The progress towards the goal ("coins 12 / 50"), empty for a goal without one */
    public function goalProgress(Goal $goal, ?CommandSender $sender = null) : string{
        if($goal->have === null || $goal->target === null){
            return "";
        }
        $key = $goal->kind === Goal::GATE || $goal->kind === Goal::EARN ? "goal.progress.earned" : "goal.progress.coin";
        return $this->translate($key, [$goal->have->floor()->format(), $goal->target->format()], $sender);
    }

    public function facilityName(string $facility, ?CommandSender $sender = null) : string{
        $name = $this->translate("facility.$facility", [], $sender);
        return $name === "facility.$facility" ? $facility : $name;
    }
}
