<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\world;

use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\generator\Generator;

use function abs;
use function max;
use function min;

/**
 * The starting island: a small grass island floating in the void, with an oak tree (the first lumber yard) and a
 * patch of stone and coal (the first mine). Everything outside the island is empty.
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
        $world->setBlockAt($x, self::SURFACE_Y, $z, $this->surfaceBlock($x, $z));

        $tree = $this->treeBlock($x, $z);
        foreach($tree as $y => $block){
            $world->setBlockAt($x, $y, $z, $block);
        }
    }

    /** The mine: a 4×4 patch of stone with coal, in the south-east corner. */
    private function surfaceBlock(int $x, int $z) : Block{
        if($x >= 2 && $x <= 5 && $z >= 2 && $z <= 5){
            return ($x + $z) % 3 === 0 ? VanillaBlocks::COAL_ORE() : VanillaBlocks::STONE();
        }
        return VanillaBlocks::GRASS();
    }

    /**
     * The lumber yard: one oak tree in the north-west corner (trunk at -5, -5).
     *
     * @return array<int, Block> y => block above the surface of this column
     */
    private function treeBlock(int $x, int $z) : array{
        $dx = abs($x + 5);
        $dz = abs($z + 5);
        $blocks = [];
        if($dx === 0 && $dz === 0){
            for($y = 1; $y <= 4; ++$y){
                $blocks[self::SURFACE_Y + $y] = VanillaBlocks::OAK_LOG();
            }
            $blocks[self::SURFACE_Y + 5] = self::leaves();
            $blocks[self::SURFACE_Y + 6] = self::leaves();
            return $blocks;
        }
        if($dx <= 2 && $dz <= 2 && !($dx === 2 && $dz === 2)){
            $blocks[self::SURFACE_Y + 3] = self::leaves();
            $blocks[self::SURFACE_Y + 4] = self::leaves();
        }
        if($dx <= 1 && $dz <= 1){
            $blocks[self::SURFACE_Y + 5] = self::leaves();
            if($dx + $dz <= 1){
                $blocks[self::SURFACE_Y + 6] = self::leaves();
            }
        }
        return $blocks;
    }

    /** Leaves that do not decay: the tree has no other logs around to keep them. */
    private static function leaves() : Block{
        return VanillaBlocks::OAK_LEAVES()->setNoDecay(true);
    }

    public function populateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
        // nothing grows on its own: what the island has comes from the game
    }
}
