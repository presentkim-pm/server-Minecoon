# Minecoon (core plugin)

서버팩의 코어 플러그인입니다. 현재(M0)는 기반만 있습니다.

- `config.yml` 로딩과 검증: [config-reader](https://github.com/presentkim-pm/config-reader). 모든 값은 환경 변수(`MINECOON_*`, DB는 `LIBDB_*`)로 덮어쓸 수 있습니다
- DB: [libdb](https://github.com/presentkim-pm/libdb) (SQLite 기본, MySQL 선택). 스키마는 `database/Migrations`의 번호 단계로 관리합니다
- 다국어: [libmultilingual](https://github.com/presentkim-pm/libmultilingual). `resources/locale/eng.ini`, `kor.ini`
- 큰 수: [`libs/big-number`](../../libs/big-number)

빌드 방법은 저장소 [README](../../README.md#빌드)를 보세요.
