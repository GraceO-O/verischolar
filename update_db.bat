@echo off
setlocal
cd /d "%~dp0"

set "PHP_BIN=php"
where php >nul 2>&1
if errorlevel 1 (
    if exist "C:\xampp\php\php.exe" (
        set "PHP_BIN=C:\xampp\php\php.exe"
    ) else (
        echo ERROR: PHP was not found in PATH or C:\xampp\php\php.exe.
        pause
        exit /b 1
    )
)

"%PHP_BIN%" "%~dp0scripts\update_db.php"
echo.
pause
