@echo off
chcp 65001 >nul
title Shoe Warehouse - Flask AI Service (CLIP ViT-B/16 + RemBG)

cd /d "%~dp0"

set "PYTHON_EXE=C:\Users\phanq\AppData\Local\Python\bin\python.exe"
if not exist "%PYTHON_EXE%" set "PYTHON_EXE=python"

if exist ".env.ai" (
    for /f "usebackq tokens=1,* delims==" %%A in (".env.ai") do (
        if not "%%A"=="" if not "%%A:~0,1%"=="#" set "%%A=%%B"
    )
)

echo ============================================================
echo   SHOE WAREHOUSE - AI ENGINE (CLIP ViT-B/16 + RemBG)
echo ============================================================
echo Python : %PYTHON_EXE%
echo Port   : 5000 (0.0.0.0)
echo.

"%PYTHON_EXE%" -c "import flask, sentence_transformers, rembg, PIL" 2>nul
if errorlevel 1 (
    echo [LOI] Thieu thu vien Python (flask, sentence-transformers, rembg, pillow).
    pause
    exit /b 1
)

echo Dang khoi dong Flask AI Service...
"%PYTHON_EXE%" "ai_services\api_vector.py"
pause
