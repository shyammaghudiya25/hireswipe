@echo off
rem Double-click to run Hireswipe on Windows. MySQL must already be running (XAMPP Control Panel).
cd /d "%~dp0"
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
"%PHP%" -v >nul 2>&1
if errorlevel 1 (
  echo PHP was not found. Install XAMPP from https://www.apachefriends.org and try again.
  pause
  exit /b 1
)
echo Hireswipe is running at http://localhost:8000
echo Keep this window open. Press Ctrl+C to stop.
start "" http://localhost:8000/check.php
"%PHP%" -S localhost:8000
pause
