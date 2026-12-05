# server-Minecoon

[axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) 5.51+ (PHP 8.4) 기반 증분형 타이쿤 서버팩입니다.
각 플레이어가 자기 섬에서 벌목장과 광산을 운영하고, 번 재화로 업그레이드 노드 트리를 밝혀 가며 환생하는 게임입니다.

An incremental tycoon server pack for axolotl-pm/PocketMine-MP 5.51+ (PHP 8.4). Stock pmmp/PocketMine-MP is not supported.

> 이름(Minecoon)은 가칭입니다. 코드에서 이름이 들어가는 곳은 `plugin.yml`, `composer.json`, 네임스페이스뿐이고,
> DB의 마이그레이션 키는 이름과 무관한 상수(`Migrations::OWNER`)입니다.

## 저장소 구조

```
plugins/<Plugin>/   PocketMine 플러그인. 각자 composer.json · composer.lock · plugin.yml · 테스트를 가진 독립 프로젝트
libs/<library>/     Composer 라이브러리. 플러그인이 path 저장소로 참조하고, 빌드 때 phar에 셰이딩되어 들어감
.github/workflows/  plugins/·libs/ 아래 프로젝트를 자동으로 찾아 테스트하고 플러그인 phar를 빌드
```

| 프로젝트 | 설명 |
|---|---|
| [`plugins/Minecoon`](plugins/Minecoon) | 코어 플러그인: 섬(세이브)·시설 생산과 판매(`facilities.yml`)·업그레이드 노드 트리(`nodes.yml`, 밸런스는 `composer simulate`로 확인)·DB(libdb)·다국어(libmultilingual)·`/섬` 명령(libcommand). [PhaseWorld](https://github.com/presentkim-pm/PhaseWorld) 필요 |
| [`libs/big-number`](libs/big-number) | 가수·지수로 저장하는 큰 수(BigNumber). 생산량·재화 계산과 `1.23K` 표기 |

### 개발 방식

기능은 가능한 한 **혼자서도 배포할 수 있는 플러그인(또는 라이브러리) 단위**로 만들고, 서버팩은 그 플러그인들을 조합해
컨텐츠를 제공합니다. 새 플러그인은 먼저 이 저장소의 `plugins/` 아래에서 개발하고, 형태가 잡히면 별도 저장소로
옮깁니다. 그래서 각 프로젝트는 다른 프로젝트의 파일을 직접 참조하지 않고 Composer 의존성으로만 연결합니다.

## 빌드

필요한 것: PHP 8.4, Composer 2.

```sh
cd plugins/Minecoon
composer install --ignore-platform-req='ext-*'
composer analyse   # PHPStan level 9
composer test      # PHPUnit

# phar 빌드 (presentkim-pm/plugin-template의 빌더 사용)
git clone --depth 1 https://github.com/presentkim-pm/plugin-template ../../.plugin-builder
composer build     # -> ../../.releases/Minecoon_v<version>.phar
```

GitHub Actions:

| 워크플로 | 트리거 | 하는 일 |
|---|---|---|
| `ci.yml` | `main` 푸시, PR | 모든 프로젝트의 PHPStan·PHPUnit, 플러그인 phar 빌드(아티팩트), 실서버 테스트(`tests/server/run.sh`) |
| `release.yml` | 태그 푸시 | 위와 같고, phar를 그 태그의 GitHub 릴리스에 첨부 |

서버팩 zip(PHP 바이너리 + PMMP 포함, 리눅스·윈도우)은 M4에서 추가합니다.

## 라이선스

이 저장소의 코드와 리소스팩은 [MIT](LICENSE)입니다. 번들되는 라이브러리는 각자의 라이선스를 따르며, phar의
`licenses/`에 원문이 들어갑니다.
