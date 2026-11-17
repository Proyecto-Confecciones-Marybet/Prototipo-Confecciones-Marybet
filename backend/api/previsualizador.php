<?php
/**
 * Endpoint API REST del Previsualizador 2D (Guardado de Capas JSON y Cotizaciones)
 * Implementa el Caso de Uso 1 y conecta con Órdenes de Confección
 * Ruta: Prototipo/backend/api/previsualizador.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Asegura que la tabla disenos_previsualizacion exista con soporte JSON completo
 * para almacenar colores, variantes (cierre/gorro), consumo de tela y capas 2D.
 */
function inicializarTablaDisenos2D(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS disenos_previsualizacion (
            id_diseno INT AUTO_INCREMENT PRIMARY KEY,
            codigo_diseno VARCHAR(30) NOT NULL UNIQUE,
            id_usuario INT DEFAULT NULL,
            nombre_cliente_colegio VARCHAR(150) NOT NULL DEFAULT 'Cliente Mostrador',
            telefono_contacto VARCHAR(30) DEFAULT '569',
            categoria_prenda VARCHAR(50) NOT NULL DEFAULT 'poleron',
            modelo_nombre VARCHAR(120) NOT NULL,
            tela_seleccionada VARCHAR(100) NOT NULL,
            variante_cierre VARCHAR(40) NOT NULL DEFAULT 'Con cierre',
            variante_gorro VARCHAR(40) NOT NULL DEFAULT 'Con gorro',
            cantidad_prendas INT NOT NULL DEFAULT 1,
            gasto_unitario_m DECIMAL(6,2) NOT NULL DEFAULT 1.80,
            gasto_total_m DECIMAL(8,2) NOT NULL DEFAULT 1.80,
            monto_total_estimado INT NOT NULL DEFAULT 25000,
            configuracion_json JSON NOT NULL,
            fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Verificar columnas adicionales por si la tabla fue creada con una versión previa del SQL
    $columnas = $pdo->query("SHOW COLUMNS FROM disenos_previsualizacion")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('codigo_diseno', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN codigo_diseno VARCHAR(30) NOT NULL DEFAULT 'DIS-2026-01' AFTER id_diseno");
    }
    if (!in_array('nombre_cliente_colegio', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN nombre_cliente_colegio VARCHAR(150) NOT NULL DEFAULT 'Cliente Mostrador'");
    }
    if (!in_array('telefono_contacto', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN telefono_contacto VARCHAR(30) DEFAULT '569'");
    }
    if (!in_array('variante_cierre', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN variante_cierre VARCHAR(40) NOT NULL DEFAULT 'Con cierre'");
    }
    if (!in_array('variante_gorro', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN variante_gorro VARCHAR(40) NOT NULL DEFAULT 'Con gorro'");
    }
    if (!in_array('cantidad_prendas', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN cantidad_prendas INT NOT NULL DEFAULT 1");
    }
    if (!in_array('gasto_unitario_m', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN gasto_unitario_m DECIMAL(6,2) NOT NULL DEFAULT 1.80");
    }
    if (!in_array('gasto_total_m', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN gasto_total_m DECIMAL(8,2) NOT NULL DEFAULT 1.80");
    }
    if (!in_array('monto_total_estimado', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN monto_total_estimado INT NOT NULL DEFAULT 25000");
    }
}

inicializarTablaDisenos2D($pdo);

// =========================================================================
// 1. MÉTODO GET: LISTAR DISEÑOS 2D GUARDADOS EN MYSQL
// =========================================================================
if ($metodo === 'GET') {
    $stmt = $pdo->query("
        SELECT 
            id_diseno,
            codigo_diseno,
            nombre_cliente_colegio,
            telefono_contacto,
            categoria_prenda,
            modelo_nombre,
            tela_seleccionada,
            variante_cierre,
            variante_gorro,
            cantidad_prendas,
            gasto_unitario_m,
            gasto_total_m,
            monto_total_estimado,
            configuracion_json,
            DATE_FORMAT(fecha_creacion, '%d/%m/%Y %H:%i') AS fecha_formateada
        FROM disenos_previsualizacion
        ORDER BY id_diseno DESC
        LIMIT 30
    ");
    $filas = $stmt->fetchAll();

    $disenos = array_map(function ($r) {
        return [
            'id'              => (int)$r['id_diseno'],
            'codigo'          => $r['codigo_diseno'],
            'cliente'         => $r['nombre_cliente_colegio'],
            'telefono'        => $r['telefono_contacto'],
            'categoria'       => $r['categoria_prenda'],
            'modeloNombre'    => $r['modelo_nombre'],
            'tela'            => $r['tela_seleccionada'],
            'varianteCierre'  => $r['variante_cierre'],
            'varianteGorro'   => $r['variante_gorro'],
            'cantidad'        => (int)$r['cantidad_prendas'],
            'gastoUnitario'   => (float)$r['gasto_unitario_m'],
            'gastoTotal'      => (float)$r['gasto_total_m'],
            'montoEstimado'   => (int)$r['monto_total_estimado'],
            'fecha'           => $r['fecha_formateada'],
            'configuracion'   => json_decode($r['configuracion_json'] ?? '{}', true)
        ];
    }, $filas);

    responderJSON([
        'exito'   => true,
        'disenos' => $disenos
    ]);
}

// =========================================================================
// 2. MÉTODO POST: GUARDAR DISEÑO 2D, ENVIAR A ÓRDENES O ELIMINAR
// =========================================================================
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents("php://input"), true) ?? [];
    $accion = $entrada['accion'] ?? '';

    $usuarioToken = verificarTokenJWT();
    $idUsuario = $usuarioToken['id_usuario'] ?? null;

    // ---------------------------------------------------------------------
    // ACCIÓN A: GUARDAR DISEÑO 2D Y OPCIONALMENTE CREAR ORDEN EN EL TALLER
    // ---------------------------------------------------------------------
    if ($accion === 'guardar_diseno') {
        $cliente        = trim($entrada['cliente'] ?? 'Cliente Mostrador');
        $telefono       = trim($entrada['telefono'] ?? '569');
        $categoria      = trim($entrada['categoria'] ?? 'poleron');
        $modeloNombre   = trim($entrada['modeloNombre'] ?? 'Polerón Generacional');
        $tela           = trim($entrada['tela'] ?? 'Franela');
        $varianteCierre = trim($entrada['varianteCierre'] ?? 'Con cierre');
        $varianteGorro  = trim($entrada['varianteGorro'] ?? 'Con gorro');
        $cantidad       = max(1, (int)($entrada['cantidad'] ?? 1));
        $gastoUnitario  = max(0.5, (float)($entrada['gastoUnitario'] ?? 1.80));
        $gastoTotal     = round($cantidad * $gastoUnitario, 2);
        $montoEstimado  = max(0, (int)($entrada['montoEstimado'] ?? 25000));
        $crearOrden     = !empty($entrada['enviarADashboard']);
        $configJson     = $entrada['configuracion'] ?? [];

        if ($cliente === '') {
            $cliente = 'Cliente Web / Mostrador';
        }

        $pdo->beginTransaction();
        try {
            $totalDisenos = (int)$pdo->query("SELECT COUNT(*) FROM disenos_previsualizacion")->fetchColumn();
            $codigoDiseno = 'DIS-2026-' . str_pad((string)($totalDisenos + 1), 2, '0', STR_PAD_LEFT);

            $stmtCheck = $pdo->prepare("SELECT id_diseno FROM disenos_previsualizacion WHERE codigo_diseno = ?");
            $stmtCheck->execute([$codigoDiseno]);
            if ($stmtCheck->fetch()) {
                $codigoDiseno = 'DIS-2026-' . rand(100, 999);
            }

            $stmtInsert = $pdo->prepare("
                INSERT INTO disenos_previsualizacion
                (codigo_diseno, id_usuario, nombre_cliente_colegio, telefono_contacto, categoria_prenda, modelo_nombre, tela_seleccionada, variante_cierre, variante_gorro, cantidad_prendas, gasto_unitario_m, gasto_total_m, monto_total_estimado, configuracion_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtInsert->execute([
                $codigoDiseno,
                $idUsuario,
                $cliente,
                $telefono,
                $categoria,
                $modeloNombre,
                $tela,
                $varianteCierre,
                $varianteGorro,
                $cantidad,
                $gastoUnitario,
                $gastoTotal,
                $montoEstimado,
                json_encode($configJson, JSON_UNESCAPED_UNICODE)
            ]);
            $nuevoIdDiseno = (int)$pdo->lastInsertId();

            $codigoOrdenCreada = null;
            if ($crearOrden) {
                $totalOrd = (int)$pdo->query("SELECT COUNT(*) FROM ordenes_confeccion")->fetchColumn();
                $codigoOrdenCreada = 'ORD-2026-' . str_pad((string)($totalOrd + 1), 2, '0', STR_PAD_LEFT);
                $aplicaVolumen = ($cantidad >= 15) ? 1 : 0;
                $anticipoSugerido = (int)round($montoEstimado * 0.5);
                $descCompleta = "$modeloNombre ($varianteCierre • $varianteGorro) | Tela: $tela [$codigoDiseno]";

                $stmtOrd = $pdo->prepare("
                    INSERT INTO ordenes_confeccion
                    (codigo_orden, id_usuario, nombre_cliente_institucion, telefono_contacto, descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado, medio_pago, estado_orden)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Transferencia', 'Pendiente')
                ");
                $stmtOrd->execute([
                    $codigoOrdenCreada,
                    $idUsuario ?? 1,
                    $cliente,
                    $telefono,
                    $descCompleta,
                    $cantidad,
                    $aplicaVolumen,
                    $montoEstimado,
                    $anticipoSugerido
                ]);
            }

            registrarAuditoria($pdo, $idUsuario ?? 1, 'GUARDAR_DISENO_2D', 'Previsualizador 2D', "Guardado $codigoDiseno ($modeloNombre - $gastoTotal m)");
            $pdo->commit();

            responderJSON([
                'exito'       => true,
                'id'          => $nuevoIdDiseno,
                'codigo'      => $codigoDiseno,
                'codigoOrden' => $codigoOrdenCreada,
                'gastoTotal'  => $gastoTotal,
                'mensaje'     => "Diseño 2D ($codigoDiseno) guardado correctamente en MySQL."
            ], 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON([
                'exito'   => false,
                'mensaje' => 'Error al guardar el diseño en la base de datos.',
                'detalle' => $e->getMessage()
            ], 500);
        }
    }

    // ---------------------------------------------------------------------
    // ACCIÓN B: ELIMINAR UN DISEÑO GUARDADO
    // ---------------------------------------------------------------------
    if ($accion === 'eliminar_diseno') {
        $idDiseno = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM disenos_previsualizacion WHERE id_diseno = ?");
        $del->execute([$idDiseno]);

        registrarAuditoria($pdo, $idUsuario ?? 1, 'ELIMINAR_DISENO_2D', 'Previsualizador 2D', "Eliminado diseño ID #$idDiseno");
        responderJSON(['exito' => true, 'mensaje' => 'Diseño eliminado correctamente.']);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida en previsualizador.php.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);