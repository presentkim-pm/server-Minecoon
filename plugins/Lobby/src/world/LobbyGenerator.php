<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\world;

use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Vector3;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\generator\Generator;

use function max;
use function min;

/**
 * A round platform floating in the void: a quartz floor with a ring of stone bricks around it and a gold block in the
 * middle, where the players spawn. Everything else is empty.
 */
final class LobbyGenerator extends Generator{
    /** Name of the generator, for level-type in server.properties and in level.dat */
    public const string NAME = "lobby";

    /** Height of the floor */
    public const int FLOOR_Y = 64;
    /** Radius of the platform, the ring included */
    public const int RADIUS = 12;

    /** Where the players spawn: on the gold block in the middle */
    public static function spawn() : Vector3{
        return new Vector3(0.5, self::FLOOR_Y + 1.0, 0.5);
    }

    public function generateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
        $world->setChunk($chunkX, $chunkZ, new Chunk([], false));

        $minX = $chunkX << Chunk::COORD_BIT_SIZE;
        $minZ = $chunkZ << Chunk::COORD_BIT_SIZE;
        $fromX = max($minX, -self::RADIUS);
        $toX = min($minX + Chunk::EDGE_LENGTH - 1, self::RADIUS);
        $fromZ = max($minZ, -self::RADIUS);
        $toZ = min($minZ + Chunk::EDGE_LENGTH - 1, self::RADIUS);
        for($x = $fromX; $x <= $toX; ++$x){
            for($z = $fromZ; $z <= $toZ; ++$z){
                $block = self::floorBlock($x, $z);
                if($block !== null){
                    $world->setBlockAt($x, self::FLOOR_Y, $z, $block);
                    $world->setBlockAt($x, self::FLOOR_Y - 1, $z, VanillaBlocks::STONE_BRICKS());
                }
            }
        }
    }

    public function populateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
    }

    /** The block of the floor at x, z, null outside the platform */
    public static function floorBlock(int $x, int $z) : ?Block{
        $distance = $x * $x + $z * $z;
        if($distance > self::RADIUS * self::RADIUS){
            return null;
        }
        if($x === 0 && $z === 0){
            return VanillaBlocks::GOLD();
        }
        if($distance > (self::RADIUS - 1) * (self::RADIUS - 1)){
            return VanillaBlocks::STONE_BRICKS();
        }
        return VanillaBlocks::QUARTZ();
    }
}
