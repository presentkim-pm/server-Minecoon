Minecoon {{VERSION}}
====================

[한국어]

증분형 타이쿤 서버팩입니다. 플레이어마다 자기 섬에서 벌목장과 광산을 운영하고, 번 코인으로 업그레이드 노드를
밝혀 가며 환생합니다. 이 zip 하나에 서버를 돌리는 데 필요한 것이 모두 들어 있습니다.

  - PHP 8.4 ({{PHP_TAG}}, pmmp/PHP-Binaries)
  - axolotl-pm/PocketMine-MP {{SERVER_VERSION}} (PocketMine-MP.phar)
  - plugins/: Minecoon, PhaseWorld, Lobby

실행
  리눅스:  ./start.sh      (꺼지면 다시 켜려면 ./start.sh -l)
  윈도우:  start.cmd 더블클릭

  처음 켜면 마인크래프트(베드락) 클라이언트에서 이 컴퓨터의 주소, 포트 19132로 접속합니다.
  같은 컴퓨터라면 127.0.0.1 입니다. 서버 콘솔에서 stop 을 입력하면 저장하고 꺼집니다.

설정
  server.properties                       서버 이름, 포트, 최대 인원 등
  plugin_data/Minecoon/config.yml         자동 저장 간격, 리소스팩, 명령어 이름
  plugin_data/Minecoon/facilities.yml     시설과 자원의 가격
  plugin_data/Minecoon/nodes.yml          업그레이드 노드 트리
  plugin_data/Lobby/config.yml            로비 월드, 접속 시 로비로 보내기, 로비 보호
  (plugin_data 파일은 처음 실행할 때 만들어집니다)

  처음 접속한 플레이어는 로비(공중에 뜬 원형 광장)에서 시작하고, 튜토리얼 안내를 따라 /섬 으로 자기 섬을 만듭니다.
  로비에서는 핫바의 메뉴 아이템(나침반)을 쓰면 메뉴 창이 열립니다. 항목은 config.yml 의 menu 에서 바꿀 수 있습니다.
  로비에서 블록을 부수거나 놓으려면 lobby.build 권한(기본: OP)이 필요합니다.

  섬 데이터는 plugin_data/Minecoon 아래 SQLite DB와 PhaseWorld 월드에 저장됩니다.
  업데이트할 때는 PocketMine-MP.phar, bin/, plugins/ 만 바꾸고 나머지는 그대로 두세요.

[English]

An incremental tycoon server pack. Each player runs a lumber yard and mines on an island of their own, unlocks
upgrade nodes with the coins they earn, and is reborn. This zip holds everything needed to run the server.

Run
  Linux:    ./start.sh      (./start.sh -l restarts the server when it stops)
  Windows:  double-click start.cmd

  Connect from a Minecraft (Bedrock) client to the address of this computer, port 19132 (127.0.0.1 on the same
  computer). Type stop in the server console to save and stop.

Settings
  server.properties, and plugin_data/Minecoon/*.yml once the server has started once.
  To update, replace PocketMine-MP.phar, bin/ and plugins/ and keep the rest.

Licenses
  Minecoon: MIT (LICENSE). PocketMine-MP: LGPL-3.0 (licenses/PocketMine-MP.txt). PHP and its extensions: see the
  license files under bin/. Libraries bundled in the phars: licenses/ inside each phar.

https://github.com/presentkim-pm/server-Minecoon
