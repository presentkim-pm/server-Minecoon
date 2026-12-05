<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\tutorial;

use kim\present\minecoon\island\Island;
use kim\present\minecoon\tutorial\Tutorial;
use kim\present\minecoon\tutorial\TutorialStep;
use PHPUnit\Framework\TestCase;

use function array_map;
use function parse_ini_file;

use const INI_SCANNER_RAW;

final class TutorialTest extends TestCase{
    public function testStepsAreReachedInOrder() : void{
        $island = new Island(1, "owner", 0, 0);
        self::assertSame(0, $island->getTutorial());

        self::assertFalse(Tutorial::advance($island, TutorialStep::SOLD), "selling before the island was made is not a step");
        self::assertTrue(Tutorial::advance($island, TutorialStep::CREATED));
        self::assertFalse(Tutorial::advance($island, TutorialStep::CREATED), "a step is reached once");
        self::assertFalse(Tutorial::advance($island, TutorialStep::FACILITY), "steps are not skipped");
        self::assertTrue(Tutorial::advance($island, TutorialStep::SOLD));
        self::assertTrue(Tutorial::advance($island, TutorialStep::FACILITY));
        self::assertTrue(Tutorial::advance($island, TutorialStep::NODE));
        self::assertSame(TutorialStep::last()->value, $island->getTutorial());
    }

    public function testFinishedIslandHasNoStepLeft() : void{
        $island = new Island(1, "owner", 0, 0, tutorial: TutorialStep::last()->value);
        foreach(TutorialStep::cases() as $step){
            self::assertFalse(Tutorial::advance($island, $step));
        }
    }

    public function testEveryStepHasItsMessages() : void{
        foreach(["kor", "eng"] as $language){
            $messages = parse_ini_file(__DIR__ . "/../../resources/locale/$language.ini", false, INI_SCANNER_RAW);
            self::assertIsArray($messages);
            foreach(["welcome", ...array_map(static fn(TutorialStep $step) : string => $step->key(), TutorialStep::cases())] as $key){
                foreach(["title", "subtitle", "message"] as $part){
                    self::assertArrayHasKey("tutorial.$key.$part", $messages, "$language: tutorial.$key.$part");
                }
            }
        }
    }
}
