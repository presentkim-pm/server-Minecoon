# big-number

증분형 게임용 불변 큰 수. `가수 × 10^지수`로 저장해 PHP 정수(약 9.2e18)와 float(약 1.8e308) 범위를 넘는 값을 다룹니다.
가수는 `1 <= |m| < 10`인 float라 유효 숫자는 약 15자리입니다.

```php
use kim\present\bignumber\BigNumber;

$coins = BigNumber::of(1234);
$coins = $coins->add("1.5e300")->multiply(2);
$coins->format();          // "3e300", 1234 -> "1.23K"
$stored = (string) $coins; // "3.0e300" (DB 저장 형식)
BigNumber::parse($stored)->equals($coins); // true
```

- 연산: `add`, `subtract`, `multiply`, `divide`, `pow`, `negate`, `abs`, `floor`, `log10`
- 비교: `compare`, `equals`, `greaterThan(OrEqual)`, `lessThan(OrEqual)`, `BigNumber::max/min`
- 표기: `format(decimals, suffixes)`. 기본 접미사는 `K M B T`, 그 뒤는 `1.23e15`

나중에 별도 저장소(Composer 패키지 `presentkim/big-number`)로 옮길 수 있도록 이 폴더만으로 완결되어 있습니다.
