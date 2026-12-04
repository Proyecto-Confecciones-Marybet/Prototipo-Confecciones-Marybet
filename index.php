<?php
/**
 * Punto de Entrada Raíz y Enrutador de Acceso Rápido Móvil / Local.
 *
 * El siguiente archivo permite ingresar directamente al proyecto desde la raíz del directorio
 * en XAMPP (por ejemplo, http://localhost/Prototipo o http://192.168.x.x/Prototipo) sin requerir
 * escribir manualmente la ruta interna /frontend/, redirigiendo según el modo solicitado.
 *
 * Ruta: Prototipo/index.php
 */

/**
 * El siguiente bloque analiza los parámetros opcionales de consulta para determinar si el
 * acceso directo corresponde al entorno administrativo del taller o a la portada general,
 * conservando el indicador de apertura del asistente de conexión móvil cuando está presente.
 */
$modo = strtolower(trim((string)($_GET['modo'] ?? '')));
$abrirPanelMovil = isset($_GET['panel_movil']) && $_GET['panel_movil'] === '1';

$destino = 'frontend/index.html';
if ($modo === 'admin' || $modo === 'taller') {
    $destino = 'frontend/dashboard.html';
} elseif ($modo === 'clientes') {
    $destino = 'frontend/clientes.html';
} elseif ($modo === 'inventario') {
    $destino = 'frontend/inventario.html';
} elseif ($modo === 'login') {
    $destino = 'frontend/login.html';
}

if ($abrirPanelMovil) {
    $destino .= '?panel_movil=1';
}

/**
 * La siguiente instrucción ejecuta la redirección HTTP inmediata hacia la interfaz correspondiente.
 */
header('Location: ' . $destino);
exit;
