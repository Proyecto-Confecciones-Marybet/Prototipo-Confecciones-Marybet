<?php
/**
 * Controlador Guardián de Vistas HTML Protegidas en Servidor (RBAC + JWT HttpOnly).
 *
 * El siguiente módulo intercepta en el servidor Apache/PHP cualquier solicitud directa desde la red
 * hacia las vistas internas (dashboard.html, inventario.html, clientes.html y cuenta.html).
 * Verifica criptográficamente la sesión JWT activa antes de entregar el documento HTML; si el visitante
 * no ha iniciado sesión o carece del rol requerido, ejecuta una redirección HTTP 302 inmediata sin
 * exponer el código ni la estructura de la vista protegida.
 *
 * Ruta: Prototipo/backend/api/vista_protegida.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

// Bloque: Mapa estricto de vistas protegidas y roles autorizados en el servidor
$mapaVistasProtegidas = [
    'dashboard.html'  => ['admin', 'operario'],
    'inventario.html' => ['admin', 'operario'],
    'clientes.html'   => ['admin', 'operario'],
    'cuenta.html'     => ['admin', 'operario', 'cliente'],
];

$baseProyecto = rtrim(str_replace('\\', '/', dirname(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')))), '/');
$urlLogin = $baseProyecto . '/frontend/login.html';
$urlIndex = $baseProyecto . '/frontend/index.html';

$vistaSolicitada = strtolower(basename((string)($_GET['vista'] ?? '')));
if (!isset($mapaVistasProtegidas[$vistaSolicitada])) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Location: ' . $urlIndex, true, 302);
    exit;
}

// Bloque: Verificación criptográfica del token JWT almacenado en la cookie HttpOnly de sesión
$payload = verificarTokenJWT();
if (!$payload || empty($payload['id_usuario'])) {
    limpiarCookieSesionJWT();
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Location: ' . $urlLogin, true, 302);
    exit;
}

// Bloque: Validación en tiempo real del estado activo y rol vigente del usuario en MySQL
$rolVigente = (string)($payload['rol'] ?? '');
try {
    $pdo = obtenerConexionPDO();
    $stmt = $pdo->prepare('SELECT rol, activo FROM usuarios WHERE id_usuario = ? LIMIT 1');
    $stmt->execute([(int)$payload['id_usuario']]);
    $usr = $stmt->fetch();
    if (!$usr || (int)$usr['activo'] !== 1) {
        limpiarCookieSesionJWT();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Location: ' . $urlLogin, true, 302);
        exit;
    }
    $rolVigente = (string)$usr['rol'];
} catch (Throwable $e) {
    // Si la base de datos no está disponible, se conserva únicamente el rol firmado criptográficamente en el JWT vigente.
}

if (!in_array($rolVigente, $mapaVistasProtegidas[$vistaSolicitada], true)) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Location: ' . $urlIndex, true, 302);
    exit;
}

$rutaArchivoHtml = realpath(__DIR__ . '/../../frontend/' . $vistaSolicitada);
$directorioFrontend = realpath(__DIR__ . '/../../frontend');
if (!$rutaArchivoHtml || !$directorioFrontend || strpos($rutaArchivoHtml, $directorioFrontend) !== 0 || !is_file($rutaArchivoHtml)) {
    http_response_code(404);
    exit;
}

// Bloque: Entrega segura del documento HTML autorizado inhibiendo caché en navegadores compartidos
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
readfile($rutaArchivoHtml);
exit;
