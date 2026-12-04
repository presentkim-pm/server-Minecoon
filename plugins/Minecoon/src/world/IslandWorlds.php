<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\world;

use kim\present\phaseworld\instance\InstanceCreateException;
use kim\present\phaseworld\PhaseWorld;
use pocketmine\math\Vector3;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use pocketmine\world\World;
use pocketmine\world\WorldCreationOptions;
use pocketmine\world\WorldManager;

use function file_exists;
use function rtrim;

/**
 * Island worlds are PhaseWorld instances of one template. The template is a world without chunks whose generator
 * is {@link IslandGenerator}, so every instance generates the starting island, and nothing of an instance is ever
 * written to the disk.
 */
final class IslandWorlds{
    public function __construct(
        private readonly PhaseWorld $phaseWorld,
        private readonly WorldManager $worldManager,
        private readonly string $templateName,
        private readonly string $templatePath
    ){}

    /** Registers the generator. Call it before any island world is created, in onLoad(). */
    public static function registerGenerator() : void{
        GeneratorManager::getInstance()->addGenerator(
            IslandGenerator::class,
            IslandGenerator::NAME,
            static fn(string $preset) : ?InvalidGeneratorOptionsException => null,
            overwrite: true,
            fast: true
        );
    }

    public static function getSpawn() : Vector3{
        return new Vector3(0.5, IslandGenerator::SURFACE_Y + 1, 0.5);
    }

    /**
     * Creates the template world when it does not exist yet, and gives it to PhaseWorld.
     *
     * @return bool whether the template can be used
     */
    public function prepareTemplate() : bool{
        if($this->phaseWorld->getTemplate($this->templateName) !== null){
            return true;
        }
        $path = rtrim($this->templatePath, "/") . "/";
        if(!file_exists($path . "level.dat")){
            $options = WorldCreationOptions::create()
                ->setGeneratorClass(IslandGenerator::class)
                ->setSpawnPosition(self::getSpawn());
            $this->worldManager->getProviderManager()->getDefault()->generate($path, $this->templateName, $options);
        }
        return $this->phaseWorld->loadTemplate($this->templateName, $path);
    }

    /** @throws InstanceCreateException */
    public function create() : World{
        return $this->phaseWorld->createInstanceOrThrow($this->templateName);
    }

    public function close(World $world) : void{
        $name = $this->phaseWorld->getInstanceName($world);
        if($name !== null){
            $this->phaseWorld->closeInstance($name);
        }
    }

    public function getPhaseWorld() : PhaseWorld{
        return $this->phaseWorld;
    }
}
