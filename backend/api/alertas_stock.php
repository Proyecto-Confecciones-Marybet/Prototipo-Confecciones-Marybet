<?php
/**
 * Endpoint API REST de Monitoreo Automático de Falta de Stock y Notificaciones Móviles.
 *
 * El siguiente controlador expone a los dispositivos móviles de los administradores el estado
 * en tiempo real de los insumos y prendas bajo el mínimo crítico, permitiendo además configurar
 * y probar alertas push directas hacia teléfonos Android e iOS.
 *
 * Ruta: Prototipo/backend/api/alertas_stock.php
 */

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';
require_once __DIR__ . '/../config/notificador_stock.php';

/**
 * El siguiente bloque restringe el acceso exclusivamente al personal administrativo y operario autenticado.
 */
requerirRol(['admin', 'operario']);
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/**
 * El siguiente bloque atiende las consultas periódicas automáticas desde los teléfonos y equipos del taller.
 */
if ($metodo === 'GET') {
    $estado = evaluarYNotificarFaltaStock($pdo);
    responderJSON([
        'exito'         => true,
        'totalCriticos' => $estado['totalCriticos'],
        'alertas'       => $estado['alertas'],
        'configPush'    => $estado['configPush']
    ]);
}

/**
 * El siguiente bloque procesa la actualización de preferencias del canal push móvil y el envío de pruebas.
 */
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $accion = (string)($entrada['accion'] ?? '');

    if ($accion === 'guardar_config_push') {
        $cfg = leerConfigAlertasMovil();
        $canal = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim((string)($entrada['canalNtfy'] ?? '')));
        $cfg['canalNtfy'] = substr($canal, 0, 64);
        $cfg['activoPushExterno'] = !empty($entrada['activoPushExterno']) && $cfg['canalNtfy'] !== '';
        guardarConfigAlertasMovil($cfg);

        responderJSON([
            'exito'      => true,
            'mensaje'    => 'Configuración de notificaciones móviles guardada correctamente.',
            'configPush' => [
                'activoPushExterno' => $cfg['activoPushExterno'],
                'canalNtfy'         => $cfg['canalNtfy']
            ]
        ]);
    }

    if ($accion === 'probar_notificacion') {
        $estado = evaluarYNotificarFaltaStock($pdo);
        $cfg = leerConfigAlertasMovil();
        $enviadoExterno = false;

        $resumen = $estado['totalCriticos'] > 0
            ? ('Hay ' . $estado['totalCriticos'] . ' insumo(s) o prenda(s) con stock critico en bodega. Ejemplo: ' . $estado['alertas'][0]['titulo'])
            : 'Prueba exitosa: el sistema vigila automaticamente el stock del taller.';

        if (!empty($cfg['canalNtfy'])) {
            $enviadoExterno = despacharPushMovilExterno(
                (string)$cfg['canalNtfy'],
                'Confecciones Marybet - Prueba de Alerta de Stock',
                $resumen
            );
        }

        responderJSON([
            'exito'          => true,
            'mensaje'        => 'Notificación de prueba emitida correctamente.',
            'enviadoExterno' => $enviadoExterno,
            'resumenPrueba'  => $resumen,
            'totalCriticos'  => $estado['totalCriticos'],
            'alertas'        => $estado['alertas']
        ]);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida en alertas de stock.'], 400);
}
