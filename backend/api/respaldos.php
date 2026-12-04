<?php
/**
 * Endpoint API REST y Script CLI de Gestión de Respaldos Mensuales Automáticos.
 *
 * El siguiente controlador permite verificar el estado de la copia de seguridad mensual
 * automática de la base de datos MySQL, generar respaldos adicionales bajo demanda,
 * descargar archivos .sql de forma autenticada por rol administrativo y ejecutarse desde
 * tareas programadas del sistema operativo Windows.
 *
 * Ruta: Prototipo/backend/api/respaldos.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';
require_once __DIR__ . '/../config/respaldo_automatico.php';

/**
 * El siguiente bloque atiende la ejecución por consola (CLI) utilizada por el programador
 * de tareas mensuales de Windows o por el lanzador local del servidor.
 */
if (PHP_SAPI === 'cli') {
    $pdoCli = obtenerConexionPDO();
    $argumentos = $argv ?? [];
    if (in_array('--forzar', $argumentos, true)) {
        $info = generarRespaldoSQL($pdoCli, 'marybet_db_' . date('Y_m') . '.sql');
        echo json_encode(['exito' => true, 'accion' => 'respaldo_forzado', 'detalle' => $info], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        $nuevo = verificarRespaldoMensualAutomatico($pdoCli);
        echo json_encode([
            'exito'    => true,
            'accion'   => $nuevo ? 'respaldo_mensual_creado' : 'respaldo_mensual_vigente',
            'periodo'  => date('Y_m'),
            'respaldos'=> listarRespaldosDisponibles()
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
    exit;
}

/**
 * El siguiente bloque exige autenticación JWT válida con perfil de administrador u operario
 * para cualquier consulta o descarga vía HTTP.
 */
requerirRol(['admin', 'operario']);
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/**
 * El siguiente bloque procesa las solicitudes GET, permitiendo tanto la descarga segura de un
 * volcado SQL específico como la consulta del historial de respaldos mensuales guardados.
 */
if ($metodo === 'GET') {
    if (!empty($_GET['descargar'])) {
        $solicitado = basename((string)$_GET['descargar']);
        if (!preg_match('/^marybet_db_[0-9a-z_]+\.sql$/i', $solicitado)) {
            responderJSON(['exito' => false, 'mensaje' => 'Nombre de respaldo no válido.'], 400);
        }

        $rutaDescarga = obtenerDirectorioRespaldos() . DIRECTORY_SEPARATOR . $solicitado;
        if (!is_file($rutaDescarga)) {
            responderJSON(['exito' => false, 'mensaje' => 'El archivo de respaldo solicitado no existe.'], 404);
        }

        header('Content-Type: application/sql; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $solicitado . '"');
        header('Content-Length: ' . (string)filesize($rutaDescarga));
        readfile($rutaDescarga);
        exit;
    }

    verificarRespaldoMensualAutomatico($pdo);
    $lista = listarRespaldosDisponibles();
    $archivoMesActual = 'marybet_db_' . date('Y_m') . '.sql';
    $mesActualCubierto = false;
    foreach ($lista as $item) {
        if ($item['archivo'] === $archivoMesActual) {
            $mesActualCubierto = true;
            break;
        }
    }

    responderJSON([
        'exito'             => true,
        'periodoActual'     => date('Y-m'),
        'archivoMesActual'  => $archivoMesActual,
        'mesActualGuardado' => $mesActualCubierto,
        'proximoRespaldo'   => date('01/m/Y', strtotime('first day of next month')),
        'respaldos'         => $lista
    ]);
}

/**
 * El siguiente bloque procesa las solicitudes POST para generar una copia de seguridad inmediata
 * adicional o actualizar el respaldo del mes en curso.
 */
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $accion = (string)($entrada['accion'] ?? 'generar_respaldo_ahora');

    if ($accion === 'generar_respaldo_ahora') {
        $nombre = 'marybet_db_manual_' . date('Y_m_d_His') . '.sql';
        $creado = generarRespaldoSQL($pdo, $nombre);
        responderJSON([
            'exito'     => true,
            'mensaje'   => 'Copia de seguridad generada y almacenada correctamente.',
            'creado'    => $creado,
            'respaldos' => listarRespaldosDisponibles()
        ]);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción de respaldo no reconocida.'], 400);
}
