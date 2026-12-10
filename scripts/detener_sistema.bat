@echo off
setlocal
echo Deteniendo el puente RFID...
powershell -NoProfile -Command "$p = Get-CimInstance Win32_Process | Where-Object { $_.Name -eq 'python.exe' -and $_.CommandLine -like '*puente_servidor.py*' }; if ($p) { $p | ForEach-Object { Stop-Process -Id $_.ProcessId -Force; 'Detenido PID ' + $_.ProcessId } } else { 'El puente no estaba corriendo.' }"
echo.
echo El puente se detuvo y COM3 quedo libre.
echo Apache/Laragon sigue activo; cierralo desde Laragon si quieres apagar la web.
echo.
endlocal
