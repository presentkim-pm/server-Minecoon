<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\island;

use Generator;
use kim\present\bignumber\BigNumber;
use kim\present\libdb\Database;
use kim\present\libdb\DatabaseConfig;
use kim\present\libdb\Transaction;
use kim\present\minecoon\database\Migrations;
use kim\present\minecoon\database\Tables;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;
use kim\present\minecoon\island\IslandMember;
use kim\present\minecoon\island\IslandRepository;
use kim\present\minecoon\island\IslandRole;
use kim\present\minecoon\island\RankEntry;
use kim\present\minecoon\island\RankingKind;
use kim\present\minecoon\tests\GeneratorRunner;
use kim\present\minecoon\tutorial\TutorialStep;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function array_map;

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
        self::assertSame(6, self::await($this->db->migrate(Migrations::OWNER, Migrations::steps($tables))));
    }

    public function testRankingColumnsAreAddedToAnOldDatabase() : void{
        $db = Database::createDirect(DatabaseConfig::sqlite(":memory:"));
        try{
            $tables = new Tables();
            // a database at version 1 from before the ranking columns: its step 1 made the islands table without them
            self::await($db->migrate(Migrations::OWNER, [1 => static function(Transaction $tx) use ($tables) : Generator{
                yield from $tx->createMissing($tables->wallets, $tables->nodes, $tables->facilities);
                yield from $tx->raw("CREATE TABLE islands (id INTEGER PRIMARY KEY AUTOINCREMENT, owner VARCHAR(36) NOT NULL UNIQUE, "
                    . "created_at BIGINT NOT NULL, saved_at BIGINT NOT NULL, prestige INTEGER NOT NULL DEFAULT 0)")->run();
                yield from $tx->raw("INSERT INTO islands (owner, created_at, saved_at) VALUES ('old', 1, 1)")->run();
            }]));
            self::assertSame(6, self::await($db->migrate(Migrations::OWNER, Migrations::steps($tables))));

            $old = self::await((new IslandRepository($db, $tables))->load("old"));
            self::assertInstanceOf(Island::class, $old);
            self::assertSame("", $old->getOwnerName());
            self::assertFalse($old->isPublic());
            self::assertSame(TutorialStep::last()->value, $old->getTutorial(), "an old island skips the tutorial");

            $new = self::await((new IslandRepository($db, $tables))->create("new"));
            self::assertInstanceOf(Island::class, $new);
            self::assertSame(0, $new->getTutorial(), "a new island starts it");
        }finally{
            $db->close();
        }
    }

    public function testRanking() : void{
        $islands = [];
        foreach(["a" => [5000, 0], "b" => [20, 2], "c" => [0, 0], "d" => [1.5e300, 1]] as $owner => [$earned, $prestige]){
            $island = self::await($this->repository->create($owner));
            self::assertInstanceOf(Island::class, $island);
            $island->add(Currencies::EARNED_TOTAL, $earned);
            $island->setPrestige($prestige);
            $island->setOwnerName("player-$owner");
            $islands[] = $island;
        }
        self::await($this->repository->save($islands));

        $earned = $this->top(RankingKind::EARNED, 3);
        self::assertSame(["player-d", "player-a", "player-b"], array_map(static fn(RankEntry $e) : string => $e->ownerName, $earned));
        self::assertEqualsWithDelta(1.5e300, $earned[0]->getEarned()->toFloat(), 1e290);
        self::assertEqualsWithDelta(5000.0, $earned[1]->getEarned()->toFloat(), 1e-6);

        $prestige = $this->top(RankingKind::PRESTIGE, 10);
        self::assertSame(["player-b", "player-d", "player-a", "player-c"], array_map(static fn(RankEntry $e) : string => $e->ownerName, $prestige));
        self::assertTrue($prestige[3]->getEarned()->isZero());
    }

    /** @return list<RankEntry> */
    private function top(RankingKind $kind, int $limit) : array{
        $entries = [];
        foreach((array) self::await($this->repository->top($kind, $limit)) as $entry){
            self::assertInstanceOf(RankEntry::class, $entry);
            $entries[] = $entry;
        }
        return $entries;
    }

    public function testMembersAndPublic() : void{
        $island = self::await($this->repository->create("owner-m"));
        self::assertInstanceOf(Island::class, $island);
        $island->setOwnerName("Owner");
        $island->setPublic(true);
        $island->setMember(new IslandMember("player-1", "One", IslandRole::MEMBER, 10));
        $island->setMember(new IslandMember("player-2", "Two", IslandRole::MANAGER, 20));
        self::await($this->repository->save([$island]));

        $loaded = self::await($this->repository->load("owner-m"));
        self::assertInstanceOf(Island::class, $loaded);
        self::assertTrue($loaded->isPublic());
        self::assertEquals($island->getMembers(), $loaded->getMembers());
        self::assertSame(IslandRole::OWNER, $loaded->getRole("owner-m"));
        self::assertSame(IslandRole::MANAGER, $loaded->getRole("player-2"));
        self::assertSame(IslandRole::VISITOR, $loaded->getRole("stranger"));
        self::assertSame("owner-m", self::await($this->repository->findOwnerByName("Owner")));
        self::assertNull(self::await($this->repository->findOwnerByName("Nobody")));

        $loaded->removeMember("player-1");
        self::await($this->repository->save([$loaded]));
        $again = self::await($this->repository->load("owner-m"));
        self::assertInstanceOf(Island::class, $again);
        self::assertSame(["player-2"], array_keys($again->getMembers()));
    }

    public function testAmountsAreStoredWithoutFloatNoise() : void{
        self::assertSame("0", IslandRepository::stored(BigNumber::zero()));
        $noisy = BigNumber::of(0.1)->add(0.2)->multiply(1000);
        self::assertSame("3e2", IslandRepository::stored($noisy));
        self::assertSame("1.23e5", IslandRepository::stored(BigNumber::of(123000)));
        self::assertSame("-4.5e-3", IslandRepository::stored(BigNumber::of(-0.0045)));
        self::assertTrue(BigNumber::parse(IslandRepository::stored($noisy))->equals(BigNumber::of(300)));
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
        $island->setTutorial(TutorialStep::SOLD->value);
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
        self::assertSame(TutorialStep::SOLD->value, $loaded->getTutorial());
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
