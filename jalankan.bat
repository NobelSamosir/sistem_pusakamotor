@echo off
title Pusaka Motor
cd /d "%~dp0"

echo Menyalakan sistem Pusaka Motor...

rem 1. Cloudflare WARP, hanya bila terpasang (untuk jaringan yang memblokir port database)
set "WARP="
for /f "delims=" %%i in ('where warp-cli 2^>nul') do if not defined WARP set "WARP=%%i"
if not defined WARP if exist "%ProgramFiles%\Cloudflare\Cloudflare WARP\warp-cli.exe" set "WARP=%ProgramFiles%\Cloudflare\Cloudflare WARP\warp-cli.exe"
if not defined WARP if exist "%ProgramW6432%\Cloudflare\Cloudflare WARP\warp-cli.exe" set "WARP=%ProgramW6432%\Cloudflare\Cloudflare WARP\warp-cli.exe"
if not defined WARP if exist "%ProgramFiles(x86)%\Cloudflare\Cloudflare WARP\warp-cli.exe" set "WARP=%ProgramFiles(x86)%\Cloudflare\Cloudflare WARP\warp-cli.exe"
if defined WARP goto warp_ada
echo WARP tidak terpasang, lanjut tanpa WARP.
goto warp_selesai
:warp_ada
"%WARP%" --accept-tos connect >nul 2>&1 || "%WARP%" connect >nul 2>&1
echo WARP: tersambung.
timeout /t 3 /nobreak >nul
:warp_selesai

rem 2. PHP dari XAMPP bila belum ada di PATH
where php >nul 2>&1 || set "PATH=%~dp0..\..\php;%PATH%"

rem 3. Paket frontend (sekali saja, bila belum terpasang)
if not exist "frontend\node_modules\jspdf" (
  echo Memasang paket frontend, tunggu sebentar...
  pushd frontend
  call npm install
  popd
)

rem 4. Tiga layanan, masing-masing di jendela sendiri
start "Backend Laravel" /D "%~dp0backend" cmd /k "php artisan migrate --force & php artisan serve"
start "Layanan Model" /D "%~dp0ml-service" cmd /k "call .venv\Scripts\activate.bat & uvicorn main:app --port 8001"
start "Frontend React" /D "%~dp0frontend" cmd /k "npm run dev -- --port 5173 --strictPort"

rem 5. Buka aplikasi di browser
timeout /t 8 /nobreak >nul
start "" http://localhost:5173

echo Selesai. Tutup ketiga jendela untuk mematikan sistem.
timeout /t 5 >nul
