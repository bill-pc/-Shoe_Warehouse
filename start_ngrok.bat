@echo off
chcp 65001 >nul
title Shoe Warehouse - ngrok Tunnel (Port 5000)

echo ============================================================
echo   SHOE WAREHOUSE - NGROK TUNNEL FOR FLASK AI (PORT 5000)
echo ============================================================
echo Static Domain: https://countless-henna-obtain.ngrok-free.dev
echo.

where ngrok >nul 2>&1
if errorlevel 1 (
    echo [LOI] Chua cai dat ngrok hoac chua them ngrok vao PATH.
    echo Tai tai: https://ngrok.com/download
    pause
    exit /b 1
)

ngrok http --url=countless-henna-obtain.ngrok-free.dev 5000
pause
