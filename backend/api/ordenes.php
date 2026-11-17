<?php
/**
 * Endpoint API REST del Dashboard e Historial de Ventas Entregadas
 * Conecta en tiempo real con Clientes e Inventario en MySQL
 * Ruta: Prototipo/backend/api/ordenes.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

// =========================================================================
// 1. MÉTODO GET: OBTENER VENTAS ENTREGADAS Y KPIs EN TIEMPO REAL
// =========================================================================
if ($metodo === 'GET') {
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

// =========================================================================
// 2. MÉTODO POST: REGISTRAR VENTA ENTREGADA, EDITAR VENTA O ELIMINAR
// =========================================================================
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents("php://input"), true) ?? [];
    $accion = $entrada['accion'] ?? '';

    $usuarioToken = verificarTokenJWT();
    $idUsuario = $usuarioToken['id_usuario'] ?? 1;

    // A. REGISTRAR NUEVA VENTA ENTREGADA Y DESCONTAR TELA EN INVENTARIO
    if ($accion === 'crear_orden') {
        $cliente       = trim($entrada['cliente'] ?? '');
        $telefono      = trim($entrada['telefono'] ?? '569');
        $prenda        = trim($entrada['prenda'] ?? '');
        $cantidad      = max(1, (int)($entrada['cantidad'] ?? 1));
        $tarifaVolumen = !empty($entrada['tarifaVolumen']) ? 1 : 0;
        $total         = max(0, (int)($entrada['total'] ?? 0));
        $anticipo      = max(0, (int)($entrada['anticipo'] ?? $total));
        $medioPago     = $entrada['medioPago'] ?? 'Transferencia';
        $telaPorPrenda = max(0.5, (float)($entrada['telaPorPrenda'] ?? 1.80));
        $estadoInicial = $entrada['estadoInicial'] ?? 'Terminada';

        if ($cliente === '' || $prenda === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Completa el cliente y la prenda entregada.'], 400);
        }

        $metrosADescontar = round($cantidad * $telaPorPrenda, 2);

        $pdo->beginTransaction();
        try {
            $totalActual = (int)$pdo->query("SELECT COUNT(*) FROM ordenes_confeccion")->fetchColumn();
            $codigoOrden = 'VEN-2026-' . str_pad((string)($totalActual + 1), 2, '0', STR_PAD_LEFT);

            $stmtCheck = $pdo->prepare("SELECT id_orden FROM ordenes_confeccion WHERE codigo_orden = ?");
            $stmtCheck->execute([$codigoOrden]);
            if ($stmtCheck->fetch()) {
                $codigoOrden = 'VEN-2026-' . rand(10, 99);
            }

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

            // Descuento automático en bodega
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

            registrarAuditoria($pdo, $idUsuario, 'REGISTRAR_VENTA_ENTREGADA', 'Dashboard Ventas', "Venta $codigoOrden ($cliente) Ganancia: $$total");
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

    // B. EDITAR UNA VENTA DEL HISTORIAL
    if ($accion === 'editar_venta') {
        $idOrden   = (int)($entrada['id'] ?? 0);
        $cliente   = trim($entrada['cliente'] ?? '');
        $prenda    = trim($entrada['prenda'] ?? '');
        $cantidad  = max(1, (int)($entrada['cantidad'] ?? 1));
        $medioPago = $entrada['medioPago'] ?? 'Transferencia';
        $total     = max(0, (int)($entrada['total'] ?? 0));

        $upd = $pdo->prepare("
            UPDATE ordenes_confeccion 
            SET nombre_cliente_institucion = ?, descripcion_prenda = ?, cantidad_prendas = ?, medio_pago = ?, monto_total = ?, anticipo_pagado = ?
            WHERE id_orden = ?
        ");
        $upd->execute([$cliente, $prenda, $cantidad, $medioPago, $total, $total, $idOrden]);

        responderJSON(['exito' => true, 'mensaje' => 'Venta actualizada correctamente.']);
    }

    // C. ELIMINAR REGISTRO DE VENTA
    if ($accion === 'eliminar_orden') {
        $idOrden = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM ordenes_confeccion WHERE id_orden = ?");
        $del->execute([$idOrden]);
        responderJSON(['exito' => true]);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método no permitido.'], 405);