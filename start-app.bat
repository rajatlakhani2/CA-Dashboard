@echo off
echo Starting CA Dashboard Environment...

:: Always run from the folder this file is in
cd /d "%~dp0"

:: Start Laravel Server in a new window
start "Laravel Server" cmd /k ".\.tools\php\php.exe artisan serve --host=127.0.0.1 --port=8000"

:: Start Vite Asset Server in a new window
:: (calls node directly: "npm run dev" breaks when the folder path contains "&")
start "Vite Dev Server" cmd /k "node node_modules\vite\bin\vite.js"

:: Start the "Financials from TB" tool (Python / Streamlit) - sidebar > Tools
:: (relative path: the folder path contains "&")
if exist "..\..\TB - Grouping\fs_tool\app.py" start "Financials Tool" /D "..\..\TB - Grouping\fs_tool" cmd /k python -m streamlit run app.py --server.port 8501 --server.address 127.0.0.1 --server.headless true

:: Start Laravel Schedule Worker for Automated Reminders
start "Laravel Scheduler" cmd /k ".\.tools\php\php.exe artisan schedule:work"

:: Wait for servers to initialize
ping 127.0.0.1 -n 4 > nul

:: Open in Default Browser
start http://127.0.0.1:8000

echo.
echo ========================================================
echo   App started!
echo   - Backend: http://127.0.0.1:8000
echo   - Frontend: Running in background
echo   - Financials tool: http://127.0.0.1:8501 (sidebar - Tools)
echo   To stop: close the server windows.
echo ========================================================
echo.
