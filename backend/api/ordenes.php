<?php
/**
 * Endpoint API REST de Gestión de Órdenes de Confección, Ventas Entregadas e Indicadores Clave (KPI).
 *
 * El presente controlador provee al panel administrativo el listado histórico y operativo de las órdenes
 * de confección y ventas entregadas, calcula en tiempo real la cantidad de insumos en estado crítico
 * y ejecuta de manera transaccional el registro de nuevas ventas con descuento automático en bodega.
 *
 * Ruta: Prototipo/backend/api/ordenes.php
 */

/**
 * El siguiente bloque establece directivas HTTP de control de caché para garantizar que los indicadores
 * financieros y estados de producción reflejen información actualizada en cada consulta.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/**
 * El siguiente conjunto de instrucciones incorpora la conexión PDO y las funciones de seguridad JWT/RBAC.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

/**
 * La siguiente constante define las modalidades de pago válidas admitidas al registrar o editar una transacción comercial.
 */
const MEDIOS_PAGO_VALIDOS = ['Transferencia', 'Efectivo', 'Terminal POS'];

/**
 * La siguiente constante define el conjunto de etapas operativas válidas para una orden de confección en el taller.
 */
const ESTADOS_ORDEN_VALIDOS = ['Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada'];

/**
 * El siguiente bloque inicializa la instancia de conexión a la base de datos y determina el método HTTP recibido.
 */
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Esta sección procesa las solicitudes HTTP GET destinadas a obtener el registro completo de órdenes
 * de confección y el indicador cuantitativo de insumos bajo stock mínimo, restringido a personal autorizado.
 */
if ($metodo === 'GET') {
    requerirRol(['admin', 'operario']);

    // El siguiente conjunto de instrucciones recupera las órdenes de confección ordenadas desde la más reciente.
    $stmtOrdenes = $pdo->query("
        SELECT 
            id_orden,
            codigo_orden,
            nombre_cliente_institucion,
            telefono_contacto,
            descripcion_prenda,
            cantidad_prendas,
            aplica_tarifa_volumen,
            monto_total,
            anticipo_pagado,
            medio_pago,
            estado_orden,
            DATE_FORMAT(fecha_orden, '%d/%m/%Y') AS fecha_formateada
        FROM ordenes_confeccion
        ORDER BY id_orden DESC
    ");
    $filasOrdenes = $stmtOrdenes->fetchAll();

    // Esta sección transforma los registros relacionales al contrato JSON requerido por el tablero administrativo.
    $ordenesFormateadas = array_map(function ($row) {
        return [
            'id'            => (int)$row['id_orden'],
            'codigo'        => $row['codigo_orden'],
            'fecha'         => $row['fecha_formateada'],
            'cliente'       => $row['nombre_cliente_institucion'],
            'telefono'      => $row['telefono_contacto'],
            'prenda'        => $row['descripcion_prenda'],
            'cantidad'      => (int)$row['cantidad_prendas'],
            'tarifaVolumen' => (int)$row['aplica_tarifa_volumen'] === 1,
            'total'         => (int)$row['monto_total'],
            'anticipo'      => (int)$row['anticipo_pagado'],
            'medioPago'     => $row['medio_pago'],
            'estado'        => $row['estado_orden']
        ];
    }, $filasOrdenes);

    // El siguiente bloque contabiliza los insumos cuyas existencias actuales son iguales o inferiores al umbral mínimo definido.
    $stmtCriticos = $pdo->query("SELECT COUNT(*) FROM insumos WHERE cantidad_actual <= stock_minimo");
    $insumosCriticos = (int)$stmtCriticos->fetchColumn();

    responderJSON([
        'exito'   => true,
        'ordenes' => $ordenesFormateadas,
        'kpis'    => [
            'insumosCriticos' => $insumosCriticos
        ]
    ]);
}

/**
 * Esta sección procesa las solicitudes HTTP POST orientadas al alta transaccional de ventas entregadas,
 * la modificación de registros comerciales históricos y la eliminación de órdenes por personal autorizado.
 */
if ($metodo === 'POST') {
    $usuarioToken = requerirRol(['admin', 'operario']);
    $idUsuario = (int)$usuarioToken['id_usuario'];

    // El siguiente gancho comprueba al cierre de la orden si algún material quedó en nivel crítico para alertar al móvil.
    require_once __DIR__ . '/../config/notificador_stock.php';
    register_shutdown_function(static function () use ($pdo): void {
        try { evaluarYNotificarFaltaStock($pdo); } catch (Throwable $e) {}
    });

    $entrada = json_decode(file_get_contents("php://input"), true) ?? [];
    $accion = $entrada['accion'] ?? '';

    /**
     * Esta subsección registra de manera atómica una nueva orden o venta entregada, calcula el consumo
     * total de tela asociado, descuenta el metraje desde bodega e inserta la trazabilidad en Kardex y auditoría.
     */
    if ($accion === 'crear_orden') {
        $cliente       = trim($entrada['cliente'] ?? '');
        $telefono      = trim($entrada['telefono'] ?? '569');
        $prenda        = trim($entrada['prenda'] ?? '');
        $cantidad      = max(1, (int)($entrada['cantidad'] ?? 1));
        $tarifaVolumen = !empty($entrada['tarifaVolumen']) ? 1 : 0;
        $total         = max(0, (int)($entrada['total'] ?? 0));
        $anticipo      = max(0, (int)($entrada['anticipo'] ?? $total));
        $medioRaw      = $entrada['medioPago'] ?? 'Transferencia';
        $medioPago     = in_array($medioRaw, MEDIOS_PAGO_VALIDOS, true) ? $medioRaw : 'Transferencia';
        $telaPorPrenda = max(0.5, (float)($entrada['telaPorPrenda'] ?? 1.80));
        $estadoRaw     = $entrada['estadoInicial'] ?? 'Terminada';
        $estadoInicial = in_array($estadoRaw, ESTADOS_ORDEN_VALIDOS, true) ? $estadoRaw : 'Terminada';

        if ($cliente === '' || $prenda === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Completa el cliente y la prenda entregada.'], 400);
        }

        // El siguiente cálculo determina el metraje lineal total requerido según el volumen de prendas y su rendimiento unitario.
        $metrosADescontar = round($cantidad * $telaPorPrenda, 2);

        $pdo->beginTransaction();
        try {
            // Esta sección genera un código correlativo único para la venta y previene colisiones con registros previos.
            $totalActual = (int)$pdo->query("SELECT COUNT(*) FROM ordenes_confeccion")->fetchColumn();
            $codigoOrden = 'VEN-2026-' . str_pad((string)($totalActual + 1), 2, '0', STR_PAD_LEFT);

            $stmtCheck = $pdo->prepare("SELECT id_orden FROM ordenes_confeccion WHERE codigo_orden = ?");
            $stmtCheck->execute([$codigoOrden]);
            if ($stmtCheck->fetch()) {
                $codigoOrden = 'VEN-2026-' . rand(10, 99);
            }

            // El siguiente bloque inserta el registro de la orden comercial en la tabla de órdenes de confección.
            $stmtOrden = $pdo->prepare("
                INSERT INTO ordenes_confeccion 
                (codigo_orden, id_usuario, nombre_cliente_institucion, telefono_contacto, descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado, medio_pago, estado_orden)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtOrden->execute([
                $codigoOrden, $idUsuario, $cliente, $telefono, $prenda,
                $cantidad, $tarifaVolumen, $total, $anticipo, $medioPago, $estadoInicial
            ]);
            $idNuevaOrden = (int)$pdo->lastInsertId();

            // Esta sección selecciona la tela con mayor disponibilidad en bodega y aplica la deducción de metraje con registro en Kardex.
            $insumoTela = $pdo->query("SELECT * FROM insumos WHERE clase = 'tela' ORDER BY cantidad_actual DESC LIMIT 1")->fetch();
            $nombreTelaDescontada = 'Tela en bodega';
            $alertaCriticaGenerada = false;

            if ($insumoTela) {
                $idInsumo = (int)$insumoTela['id_insumo'];
                $nombreTelaDescontada = $insumoTela['nombre'] . ' (' . $insumoTela['color'] . ')';
                $stockRestante = max(0, (float)$insumoTela['cantidad_actual'] - $metrosADescontar);
                $motivo = "Venta entregada $codigoOrden ($cliente) [-{$metrosADescontar}m]";

                $upd = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
                $upd->execute([$stockRestante, $motivo, $idInsumo]);

                $insMov = $pdo->prepare("
                    INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                    VALUES (?, ?, 'salida_orden', ?, ?, ?)
                ");
                $insMov->execute([$idInsumo, $idUsuario, -$metrosADescontar, $stockRestante, $motivo]);

                if ($stockRestante <= (float)$insumoTela['stock_minimo']) {
                    $alertaCriticaGenerada = true;
                }
            }

            registrarAuditoria($pdo, $idUsuario, 'REGISTRAR_VENTA_ENTREGADA', 'Dashboard Ventas', "Venta {$codigoOrden} ({$cliente}) Ganancia: \${$total}");
            $pdo->commit();

            responderJSON([
                'exito'              => true,
                'id'                 => $idNuevaOrden,
                'codigo'             => $codigoOrden,
                'metrosDescontados'  => $metrosADescontar,
                'telaUtilizada'      => $nombreTelaDescontada,
                'alertaStockCritico' => $alertaCriticaGenerada
            ], 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al guardar la venta.'], 500);
        }
    }

    /**
     * Esta subsección modifica los atributos descriptivos, cuantitativos y financieros de una orden registrada en el historial.
     */
    if ($accion === 'editar_venta') {
        $idOrden   = (int)($entrada['id'] ?? 0);
        $cliente   = trim($entrada['cliente'] ?? '');
        $prenda    = trim($entrada['prenda'] ?? '');
        $cantidad  = max(1, (int)($entrada['cantidad'] ?? 1));
        $medioRaw  = $entrada['medioPago'] ?? 'Transferencia';
        $medioPago = in_array($medioRaw, MEDIOS_PAGO_VALIDOS, true) ? $medioRaw : 'Transferencia';
        $total     = max(0, (int)($entrada['total'] ?? 0));

        $upd = $pdo->prepare("
            UPDATE ordenes_confeccion 
            SET nombre_cliente_institucion = ?, descripcion_prenda = ?, cantidad_prendas = ?, medio_pago = ?, monto_total = ?, anticipo_pagado = ?
            WHERE id_orden = ?
        ");
        $upd->execute([$cliente, $prenda, $cantidad, $medioPago, $total, $total, $idOrden]);

        responderJSON(['exito' => true, 'mensaje' => 'Venta actualizada correctamente.']);
    }

    /**
     * Esta subsección elimina un registro de la tabla de órdenes de confección a partir de su identificador primario.
     */
    if ($accion === 'eliminar_orden') {
        $idOrden = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM ordenes_confeccion WHERE id_orden = ?");
        $del->execute([$idOrden]);
        responderJSON(['exito' => true]);
    }

    // El siguiente bloque rechaza con estado HTTP 400 las solicitudes que contengan una acción desconocida.
    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida.'], 400);
}

/**
 * La siguiente instrucción retorna un error HTTP 405 cuando el método HTTP utilizado no corresponde a GET o POST.
 */
responderJSON(['exito' => false, 'mensaje' => 'Método no permitido.'], 405);
