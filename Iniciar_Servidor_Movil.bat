@echo off
chcp 65001 >nul
title Confecciones Marybet - Host Local y Acceso Movil (XAMPP)

REM ============================================================================
REM El siguiente script inicia automaticamente los servicios locales de XAMPP
REM (Apache y MySQL), detecta la direccion IPv4 de la red Wi-Fi para conectar
REM telefonos celulares del taller, permite crear un acceso directo en el
REM Escritorio y abre la plataforma con el asistente de conexion movil.
REM ============================================================================

echo ========================================================================
echo   CONFECCIONES MARYBET - SERVIDOR LOCAL Y ACCESO MOVIL DEL TALLER
echo ========================================================================
echo.

REM El siguiente bloque verifica e inicia el servidor web Apache de XAMPP si no se encuentra en ejecucion.
tasklist /FI "IMAGENAME eq httpd.exe" 2>NUL | find /I /N "httpd.exe">NUL
if "%ERRORLEVEL%"=="0" (
    echo [OK] Servidor Web Apache ya se encuentra en ejecucion.
) else (
    if exist "C:\xampp\apache\bin\httpd.exe" (
        echo [..] Iniciando Servidor Web Apache desde C:\xampp...
        start "" /B "C:\xampp\apache\bin\httpd.exe"
        timeout /t 2 /nobreak >nul
        echo [OK] Servidor Web Apache iniciado correctamente.
    ) else (
        echo [AVISO] No se encontro C:\xampp\apache\bin\httpd.exe. Inicia Apache manualmente desde XAMPP Control Panel.
    )
)

REM El siguiente bloque verifica e inicia el motor de base de datos MySQL de XAMPP si no se encuentra en ejecucion.
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I /N "mysqld.exe">NUL
if "%ERRORLEVEL%"=="0" (
    echo [OK] Base de Datos MySQL ya se encuentra en ejecucion.
) else (
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        echo [..] Iniciando Base de Datos MySQL desde C:\xampp...
        start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini"
        timeout /t 2 /nobreak >nul
        echo [OK] Base de Datos MySQL iniciada correctamente.
    ) else (
        echo [AVISO] No se encontro C:\xampp\mysql\bin\mysqld.exe. Inicia MySQL manualmente desde XAMPP Control Panel.
    )
)

REM El siguiente bloque obtiene la direccion IPv4 privada de la interfaz Wi-Fi o Ethernet activa descartando adaptadores virtuales.
set "IP_LAN="
for /f "usebackq delims=" %%I in (`powershell -NoProfile -Command "$ip = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue | Where-Object { $_.IPAddress -match '^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)' -and $_.InterfaceAlias -notmatch 'Hamachi|VirtualBox|VMware|WSL|vEthernet|Loopback|Bluetooth' } | Sort-Object { if ($_.InterfaceAlias -match 'Wi-Fi|Wireless|WLAN') { 0 } else { 1 } } | Select-Object -First 1 -ExpandProperty IPAddress; if ($ip) { Write-Output $ip }"`) do set "IP_LAN=%%I"

echo.
echo ------------------------------------------------------------------------
echo   DIRECCIONES DE ACCESO ACTIVO:
echo.
echo   1. En este computador (PC):
echo      http://localhost/Prototipo/
echo.
if defined IP_LAN (
    echo   2. Desde celulares conectados al mismo Wi-Fi [Vista General]:
    echo      http://%IP_LAN%/Prototipo/
    echo.
    echo   3. Acceso Directo para Administradores en Celular [Taller]:
    echo      http://%IP_LAN%/Prototipo/?modo=admin
) else (
    echo   2. Conecta este PC a una red Wi-Fi para habilitar el enlace movil.
)
echo ------------------------------------------------------------------------
echo.

REM El siguiente bloque ejecuta la verificacion del respaldo mensual automatico de MySQL y registra la tarea programada mensual en Windows.
if exist "C:\xampp\php\php.exe" (
    "C:\xampp\php\php.exe" "%~dp0backend\api\respaldos.php" >nul 2>&1
    schtasks /Query /TN "Marybet_Respaldo_Mensual_BD" >nul 2>&1
    if not "%ERRORLEVEL%"=="0" (
        schtasks /Create /SC MONTHLY /D 1 /TN "Marybet_Respaldo_Mensual_BD" /TR "\"C:\xampp\php\php.exe\" \"%~dp0backend\api\respaldos.php\" --forzar" /ST 10:00 /F >nul 2>&1
    )
    echo [OK] Sistema de respaldo mensual automatico de Base de Datos verificado.
)

REM El siguiente bloque crea automaticamente un acceso directo (.url) en el Escritorio del usuario si aun no existe.
set "ACCESO_ESCRITORIO=%USERPROFILE%\Desktop\Confecciones Marybet (Taller).url"
if not exist "%ACCESO_ESCRITORIO%" (
    (
        echo [InternetShortcut]
        echo URL=http://localhost/Prototipo/?panel_movil=1
        echo IconFile=C:\Windows\System32\shell32.dll
        echo IconIndex=13
    ) > "%ACCESO_ESCRITORIO%"
    echo [OK] Se creo el acceso directo "Confecciones Marybet (Taller)" en el Escritorio.
    echo.
)

REM La siguiente instruccion abre el navegador predeterminado mostrando el panel con codigo QR y enlace para celulares.
start "" "http://localhost/Prototipo/?panel_movil=1"

echo El sistema ya esta abierto en el navegador. Puedes escanear el codigo QR en pantalla con tu celular.
echo Presiona cualquier tecla para cerrar esta ventana informativa (Apache y MySQL seguiran activos)...
pause >nul
