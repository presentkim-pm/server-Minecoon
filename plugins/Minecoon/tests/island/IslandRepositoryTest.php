<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\island;

use Generator;
use kim\present\bignumber\BigNumber;
use kim\present\libdb\Database;
use kim\present\libdb\DatabaseConfig;
use kim\present\minecoon\database\Migrations;
use kim\present\minecoon\database\Tables;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\island\IslandRepository;
use kim\present\minecoon\tests\GeneratorRunner;
use PHPUnit\Framework\TestCase;

/** Runs the repository on an in-memory SQLite database, synchronously (libdb's direct executor). */
final class IslandRepositoryTest extends TestCase{
    private Database $db;
    private IslandRepository $repository;

    protected function setUp() : void{
        $this->db = Database::createDirect(DatabaseConfig::sqlite(":memory:"));
        $tables = new Tables();
        $this->repository = new IslandRepository($this->db, $tables);
        self::await($this->db->migrate(Migrations::OWNER, Migrations::steps($tables)));
    }

    protected function tearDown() : void{
        $this->db->close();
    }

    public function testMigrationsAreIdempotent() : void{
        $tables = new Tables();
        self::assertSame(1, self::await($this->db->migrate(Migrations::OWNER, Migrations::steps($tables))));
    }

    public function testUnknownOwnerHasNoIsland() : void{
        self::assertNull(self::await($this->repository->load("nobody")));
    }

    public function testSaveAndLoad() : void{
        $island = self::await($this->repository->create("owner-a"));
        self::assertInstanceOf(Island::class, $island);
        $island->set("coin", BigNumber::of(1.5, 300));
        $island->add("oak_log", 12);
        $island->setNodeLevel("clearing", 1);
        $island->setNodeLevel("oak_speed", 3);
        $island->setFacility("lumber_oak", new FacilityState(2, 4));
        self::assertTrue($island->isDirty());

        self::await($this->repository->save([$island]));
        self::assertFalse($island->isDirty());

        $loaded = self::await($this->repository->load("owner-a"));
        self::assertInstanceOf(Island::class, $loaded);
        self::assertSame($island->getId(), $loaded->getId());
        self::assertTrue($loaded->get("coin")->equals(BigNumber::of(1.5, 300)));
        self::assertTrue($loaded->get("oak_log")->equals(12));
        self::assertSame(["clearing" => 1, "oak_speed" => 3], $loaded->getNodes());
        self::assertEquals(new FacilityState(2, 4), $loaded->getFacility("lumber_oak"));
        self::assertFalse($loaded->isDirty());
    }

    public function testSaveRemovesDroppedRows() : void{
        $island = self::await($this->repository->create("owner-b"));
        self::assertInstanceOf(Island::class, $island);
        $island->add("coin", 10);
        $island->setNodeLevel("clearing", 1);
        self::await($this->repository->save([$island]));

        $island->set("coin", BigNumber::zero());
        $island->setNodeLevel("clearing", 0);
        self::await($this->repository->save([$island]));

        $loaded = self::await($this->repository->load("owner-b"));
        self::assertInstanceOf(Island::class, $loaded);
        self::assertSame([], $loaded->getWallet());
        self::assertSame([], $loaded->getNodes());
    }

    public function testIslandsAreSeparate() : void{
        $a = self::await($this->repository->create("owner-c"));
        $b = self::await($this->repository->create("owner-d"));
        self::assertInstanceOf(Island::class, $a);
        self::assertInstanceOf(Island::class, $b);
        $a->add("coin", 1);
        $b->add("coin", 2);
        self::await($this->repository->save([$a, $b]));

        $loadedA = self::await($this->repository->load("owner-c"));
        $loadedB = self::await($this->repository->load("owner-d"));
        self::assertInstanceOf(Island::class, $loadedA);
        self::assertInstanceOf(Island::class, $loadedB);
        self::assertTrue($loadedA->get("coin")->equals(1));
        self::assertTrue($loadedB->get("coin")->equals(2));
    }

    /** @param Generator<mixed, mixed, mixed, mixed> $generator */
    private static function await(Generator $generator) : mixed{
        return GeneratorRunner::await($generator);
    }
}
