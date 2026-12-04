<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/PresentKim
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\bignumber;

use DivisionByZeroError;
use InvalidArgumentException;
use Stringable;

use function abs;
use function count;
use function floor;
use function intdiv;
use function is_finite;
use function is_float;
use function is_int;
use function log10;
use function number_format;
use function preg_match;
use function round;
use function rtrim;
use function str_contains;
use function var_export;

/**
 * An immutable number stored as `mantissa × 10^exponent`.
 *
 * The mantissa is a float with `1 <= |mantissa| < 10` (or exactly 0 for zero), the exponent is an int. That keeps
 * about 15 significant digits, which is what an incremental game needs, while the range goes far beyond the
 * PHP integer (about 9.2e18) and the float (about 1.8e308) range.
 */
final class BigNumber implements Stringable{
    /** Exponent difference beyond which the smaller operand of an addition no longer changes the result. */
    private const int PRECISION_DIGITS = 17;

    /** Suffixes used by {@link format()} by default: one per power of 1000. */
    public const array DEFAULT_SUFFIXES = ["", "K", "M", "B", "T"];

    private static ?self $zero = null;
    private static ?self $one = null;

    private function __construct(
        private readonly float $mantissa,
        private readonly int $exponent
    ){}

    public static function zero() : self{
        return self::$zero ??= new self(0.0, 0);
    }

    public static function one() : self{
        return self::$one ??= new self(1.0, 0);
    }

    /** Creates a number from `mantissa × 10^exponent`. The mantissa does not need to be normalized. */
    public static function of(float|int $mantissa, int $exponent = 0) : self{
        return self::normalize((float) $mantissa, $exponent);
    }

    /** Accepts a BigNumber, an int, a float or a string in the format of {@link parse()}. */
    public static function from(self|int|float|string $value) : self{
        return match(true){
            $value instanceof self => $value,
            is_int($value), is_float($value) => self::normalize((float) $value, 0),
            default => self::parse($value)
        };
    }

    /**
     * Parses `123`, `-4.5`, `1.5e300`, `2E-3` (the format of {@link __toString()}).
     *
     * @throws InvalidArgumentException if the string is not a number
     */
    public static function parse(string $value) : self{
        if(preg_match('/^\s*([+-]?(?:\d+(?:\.\d*)?|\.\d+))(?:[eE]([+-]?\d+))?\s*$/', $value, $matches) !== 1){
            throw new InvalidArgumentException("\"$value\" is not a number");
        }
        // an unmatched trailing group is left out of $matches
        $exponent = isset($matches[2]) ? (int) $matches[2] : 0;
        return self::normalize((float) $matches[1], $exponent);
    }

    private static function normalize(float $mantissa, int $exponent) : self{
        if(!is_finite($mantissa)){
            throw new InvalidArgumentException("Mantissa must be finite, got " . var_export($mantissa, true));
        }
        if($mantissa === 0.0){
            return self::zero();
        }
        $shift = (int) floor(log10(abs($mantissa)));
        if($shift !== 0){
            // two steps keep 10^shift inside the float range for subnormal and huge mantissas
            $half = intdiv($shift, 2);
            $mantissa = $mantissa / (10.0 ** $half) / (10.0 ** ($shift - $half));
            $exponent += $shift;
        }
        // log10 rounding can leave the mantissa just outside [1, 10)
        if(abs($mantissa) >= 10.0){
            $mantissa /= 10.0;
            ++$exponent;
        }elseif(abs($mantissa) < 1.0){
            $mantissa *= 10.0;
            --$exponent;
        }
        return new self($mantissa, $exponent);
    }

    public function getMantissa() : float{
        return $this->mantissa;
    }

    public function getExponent() : int{
        return $this->exponent;
    }

    public function isZero() : bool{
        return $this->mantissa === 0.0;
    }

    public function isNegative() : bool{
        return $this->mantissa < 0.0;
    }

    /** -1, 0 or 1 */
    public function sign() : int{
        return $this->mantissa <=> 0.0;
    }

    public function negate() : self{
        return $this->isZero() ? $this : new self(-$this->mantissa, $this->exponent);
    }

    public function abs() : self{
        return $this->isNegative() ? $this->negate() : $this;
    }

    public function add(self|int|float|string $other) : self{
        $other = self::from($other);
        if($other->isZero()){
            return $this;
        }
        if($this->isZero()){
            return $other;
        }
        [$big, $small] = $this->exponent >= $other->exponent ? [$this, $other] : [$other, $this];
        $diff = $big->exponent - $small->exponent;
        if($diff > self::PRECISION_DIGITS){
            return $big;
        }
        return self::normalize($big->mantissa + $small->mantissa / (10.0 ** $diff), $big->exponent);
    }

    public function subtract(self|int|float|string $other) : self{
        return $this->add(self::from($other)->negate());
    }

    public function multiply(self|int|float|string $other) : self{
        $other = self::from($other);
        if($this->isZero() || $other->isZero()){
            return self::zero();
        }
        return self::normalize($this->mantissa * $other->mantissa, $this->exponent + $other->exponent);
    }

    /** @throws DivisionByZeroError */
    public function divide(self|int|float|string $other) : self{
        $other = self::from($other);
        if($other->isZero()){
            throw new DivisionByZeroError("Division by zero");
        }
        if($this->isZero()){
            return self::zero();
        }
        return self::normalize($this->mantissa / $other->mantissa, $this->exponent - $other->exponent);
    }

    /**
     * Raises the number to a power. A negative number only accepts an integer power.
     *
     * @throws InvalidArgumentException for a negative number and a fractional power, or zero and a negative power
     */
    public function pow(float|int $power) : self{
        if((float) $power === 0.0){
            return self::one();
        }
        if($this->isZero()){
            if($power < 0){
                throw new InvalidArgumentException("Zero cannot be raised to a negative power");
            }
            return self::zero();
        }
        $negative = false;
        if($this->isNegative()){
            if(floor((float) $power) !== (float) $power){
                throw new InvalidArgumentException("A negative number cannot be raised to a fractional power");
            }
            $negative = ((int) $power) % 2 !== 0;
        }
        $log = ($this->exponent + log10(abs($this->mantissa))) * $power;
        $exponent = floor($log);
        $result = self::normalize(10.0 ** ($log - $exponent), (int) $exponent);
        return $negative ? $result->negate() : $result;
    }

    /** log10 of the absolute value, as a float. Zero has none. */
    public function log10() : float{
        if($this->isZero()){
            throw new InvalidArgumentException("log10 of zero");
        }
        return $this->exponent + log10(abs($this->mantissa));
    }

    /** -1, 0 or 1, like the spaceship operator. */
    public function compare(self|int|float|string $other) : int{
        $other = self::from($other);
        $sign = $this->sign();
        if($sign !== $other->sign()){
            return $sign <=> $other->sign();
        }
        if($sign === 0){
            return 0;
        }
        $result = $this->exponent !== $other->exponent
            ? $this->exponent <=> $other->exponent
            : abs($this->mantissa) <=> abs($other->mantissa);
        return $sign > 0 ? $result : -$result;
    }

    public function equals(self|int|float|string $other) : bool{
        return $this->compare($other) === 0;
    }

    public function greaterThan(self|int|float|string $other) : bool{
        return $this->compare($other) > 0;
    }

    public function greaterThanOrEqual(self|int|float|string $other) : bool{
        return $this->compare($other) >= 0;
    }

    public function lessThan(self|int|float|string $other) : bool{
        return $this->compare($other) < 0;
    }

    public function lessThanOrEqual(self|int|float|string $other) : bool{
        return $this->compare($other) <= 0;
    }

    public static function max(self $first, self ...$others) : self{
        foreach($others as $other){
            if($other->greaterThan($first)){
                $first = $other;
            }
        }
        return $first;
    }

    public static function min(self $first, self ...$others) : self{
        foreach($others as $other){
            if($other->lessThan($first)){
                $first = $other;
            }
        }
        return $first;
    }

    /** Drops the fraction (toward negative infinity). Numbers of 1e17 and more have no fraction left to drop. */
    public function floor() : self{
        if($this->exponent >= self::PRECISION_DIGITS || $this->isZero()){
            return $this;
        }
        if($this->exponent < 0){
            return $this->isNegative() ? self::of(-1) : self::zero();
        }
        return self::normalize(floor($this->mantissa * (10.0 ** $this->exponent)), 0);
    }

    /** The value as a float: INF or -INF when it is beyond the float range, 0.0 when it is too small. */
    public function toFloat() : float{
        if($this->exponent > 308){
            return $this->isNegative() ? -INF : INF;
        }
        if($this->exponent < -323){
            return 0.0;
        }
        return $this->mantissa * (10.0 ** $this->exponent);
    }

    /**
     * Storage format: `<mantissa>e<exponent>`, e.g. `1.5e300` or `0` for zero. {@link parse()} reads it back to the
     * same value (the mantissa is written with the shortest representation that round-trips).
     */
    public function __toString() : string{
        if($this->isZero()){
            return "0";
        }
        $mantissa = var_export($this->mantissa, true);
        if(str_contains($mantissa, "E") || str_contains($mantissa, "e")){
            // cannot happen for 1 <= |m| < 10, but never emit two exponents
            $mantissa = number_format($this->mantissa, self::PRECISION_DIGITS - 1, ".", "");
        }
        return $mantissa . "e" . $this->exponent;
    }

    /**
     * Short display format: `0.05`, `999`, `1.23K`, `4.56M`, `7.89B`, and `1.23e15` beyond the last suffix.
     *
     * @param int           $decimals digits after the point (trailing zeros are removed)
     * @param list<string>  $suffixes one suffix per power of 1000, starting with "" for 10^0
     */
    public function format(int $decimals = 2, array $suffixes = self::DEFAULT_SUFFIXES) : string{
        if($this->isZero()){
            return "0";
        }
        if($this->exponent < 0){
            $text = self::trimZeros(number_format($this->toFloat(), $decimals, ".", ""));
            return $text === "-0" ? "0" : $text;
        }
        $group = intdiv($this->exponent, 3);
        if($group >= count($suffixes)){
            // round the mantissa first: 9.999e15 must not print as 10.00e15
            $rounded = self::of(round($this->mantissa, $decimals), $this->exponent);
            return self::trimZeros(number_format($rounded->mantissa, $decimals, ".", "")) . "e" . $rounded->exponent;
        }
        $value = $this->mantissa * (10.0 ** ($this->exponent - $group * 3));
        $text = self::trimZeros(number_format($value, $decimals, ".", ""));
        if(abs((float) $text) >= 1000.0){
            // 999.999K rounds up to 1000K: use the next suffix
            return self::of(round($value, $decimals), $group * 3)->format($decimals, $suffixes);
        }
        return $text . $suffixes[$group];
    }

    private static function trimZeros(string $number) : string{
        return str_contains($number, ".") ? rtrim(rtrim($number, "0"), ".") : $number;
    }
}
