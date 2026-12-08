@echo off
chcp 65001 >nul
title Shoe Warehouse - Flask AI Service (CLIP ViT-B/16 + RemBG)

cd /d "%~dp0"

set "PYTHON_EXE=C:\Users\phanq\AppData\Local\Python\bin\python.exe"
if not exist "%PYTHON_EXE%" set "PYTHON_EXE=python"

if exist ".env.ai" (
    for /f "usebackq eol=# tokens=1,* delims==" %%A in (".env.ai") do (
        if not "%%A"=="" set "%%A=%%B"
    )
)

echo ============================================================
echo   SHOE WAREHOUSE - AI ENGINE (CLIP ViT-B/16 + RemBG)
echo ============================================================
echo Python : %PYTHON_EXE%
echo Port   : 5000
echo.
echo Dang khoi dong Flask AI Service...
"%PYTHON_EXE%" "ai_services\api_vector.py"
pause
