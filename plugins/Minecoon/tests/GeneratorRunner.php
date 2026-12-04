<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests;

use Closure;
use Generator;
use PHPUnit\Framework\Assert;
use SOFe\AwaitGenerator\Await;
use Throwable;

/** Runs await-generator code in tests (the same helper as libdb's tests). */
final class GeneratorRunner{
    private function __construct(){}

    /**
     * Runs the generator to its end and returns its result, or throws what it threw.
     *
     * @param Generator<mixed, mixed, mixed, mixed> $generator
     */
    public static function await(Generator $generator) : mixed{
        [$done, $result, $error] = self::start($generator);
        if(!$done()){
            Assert::fail("The generator did not finish synchronously");
        }
        $thrown = $error();
        if($thrown !== null){
            throw $thrown;
        }
        return $result();
    }

    /**
     * @param Generator<mixed, mixed, mixed, mixed> $generator
     *
     * @return array{Closure() : bool, Closure() : mixed, Closure() : ?Throwable} finished, result, error
     */
    public static function start(Generator $generator) : array{
        $done = false;
        $result = null;
        $error = null;
        Await::g2c((static function() use ($generator, &$done, &$result, &$error) : Generator{
            try{
                $result = yield from $generator;
            }catch(Throwable $e){
                $error = $e;
            }
            $done = true;
        })());
        return [
            static function() use (&$done) : bool{
                return $done;
            },
            static function() use (&$result) : mixed{
                return $result;
            },
            static function() use (&$error) : ?Throwable{
                return $error;
            }
        ];
    }
}
