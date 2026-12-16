<?php
/**
 * Módulo de Diagnóstico de Red Local (LAN) para Conexión desde Dispositivos Móviles.
 *
 * El presente endpoint detecta automáticamente las direcciones IPv4 privadas activas del equipo
 * anfitrión que ejecuta XAMPP (priorizando adaptadores inalámbricos Wi-Fi y Ethernet reales sobre
 * adaptadores virtuales como Hamachi o túneles VPN), construyendo los enlaces listos para abrir
 * la plataforma desde teléfonos celulares conectados a la misma red local.
 *
 * Ruta: Prototipo/backend/api/red_local.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

// Bloque: Restricción de diagnóstico de red interna exclusivamente a personal administrativo autenticado
requerirRol(['admin', 'operario']);

/**
 * La siguiente función evalúa si una cadena representa una dirección IPv4 perteneciente a los
 * rangos privados estándar RFC 1918 utilizados en redes domésticas, empresariales y puntos móviles.
 *
 * @param string $ip Dirección IP candidata a validar.
 * @return bool Verdadero únicamente cuando corresponde a un segmento LAN privado válido.
 */
function esIpv4PrivadaLan(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return false;
    }
    return (bool)preg_match('/^(192\.168\.\d{1,3}\.\d{1,3}|10\.\d{1,3}\.\d{1,3}\.\d{1,3}|172\.(1[6-9]|2\d|3[0-1])\.\d{1,3}\.\d{1,3})$/', $ip);
}

/**
 * La siguiente función inspecciona las interfaces de red del sistema operativo anfitrión para
 * obtener la lista priorizada de direcciones IPv4 accesibles desde teléfonos en la misma red Wi-Fi.
 *
 * @return array Lista ordenada de entradas asociativas con etiqueta de interfaz y dirección IPv4.
 */
function detectarDireccionesLan(): array {
    $encontradas = [];
    $ipsRegistradas = [];

    // El siguiente bloque analiza la salida de ipconfig en sistemas Windows para identificar el adaptador Wi-Fi o Ethernet activo.
    if (PHP_OS_FAMILY === 'Windows' && function_exists('shell_exec')) {
        $salida = @shell_exec('ipconfig');
        if (is_string($salida) && $salida !== '') {
            $bloques = preg_split('/\r?\n(?=\S)/', $salida) ?: [];
            foreach ($bloques as $bloque) {
                $lineas = preg_split('/\r?\n/', trim($bloque)) ?: [];
                $encabezado = $lineas[0] ?? '';

                // Se descartan adaptadores virtuales conocidos que no son alcanzables desde la red Wi-Fi del taller.
                if (preg_match('/(hamachi|virtualbox|vmware|vbox|wsl|hyper-v|loopback|bluetooth|teredo)/i', $encabezado)) {
                    continue;
                }

                if (preg_match('/IPv4[^:]*:\s*(\d{1,3}(?:\.\d{1,3}){3})/i', $bloque, $coincidencia)) {
                    $ip = $coincidencia[1];
                    if (esIpv4PrivadaLan($ip) && !isset($ipsRegistradas[$ip])) {
                        $esWifi = (bool)preg_match('/(wi-?fi|inal[aá]mbric|wireless|wlan)/i', $encabezado);
                        $etiqueta = $esWifi ? 'Red Wi-Fi' : 'Red Local (Cable / Hotspot)';
                        $item = [
                            'ip'        => $ip,
                            'interfaz'  => $etiqueta,
                            'prioridad' => $esWifi ? 1 : 2
                        ];
                        $encontradas[] = $item;
                        $ipsRegistradas[$ip] = true;
                    }
                }
            }
        }
    }

    // El siguiente bloque utiliza un socket UDP sin envío de paquetes para determinar la interfaz de salida predeterminada como respaldo.
    if (empty($encontradas) && function_exists('stream_socket_client')) {
        $errno = 0;
        $errstr = '';
        $clienteUdp = @stream_socket_client('udp://192.168.1.1:80', $errno, $errstr, 0.4);
        if (is_resource($clienteUdp)) {
            $nombreLocal = @stream_socket_get_name($clienteUdp, false);
            @fclose($clienteUdp);
            if (is_string($nombreLocal) && strpos($nombreLocal, ':') !== false) {
                $ipSocket = explode(':', $nombreLocal)[0];
                if (esIpv4PrivadaLan($ipSocket) && !isset($ipsRegistradas[$ipSocket])) {
                    $encontradas[] = [
                        'ip'        => $ipSocket,
                        'interfaz'  => 'Interfaz Principal LAN',
                        'prioridad' => 2
                    ];
                    $ipsRegistradas[$ipSocket] = true;
                }
            }
        }
    }

    // El siguiente bloque consulta la resolución de nombres del equipo anfitrión como mecanismo adicional de respaldo.
    $nombreHost = @gethostname();
    if (is_string($nombreHost) && $nombreHost !== '') {
        $listaHost = @gethostbynamel($nombreHost);
        if (is_array($listaHost)) {
            foreach ($listaHost as $ipH) {
                if (esIpv4PrivadaLan($ipH) && !isset($ipsRegistradas[$ipH])) {
                    $encontradas[] = [
                        'ip'        => $ipH,
                        'interfaz'  => 'Adaptador Local',
                        'prioridad' => 3
                    ];
                    $ipsRegistradas[$ipH] = true;
                }
            }
        }
    }

    usort($encontradas, static function (array $a, array $b): int {
        return $a['prioridad'] <=> $b['prioridad'];
    });

    return $encontradas;
}

/**
 * El siguiente bloque calcula la ruta base del proyecto dentro del servidor web Apache,
 * el protocolo activo y el puerto de escucha para construir direcciones URL exactas.
 */
$esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$esquema = $esHttps ? 'https' : 'http';
$puerto = (int)($_SERVER['SERVER_PORT'] ?? 80);
$sufijoPuerto = (($esquema === 'http' && $puerto === 80) || ($esquema === 'https' && $puerto === 443) || $puerto <= 0)
    ? ''
    : ':' . $puerto;

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/Prototipo/backend/api/red_local.php'));
if (preg_match('#/htdocs(/.+)/backend/api/red_local\.php$#i', $scriptName, $mRuta)) {
    $rutaBaseProyecto = $mRuta[1];
} else {
    $rutaBaseProyecto = preg_replace('#/backend/api/red_local\.php$#i', '', $scriptName);
}
if ($rutaBaseProyecto === '' || $rutaBaseProyecto[0] !== '/') {
    $rutaBaseProyecto = '/Prototipo';
}

$interfaces = detectarDireccionesLan();
$ipPrincipal = $interfaces[0]['ip'] ?? '';
$nombreEquipo = (string)(@gethostname() ?: 'Servidor-Marybet');

$hostMovil = $ipPrincipal !== '' ? $ipPrincipal : 'localhost';
$baseMovil = $esquema . '://' . $hostMovil . $sufijoPuerto . $rutaBaseProyecto;
$baseLocal = $esquema . '://localhost' . $sufijoPuerto . $rutaBaseProyecto;

/**
 * La siguiente llamada emite la respuesta JSON estructurada con las direcciones detectadas
 * y los accesos directos para clientes y administradores del taller.
 */
responderJSON([
    'exito'           => true,
    'ipPrincipal'     => $ipPrincipal,
    'interfaces'      => $interfaces,
    'nombreEquipo'    => $nombreEquipo,
    'puerto'          => $puerto,
    'rutaProyecto'    => $rutaBaseProyecto,
    'urlLocalhost'    => $baseLocal . '/',
    'urlMovilInicio'  => $baseMovil . '/',
    'urlMovilTaller'  => $baseMovil . '/?modo=admin',
    'conectadoEnLan'  => ($ipPrincipal !== '')
]);
