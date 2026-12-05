# Minecoon (core plugin)

서버팩의 코어 플러그인입니다. **[PhaseWorld](https://github.com/presentkim-pm/PhaseWorld) 플러그인이 필요합니다.**

## 섬 = 세이브

- 플레이어는 주인으로서 섬 하나를 가집니다. 재화·자원·노드·시설은 플레이어가 아니라 섬에 속합니다.
- `/섬`(`/island`)으로 섬을 엽니다. 처음이면 새 섬을 만들고, 있으면 DB에서 불러옵니다.
- 섬 월드는 PhaseWorld 템플릿(`island.template`, 기본 `minecoon_island`)의 인스턴스입니다. 템플릿은 플러그인이
  데이터 폴더의 `template/`에 청크 없이 만들고, 지형은 `IslandGenerator`가 그때그때 생성합니다(16×16 시작 섬,
  참나무 한 그루, 돌·석탄 광맥).
- 권한: 방문자(구경만), 합동 플레이어(채집·판매·시설 구매·건축), 공동 운영자(+ 섬 열기·노드 구매·초대), 주인.
- 주인과 공동 운영자가 모두 서버를 나가면 저장 후 섬을 닫습니다. 열린 섬은 `autosave-interval`(기본 300초)마다 바뀐 것만 저장하고,
  서버가 꺼질 때 한 트랜잭션으로 모두 저장합니다.
- 아직 섬의 블록 변경은 저장하지 않습니다(다시 열면 시작 섬). 기획의 "청크 저장"은 이후 단계입니다.

## 명령어

| 명령 | 설명 |
|---|---|
| `/섬`, `/섬 이동` | 내 섬으로 이동(열기) |
| `/섬 나가기` | 기본 월드 스폰으로 |
| `/섬 정보` | 섬 번호·코인·구역, 환생 횟수·씨앗, 환생 미리보기 |
| `/섬 판매` | 창고의 자원을 모두 코인으로 판매 |
| `/섬 시설`, `/섬 구매 <시설>` | 시설 목록과 생산량, 시설 구매 |
| `/섬 노드` | 업그레이드 노드 트리(`nodes.yml`) |
| `/섬 씨앗` | 씨앗 트리(`seeds.yml`): 씨앗으로 사고 환생해도 유지 |
| `/섬 초대 <플레이어>`, `/섬 추방 <플레이어>` | 접속한 플레이어를 합동 플레이어로 들이거나 내보냄(주인·공동 운영자) |
| `/섬 승급 <플레이어>`, `/섬 강등 <플레이어>` | 합동 플레이어 ↔ 공동 운영자(주인) |
| `/섬 구성원` | 섬의 구성원과 권한, 공개 여부 |
| `/섬 공개` | 공개 켜기/끄기(주인). 공개 섬은 열려 있는 동안 누구나 방문자로 들어옴 |
| `/섬 방문 <플레이어>`, `/섬 목록` | 다른 섬으로 이동, 열려 있는 공개 섬 목록. 공동 운영자는 닫힌 섬을 열 수 있음 |
| `/섬 순위` | 누적 판매(모든 회차)·환생 순위 상위 5개 |
| `/섬 환생` | 이번 회차 누적 판매가 `prestige.yml`의 `requirement`(기본 1M) 이상이면 회차를 초기화하고 씨앗을 받음(섬 주인만) |

이름·별칭·권한은 `config.yml`의 `command`에서 바꿉니다.

## 구성

- 설정: [config-reader](https://github.com/presentkim-pm/config-reader). 모든 값은 환경 변수(`MINECOON_*`, DB는 `LIBDB_*`)로 덮어쓸 수 있습니다
- DB: [libdb](https://github.com/presentkim-pm/libdb) (SQLite 기본, MySQL 선택). 테이블 `islands`(순위용 `score`·`owner_name` 포함), `wallets`, `nodes`, `facilities`, 스키마는 `database/Migrations`의 번호 단계
- 다국어: [libmultilingual](https://github.com/presentkim-pm/libmultilingual). `resources/locale/eng.ini`, `kor.ini`
- 큰 수: [presentkim/big-number](https://github.com/presentkim-pm/big-number)

빌드 방법은 저장소 [README](../../README.md#빌드)를 보세요.
