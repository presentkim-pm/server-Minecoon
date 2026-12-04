<?php

declare(strict_types=1);

namespace kim\present\bignumber\tests;

use DivisionByZeroError;
use InvalidArgumentException;
use kim\present\bignumber\BigNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BigNumberTest extends TestCase{

    public function testNormalizes() : void{
        $n = BigNumber::of(12345);
        self::assertEqualsWithDelta(1.2345, $n->getMantissa(), 1e-12);
        self::assertSame(4, $n->getExponent());

        $small = BigNumber::of(0.00042);
        self::assertEqualsWithDelta(4.2, $small->getMantissa(), 1e-12);
        self::assertSame(-4, $small->getExponent());

        self::assertTrue(BigNumber::of(0)->isZero());
        self::assertSame(BigNumber::zero(), BigNumber::of(0.0, 1000));
    }

    public function testRejectsNonFinite() : void{
        $this->expectException(InvalidArgumentException::class);
        BigNumber::from(INF);
    }

    public function testArithmetic() : void{
        self::assertTrue(BigNumber::of(2)->add(3)->equals(5));
        self::assertTrue(BigNumber::of(2)->subtract(3)->equals(-1));
        self::assertTrue(BigNumber::of(1.5, 300)->multiply(BigNumber::of(2, 300))->equals(BigNumber::of(3, 600)));
        self::assertTrue(BigNumber::of(3, 600)->divide(BigNumber::of(1.5, 300))->equals(BigNumber::of(2, 300)));
        self::assertTrue(BigNumber::of(5)->subtract(5)->isZero());
    }

    public function testAddIgnoresNegligibleOperand() : void{
        $big = BigNumber::of(1, 100);
        self::assertSame($big, $big->add(1));
    }

    public function testDivisionByZero() : void{
        $this->expectException(DivisionByZeroError::class);
        BigNumber::one()->divide(0);
    }

    public function testPow() : void{
        self::assertTrue(BigNumber::of(10)->pow(400)->equals(BigNumber::of(1, 400)));
        self::assertEqualsWithDelta(8.0, BigNumber::of(2)->pow(3)->toFloat(), 1e-9);
        self::assertEqualsWithDelta(-8.0, BigNumber::of(-2)->pow(3)->toFloat(), 1e-9);
        self::assertEqualsWithDelta(0.5, BigNumber::of(4)->pow(-0.5)->toFloat(), 1e-12);
        self::assertTrue(BigNumber::of(7)->pow(0)->equals(1));
    }

    public function testPowRejectsFractionalPowerOfNegative() : void{
        $this->expectException(InvalidArgumentException::class);
        BigNumber::of(-2)->pow(0.5);
    }

    public function testCompare() : void{
        self::assertTrue(BigNumber::of(1, 20)->greaterThan(BigNumber::of(9, 19)));
        self::assertTrue(BigNumber::of(-1, 20)->lessThan(BigNumber::of(-9, 19)));
        self::assertTrue(BigNumber::of(-1)->lessThan(0));
        self::assertTrue(BigNumber::zero()->equals(0));
        self::assertSame(0, BigNumber::of(2.5)->compare("2.5"));
        self::assertTrue(BigNumber::max(BigNumber::of(1), BigNumber::of(3), BigNumber::of(2))->equals(3));
        self::assertTrue(BigNumber::min(BigNumber::of(1), BigNumber::of(-3), BigNumber::of(2))->equals(-3));
    }

    public function testFloor() : void{
        self::assertTrue(BigNumber::of(12.7)->floor()->equals(12));
        self::assertTrue(BigNumber::of(0.5)->floor()->isZero());
        self::assertTrue(BigNumber::of(-0.5)->floor()->equals(-1));
        self::assertTrue(BigNumber::of(-12.5)->floor()->equals(-13));
        $huge = BigNumber::of(1.5, 40);
        self::assertSame($huge, $huge->floor());
    }

    public function testToFloat() : void{
        self::assertSame(INF, BigNumber::of(1, 400)->toFloat());
        self::assertSame(0.0, BigNumber::of(1, -400)->toFloat());
        self::assertEqualsWithDelta(1234.5, BigNumber::of(1234.5)->toFloat(), 1e-9);
    }

    /** @return iterable<string, array{BigNumber}> */
    public static function roundTripProvider() : iterable{
        yield "zero" => [BigNumber::zero()];
        yield "integer" => [BigNumber::of(123456789)];
        yield "fraction" => [BigNumber::of(0.1)];
        yield "negative" => [BigNumber::of(-4.25, -7)];
        yield "beyond float" => [BigNumber::of(1.2345678901234, 12345)];
        yield "third" => [BigNumber::of(1)->divide(3)];
    }

    #[DataProvider("roundTripProvider")]
    public function testStorageRoundTrip(BigNumber $number) : void{
        $parsed = BigNumber::parse((string) $number);
        self::assertSame($number->getMantissa(), $parsed->getMantissa());
        self::assertSame($number->getExponent(), $parsed->getExponent());
    }

    public function testParse() : void{
        self::assertTrue(BigNumber::parse("1.5e300")->equals(BigNumber::of(1.5, 300)));
        self::assertTrue(BigNumber::parse("-25")->equals(-25));
        self::assertTrue(BigNumber::parse("2E-3")->equals(0.002));
        self::assertTrue(BigNumber::parse(" 42 ")->equals(42));
    }

    public function testParseRejectsGarbage() : void{
        $this->expectException(InvalidArgumentException::class);
        BigNumber::parse("12abc");
    }

    /** @return iterable<string, array{BigNumber, string}> */
    public static function formatProvider() : iterable{
        yield "zero" => [BigNumber::zero(), "0"];
        yield "small" => [BigNumber::of(999), "999"];
        yield "fraction" => [BigNumber::of(12.5), "12.5"];
        yield "thousands" => [BigNumber::of(1234), "1.23K"];
        yield "millions" => [BigNumber::of(4.56, 6), "4.56M"];
        yield "billions" => [BigNumber::of(7.89, 9), "7.89B"];
        yield "trillions" => [BigNumber::of(1, 14), "100T"];
        yield "scientific" => [BigNumber::of(1, 15), "1e15"];
        yield "scientific fraction" => [BigNumber::of(1.234, 300), "1.23e300"];
        yield "rounds into next suffix" => [BigNumber::of(999999), "1M"];
        yield "rounds scientific mantissa" => [BigNumber::of(9.999, 20), "1e21"];
        yield "negative" => [BigNumber::of(-1500), "-1.5K"];
        yield "below one" => [BigNumber::of(0.05), "0.05"];
        yield "too small to show" => [BigNumber::of(-1, -5), "0"];
    }

    #[DataProvider("formatProvider")]
    public function testFormat(BigNumber $number, string $expected) : void{
        self::assertSame($expected, $number->format());
    }
}
