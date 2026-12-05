<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use kim\present\bignumber\BigNumber;

/**
 * One island: a save of the game. Currencies, resources, nodes and facilities belong to the island, not to a player.
 *
 * Changes are kept in memory while the island is open and written to the database by {@link IslandRepository::save()}.
 */
final class Island{
    /** @var array<string, BigNumber> currency or resource id => amount */
    private array $wallet = [];
    /** @var array<string, int> node id => level */
    private array $nodes = [];
    /** @var array<string, FacilityState> facility id => state */
    private array $facilities = [];
    /** @var array<string, IslandMember> uuid => member */
    private array $members = [];
    private bool $dirty = false;

    public function __construct(
        private readonly int $id,
        private readonly string $owner,
        private readonly int $createdAt,
        private int $savedAt,
        private int $prestige = 0,
        private string $ownerName = "",
        private bool $public = false,
        private int $tutorial = 0
    ){}

    /** Whether anyone may visit the island while it is open */
    public function isPublic() : bool{
        return $this->public;
    }

    public function setPublic(bool $public) : void{
        $this->public = $public;
        $this->dirty = true;
    }

    /** @return array<string, IslandMember> uuid => member */
    public function getMembers() : array{
        return $this->members;
    }

    public function getMember(string $player) : ?IslandMember{
        return $this->members[$player] ?? null;
    }

    public function setMember(IslandMember $member) : void{
        $this->members[$member->player] = $member;
        $this->dirty = true;
    }

    public function removeMember(string $player) : void{
        unset($this->members[$player]);
        $this->dirty = true;
    }

    /** The role of the player (uuid) on the island: the owner, a stored member or manager, or a visitor */
    public function getRole(string $player) : IslandRole{
        if($player === $this->owner){
            return IslandRole::OWNER;
        }
        return $this->members[$player]->role ?? IslandRole::VISITOR;
    }

    /** Name of the owner the last time they opened the island, for the ranking. Empty before that. */
    public function getOwnerName() : string{
        return $this->ownerName;
    }

    public function setOwnerName(string $name) : void{
        if($this->ownerName !== $name){
            $this->ownerName = $name;
            $this->dirty = true;
        }
    }

    public function getId() : int{
        return $this->id;
    }

    /** uuid of the owner */
    public function getOwner() : string{
        return $this->owner;
    }

    public function getCreatedAt() : int{
        return $this->createdAt;
    }

    /** Unix time of the last save. */
    public function getSavedAt() : int{
        return $this->savedAt;
    }

    /** The last tutorial step the owner reached (TutorialStep value), 0 before the first */
    public function getTutorial() : int{
        return $this->tutorial;
    }

    public function setTutorial(int $tutorial) : void{
        $this->tutorial = $tutorial;
        $this->dirty = true;
    }

    /** Rebirths of the island */
    public function getPrestige() : int{
        return $this->prestige;
    }

    public function setPrestige(int $prestige) : void{
        $this->prestige = $prestige;
        $this->dirty = true;
    }

    public function get(string $currency) : BigNumber{
        return $this->wallet[$currency] ?? BigNumber::zero();
    }

    /** @return array<string, BigNumber> */
    public function getWallet() : array{
        return $this->wallet;
    }

    public function set(string $currency, BigNumber $amount) : void{
        if($amount->isZero()){
            unset($this->wallet[$currency]);
        }else{
            $this->wallet[$currency] = $amount;
        }
        $this->dirty = true;
    }

    public function add(string $currency, BigNumber|int|float $amount) : void{
        $this->set($currency, $this->get($currency)->add($amount));
    }

    /** Takes the amount if the island has it. */
    public function spend(string $currency, BigNumber $amount) : bool{
        $current = $this->get($currency);
        if($current->lessThan($amount)){
            return false;
        }
        $this->set($currency, $current->subtract($amount));
        return true;
    }

    public function getNodeLevel(string $node) : int{
        return $this->nodes[$node] ?? 0;
    }

    /** @return array<string, int> */
    public function getNodes() : array{
        return $this->nodes;
    }

    public function setNodeLevel(string $node, int $level) : void{
        if($level <= 0){
            unset($this->nodes[$node]);
        }else{
            $this->nodes[$node] = $level;
        }
        $this->dirty = true;
    }

    public function getFacility(string $facility) : FacilityState{
        return $this->facilities[$facility] ?? new FacilityState(0, 1);
    }

    /** @return array<string, FacilityState> */
    public function getFacilities() : array{
        return $this->facilities;
    }

    public function setFacility(string $facility, FacilityState $state) : void{
        if($state->count <= 0){
            unset($this->facilities[$facility]);
        }else{
            $this->facilities[$facility] = $state;
        }
        $this->dirty = true;
    }

    /** Whether something changed since the last save. */
    public function isDirty() : bool{
        return $this->dirty;
    }

    public function markDirty() : void{
        $this->dirty = true;
    }

    public function markSaved(int $savedAt) : void{
        $this->savedAt = $savedAt;
        $this->dirty = false;
    }
}
