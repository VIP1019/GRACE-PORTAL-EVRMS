@echo off
cd /d "%~dp0"
echo Starting XAMPP MySQL (if not already running)...
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I /N "mysqld.exe">NUL
if "%ERRORLEVEL%" NEQ "0" (
    start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini"
    timeout /t 3 /nobreak >NUL
)
echo Starting EVRMS PHP Server at http://localhost:8000 (close this window to stop)
start "" http://localhost:8000
"C:\xampp\php\php.exe" -S localhost:8000 -t public
