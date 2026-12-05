<?php

declare(strict_types=1);

namespace kim\present\lobby\tests;

use kim\present\lobby\world\LobbyGenerator;
use PHPUnit\Framework\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\world\SimpleChunkManager;
use pocketmine\world\World;

final class LobbyGeneratorTest extends TestCase{
    public function testPlatform() : void{
        $world = new SimpleChunkManager(World::Y_MIN, World::Y_MAX);
        $generator = new LobbyGenerator(0, "");
        foreach([-1, 0] as $chunkX){
            foreach([-1, 0] as $chunkZ){
                $generator->generateChunk($world, $chunkX, $chunkZ);
            }
        }
        $y = LobbyGenerator::FLOOR_Y;
        $radius = LobbyGenerator::RADIUS;

        self::assertTrue($world->getBlockAt(0, $y, 0)->hasSameTypeId(VanillaBlocks::GOLD()), "gold block in the middle");
        self::assertTrue($world->getBlockAt(3, $y, -4)->hasSameTypeId(VanillaBlocks::QUARTZ()));
        self::assertTrue($world->getBlockAt($radius, $y, 0)->hasSameTypeId(VanillaBlocks::STONE_BRICKS()), "ring at the edge");
        self::assertTrue($world->getBlockAt(0, $y, -$radius)->hasSameTypeId(VanillaBlocks::STONE_BRICKS()));
        self::assertTrue($world->getBlockAt($radius, $y, $radius)->hasSameTypeId(VanillaBlocks::AIR()), "round, not square");
        self::assertTrue($world->getBlockAt(0, $y + 1, 0)->hasSameTypeId(VanillaBlocks::AIR()), "nothing on the spawn");
        self::assertTrue($world->getBlockAt(0, $y - 2, 0)->hasSameTypeId(VanillaBlocks::AIR()), "void below");
    }

    public function testFarChunkIsEmpty() : void{
        $world = new SimpleChunkManager(World::Y_MIN, World::Y_MAX);
        (new LobbyGenerator(0, ""))->generateChunk($world, 4, 4);
        self::assertTrue($world->getBlockAt(70, LobbyGenerator::FLOOR_Y, 70)->hasSameTypeId(VanillaBlocks::AIR()));
    }

    public function testSpawnIsOnThePlatform() : void{
        $spawn = LobbyGenerator::spawn();
        self::assertNotNull(LobbyGenerator::floorBlock((int) $spawn->x, (int) $spawn->z));
        self::assertSame(LobbyGenerator::FLOOR_Y + 1.0, $spawn->y);
    }
}
