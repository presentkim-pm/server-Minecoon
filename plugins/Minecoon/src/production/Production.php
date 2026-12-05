<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\bignumber\BigNumber;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\FacilityState;
use kim\present\minecoon\island\Island;

use function max;

/**
 * The production of the islands: what the facilities make, buying facilities and selling the storage.
 *
 * The production of a facility kind is `base × count × (1 + levelBonus × (level - 1)) × (1 + ΣA) × ΠM` resources a
 * second, A and M coming from the {@link ProductionModifier}.
 */
final readonly class Production{
    public function __construct(
        private ProductionConfig $config,
        private ProductionModifier $modifier = new NoModifier()
    ){}

    public function getConfig() : ProductionConfig{
        return $this->config;
    }

    /** Gives a new island its starting facilities. */
    public function initialize(Island $island) : void{
        foreach($this->config->facilities as $facility){
            if($facility->start > 0 && $island->getFacility($facility->id)->count === 0){
                $island->setFacility($facility->id, new FacilityState($facility->start, 1));
            }
        }
    }

    /** Resources a second the facilities of the kind make on the island. */
    public function getRate(Island $island, FacilityDefinition $facility) : BigNumber{
        $state = $island->getFacility($facility->id);
        if($state->count <= 0){
            return BigNumber::zero();
        }
        $level = 1.0 + $facility->levelBonus * max(0, $state->level - 1);
        $bonus = (1.0 + $this->modifier->getAdditive($island, $facility)) * $this->modifier->getMultiplier($island, $facility);
        return BigNumber::of($facility->base * $level * $bonus)->multiply($state->count);
    }

    /**
     * Resources a second of every resource the island makes.
     *
     * @return array<string, BigNumber> resource id => rate, without the resources it does not make
     */
    public function getRates(Island $island) : array{
        $rates = [];
        foreach($this->config->facilities as $facility){
            $rate = $this->getRate($island, $facility);
            if(!$rate->isZero()){
                $rates[$facility->resource] = ($rates[$facility->resource] ?? BigNumber::zero())->add($rate);
            }
        }
        return $rates;
    }

    /** Adds what the facilities make in the given seconds to the storage of the island. */
    public function produce(Island $island, float $seconds) : void{
        foreach($this->getRates($island) as $resource => $rate){
            $island->add(Currencies::resource($resource), $rate->multiply($seconds));
        }
    }

    /**
     * Adds resources to the storage of the island.
     *
     * @param array<string, BigNumber> $resources resource id => amount
     */
    public function addResources(Island $island, array $resources) : void{
        foreach($resources as $resource => $amount){
            $island->add(Currencies::resource($resource), $amount);
        }
    }

    /** Adds what a player gets for breaking a block of the resource. */
    public function harvest(Island $island, ResourceDefinition $resource) : void{
        if($this->config->harvestAmount > 0){
            $island->add(Currencies::resource($resource->id), $this->config->harvestAmount);
        }
    }

    public function isUnlocked(Island $island, FacilityDefinition $facility) : bool{
        return $facility->unlock === "" || $island->getNodeLevel($facility->unlock) > 0;
    }

    /** Coins for the next facility of the kind: `cost × costGrowth^count`. */
    public function getNextCost(Island $island, FacilityDefinition $facility) : BigNumber{
        $count = $island->getFacility($facility->id)->count;
        return Currencies::price(BigNumber::of($facility->cost)->multiply(BigNumber::of($facility->costGrowth)->pow($count)));
    }

    public function buy(Island $island, string $facilityId) : BuyResult{
        $facility = $this->config->facilities[$facilityId] ?? null;
        if($facility === null){
            return BuyResult::UNKNOWN;
        }
        if(!$this->isUnlocked($island, $facility)){
            return BuyResult::LOCKED;
        }
        if(!$island->spend(Currencies::COIN, $this->getNextCost($island, $facility))){
            return BuyResult::NOT_ENOUGH;
        }
        $state = $island->getFacility($facility->id);
        $island->setFacility($facility->id, new FacilityState($state->count + 1, $state->level));
        return BuyResult::BOUGHT;
    }

    /**
     * Sells every resource of the storage that has a price.
     *
     * @return BigNumber the coins earned
     */
    public function sellAll(Island $island) : BigNumber{
        $earned = BigNumber::zero();
        foreach($this->config->resources as $resource){
            $key = Currencies::resource($resource->id);
            $amount = $island->get($key);
            if($amount->isZero() || $resource->price <= 0.0){
                continue;
            }
            $earned = $earned->add($amount->multiply($resource->price * $this->modifier->getPriceMultiplier($island, $resource)));
            $island->set($key, BigNumber::zero());
        }
        if(!$earned->isZero()){
            $island->add(Currencies::COIN, $earned);
            $island->add(Currencies::EARNED, $earned);
            $island->add(Currencies::EARNED_TOTAL, $earned);
        }
        return $earned;
    }
}
