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
use kim\present\libdb\Database;
use kim\present\libdb\DatabaseException;
use kim\present\libmultilingual\traits\MultilingualPluginTrait;
use kim\present\libmultilingual\TranslatorHolder;
use kim\present\minecoon\config\Settings;
use kim\present\minecoon\database\Migrations;
use pocketmine\plugin\PluginBase;
use SOFe\AwaitGenerator\Await;

final class Main extends PluginBase implements TranslatorHolder{
    use MultilingualPluginTrait;

    private Settings $settings;
    private Database $database;

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $reader = ConfigReader::fromPlugin($this);
        $this->settings = Settings::load($reader);
        // before Database::create(), so the warnings are logged even if it throws
        $reader->logWarnings($this->getLogger());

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

        Await::f2c(function() : Generator{
            try{
                $version = yield from $this->database->migrate(Migrations::OWNER, Migrations::steps());
            }catch(DatabaseException $e){
                $this->getLogger()->error($this->translate("database.migrate.failed", [$e->getMessage()]));
                $this->getServer()->getPluginManager()->disablePlugin($this);
                return;
            }
            $this->getLogger()->info($this->translate("database.ready", [$version]));
        });
    }

    protected function onDisable() : void{
        if(!isset($this->database)){
            return;
        }
        try{
            // writes pending changes, then blocks until they are written
            $this->database->close();
        }catch(DatabaseException $e){
            $this->getLogger()->error($this->translate("database.error", [$e->getMessage()]));
        }
    }

    public function getSettings() : Settings{
        return $this->settings;
    }

    public function getDatabase() : Database{
        return $this->database;
    }
}
