@echo off
chcp 65001 >nul
title Shoe Warehouse - ngrok Tunnel (Port 5000)

echo ============================================================
echo   SHOE WAREHOUSE - NGROK TUNNEL FOR FLASK AI (PORT 5000)
echo ============================================================
echo Sau khi ngrok chay, copy URL https://xxxx.ngrok-free.app
echo va cap nhat vao bien moi truong AI_API_URL tren Render Dashboard.
echo.

where ngrok >nul 2>&1
if errorlevel 1 (
    echo [LOI] Chua cai dat ngrok hoac chua them ngrok vao PATH.
    echo Tai tai: https://ngrok.com/download
    pause
    exit /b 1
)

ngrok http 5000
pause
