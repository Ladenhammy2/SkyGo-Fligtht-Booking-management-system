@echo off
rem SkyGo dev stack auto-start — idempotent; safe to re-run.
rem Started at logon by start-skygo.vbs in the Startup folder.
rem Every server is spawned via run-hidden.vbs with NO console:
rem console-attached children die on CTRL_CLOSE (window close or
rem shell teardown), which is what kept shutting Apache down.

set "FLIGHT=C:\xampp\htdocs\flight"
set "HIDE=wscript //nologo %FLIGHT%\run-hidden.vbs"

rem ---- MariaDB :3306 ----
netstat -an | findstr /R /C:":3306 .*LISTENING" >nul && (
    echo [skygo-up] mysql already running
) || (
    echo [skygo-up] starting mysql
    %HIDE% "C:\xampp\mysql\bin\mysqld.exe" "--defaults-file=C:\xampp\mysql\bin\my.ini" "--standalone"
)

rem ---- Apache :80 ----
netstat -an | findstr /R /C:":80 .*LISTENING" >nul && (
    echo [skygo-up] apache already running
) || (
    echo [skygo-up] starting apache
    %HIDE% "C:\xampp\apache\bin\httpd.exe" "-d C:\xampp\apache"
)

rem ---- Laravel scheduler:work (every-minute jobs + queue drain) ----
rem Detect OUR instance by the flight path in the launching cmdline —
rem a foreign project's schedule:work must not suppress ours. A
rem manually-started duplicate is harmless (withoutOverlapping locks).
powershell -NoProfile -Command "exit [int](-not (Get-CimInstance Win32_Process -Filter \"Name='cmd.exe'\" | Where-Object { $_.CommandLine -match 'flight.*schedule:work' }))" && (
    echo [skygo-up] scheduler already running
) || (
    echo [skygo-up] starting scheduler
    %HIDE% "cmd" "/c cd /d %FLIGHT%\apps\api & php artisan schedule:work"
)

rem ---- Reverb websocket :8080 ----
netstat -an | findstr /R /C:":8080 .*LISTENING" >nul && (
    echo [skygo-up] reverb already running
) || (
    echo [skygo-up] starting reverb
    %HIDE% "cmd" "/c cd /d %FLIGHT%\apps\api & php artisan reverb:start"
)

rem ---- Next.js dev :3000 (Apache proxies /flight here) ----
netstat -an | findstr /R /C:":3000 .*LISTENING" >nul && (
    echo [skygo-up] next dev already running
) || (
    echo [skygo-up] starting next dev
    %HIDE% "cmd" "/c cd /d %FLIGHT%\apps\web & npm run dev"
)

exit /b 0
