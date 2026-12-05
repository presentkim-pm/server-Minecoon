<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\world;

use pocketmine\block\VanillaBlocks;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\generator\Generator;

use function abs;
use function max;
use function min;

/**
 * The starting island: a small grass island floating in the void. Everything outside the island is empty. The
 * facilities are built on it by FacilitySites.
 *
 * Instances of the island template are generated with this class, so changing it changes the islands that are
 * opened afterwards (the blocks of islands are not saved yet).
 */
final class IslandGenerator extends Generator{
    /** Name of the generator in level.dat */
    public const string NAME = "minecoon_island";

    /** Top of the island (grass) */
    public const int SURFACE_Y = 64;
    /** The island covers [-HALF_SIZE, HALF_SIZE - 1] on x and z */
    public const int HALF_SIZE = 8;

    public function generateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
        $world->setChunk($chunkX, $chunkZ, new Chunk([], false));

        $minX = $chunkX << Chunk::COORD_BIT_SIZE;
        $minZ = $chunkZ << Chunk::COORD_BIT_SIZE;
        $maxX = $minX + Chunk::EDGE_LENGTH - 1;
        $maxZ = $minZ + Chunk::EDGE_LENGTH - 1;
        if($maxX < -self::HALF_SIZE || $minX >= self::HALF_SIZE || $maxZ < -self::HALF_SIZE || $minZ >= self::HALF_SIZE){
            return; // void
        }

        $fromX = max($minX, -self::HALF_SIZE);
        $toX = min($maxX, self::HALF_SIZE - 1);
        $fromZ = max($minZ, -self::HALF_SIZE);
        $toZ = min($maxZ, self::HALF_SIZE - 1);
        for($x = $fromX; $x <= $toX; ++$x){
            for($z = $fromZ; $z <= $toZ; ++$z){
                $this->generateColumn($world, $x, $z);
            }
        }
    }

    private function generateColumn(ChunkManager $world, int $x, int $z) : void{
        // the underside narrows towards the bottom, like a floating island
        $edge = max(abs($x + 0.5), abs($z + 0.5));
        $depth = (int) (self::HALF_SIZE - $edge) + 2;
        for($y = self::SURFACE_Y - $depth; $y < self::SURFACE_Y - 3; ++$y){
            $world->setBlockAt($x, $y, $z, VanillaBlocks::STONE());
        }
        for($y = max(self::SURFACE_Y - 3, self::SURFACE_Y - $depth); $y < self::SURFACE_Y; ++$y){
            $world->setBlockAt($x, $y, $z, VanillaBlocks::DIRT());
        }
        $world->setBlockAt($x, self::SURFACE_Y, $z, VanillaBlocks::GRASS());
    }

    public function populateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
        // nothing grows on its own: what the island has comes from the game
    }
}
