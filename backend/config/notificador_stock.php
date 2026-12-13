<?php
/**
 * Servicio Central de Detección de Falta de Stock y Despacho de Alertas Móviles.
 *
 * El presente módulo inspecciona las existencias críticas en las tablas de insumos y prendas
 * escolares, gestiona la configuración del canal de notificaciones móviles y emite avisos
 * automáticos sin duplicación cuando cualquier material cae en o bajo su umbral mínimo seguro.
 *
 * Ruta: Prototipo/backend/config/notificador_stock.php
 */

require_once __DIR__ . '/respaldo_automatico.php';

/**
 * La siguiente función obtiene la ruta del archivo JSON protegido donde se conserva la
 * configuración de alertas móviles y el registro de avisos previamente despachados.
 *
 * @return string Ruta absoluta del archivo de configuración de alertas.
 */
function obtenerRutaConfigAlertas(): string {
    return obtenerDirectorioRespaldos() . DIRECTORY_SEPARATOR . 'config_alertas_movil.json';
}

/**
 * La siguiente función lee la configuración vigente de notificaciones móviles desde disco,
 * inicializando valores predeterminados seguros cuando el archivo aún no ha sido creado.
 *
 * @return array Configuración asociativa de notificaciones móviles.
 */
function leerConfigAlertasMovil(): array {
    $ruta = obtenerRutaConfigAlertas();
    $base = [
        'activoPushExterno'     => false,
        'canalNtfy'             => '',
        'ultimasFirmasEnviadas' => []
    ];
    if (!is_file($ruta)) {
        return $base;
    }
    $leido = json_decode((string)@file_get_contents($ruta), true);
    if (!is_array($leido)) {
        return $base;
    }
    return array_merge($base, $leido);
}

/**
 * La siguiente función persiste en disco la configuración actualizada de notificaciones móviles.
 *
 * @param array $config Arreglo asociativo con las preferencias y firmas enviadas.
 * @return void
 */
function guardarConfigAlertasMovil(array $config): void {
    $ruta = obtenerRutaConfigAlertas();
    @file_put_contents($ruta, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

/**
 * La siguiente función consulta en MySQL todos los insumos textiles, hilos, cierres y prendas
 * activas cuyas existencias actuales se encuentran en nivel crítico o agotado.
 *
 * @param PDO $pdo Instancia activa de conexión PDO.
 * @return array Lista estructurada de alertas críticas detectadas.
 */
function consultarAlertasCriticasBodega(PDO $pdo): array {
    $alertas = [];

    // El siguiente bloque detecta telas, hilos y cierres cuyo stock actual es menor o igual al mínimo configurado.
    try {
        // Consulta optimizada sobre el índice compuesto B-Tree idx_insumo_clase_stock (clase, cantidad_actual, stock_minimo).
        $stmt = $pdo->query("
            SELECT id_insumo, codigo, clase, nombre, color, cantidad_actual, stock_minimo
            FROM insumos
            WHERE clase IN ('tela', 'hilo', 'cierre')
              AND cantidad_actual <= stock_minimo
            ORDER BY (cantidad_actual / GREATEST(stock_minimo, 1)) ASC, id_insumo ASC
        ");
        foreach ($stmt->fetchAll() as $fila) {
            $clase = (string)$fila['clase'];
            $unidad = $clase === 'hilo' ? 'hilos' : ($clase === 'cierre' ? 'cierres' : 'm');
            $actual = round((float)$fila['cantidad_actual'], 2);
            $minimo = round((float)$fila['stock_minimo'], 2);
            $codigo = (string)$fila['codigo'];

            $alertas[] = [
                'clave'   => 'INS-' . $codigo,
                'firma'   => 'INS-' . $codigo . ':' . $actual,
                'tipo'    => $clase,
                'codigo'  => $codigo,
                'titulo'  => $fila['nombre'] . ' (' . $fila['color'] . ')',
                'actual'  => $actual,
                'minimo'  => $minimo,
                'unidad'  => $unidad,
                'detalle' => "Quedan {$actual} {$unidad} (mínimo requerido: {$minimo} {$unidad})"
            ];
        }
    } catch (Throwable $e) {
        // Se continúa si la tabla de insumos aún no se encuentra poblada.
    }

    // El siguiente bloque verifica prendas escolares activas que presenten tallas agotadas o stock global reducido.
    try {
        $stmtPrendas = $pdo->query("
            SELECT id_prenda_stock, institucion, nombre, stock_tallas_json
            FROM prendas_escolares
            WHERE activa = 1
        ");
        foreach ($stmtPrendas->fetchAll() as $p) {
            $tallas = json_decode((string)($p['stock_tallas_json'] ?? '{}'), true) ?: [];
            $agotadas = [];
            $sumaTotal = 0;
            foreach (['S', 'M', 'L', 'XL', 'XXL'] as $t) {
                $cant = (int)($tallas[$t] ?? 0);
                $sumaTotal += $cant;
                if ($cant <= 0) {
                    $agotadas[] = $t;
                }
            }
            if ($sumaTotal <= 4 || count($agotadas) >= 2) {
                $idP = (int)$p['id_prenda_stock'];
                $textoTallas = !empty($agotadas)
                    ? ('Sin stock en talla(s): ' . implode(', ', $agotadas))
                    : ("Stock total bajo: {$sumaTotal} uds.");
                $alertas[] = [
                    'clave'   => 'PRE-' . $idP,
                    'firma'   => 'PRE-' . $idP . ':' . $sumaTotal . ':' . implode('-', $agotadas),
                    'tipo'    => 'prenda',
                    'codigo'  => 'PRE-' . $idP,
                    'titulo'  => $p['nombre'] . ' - ' . $p['institucion'],
                    'actual'  => $sumaTotal,
                    'minimo'  => 5,
                    'unidad'  => 'uds.',
                    'detalle' => $textoTallas
                ];
            }
        }
    } catch (Throwable $e) {
        // Se continúa sin interrumpir si la tabla aún no ha sido creada.
    }

    return $alertas;
}

/**
 * La siguiente función envía una notificación push instantánea hacia teléfonos Android o iOS
 * suscritos al canal configurado en el servicio gratuito ntfy.sh cuando está habilitado.
 *
 * @param string $canal  Identificador único del canal móvil configurado por el taller.
 * @param string $titulo Encabezado de la notificación móvil.
 * @param string $cuerpo Mensaje detallado con los insumos críticos.
 * @return bool Verdadero cuando el servidor push aceptó el despacho.
 */
function despacharPushMovilExterno(string $canal, string $titulo, string $cuerpo): bool {
    $canalLimpio = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim($canal));
    if ($canalLimpio === '') {
        return false;
    }

    $contexto = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: text/plain; charset=utf-8\r\n" .
                               "Title: " . str_replace(["\r", "\n"], ' ', $titulo) . "\r\n" .
                               "Priority: high\r\n" .
                               "Tags: warning,package\r\n",
            'content'       => $cuerpo,
            'timeout'       => 2.5,
            'ignore_errors' => true
        ]
    ]);

    $respuesta = @file_get_contents('https://ntfy.sh/' . $canalLimpio, false, $contexto);
    return $respuesta !== false;
}

/**
 * La siguiente función evalúa las alertas críticas actuales y despacha automáticamente un aviso
 * push móvil únicamente cuando aparece un nuevo quiebre de stock o disminuye aún más la cantidad.
 *
 * @param PDO $pdo Instancia activa de conexión PDO.
 * @return array Resumen completo de alertas activas y estado de notificación.
 */
function evaluarYNotificarFaltaStock(PDO $pdo): array {
    $alertas = consultarAlertasCriticasBodega($pdo);
    $config = leerConfigAlertasMovil();
    $previas = is_array($config['ultimasFirmasEnviadas'] ?? null) ? $config['ultimasFirmasEnviadas'] : [];

    $nuevasParaPush = [];
    $mapaActual = [];

    foreach ($alertas as $alerta) {
        $clave = $alerta['clave'];
        $mapaActual[$clave] = $alerta['actual'];

        if (!array_key_exists($clave, $previas) || (float)$alerta['actual'] < (float)$previas[$clave]) {
            $nuevasParaPush[] = $alerta;
        }
    }

    $pushEnviado = false;
    if (!empty($nuevasParaPush) && !empty($config['activoPushExterno']) && !empty($config['canalNtfy'])) {
        $lineas = array_map(static function (array $a): string {
            return '- ' . $a['titulo'] . ': ' . $a['detalle'];
        }, array_slice($nuevasParaPush, 0, 5));

        $cuerpo = "Se detecto falta de stock en bodega:\n" . implode("\n", $lineas);
        $pushEnviado = despacharPushMovilExterno(
            (string)$config['canalNtfy'],
            'Confecciones Marybet - Alerta de Stock Critico',
            $cuerpo
        );
    }

    if ($mapaActual !== $previas) {
        $config['ultimasFirmasEnviadas'] = $mapaActual;
        guardarConfigAlertasMovil($config);
    }

    return [
        'alertas'       => $alertas,
        'totalCriticos' => count($alertas),
        'pushEnviado'   => $pushEnviado,
        'configPush'    => [
            'activoPushExterno' => (bool)($config['activoPushExterno'] ?? false),
            'canalNtfy'         => (string)($config['canalNtfy'] ?? '')
        ]
    ];
}
