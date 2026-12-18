@echo off
chcp 65001 >nul
rem Double-clique sur ce fichier pour installer et lancer Bataille Navale.
rem Il appelle scripts\lancer-windows.ps1 (tout est expliqué dedans).
rem Options : LANCER.bat -Reinitialiser   (recrée la base de démo)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\lancer-windows.ps1" %*
echo.
pause
