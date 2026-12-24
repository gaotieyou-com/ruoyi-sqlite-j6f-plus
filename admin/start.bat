@echo off
chcp 65001 >nul
cd /d "%~dp0"
title ruoyi-sqlite 版 / 若依 HTML+SQLite

set "PY="
where python >nul 2>nul && set "PY=python"
if not defined PY if exist "C:\Users\86187\.workbuddy\binaries\python\envs\default\Scripts\python.exe" set "PY=C:\Users\86187\.workbuddy\binaries\python\envs\default\Scripts\python.exe"
if not defined PY (
    echo [错误] 未找到 Python 3，请先安装并加入 PATH
    pause
    exit /b 1
)

start "" cmd /c "timeout /t 2 /nobreak >nul & start http://127.0.0.1:8891"
"%PY%" server.py %*
pause
