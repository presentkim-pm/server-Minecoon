<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use Generator;
use InvalidArgumentException;
use kim\present\bignumber\BigNumber;
use kim\present\libdb\Database;
use kim\present\libdb\query\InsertRow;
use kim\present\libdb\Transaction;
use kim\present\minecoon\database\Tables;

use function array_values;
use function round;
use function sprintf;
use function time;

/** Reads and writes islands. Every method is an await-generator generator. */
final readonly class IslandRepository{
    public function __construct(
        private Database $database,
        private Tables $tables
    ){}

    /**
     * Loads the island of the owner, or null if they have none.
     *
     * @return Generator<mixed, mixed, mixed, Island|null>
     */
    public function load(string $owner) : Generator{
        $t = $this->tables;
        $row = yield from $this->database->select($t->islands)->where($t->islands->owner->eq($owner))->fetchOne();
        if($row === null){
            return null;
        }
        $island = new Island(
            $row->get($t->islands->id),
            $row->get($t->islands->owner),
            $row->get($t->islands->createdAt),
            $row->get($t->islands->savedAt),
            $row->get($t->islands->prestige),
            $row->get($t->islands->ownerName),
            $row->get($t->islands->public),
            $row->get($t->islands->tutorial)
        );
        $id = $island->getId();

        foreach(yield from $this->database->select($t->wallets)->where($t->wallets->islandId->eq($id))->fetchAll() as $wallet){
            try{
                $island->set($wallet->get($t->wallets->currency), BigNumber::parse($wallet->get($t->wallets->value)));
            }catch(InvalidArgumentException){
                // a broken value is dropped rather than stopping the island from opening
            }
        }
        foreach(yield from $this->database->select($t->nodes)->where($t->nodes->islandId->eq($id))->fetchAll() as $node){
            $island->setNodeLevel($node->get($t->nodes->node), $node->get($t->nodes->level));
        }
        foreach(yield from $this->database->select($t->facilities)->where($t->facilities->islandId->eq($id))->fetchAll() as $facility){
            $island->setFacility(
                $facility->get($t->facilities->facility),
                new FacilityState($facility->get($t->facilities->count), $facility->get($t->facilities->level))
            );
        }
        foreach(yield from $this->database->select($t->members)->where($t->members->islandId->eq($id))->fetchAll() as $member){
            $island->setMember(new IslandMember(
                $member->get($t->members->player),
                $member->get($t->members->name),
                $member->get($t->members->role),
                $member->get($t->members->addedAt)
            ));
        }
        $island->markSaved($island->getSavedAt());
        return $island;
    }

    /**
     * Creates a new, empty island for the owner.
     *
     * @return Generator<mixed, mixed, mixed, Island>
     */
    public function create(string $owner) : Generator{
        $t = $this->tables->islands;
        $now = time();
        $id = yield from $this->database->insert($t)
            ->set($t->owner, $owner)
            ->set($t->createdAt, $now)
            ->set($t->savedAt, $now)
            ->set($t->prestige, 0)
            ->set($t->score, 0.0)
            ->set($t->ownerName, "")
            ->set($t->public, false)
            ->set($t->tutorial, 0)
            ->insertId();
        return new Island($id, $owner, $now, $now);
    }

    /**
     * Writes the islands in one transaction, so that a save is never half written.
     *
     * @param list<Island> $islands
     *
     * @return Generator<mixed, mixed, mixed, void>
     */
    public function save(array $islands) : Generator{
        if($islands === []){
            return;
        }
        $now = time();
        yield from $this->database->transaction(function(Transaction $tx) use ($islands, $now) : Generator{
            foreach($islands as $island){
                yield from $this->write($tx, $island, $now);
            }
        });
        foreach($islands as $island){
            $island->markSaved($now);
        }
    }

    /** @return Generator<mixed, mixed, mixed, void> */
    private function write(Transaction $tx, Island $island, int $now) : Generator{
        $t = $this->tables;
        $id = $island->getId();
        yield from $tx->update($t->islands)
            ->set($t->islands->savedAt, $now)
            ->set($t->islands->prestige, $island->getPrestige())
            ->set($t->islands->score, self::score($island))
            ->set($t->islands->ownerName, $island->getOwnerName())
            ->set($t->islands->public, $island->isPublic())
            ->set($t->islands->tutorial, $island->getTutorial())
            ->where($t->islands->id->eq($id))
            ->execute();

        // the rows of an island are few: replacing them is simpler than diffing, and removes what was dropped
        yield from $tx->delete($t->wallets)->where($t->wallets->islandId->eq($id))->execute();
        yield from $tx->batchInsert($t->wallets, self::pairs($island->getWallet()), /** @param array{string, BigNumber} $pair */ static function(InsertRow $row, array $pair) use ($t, $id) : void{
            [$currency, $value] = $pair;
            $row->set($t->wallets->islandId, $id)->set($t->wallets->currency, $currency)->set($t->wallets->value, self::stored($value));
        })->execute();

        yield from $tx->delete($t->nodes)->where($t->nodes->islandId->eq($id))->execute();
        yield from $tx->batchInsert($t->nodes, self::pairs($island->getNodes()), /** @param array{string, int} $pair */ static function(InsertRow $row, array $pair) use ($t, $id) : void{
            [$node, $level] = $pair;
            $row->set($t->nodes->islandId, $id)->set($t->nodes->node, $node)->set($t->nodes->level, $level);
        })->execute();

        yield from $tx->delete($t->members)->where($t->members->islandId->eq($id))->execute();
        yield from $tx->batchInsert($t->members, array_values($island->getMembers()), static function(InsertRow $row, IslandMember $member) use ($t, $id) : void{
            $row->set($t->members->islandId, $id)
                ->set($t->members->player, $member->player)
                ->set($t->members->name, $member->name)
                ->set($t->members->role, $member->role)
                ->set($t->members->addedAt, $member->addedAt);
        })->execute();

        yield from $tx->delete($t->facilities)->where($t->facilities->islandId->eq($id))->execute();
        yield from $tx->batchInsert($t->facilities, self::pairs($island->getFacilities()), /** @param array{string, FacilityState} $pair */ static function(InsertRow $row, array $pair) use ($t, $id) : void{
            [$facility, $state] = $pair;
            $row->set($t->facilities->islandId, $id)
                ->set($t->facilities->facility, $facility)
                ->set($t->facilities->count, $state->count)
                ->set($t->facilities->level, $state->level);
        })->execute();
    }

    /**
     * @template V
     * @param array<string, V> $map
     *
     * @return list<array{string, V}>
     */
    private static function pairs(array $map) : array{
        $pairs = [];
        foreach($map as $key => $value){
            $pairs[] = [(string) $key, $value];
        }
        return $pairs;
    }

    /**
     * The owner (uuid) of the island whose owner had this name when it was last saved, null if there is none. Names
     * are compared as they were saved.
     *
     * @return Generator<mixed, mixed, mixed, string|null>
     */
    public function findOwnerByName(string $name) : Generator{
        $t = $this->tables->islands;
        $row = yield from $this->database->select($t, $t->owner)->where($t->ownerName->eq($name))->fetchOne();
        return $row?->get($t->owner);
    }

    /** log10(1 + coins earned in every run), which keeps the order of the amounts in a plain number column */
    public static function score(Island $island) : float{
        return round($island->get(Currencies::EARNED_TOTAL)->add(1)->log10(), 12);
    }

    /**
     * The text of an amount in the database: 15 significant digits, so that the rounding errors of the float mantissa
     * (1.2300000000000002e5) are not written. {@link BigNumber::parse()} reads it.
     */
    public static function stored(BigNumber $value) : string{
        if($value->isZero()){
            return "0";
        }
        return sprintf("%.15G", $value->getMantissa()) . "e" . $value->getExponent();
    }

    /**
     * The best islands, by the coins earned in every run or by the rebirths.
     *
     * @return Generator<mixed, mixed, mixed, list<RankEntry>>
     */
    public function top(RankingKind $kind, int $limit) : Generator{
        $t = $this->tables->islands;
        $order = match($kind){
            RankingKind::EARNED => [$t->score->desc(), $t->prestige->desc()],
            RankingKind::PRESTIGE => [$t->prestige->desc(), $t->score->desc()]
        };
        $order[] = $t->id; // the older island first on a tie
        $entries = [];
        foreach(yield from $this->database->select($t)->orderBy(...$order)->limit($limit)->fetchAll() as $row){
            $entries[] = new RankEntry(
                $row->get($t->id),
                $row->get($t->owner),
                $row->get($t->ownerName),
                $row->get($t->prestige),
                $row->get($t->score)
            );
        }
        return $entries;
    }
}
