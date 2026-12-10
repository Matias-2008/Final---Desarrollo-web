@echo off
setlocal
cd /d "C:\Users\LENOVO\Desktop\Proyecto para feria"

REM ==== Apache (Laragon) en el puerto 80 ====
netstat -ano | findstr "LISTENING" | findstr ":80 " >NUL
if errorlevel 1 (
    echo Iniciando Apache...
    start "Apache RFID" /min "C:\laragon\bin\apache\httpd-2.4.68-260617-Win64-VS18\bin\httpd.exe" -f "C:\laragon\bin\apache\httpd-2.4.68-260617-Win64-VS18\conf\httpd.conf"
) else (
    echo Apache ya esta escuchando en el puerto 80.
)

REM ==== Puente Arduino (COM3) <-> MariaDB ====
powershell -NoProfile -Command "if (-not (Get-CimInstance Win32_Process | Where-Object { $_.Name -eq 'python.exe' -and $_.CommandLine -like '*puente_servidor.py*' })) { exit 1 }"
if errorlevel 1 (
    echo Iniciando puente...
    start "Puente RFID" /min cmd /c "python puente_servidor.py >> puente.log 2>> puente_error.log"
) else (
    echo El puente ya esta corriendo.
)

REM ==== Aviso si no se alcanza la BD remota por Tailscale ====
ping -n 1 -w 1000 <IP_TAILSCALE> >NUL
if errorlevel 1 (
    echo [AVISO] No se alcanza la BD remota. Se usara el respaldo local 127.0.0.1.
)

echo.
echo Sistema RFID iniciado.
echo Panel local:     http://localhost/rfid/index.php
powershell -NoProfile -Command "Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.*' -and $_.InterfaceAlias -notlike '*Tailscale*' } | ForEach-Object { 'Panel red:       http://' + $_.IPAddress + '/rfid/index.php  (' + $_.InterfaceAlias + ')' }"
echo Panel Tailscale: http://100.96.76.108/rfid/index.php
echo.
echo Logs: puente.log / puente_error.log
echo Para detener: detener_sistema.bat
echo.
endlocal
