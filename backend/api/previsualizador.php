<?php
/**
 * Endpoint API REST del Previsualizador Interactivo 2D y Estimación de Cotizaciones.
 *
 * El presente controlador gestiona la persistencia relacional y documental (JSON) de las propuestas
 * gráficas generadas en el configurador bidimensional de prendas, permitiendo la consulta diferenciada
 * por rol de usuario, la derivación transaccional hacia órdenes de confección del taller y la baja controlada.
 *
 * Ruta: Prototipo/backend/api/previsualizador.php
 */

/**
 * El siguiente bloque establece directivas HTTP para deshabilitar el almacenamiento en caché
 * de los diseños y cotizaciones dinámicas gestionadas por el previsualizador.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/**
 * El siguiente conjunto de instrucciones incorpora los módulos de acceso a base de datos y autenticación JWT.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

/**
 * El siguiente bloque obtiene la instancia activa de conexión PDO e identifica el método HTTP de la solicitud.
 */
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * La siguiente función asegura la existencia e integridad estructural de la tabla destinada a almacenar
 * los diseños bidimensionales, sus parámetros constructivos, el cálculo de consumo textil y la configuración JSON de capas.
 *
 * @param PDO $pdo Instancia activa de conexión a la base de datos.
 * @return void
 */
function inicializarTablaDisenos2D(PDO $pdo) {
    // El siguiente bloque define y crea la tabla de diseños de previsualización si aún no se encuentra presente en el esquema.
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
            aprobado_cliente TINYINT(1) NOT NULL DEFAULT 1,
            configuracion_json JSON NOT NULL,
            fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // El siguiente conjunto de instrucciones inspecciona las columnas vigentes de la tabla y garantiza la presencia de todos los atributos requeridos.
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
    if (!in_array('aprobado_cliente', $columnas)) {
        $pdo->exec("ALTER TABLE disenos_previsualizacion ADD COLUMN aprobado_cliente TINYINT(1) NOT NULL DEFAULT 1 AFTER monto_total_estimado");
    }

    // El siguiente índice compuesto B-Tree acelera la carga (< 1.0 s) de diseños 2D por usuario, modelo de prenda y estado de aprobación.
    if (function_exists('asegurarIndiceCompuesto')) {
        asegurarIndiceCompuesto($pdo, 'disenos_previsualizacion', 'idx_diseno_prenda_estado', 'id_usuario, modelo_nombre, aprobado_cliente');
    }
}

/**
 * La siguiente instrucción ejecuta la validación estructural de la tabla antes de procesar la solicitud HTTP.
 */
inicializarTablaDisenos2D($pdo);

/**
 * Esta sección procesa las solicitudes HTTP GET orientadas a recuperar el historial de diseños 2D almacenados,
 * aplicando aislamiento por propietario para clientes y visibilidad global para personal administrativo y operativo.
 */
if ($metodo === 'GET') {
    $usuarioToken = verificarTokenJWT();
    if (!$usuarioToken) {
        responderJSON(['exito' => true, 'disenos' => []]);
    }

    // El siguiente bloque aprovecha el índice compuesto idx_diseno_prenda_estado (id_usuario, modelo_nombre, aprobado_cliente).
    $esAdmin = in_array($usuarioToken['rol'] ?? '', ['admin', 'operario'], true);
    $condiciones = [];
    $parametros = [];

    if (!$esAdmin) {
        $condiciones[] = "id_usuario = ?";
        $parametros[] = (int)$usuarioToken['id_usuario'];
    } elseif (!empty($_GET['id_usuario'])) {
        $condiciones[] = "id_usuario = ?";
        $parametros[] = (int)$_GET['id_usuario'];
    }

    if (!empty($_GET['modelo'])) {
        $condiciones[] = "modelo_nombre = ?";
        $parametros[] = trim((string)$_GET['modelo']);
    }

    if (isset($_GET['aprobado']) && $_GET['aprobado'] !== '') {
        $condiciones[] = "aprobado_cliente = ?";
        $parametros[] = ((int)$_GET['aprobado'] === 1) ? 1 : 0;
    }

    $whereSql = !empty($condiciones) ? ("WHERE " . implode(" AND ", $condiciones)) : "";
    $stmt = $pdo->prepare("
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
            aprobado_cliente,
            configuracion_json,
            DATE_FORMAT(fecha_creacion, '%d/%m/%Y %H:%i') AS fecha_formateada
        FROM disenos_previsualizacion
        {$whereSql}
        ORDER BY id_diseno DESC
        LIMIT 30
    ");
    $stmt->execute($parametros);
    $filas = $stmt->fetchAll();

    // Esta sección normaliza cada registro recuperado y decodifica su objeto JSON de configuración cromática y gráfica.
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
            'aprobadoCliente' => (int)($r['aprobado_cliente'] ?? 1) === 1,
            'fecha'           => $r['fecha_formateada'],
            'configuracion'   => json_decode($r['configuracion_json'] ?? '{}', true)
        ];
    }, $filas);

    responderJSON([
        'exito'   => true,
        'disenos' => $disenos
    ]);
}

/**
 * Esta sección procesa las solicitudes HTTP POST destinadas al almacenamiento de propuestas de diseño 2D,
 * su conversión opcional en órdenes de confección y la eliminación autorizada de registros previos.
 */
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents("php://input"), true) ?? [];
    $accion = $entrada['accion'] ?? '';

    $usuarioToken = verificarTokenJWT();
    $idUsuario = $usuarioToken['id_usuario'] ?? null;

    /**
     * Esta subsección persiste de forma transaccional un nuevo diseño bidimensional junto con su estimación
     * de consumo textil y costo, generando adicionalmente una orden de confección cuando lo solicita personal autorizado.
     */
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
        $aprobadoCli    = isset($entrada['aprobadoCliente']) ? (!empty($entrada['aprobadoCliente']) ? 1 : 0) : 1;
        $esAdmin        = $usuarioToken && in_array($usuarioToken['rol'] ?? '', ['admin', 'operario'], true);
        $crearOrden     = $esAdmin && !empty($entrada['enviarADashboard']);
        $configJson     = $entrada['configuracion'] ?? [];

        if ($cliente === '') {
            $cliente = 'Cliente Web / Mostrador';
        }

        $pdo->beginTransaction();
        try {
            // El siguiente bloque calcula y valida la unicidad del código identificador asignado al diseño 2D.
            $totalDisenos = (int)$pdo->query("SELECT COUNT(*) FROM disenos_previsualizacion")->fetchColumn();
            $codigoDiseno = 'DIS-2026-' . str_pad((string)($totalDisenos + 1), 2, '0', STR_PAD_LEFT);

            $stmtCheck = $pdo->prepare("SELECT id_diseno FROM disenos_previsualizacion WHERE codigo_diseno = ?");
            $stmtCheck->execute([$codigoDiseno]);
            if ($stmtCheck->fetch()) {
                $codigoDiseno = 'DIS-2026-' . rand(100, 999);
            }

            // Esta sección inserta en la base de datos los parámetros técnicos del diseño y la serialización JSON de sus capas.
            $stmtInsert = $pdo->prepare("
                INSERT INTO disenos_previsualizacion
                (codigo_diseno, id_usuario, nombre_cliente_colegio, telefono_contacto, categoria_prenda, modelo_nombre, tela_seleccionada, variante_cierre, variante_gorro, cantidad_prendas, gasto_unitario_m, gasto_total_m, monto_total_estimado, aprobado_cliente, configuracion_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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
                $aprobadoCli,
                json_encode($configJson, JSON_UNESCAPED_UNICODE)
            ]);
            $nuevoIdDiseno = (int)$pdo->lastInsertId();

            // Si un usuario administrativo u operario solicita derivar la propuesta al taller, este bloque crea la orden pendiente vinculada.
            $codigoOrdenCreada = null;
            if ($crearOrden) {
                $totalOrd = (int)$pdo->query("SELECT COUNT(*) FROM ordenes_confeccion")->fetchColumn();
                $codigoOrdenCreada = 'ORD-2026-' . str_pad((string)($totalOrd + 1), 2, '0', STR_PAD_LEFT);
                $aplicaVolumen = ($cantidad >= 15) ? 1 : 0;
                $anticipoSugerido = (int)round($montoEstimado * 0.5);
                $descCompleta = "$modeloNombre ($varianteCierre, $varianteGorro) | Tela: $tela [$codigoDiseno]";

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

            registrarAuditoria($pdo, $idUsuario, 'GUARDAR_DISENO_2D', 'Previsualizador 2D', "Guardado $codigoDiseno ($modeloNombre - $gastoTotal m)");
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
            error_log("[Marybet Previsualizador Error] " . $e->getMessage());
            responderJSON([
                'exito'   => false,
                'mensaje' => 'Error al guardar el diseño en la base de datos.'
            ], 500);
        }
    }

    /**
     * Esta subsección elimina un diseño previamente almacenado, verificando que el solicitante autenticado
     * posea rol administrativo/operativo o sea el titular propietario del registro a suprimir.
     */
    if ($accion === 'eliminar_diseno') {
        $payload = requerirAutenticacion();
        $idSolicitante = (int)$payload['id_usuario'];
        $esAdmin = in_array($payload['rol'] ?? '', ['admin', 'operario'], true);
        $idDiseno = (int)($entrada['id'] ?? 0);

        if ($idDiseno <= 0) {
            responderJSON(['exito' => false, 'mensaje' => 'ID de diseño inválido.'], 400);
        }

        // El siguiente bloque aplica la sentencia de borrado diferenciada según el nivel de privilegios del usuario.
        if ($esAdmin) {
            $del = $pdo->prepare("DELETE FROM disenos_previsualizacion WHERE id_diseno = ?");
            $del->execute([$idDiseno]);
        } else {
            $del = $pdo->prepare("DELETE FROM disenos_previsualizacion WHERE id_diseno = ? AND id_usuario = ?");
            $del->execute([$idDiseno, $idSolicitante]);
            if ($del->rowCount() === 0) {
                responderJSON(['exito' => false, 'mensaje' => 'No tienes permiso para eliminar este diseño.'], 403);
            }
        }

        registrarAuditoria($pdo, $idSolicitante, 'ELIMINAR_DISENO_2D', 'Previsualizador 2D', "Eliminado diseño ID #$idDiseno");
        responderJSON(['exito' => true, 'mensaje' => 'Diseño eliminado correctamente.']);
    }

    // El siguiente bloque retorna un estado HTTP 400 cuando el parámetro de acción no es reconocido.
    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida en previsualizador.php.'], 400);
}

/**
 * La siguiente instrucción rechaza con código HTTP 405 cualquier solicitud realizada bajo métodos no permitidos.
 */
responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);
