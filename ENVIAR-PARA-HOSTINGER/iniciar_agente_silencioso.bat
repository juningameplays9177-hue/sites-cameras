@echo off
chcp 65001 >nul
title Horyzon — Agente silencioso
setlocal
set "ROOT=%~dp0"
if not exist "%ROOT%data" mkdir "%ROOT%data"
start "" /MIN python "%ROOT%tools\pc_agent.py"
