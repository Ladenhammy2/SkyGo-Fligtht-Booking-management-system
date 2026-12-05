# SkyGo dev stack — starts every process in its own window.
# Usage: powershell -ExecutionPolicy Bypass -File tools\dev.ps1
$root = Split-Path -Parent $PSScriptRoot
$api = Join-Path $root "apps\api"

$procs = @(
    @{ Name = "api-serve";   Cmd = "php artisan serve";                 Dir = $api },
    @{ Name = "api-queue";   Cmd = "php artisan queue:work --tries=3";  Dir = $api },
    @{ Name = "api-sched";   Cmd = "php artisan schedule:work";         Dir = $api },
    @{ Name = "api-reverb";  Cmd = "php artisan reverb:start";          Dir = $api },
    @{ Name = "web";         Cmd = "pnpm dev";                          Dir = (Join-Path $root "apps\web") },
    @{ Name = "admin";       Cmd = "pnpm dev";                          Dir = (Join-Path $root "apps\admin") }
)

foreach ($p in $procs) {
    $cmd = "cd `"$($p.Dir)`"; `$Host.UI.RawUI.WindowTitle = '$($p.Name)'; $($p.Cmd)"
    Start-Process powershell -ArgumentList "-NoExit", "-Command", $cmd
    Write-Host "Started $($p.Name)"
}

Write-Host "`nAPI:    http://localhost:8000  (health: /api/v1/health)"
Write-Host "Web:    http://localhost:3000"
Write-Host "Admin:  http://localhost:5173"
Write-Host "Reverb: ws://localhost:8080"
