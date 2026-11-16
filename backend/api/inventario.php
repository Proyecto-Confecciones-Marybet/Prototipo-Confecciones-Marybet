<?php
/**
 * Endpoint API REST de Inventario (Telas, Hilos, Prendas por Talla e Historial de Movimientos)
 * Ruta: Prototipo/backend/api/inventario.php
 * Entorno Local XAMPP (Apache + MySQL) - Confecciones Marybet
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Asegura que la tabla de stock de prendas escolares por talla exista en MySQL
 * y tenga movimientos iniciales de muestra en movimientos_inventario si está vacía.
 */
function inicializarTablasInventario(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS prendas_escolares (
            id_prenda_stock INT AUTO_INCREMENT PRIMARY KEY,
            institucion VARCHAR(150) NOT NULL,
            nombre VARCHAR(150) NOT NULL,
            estilo ENUM('Deportiva', 'Formal') NOT NULL DEFAULT 'Deportiva',
            talla_seleccionada VARCHAR(10) NOT NULL DEFAULT 'M',
            stock_tallas_json JSON NOT NULL,
            activa TINYINT(1) NOT NULL DEFAULT 1,
            ultima_merma VARCHAR(255) DEFAULT 'Sin mermas registradas',
            imagen VARCHAR(255) DEFAULT '../assets/img/prenda-colegio.jpg',
            descripcion TEXT,
            fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $totalPrendas = (int)$pdo->query("SELECT COUNT(*) FROM prendas_escolares")->fetchColumn();
    if ($totalPrendas === 0) {
        $stmtSeed = $pdo->prepare("
            INSERT INTO prendas_escolares 
            (institucion, nombre, estilo, talla_seleccionada, stock_tallas_json, activa, ultima_merma, imagen, descripcion)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $semillas = [
            [
                'Liceo San Nicolás (La Calera)',
                'Polera Deportiva Educación Física',
                'Deportiva',
                'M',
                json_encode(['S' => 6, 'M' => 14, 'L' => 9, 'XL' => 4, 'XXL' => 2]),
                1,
                'Sin mermas registradas',
                '../assets/img/polera-deportiva-01.jpg',
                'Polera deportiva cuello redondo en tela Dry-Fit respirable azul marino con vivos amarillos e insignia bordada en pecho.'
            ],
            [
                'Colegio Teresa Brown',
                'Pantalón Escolar Formal Corte Recto',
                'Formal',
                'L',
                json_encode(['S' => 3, 'M' => 7, 'L' => 8, 'XL' => 5, 'XXL' => 1]),
                1,
                'Sin mermas registradas',
                '../assets/img/pantalon-formal-01.jpg',
                'Pantalón escolar formal de tela gabardina gris marengo de alta resistencia en rodillas y costuras reforzadas.'
            ],
            [
                'Liceo Industrial La Calera',
                'Polera Piqué Cuello Polo Institucional',
                'Formal',
                'S',
                json_encode(['S' => 3, 'M' => 10, 'L' => 6, 'XL' => 2, 'XXL' => 0]),
                1,
                'Sin mermas registradas',
                '../assets/img/polera-pique-01.jpg',
                'Polera formal de piqué algodón blanco con cuello tejido burdeo, tres botones frontales e insignia institucional bordada.'
            ],
            [
                'Colegio Bicentenario Quillota',
                'Pantalón de Buzo Deportivo Institucional',
                'Deportiva',
                'XL',
                json_encode(['S' => 5, 'M' => 12, 'L' => 10, 'XL' => 11, 'XXL' => 4]),
                1,
                'Sin mermas registradas',
                '../assets/img/pantalon-buzo-01.jpg',
                'Pantalón de buzo escolar en franela algodón cardado verde botella con bolsillos laterales con cierre y pretina elástica.'
            ],
            [
                'Liceo San Nicolás (La Calera)',
                'Chaqueta de Buzo Deportiva Institucional',
                'Deportiva',
                'XXL',
                json_encode(['S' => 4, 'M' => 8, 'L' => 7, 'XL' => 6, 'XXL' => 5]),
                0,
                'Sin mermas registradas',
                '../assets/img/chaqueta-buzo-01.jpg',
                'Chaqueta deportiva con cierre frontal completo, cuello alto y franjas laterales institucionales.'
            ]
        ];

        foreach ($semillas as $fila) {
            $stmtSeed->execute($fila);
        }
    }

    // Semilla inicial para movimientos_inventario si está vacía
    $totalMovs = (int)$pdo->query("SELECT COUNT(*) FROM movimientos_inventario")->fetchColumn();
    if ($totalMovs === 0) {
        $insumosExistentes = $pdo->query("SELECT id_insumo, cantidad_actual FROM insumos ORDER BY id_insumo ASC LIMIT 4")->fetchAll();
        if (count($insumosExistentes) >= 3) {
            $stmtMov = $pdo->prepare("
                INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                VALUES (?, 1, ?, ?, ?, ?)
            ");
            $stmtMov->execute([$insumosExistentes[0]['id_insumo'], 'entrada', 50, $insumosExistentes[0]['cantidad_actual'], 'Ingreso de 2 rollos comprados en Santiago']);
            $stmtMov->execute([$insumosExistentes[1]['id_insumo'], 'ajuste_manual', -2, $insumosExistentes[1]['cantidad_actual'], 'Uso en máquina bordadora 4° Medio A']);
            $stmtMov->execute([$insumosExistentes[2]['id_insumo'], 'merma', -3, $insumosExistentes[2]['cantidad_actual'], 'Merma por falla en corte de mangas']);
        }
    }
}

inicializarTablasInventario($pdo);

// =========================================================================
// 1. MÉTODO GET: CONSULTAR INSUMOS, PRENDAS E HISTORIAL DE MOVIMIENTOS
// =========================================================================
if ($metodo === 'GET') {
    $soloActivas = isset($_GET['solo_activas']) && $_GET['solo_activas'] === '1';

    // A. Obtener Telas e Hilos
    $stmtInsumos = $pdo->query("SELECT * FROM insumos ORDER BY id_insumo ASC");
    $filasInsumos = $stmtInsumos->fetchAll();

    $insumosFormateados = array_map(function ($row) {
        $usos = json_decode($row['sirve_para_json'] ?? '[]', true);
        return [
            'id'               => (int)$row['id_insumo'],
            'codigo'           => $row['codigo'],
            'clase'            => $row['clase'],
            'nombre'           => $row['nombre'],
            'tipo'             => $row['tipo_categoria'],
            'color'            => $row['color'],
            'hex'              => $row['hex_color'],
            'cantidad'         => (float)$row['cantidad_actual'],
            'minimo'           => (float)$row['stock_minimo'],
            'proveedor'        => $row['proveedor'],
            'rendimiento'      => $row['rendimiento_estimado'],
            'descripcion'      => $row['descripcion'],
            'sirvePara'        => is_array($usos) ? $usos : ['Confección general en taller'],
            'ultimoMovimiento' => $row['ultimo_movimiento']
        ];
    }, $filasInsumos);

    // B. Obtener Prendas Escolares por Talla
    $sqlPrendas = $soloActivas
        ? "SELECT * FROM prendas_escolares WHERE activa = 1 ORDER BY id_prenda_stock DESC"
        : "SELECT * FROM prendas_escolares ORDER BY id_prenda_stock DESC";
    $filasPrendas = $pdo->query($sqlPrendas)->fetchAll();

    $prendasFormateadas = array_map(function ($row) {
        $tallas = json_decode($row['stock_tallas_json'] ?? '{}', true);
        return [
            'id'                => (int)$row['id_prenda_stock'],
            'institucion'       => $row['institucion'],
            'nombre'            => $row['nombre'],
            'estilo'            => $row['estilo'],
            'tallaSeleccionada' => $row['talla_seleccionada'] ?: 'M',
            'stockPorTalla'     => [
                'S'   => (int)($tallas['S'] ?? 0),
                'M'   => (int)($tallas['M'] ?? 0),
                'L'   => (int)($tallas['L'] ?? 0),
                'XL'  => (int)($tallas['XL'] ?? 0),
                'XXL' => (int)($tallas['XXL'] ?? 0)
            ],
            'activa'            => (int)$row['activa'] === 1,
            'ultimaMerma'       => $row['ultima_merma'] ?: 'Sin mermas registradas',
            'imagen'            => $row['imagen'],
            'descripcion'       => $row['descripcion']
        ];
    }, $filasPrendas);

    // C. Obtener Historial de Movimientos (Kardex de la tabla movimientos_inventario)
    $sqlMovs = "
        SELECT 
            m.id_movimiento,
            m.tipo_movimiento,
            m.cantidad_delta,
            m.stock_resultante,
            m.motivo,
            DATE_FORMAT(m.fecha_movimiento, '%d/%m/%Y %H:%i') AS fecha_formateada,
            i.codigo AS codigo_insumo,
            i.nombre AS nombre_insumo,
            i.color AS color_insumo,
            i.clase AS clase_insumo,
            COALESCE(u.nombre, 'Administración Taller') AS responsable
        FROM movimientos_inventario m
        INNER JOIN insumos i ON m.id_insumo = i.id_insumo
        LEFT JOIN usuarios u ON m.id_usuario = u.id_usuario
        ORDER BY m.id_movimiento DESC
        LIMIT 100
    ";
    $filasMovs = $pdo->query($sqlMovs)->fetchAll();

    $movimientosFormateados = array_map(function ($m) {
        return [
            'id'              => (int)$m['id_movimiento'],
            'fecha'           => $m['fecha_formateada'],
            'codigo'          => $m['codigo_insumo'],
            'insumo'          => $m['nombre_insumo'] . ' (' . $m['color_insumo'] . ')',
            'clase'           => $m['clase_insumo'],
            'tipo'            => $m['tipo_movimiento'], // 'entrada', 'salida_orden', 'ajuste_manual', 'merma'
            'delta'           => (float)$m['cantidad_delta'],
            'stockResultante' => (float)$m['stock_resultante'],
            'motivo'          => $m['motivo'],
            'responsable'     => $m['responsable']
        ];
    }, $filasMovs);

    responderJSON([
        'exito'       => true,
        'insumos'     => $insumosFormateados,
        'prendas'     => $prendasFormateadas,
        'movimientos' => $movimientosFormateados
    ]);
}

// =========================================================================
// 2. MÉTODO POST: OPERACIONES TRANSACCIONALES DE BODEGA Y PRENDAS
// =========================================================================
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!$entrada || empty($entrada['accion'])) {
        responderJSON(['exito' => false, 'mensaje' => 'Solicitud JSON inválida.'], 400);
    }

    $accion = $entrada['accion'];
    $usuarioToken = verificarTokenJWT();
    $idUsuario = $usuarioToken['id_usuario'] ?? 1;

    // A. CREAR NUEVA TELA O HILO
    if ($accion === 'crear_insumo') {
        $clase       = ($entrada['clase'] ?? 'tela') === 'hilo' ? 'hilo' : 'tela';
        $nombre      = trim($entrada['nombre'] ?? '');
        $tipo        = trim($entrada['tipo'] ?? 'Algodón / Franela');
        $color       = trim($entrada['color'] ?? 'Azul Marino');
        $hex         = trim($entrada['hex'] ?? '#1b2a4a');
        $cantidad    = max(0, (float)($entrada['cantidad'] ?? 10));
        $minimo      = $clase === 'hilo' ? 5 : 15;
        $descripcion = trim($entrada['descripcion'] ?? '');
        $sirvePara   = $entrada['sirvePara'] ?? ['Confección general en taller'];

        if ($nombre === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El nombre del insumo es obligatorio.'], 400);
        }

        $prefijo = $clase === 'hilo' ? 'HIL' : 'TEL';
        $totalActual = (int)$pdo->query("SELECT COUNT(*) FROM insumos")->fetchColumn();
        $codigo = $prefijo . '-' . str_pad((string)($totalActual + 1), 3, '0', STR_PAD_LEFT);

        $stmtCheck = $pdo->prepare("SELECT id_insumo FROM insumos WHERE codigo = ?");
        $stmtCheck->execute([$codigo]);
        if ($stmtCheck->fetch()) {
            $codigo = $prefijo . '-' . rand(100, 999);
        }

        $rendimiento = $clase === 'hilo' ? '~35 prendas por hilo' : '1.5m aprox. por prenda';
        $ultimoMov   = 'Ingreso inicial registrado por Administración.';

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO insumos 
                (codigo, clase, nombre, tipo_categoria, color, hex_color, cantidad_actual, stock_minimo, rendimiento_estimado, descripcion, sirve_para_json, ultimo_movimiento)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $codigo, $clase, $nombre, $tipo, $color, $hex, $cantidad, $minimo,
                $rendimiento, $descripcion, json_encode($sirvePara, JSON_UNESCAPED_UNICODE), $ultimoMov
            ]);
            $nuevoId = (int)$pdo->lastInsertId();

            $stmtMov = $pdo->prepare("
                INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                VALUES (?, ?, 'entrada', ?, ?, 'Ingreso inicial al registrar insumo')
            ");
            $stmtMov->execute([$nuevoId, $idUsuario, $cantidad, $cantidad]);

            registrarAuditoria($pdo, $idUsuario, 'CREAR_INSUMO', 'Inventario', "Creado $codigo: $nombre ($color)");
            $pdo->commit();

            responderJSON(['exito' => true, 'id' => $nuevoId, 'codigo' => $codigo], 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al guardar el insumo.'], 500);
        }
    }

    // B. AJUSTAR STOCK DE TELA O HILO Y GUARDAR EN MOVIMIENTOS_INVENTARIO
    if ($accion === 'ajustar_stock_insumo') {
        $idInsumo = (int)($entrada['id'] ?? 0);
        $delta    = (float)($entrada['delta'] ?? 0);
        $motivo   = trim($entrada['motivo'] ?? 'Ajuste manual en taller');

        $stmt = $pdo->prepare("SELECT * FROM insumos WHERE id_insumo = ? LIMIT 1");
        $stmt->execute([$idInsumo]);
        $insumo = $stmt->fetch();

        if (!$insumo) {
            responderJSON(['exito' => false, 'mensaje' => 'Insumo no encontrado.'], 404);
        }

        $nuevoStock = max(0, (float)$insumo['cantidad_actual'] + $delta);
        $unidadTxt  = $insumo['clase'] === 'hilo' ? 'hilo(s)' : 'm';
        $signoTxt   = $delta > 0 ? '+' . $delta . ' ' . $unidadTxt : $delta . ' ' . $unidadTxt;
        $textoMov   = "Ajuste rápido ($signoTxt) — $motivo.";

        $tipoMov = 'ajuste_manual';
        if ($delta > 0) {
            $tipoMov = 'entrada';
        } elseif (stripos($motivo, 'merma') !== false || stripos($motivo, 'error') !== false || stripos($motivo, 'desperdicio') !== false) {
            $tipoMov = 'merma';
        }

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
            $upd->execute([$nuevoStock, $textoMov, $idInsumo]);

            $insMov = $pdo->prepare("
                INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insMov->execute([$idInsumo, $idUsuario, $tipoMov, $delta, $nuevoStock, $motivo]);

            registrarAuditoria($pdo, $idUsuario, 'AJUSTE_STOCK_INSUMO', 'Inventario', "{$insumo['codigo']}: $textoMov");
            $pdo->commit();

            responderJSON(['exito' => true, 'cantidad' => $nuevoStock, 'ultimoMovimiento' => $textoMov]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudo actualizar el stock.'], 500);
        }
    }

    // C. ACTUALIZAR UMBRALES DE ALERTA
    if ($accion === 'actualizar_umbrales') {
        $umbrales = $entrada['umbrales'] ?? [];
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE insumos SET stock_minimo = ? WHERE id_insumo = ?");
            foreach ($umbrales as $u) {
                $id  = (int)($u['id'] ?? 0);
                $min = max(1, (float)($u['minimo'] ?? 15));
                if ($id > 0) $upd->execute([$min, $id]);
            }
            $pdo->commit();
            responderJSON(['exito' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false], 500);
        }
    }

    // D. ELIMINAR TELA O HILO
    if ($accion === 'eliminar_insumo') {
        $idInsumo = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM insumos WHERE id_insumo = ?");
        $del->execute([$idInsumo]);
        responderJSON(['exito' => true]);
    }

    // E. CREAR O MODIFICAR PRENDA ESCOLAR
    if ($accion === 'guardar_prenda') {
        $idEdicion   = (int)($entrada['id'] ?? 0);
        $institucion = trim($entrada['institucion'] ?? '');
        $nombre      = trim($entrada['nombre'] ?? '');
        $estilo      = ($entrada['estilo'] ?? 'Deportiva') === 'Formal' ? 'Formal' : 'Deportiva';
        $descripcion = trim($entrada['descripcion'] ?? '');
        $imagen      = trim($entrada['imagen'] ?? '../assets/img/prenda-colegio.jpg');
        $activa      = !empty($entrada['activa']) ? 1 : 0;
        $stockTallas = $entrada['stockPorTalla'] ?? ['S' => 0, 'M' => 0, 'L' => 0, 'XL' => 0, 'XXL' => 0];

        $jsonTallas = json_encode([
            'S'   => max(0, (int)($stockTallas['S'] ?? 0)),
            'M'   => max(0, (int)($stockTallas['M'] ?? 0)),
            'L'   => max(0, (int)($stockTallas['L'] ?? 0)),
            'XL'  => max(0, (int)($stockTallas['XL'] ?? 0)),
            'XXL' => max(0, (int)($stockTallas['XXL'] ?? 0))
        ]);

        if ($idEdicion > 0) {
            $upd = $pdo->prepare("
                UPDATE prendas_escolares 
                SET institucion = ?, nombre = ?, estilo = ?, descripcion = ?, imagen = ?, stock_tallas_json = ?, activa = ?
                WHERE id_prenda_stock = ?
            ");
            $upd->execute([$institucion, $nombre, $estilo, $descripcion, $imagen, $jsonTallas, $activa, $idEdicion]);
            responderJSON(['exito' => true, 'id' => $idEdicion]);
        } else {
            $ins = $pdo->prepare("
                INSERT INTO prendas_escolares 
                (institucion, nombre, estilo, talla_seleccionada, stock_tallas_json, activa, ultima_merma, imagen, descripcion)
                VALUES (?, ?, ?, 'M', ?, ?, 'Sin mermas registradas', ?, ?)
            ");
            $ins->execute([$institucion, $nombre, $estilo, $jsonTallas, $activa, $imagen, $descripcion]);
            responderJSON(['exito' => true, 'id' => (int)$pdo->lastInsertId()], 201);
        }
    }

    // F. AJUSTAR O MERMAR TALLA DE PRENDA ESCOLAR
    if ($accion === 'ajustar_talla_prenda') {
        $idPrenda = (int)($entrada['id'] ?? 0);
        $talla    = strtoupper(trim($entrada['talla'] ?? 'M'));
        $delta    = (int)($entrada['delta'] ?? 0);
        $esMerma  = !empty($entrada['esMerma']);
        $motivo   = trim($entrada['motivo'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM prendas_escolares WHERE id_prenda_stock = ? LIMIT 1");
        $stmt->execute([$idPrenda]);
        $prenda = $stmt->fetch();

        if (!$prenda) responderJSON(['exito' => false], 404);

        $tallasActuales = json_decode($prenda['stock_tallas_json'] ?? '{}', true);
        $nuevoValor = max(0, (int)($tallasActuales[$talla] ?? 0) + $delta);
        $tallasActuales[$talla] = $nuevoValor;

        $ultimaMerma = $prenda['ultima_merma'];
        if ($esMerma && $delta < 0) {
            $cantMerma = abs($delta);
            $motivoTxt = $motivo !== '' ? $motivo : 'Falla o prenda dañada en taller';
            $ultimaMerma = "Merma (−{$cantMerma} ud. en Talla {$talla}): {$motivoTxt}";
        }

        $upd = $pdo->prepare("
            UPDATE prendas_escolares 
            SET stock_tallas_json = ?, talla_seleccionada = ?, ultima_merma = ?
            WHERE id_prenda_stock = ?
        ");
        $upd->execute([json_encode($tallasActuales), $talla, $ultimaMerma, $idPrenda]);

        responderJSON(['exito' => true, 'stockPorTalla' => $tallasActuales, 'ultimaMerma' => $ultimaMerma]);
    }

    // G. ELIMINAR PRENDA ESCOLAR
    if ($accion === 'eliminar_prenda') {
        $idPrenda = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM prendas_escolares WHERE id_prenda_stock = ?");
        $del->execute([$idPrenda]);
        responderJSON(['exito' => true]);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método no permitido.'], 405);