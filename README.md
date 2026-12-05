# server-Minecoon

[axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) 5.51+ (PHP 8.4) 기반 증분형 타이쿤 서버팩입니다.
각 플레이어가 자기 섬에서 벌목장과 광산을 운영하고, 번 재화로 업그레이드 노드 트리를 밝혀 가며 환생하는 게임입니다.

An incremental tycoon server pack for axolotl-pm/PocketMine-MP 5.51+ (PHP 8.4). Stock pmmp/PocketMine-MP is not supported.

> 이름(Minecoon)은 가칭입니다. 코드에서 이름이 들어가는 곳은 `plugin.yml`, `composer.json`, 네임스페이스뿐이고,
> DB의 마이그레이션 키는 이름과 무관한 상수(`Migrations::OWNER`)입니다.

## 저장소 구조

```
plugins/<Plugin>/   PocketMine 플러그인. 각자 composer.json · composer.lock · plugin.yml · 테스트를 가진 독립 프로젝트
libs/<library>/     Composer 라이브러리(지금은 없음). 플러그인이 path 저장소로 참조하고, 빌드 때 phar에 셰이딩되어 들어감.
                    형태가 잡히면 별도 저장소로 옮김(예: presentkim-pm/big-number)
.github/workflows/  plugins/·libs/ 아래 프로젝트를 자동으로 찾아 테스트하고 플러그인 phar를 빌드
pack/               서버팩 zip에 들어가는 파일(common/, linux/, windows/)
tools/              PhaseWorld 빌드, 서버팩 zip 빌드 스크립트
```

| 프로젝트 | 설명 |
|---|---|
| [`plugins/Lobby`](plugins/Lobby) | 공중에 뜬 원형 광장 로비(생성기 `lobby`, `level-type=lobby`): 접속하면 로비 스폰으로 보내고, 블록·피해·배고픔·공허 낙하로부터 보호. 로비에 있는 동안 액션바 안내(`config.yml`). 플러그인 의존성 없음 |
| [`plugins/OreMenu`](plugins/OreMenu) | 메뉴 아이템과 메뉴 창: 모든 월드에서 핫바 칸에 고정된 아이템(버리거나 옮길 수 없음, 기본 월드에서는 손에 고정)을 쓰면 인벤토리 창 메뉴(InvUI)가 열림. 왼쪽 탭을 고르거나 버튼을 누르면 창을 다시 열지 않고 같은 창에서 화면이 바뀜. 탭은 다른 플러그인이 `addTab()`으로 더하고, `config.yml`로 글·명령어 탭도 더할 수 있음. 창은 플러그인 리소스팩(`resources/pack`)이 Bedrock Ore UI 모양으로 그림. 플러그인 의존성 없음 |
| [`plugins/Minecoon`](plugins/Minecoon) | 코어 플러그인: 섬(세이브)·시설 생산과 판매(`facilities.yml`)·업그레이드 노드 트리(`nodes.yml`, 밸런스는 `composer simulate`로 확인)·DB(libdb)·다국어(libmultilingual)·`/섬` 명령(libcommand)·섬 화면 오른쪽 HUD(현재 목표·코인·자원과 초당 생산)·OreMenu 탭(내 섬·시설·구성원·순위·공개 섬·도움말, OreMenu가 있을 때). [PhaseWorld](https://github.com/presentkim-pm/PhaseWorld) 필요 |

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
| `ci.yml` | `main` 푸시, PR | 모든 프로젝트의 PHPStan·PHPUnit, 플러그인 phar 빌드(아티팩트), 실서버 테스트(`tests/server/run.sh`), 서버팩 zip 빌드와 기동 확인 |
| `release.yml` | 태그 푸시 | 위와 같고, 서버팩 zip과 phar를 그 태그의 GitHub 릴리스에 첨부 |

## 서버팩

`Server pack` 잡이 리눅스·윈도우용 zip을 만듭니다(CI 아티팩트 `server-pack`, 태그를 푸시하면 그 릴리스에 첨부).
zip 하나에 PHP 8.4 바이너리(pmmp/PHP-Binaries), axolotl-pm/PocketMine-MP, Minecoon·PhaseWorld phar, 시작 스크립트,
기본 `server.properties`(한국어, 포트 19132)가 들어 있습니다. 서버 운영자용 안내는 [`pack/common/README.txt`](pack/common/README.txt)입니다.

```sh
tools/phaseworld.sh php .releases                  # PhaseWorld phar 빌드
tools/build-pack.sh linux   .releases .packs       # -> .packs/Minecoon-<version>-linux-x64.zip
tools/build-pack.sh windows .releases .packs       # -> .packs/Minecoon-<version>-windows-x64.zip
tests/pack/run.sh .packs/Minecoon-*-linux-x64.zip  # 압축을 풀고 start.sh로 켰다가 끄는 확인
```

## 라이선스

이 저장소의 코드와 리소스팩은 [MIT](LICENSE)입니다. 번들되는 라이브러리는 각자의 라이선스를 따르며, phar의
`licenses/`에 원문이 들어갑니다.
