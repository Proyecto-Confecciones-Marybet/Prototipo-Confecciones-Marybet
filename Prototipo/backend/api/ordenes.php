<?php
/**
 * Endpoint API REST de Órdenes de Confección, Anticipos y KPIs del Dashboard
 * Implementa Casos de Uso 2, 3, 4 y 5 con Transacciones ACID en MySQL
 * Ruta: Prototipo/backend/api/ordenes.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

// =========================================================================
// 1. MÉTODO GET: OBTENER LISTADO DE ÓRDENES Y KPIs EN TIEMPO REAL (CASO DE USO 5)
// =========================================================================
if ($metodo === 'GET') {
    // A. Consultar todas las órdenes de confección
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

    // B. Calcular KPIs en tiempo real desde la base de datos (Caso de Uso 5)
    $ventasTotales = 0;
    $anticiposTotales = 0;
    $totalPrendas = 0;
    $enCorte = 0;
    $enCostura = 0;
    $listasRetiro = 0;

    foreach ($ordenesFormateadas as $ord) {
        $ventasTotales += $ord['total'];
        $anticiposTotales += $ord['anticipo'];
        $totalPrendas += $ord['cantidad'];

        if ($ord['estado'] === 'Pendiente' || $ord['estado'] === 'En Corte') {
            $enCorte += $ord['cantidad'];
        } elseif ($ord['estado'] === 'Confección' || $ord['estado'] === 'Terminaciones') {
            $enCostura += $ord['cantidad'];
        } elseif ($ord['estado'] === 'Terminada') {
            $listasRetiro += $ord['cantidad'];
        }
    }

    // C. Contar insumos en estado de Stock Crítico en bodega (Caso de Uso 4 / KPI 4)
    $stmtCriticos = $pdo->query("SELECT COUNT(*) FROM insumos WHERE cantidad_actual <= stock_minimo");
    $insumosCriticos = (int)$stmtCriticos->fetchColumn();

    responderJSON([
        'exito'   => true,
        'ordenes' => $ordenesFormateadas,
        'kpis'    => [
            'ventasTotales'    => $ventasTotales,
            'anticiposTotales' => $anticiposTotales,
            'totalOrdenes'     => count($ordenesFormateadas),
            'totalPrendas'     => $totalPrendas,
            'enCorte'          => $enCorte,
            'enCostura'        => $enCostura,
            'listasRetiro'     => $listasRetiro,
            'insumosCriticos'  => $insumosCriticos
        ]
    ]);
}

// =========================================================================
// 2. MÉTODOS POST, PUT Y DELETE: GESTIÓN TRANSACCIONAL DE ÓRDENES
// =========================================================================
if (in_array($metodo, ['POST', 'PUT', 'DELETE'])) {
    $entrada = json_decode(file_get_contents("php://input"), true) ?? [];
    $accion = $entrada['accion'] ?? '';

    // Compatibilidad con verbos HTTP estándar PUT y DELETE
    if ($metodo === 'PUT' && $accion === '') {
        $accion = 'actualizar_estado';
    } elseif ($metodo === 'DELETE' && $accion === '') {
        $accion = 'eliminar_orden';
    }

    $usuarioToken = verificarTokenJWT();
    $idUsuario = $usuarioToken['id_usuario'] ?? 1;

    // ---------------------------------------------------------------------
    // ACCIÓN A: REGISTRAR NUEVA ORDEN Y ANTICIPO + DESCUENTO AUTOMÁTICO DE STOCK (CASOS 2 Y 3)
    // ---------------------------------------------------------------------
    if ($accion === 'crear_orden') {
        $cliente       = trim($entrada['cliente'] ?? '');
        $telefono      = trim($entrada['telefono'] ?? '569');
        $prenda        = trim($entrada['prenda'] ?? '');
        $cantidad      = max(1, (int)($entrada['cantidad'] ?? 1));
        $tarifaVolumen = !empty($entrada['tarifaVolumen']) ? 1 : 0;
        $total         = max(0, (int)($entrada['total'] ?? 0));
        $anticipo      = max(0, (int)($entrada['anticipo'] ?? 0));
        $medioPago     = $entrada['medioPago'] ?? 'Transferencia';
        $telaPorPrenda = max(0.5, (float)($entrada['telaPorPrenda'] ?? 1.5));

        if ($cliente === '' || $prenda === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Completa el nombre del cliente/institución y la prenda solicitada.'], 400);
        }

        if (!in_array($medioPago, ['Transferencia', 'Efectivo', 'Terminal POS'])) {
            $medioPago = 'Transferencia';
        }

        // Cálculo exacto de metros de tela a descontar (Caso de Uso 3)
        $metrosADescontar = round($cantidad * $telaPorPrenda, 2);

        // Iniciar Transacción ACID en MySQL
        $pdo->beginTransaction();
        try {
            // 1. Generar código correlativo de la orden (ORD-2026-XX)
            $totalActual = (int)$pdo->query("SELECT COUNT(*) FROM ordenes_confeccion")->fetchColumn();
            $codigoOrden = 'ORD-2026-' . str_pad((string)($totalActual + 1), 2, '0', STR_PAD_LEFT);

            $stmtCheck = $pdo->prepare("SELECT id_orden FROM ordenes_confeccion WHERE codigo_orden = ?");
            $stmtCheck->execute([$codigoOrden]);
            if ($stmtCheck->fetch()) {
                $codigoOrden = 'ORD-2026-' . rand(10, 99);
            }

            // 2. Insertar la Orden de Confección en estado "Pendiente"
            $stmtOrden = $pdo->prepare("
                INSERT INTO ordenes_confeccion 
                (codigo_orden, id_usuario, nombre_cliente_institucion, telefono_contacto, descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado, medio_pago, estado_orden)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pendiente')
            ");
            $stmtOrden->execute([
                $codigoOrden,
                $idUsuario,
                $cliente,
                $telefono,
                $prenda,
                $cantidad,
                $tarifaVolumen,
                $total,
                $anticipo,
                $medioPago
            ]);
            $idNuevaOrden = (int)$pdo->lastInsertId();

            // 3. Insertar el Detalle de la Orden
            $precioUnitario = (int)round($total / $cantidad);
            $stmtDetalle = $pdo->prepare("
                INSERT INTO detalles_orden (id_orden, talla, cantidad, precio_unitario)
                VALUES (?, 'Lote Estándar', ?, ?)
            ");
            $stmtDetalle->execute([$idNuevaOrden, $cantidad, $precioUnitario]);

            // 4. <<include>> Registrar comprobante de pago en transacciones_pago
            if ($anticipo > 0) {
                $tipoPago = ($anticipo >= $total) ? 'Pago Completo' : 'Anticipo';
                $stmtPago = $pdo->prepare("
                    INSERT INTO transacciones_pago (id_orden, monto, tipo_pago, medio_pago)
                    VALUES (?, ?, ?, ?)
                ");
                $stmtPago->execute([$idNuevaOrden, $anticipo, $tipoPago, $medioPago]);
            }

            // 5. <<include>> Descontar inventario automáticamente en bodega (Caso de Uso 3)
            $esPrendaClinica = (stripos($prenda, 'Clínico') !== false || stripos($prenda, 'Delantal') !== false);
            $filtroCategoria = $esPrendaClinica ? '%Clínica%' : '%Franela%';

            $stmtInsumo = $pdo->prepare("
                SELECT * FROM insumos 
                WHERE clase = 'tela' AND (tipo_categoria LIKE ? OR nombre LIKE ?)
                ORDER BY cantidad_actual DESC
                LIMIT 1
            ");
            $stmtInsumo->execute([$filtroCategoria, $filtroCategoria]);
            $insumoTela = $stmtInsumo->fetch();

            // Si no coincide la categoría específica, toma la tela principal con mayor stock
            if (!$insumoTela) {
                $insumoTela = $pdo->query("SELECT * FROM insumos WHERE clase = 'tela' ORDER BY cantidad_actual DESC LIMIT 1")->fetch();
            }

            $alertaCriticaGenerada = false;
            $nombreTelaDescontada = 'Tela base de bodega';
            $stockRestanteTela = 0;

            if ($insumoTela) {
                $idInsumo = (int)$insumoTela['id_insumo'];
                $nombreTelaDescontada = $insumoTela['nombre'] . ' (' . $insumoTela['color'] . ')';
                $stockRestanteTela = max(0, (float)$insumoTela['cantidad_actual'] - $metrosADescontar);
                $motivoDescuento = "Descuento automático: Orden $codigoOrden ($cliente) [-{$metrosADescontar}m]";

                $updInsumo = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
                $updInsumo->execute([$stockRestanteTela, $motivoDescuento, $idInsumo]);

                $insMov = $pdo->prepare("
                    INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                    VALUES (?, ?, 'salida_orden', ?, ?, ?)
                ");
                $insMov->execute([$idInsumo, $idUsuario, -$metrosADescontar, $stockRestanteTela, $motivoDescuento]);

                // <<extend>> Verificar si se gatilla la alerta de stock crítico (Caso de Uso 3 y 4)
                if ($stockRestanteTela <= (float)$insumoTela['stock_minimo']) {
                    $alertaCriticaGenerada = true;
                }
            }

            // 6. Registrar en Auditoría y confirmar transacción ACID
            registrarAuditoria($pdo, $idUsuario, 'CREAR_ORDEN_CONFECCION', 'Ventas / Dashboard', "Creada $codigoOrden para $cliente por $$total (Descuento: {$metrosADescontar}m)");
            $pdo->commit();

            responderJSON([
                'exito'               => true,
                'mensaje'             => "Orden $codigoOrden registrada con éxito.",
                'id'                  => $idNuevaOrden,
                'codigo'              => $codigoOrden,
                'metrosDescontados'   => $metrosADescontar,
                'telaUtilizada'       => $nombreTelaDescontada,
                'stockRestanteTela'   => $stockRestanteTela,
                'alertaStockCritico'  => $alertaCriticaGenerada
            ], 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON([
                'exito'   => false,
                'mensaje' => 'Error transaccional al registrar la orden en MySQL.',
                'detalle' => $e->getMessage()
            ], 500);
        }
    }

    // ---------------------------------------------------------------------
    // ACCIÓN B: ACTUALIZAR ESTADO DE LA ORDEN DE CONFECCIÓN (CASO DE USO 4)
    // ---------------------------------------------------------------------
    if ($accion === 'actualizar_estado') {
        $idOrden     = (int)($entrada['id'] ?? 0);
        $nuevoEstado = trim($entrada['estado'] ?? 'Pendiente');

        $estadosPermitidos = ['Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada'];
        if (!in_array($nuevoEstado, $estadosPermitidos)) {
            responderJSON(['exito' => false, 'mensaje' => 'Estado de producción no válido.'], 400);
        }

        $upd = $pdo->prepare("UPDATE ordenes_confeccion SET estado_orden = ? WHERE id_orden = ?");
        $upd->execute([$nuevoEstado, $idOrden]);

        registrarAuditoria($pdo, $idUsuario, 'ACTUALIZAR_ESTADO_ORDEN', 'Producción / Dashboard', "Orden ID #$idOrden actualizada a estado: $nuevoEstado");

        responderJSON([
            'exito'   => true,
            'estado'  => $nuevoEstado,
            'mensaje' => "Estado actualizado a '$nuevoEstado'."
        ]);
    }

    // ---------------------------------------------------------------------
    // ACCIÓN C: <<extend>> REGISTRAR MERMA O INCIDENTE EN UNA ORDEN (CASO DE USO 4)
    // ---------------------------------------------------------------------
    if ($accion === 'registrar_merma_orden') {
        $idOrden      = (int)($entrada['id'] ?? 0);
        $metrosMerma  = max(0.5, (float)($entrada['metros'] ?? 1));
        $motivoMerma  = trim($entrada['motivo'] ?? 'Incidente en corte/costura de orden');

        $stmtOrd = $pdo->prepare("SELECT codigo_orden, nombre_cliente_institucion FROM ordenes_confeccion WHERE id_orden = ? LIMIT 1");
        $stmtOrd->execute([$idOrden]);
        $ord = $stmtOrd->fetch();

        if (!$ord) {
            responderJSON(['exito' => false, 'mensaje' => 'Orden no encontrada.'], 404);
        }

        $pdo->beginTransaction();
        try {
            $insumo = $pdo->query("SELECT * FROM insumos WHERE clase = 'tela' ORDER BY cantidad_actual DESC LIMIT 1")->fetch();
            if ($insumo) {
                $nuevoStock = max(0, (float)$insumo['cantidad_actual'] - $metrosMerma);
                $detalleTxt = "Merma en {$ord['codigo_orden']} (-{$metrosMerma}m): $motivoMerma";

                $upd = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
                $upd->execute([$nuevoStock, $detalleTxt, $insumo['id_insumo']]);

                $insMov = $pdo->prepare("
                    INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                    VALUES (?, ?, 'merma', ?, ?, ?)
                ");
                $insMov->execute([$insumo['id_insumo'], $idUsuario, -$metrosMerma, $nuevoStock, $detalleTxt]);
            }

            registrarAuditoria($pdo, $idUsuario, 'MERMA_ORDEN_PRODUCCION', 'Producción', "Merma de {$metrosMerma}m en {$ord['codigo_orden']}: $motivoMerma");
            $pdo->commit();

            responderJSON(['exito' => true, 'mensaje' => "Merma de {$metrosMerma}m registrada en el Kardex de inventario."]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudo registrar la merma.'], 500);
        }
    }

    // ---------------------------------------------------------------------
    // ACCIÓN D: ANULAR / ELIMINAR ORDEN ERRÓNEA (DELETE)
    // ---------------------------------------------------------------------
    if ($accion === 'eliminar_orden') {
        $idOrden = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM ordenes_confeccion WHERE id_orden = ?");
        $del->execute([$idOrden]);

        registrarAuditoria($pdo, $idUsuario, 'ELIMINAR_ORDEN', 'Ventas / Dashboard', "Orden eliminada ID #$idOrden");
        responderJSON(['exito' => true, 'mensaje' => 'Orden anulada correctamente.']);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida en el módulo de órdenes.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);