@echo off
REM Starts the Minecoon server
TITLE Minecoon
cd /d %~dp0

if not exist bin\php\php.exe (
	echo PHP not found at %~dp0bin\php: extract the whole zip again
	pause
	exit 1
)
set PHPRC=""

REM pause on a non-zero exit code so that the error stays readable
bin\php\php.exe PocketMine-MP.phar %* || pause
