<?php
/**
 * Endpoint API REST de Gestión de Inventario Textil, Catálogo de Prendas por Talla y Kardex.
 *
 * El presente controlador administra las existencias de insumos de confección (telas, hilos y cierres),
 * el catálogo institucional de prendas escolares con control de stock desagregado por talla,
 * la consulta pública filtrada de prendas activas y la trazabilidad transaccional de movimientos.
 *
 * Ruta: Prototipo/backend/api/inventario.php
 */

/**
 * El siguiente bloque establece directivas HTTP de control de caché para asegurar la entrega
 * actualizada de existencias y estados de publicación tanto en vistas administrativas como públicas.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/**
 * El siguiente conjunto de instrucciones incorpora los módulos de configuración de base de datos y seguridad JWT.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

/**
 * El siguiente bloque instancia la conexión PDO hacia MySQL y captura el método HTTP de la solicitud.
 */
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * La siguiente función infiere un precio base y color sugeridos para prendas históricas
 * que aún no registraban estructura explícita de precios por talla.
 *
 * @param string $nombre      Título de la prenda escolar.
 * @param string $descripcion Descripción técnica de la prenda.
 * @return array Valores base sugeridos de precio y color.
 */
function inferirBasePrendaStock(string $nombre, string $descripcion = ''): array {
    $txt = mb_strtolower($nombre . ' ' . $descripcion, 'UTF-8');
    $precio = 14000;
    if (mb_strpos($txt, 'chaqueta') !== false || mb_strpos($txt, 'polerón') !== false || mb_strpos($txt, 'poleron') !== false) {
        $precio = 25000;
    } elseif (mb_strpos($txt, 'pantalón') !== false || mb_strpos($txt, 'pantalon') !== false) {
        $precio = 15000;
    } elseif (mb_strpos($txt, 'piqué') !== false || mb_strpos($txt, 'pique') !== false) {
        $precio = 14000;
    } elseif (mb_strpos($txt, 'gimnasia') !== false || mb_strpos($txt, 'jersey') !== false) {
        $precio = 12500;
    }

    $color = 'Azul Marino';
    if (mb_strpos($txt, 'blanco') !== false) {
        $color = 'Blanco';
    } elseif (mb_strpos($txt, 'gris') !== false) {
        $color = 'Gris Escolar';
    } elseif (mb_strpos($txt, 'burdeo') !== false) {
        $color = 'Burdeo';
    } elseif (mb_strpos($txt, 'negro') !== false) {
        $color = 'Negro';
    }

    return ['precio' => $precio, 'color' => $color];
}

/**
 * La siguiente función normaliza el esquema de precios generales o diferenciados por talla
 * de una prenda en stock dentro de una estructura JSON única y consistente.
 *
 * @param mixed  $raw         Objeto o cadena JSON con configuración de precios.
 * @param string $nombre      Nombre de la prenda para respaldo semántico.
 * @param string $descripcion Descripción de la prenda para respaldo semántico.
 * @return array Estructura normalizada con modo, precioGeneral, porTalla y color.
 */
function normalizarPreciosPrendaStock($raw, string $nombre = '', string $descripcion = ''): array {
    $datos = is_string($raw) ? json_decode($raw, true) : $raw;
    if (!is_array($datos)) {
        $datos = [];
    }

    $sugerido = inferirBasePrendaStock($nombre, $descripcion);
    $modo = (($datos['modo'] ?? 'unico') === 'por_talla') ? 'por_talla' : 'unico';
    $precioGeneral = isset($datos['precioGeneral']) ? max(0, (int)$datos['precioGeneral']) : $sugerido['precio'];
    $color = trim((string)($datos['color'] ?? ''));
    if ($color === '') {
        $color = $sugerido['color'];
    }

    $porTallaRaw = is_array($datos['porTalla'] ?? null) ? $datos['porTalla'] : [];
    $porTalla = [];
    foreach (['S', 'M', 'L', 'XL', 'XXL'] as $t) {
        if ($modo === 'por_talla' && isset($porTallaRaw[$t]) && $porTallaRaw[$t] !== '') {
            $porTalla[$t] = max(0, (int)$porTallaRaw[$t]);
        } else {
            $porTalla[$t] = $precioGeneral;
        }
    }

    return [
        'modo'          => $modo,
        'precioGeneral' => $precioGeneral,
        'porTalla'      => $porTalla,
        'color'         => $color,
    ];
}

/**
 * La siguiente función verifica y adecua la estructura de las tablas relacionales de insumos
 * y prendas escolares, garantizando el soporte de categorías completas, precios por talla
 * y vinculación relacional con detalles_orden sin agregar tablas adicionales.
 *
 * @param PDO $pdo Instancia activa de conexión a la base de datos.
 * @return void
 */
function inicializarTablasInventario(PDO $pdo) {
    // El siguiente bloque asegura que la tabla de insumos admita las clases tela, hilo y cierre, además del atributo de calidad textil.
    try {
        $pdo->exec("ALTER TABLE insumos MODIFY COLUMN clase ENUM('tela', 'hilo', 'cierre') NOT NULL DEFAULT 'tela'");
        $colsInsumos = $pdo->query("SHOW COLUMNS FROM insumos")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('calidad_tela', $colsInsumos)) {
            $pdo->exec("ALTER TABLE insumos ADD COLUMN calidad_tela VARCHAR(80) DEFAULT 'Estándar Escolar / Deportiva' AFTER tipo_categoria");
        }
    } catch (Exception $e) {
        // Se omite la interrupción del flujo cuando los metadatos estructurales de la tabla insumos ya están aplicados.
    }

    // El siguiente bloque garantiza los índices compuestos B-Tree para filtros de stock crítico y consultas Kardex por rango de fechas.
    if (function_exists('asegurarIndiceCompuesto')) {
        asegurarIndiceCompuesto($pdo, 'insumos', 'idx_insumo_clase_stock', 'clase, cantidad_actual, stock_minimo');
        asegurarIndiceCompuesto($pdo, 'movimientos_inventario', 'idx_mov_insumo_tipo_fecha', 'id_insumo, tipo_movimiento, fecha_movimiento');
    }

    // Esta sección crea la tabla de prendas escolares con soporte JSON por talla y almacenamiento LONGTEXT para recursos gráficos.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS prendas_escolares (
            id_prenda_stock INT AUTO_INCREMENT PRIMARY KEY,
            institucion VARCHAR(150) NOT NULL,
            nombre VARCHAR(150) NOT NULL,
            estilo ENUM('Deportiva', 'Formal') NOT NULL DEFAULT 'Deportiva',
            talla_seleccionada VARCHAR(10) NOT NULL DEFAULT 'M',
            stock_tallas_json JSON NOT NULL,
            precios_tallas_json JSON DEFAULT NULL,
            activa TINYINT(1) NOT NULL DEFAULT 1,
            ultima_merma VARCHAR(255) DEFAULT 'Sin mermas registradas',
            imagen LONGTEXT,
            descripcion TEXT,
            fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // El siguiente bloque garantiza la columna precios_tallas_json en prendas_escolares y la llave foránea opcional en detalles_orden.
    try {
        $pdo->exec("ALTER TABLE prendas_escolares MODIFY COLUMN imagen LONGTEXT");
        $colsPrendas = $pdo->query("SHOW COLUMNS FROM prendas_escolares")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('precios_tallas_json', $colsPrendas, true)) {
            $pdo->exec("ALTER TABLE prendas_escolares ADD COLUMN precios_tallas_json JSON DEFAULT NULL AFTER stock_tallas_json");
            $existentes = $pdo->query("SELECT id_prenda_stock, nombre, descripcion FROM prendas_escolares")->fetchAll();
            $updPrecioSeed = $pdo->prepare("UPDATE prendas_escolares SET precios_tallas_json = ? WHERE id_prenda_stock = ?");
            foreach ($existentes as $ex) {
                $norm = normalizarPreciosPrendaStock(null, (string)$ex['nombre'], (string)$ex['descripcion']);
                $updPrecioSeed->execute([json_encode($norm, JSON_UNESCAPED_UNICODE), (int)$ex['id_prenda_stock']]);
            }
        }

        $existeDet = $pdo->query("SHOW TABLES LIKE 'detalles_orden'")->fetchColumn();
        if ($existeDet) {
            $colsDet = $pdo->query("SHOW COLUMNS FROM detalles_orden")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('id_prenda_stock', $colsDet, true)) {
                $pdo->exec("ALTER TABLE detalles_orden ADD COLUMN id_prenda_stock INT DEFAULT NULL AFTER id_orden");
                $pdo->exec("ALTER TABLE detalles_orden ADD KEY idx_detalles_prenda_stock (id_prenda_stock)");
                $pdo->exec("ALTER TABLE detalles_orden ADD CONSTRAINT fk_detalles_prenda_stock FOREIGN KEY (id_prenda_stock) REFERENCES prendas_escolares (id_prenda_stock) ON DELETE SET NULL ON UPDATE CASCADE");
            }
        }
    } catch (Exception $e) {
        // Se controla cualquier excepción no crítica si las columnas o restricciones ya se encuentran vigentes.
    }

    // Esta sección comprueba si el catálogo de prendas escolares se encuentra vacío e inserta la dotación inicial institucional.
    $totalPrendas = (int)$pdo->query("SELECT COUNT(*) FROM prendas_escolares")->fetchColumn();
    if ($totalPrendas === 0) {
        $stmtSeed = $pdo->prepare("
            INSERT INTO prendas_escolares 
            (id_prenda_stock, institucion, nombre, estilo, talla_seleccionada, stock_tallas_json, activa, ultima_merma, imagen, descripcion)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $semillas = [
            [
                501,
                'Liceo San Nicolás (La Calera)',
                'Polera Gimnasia Jersey / Panal',
                'Deportiva',
                'M',
                json_encode(['S' => 6, 'M' => 14, 'L' => 9, 'XL' => 4, 'XXL' => 2]),
                1,
                'Gasto prom: 0.80m (80cm) por polera',
                '../assets/img/polera-deportiva-01.jpg',
                'Polera de gimnasia en tela Jersey/Panal respirable azul marino con vivos amarillos e insignia bordada.'
            ],
            [
                502,
                'Colegio Teresa Brown',
                'Pantalón Escolar Formal Doble Ancho',
                'Formal',
                'L',
                json_encode(['S' => 3, 'M' => 7, 'L' => 8, 'XL' => 5, 'XXL' => 1]),
                1,
                'Gasto prom: 1.20m doble ancho',
                '../assets/img/pantalon-formal-01.jpg',
                'Pantalón escolar formal corte recto con costuras reforzadas (Consumo: 1.20m doble ancho).'
            ],
            [
                503,
                'Liceo Industrial La Calera',
                'Polera Piqué Cuello Polo Institucional',
                'Formal',
                'S',
                json_encode(['S' => 3, 'M' => 10, 'L' => 6, 'XL' => 2, 'XXL' => 0]),
                1,
                'Gasto prom: 0.80m (80cm) por polera',
                '../assets/img/polera-pique-01.jpg',
                'Polera formal de Piqué algodón blanco con cuello tejido burdeo e insignia bordada.'
            ],
            [
                504,
                'Colegio Bicentenario Quillota',
                'Chaqueta Taslan Engomada Con Cierre y Gorro',
                'Deportiva',
                'XL',
                json_encode(['S' => 5, 'M' => 12, 'L' => 10, 'XL' => 11, 'XXL' => 4]),
                1,
                'Gasto prom: 1.80m por chaqueta (M-L)',
                '../assets/img/chaqueta-buzo-01.jpg',
                'Chaqueta institucional en Taslan engomada impermeable con cierre frontal y gorro.'
            ]
        ];

        foreach ($semillas as $fila) {
            $stmtSeed->execute($fila);
        }
    }
}

/**
 * La siguiente instrucción ejecuta la verificación estructural de las tablas antes de atender la petición.
 */
inicializarTablasInventario($pdo);

/**
 * Esta sección procesa las solicitudes HTTP GET, diferenciando entre la consulta pública del catálogo
 * de prendas activas para clientes y la consulta integral protegida de bodega y Kardex para personal interno.
 */
if ($metodo === 'GET') {
    $soloActivas = isset($_GET['solo_activas']) && $_GET['solo_activas'] === '1';

    // Cuando se solicita únicamente el catálogo público, este bloque retorna las prendas habilitadas sin exponer datos internos de bodega.
    if ($soloActivas) {
        $filasPrendas = $pdo->query("SELECT * FROM prendas_escolares WHERE activa = 1 ORDER BY id_prenda_stock DESC")->fetchAll();

        $prendasPublicas = array_map(function ($row) {
            $tallas = json_decode($row['stock_tallas_json'] ?? '{}', true);
            $precios = normalizarPreciosPrendaStock($row['precios_tallas_json'] ?? null, (string)$row['nombre'], (string)$row['descripcion']);
            return [
                'id'                => (int)$row['id_prenda_stock'],
                'institucion'       => $row['institucion'],
                'nombre'            => $row['nombre'],
                'estilo'            => $row['estilo'],
                'color'             => $precios['color'],
                'modoPrecio'        => $precios['modo'],
                'precioGeneral'     => $precios['precioGeneral'],
                'preciosPorTalla'   => $precios['porTalla'],
                'tallaSeleccionada' => $row['talla_seleccionada'] ?: 'M',
                'stockPorTalla'     => [
                    'S'   => (int)($tallas['S'] ?? 0),
                    'M'   => (int)($tallas['M'] ?? 0),
                    'L'   => (int)($tallas['L'] ?? 0),
                    'XL'  => (int)($tallas['XL'] ?? 0),
                    'XXL' => (int)($tallas['XXL'] ?? 0)
                ],
                'activa'            => true,
                'imagen'            => $row['imagen'] ?: '../assets/img/prenda-colegio.jpg',
                'descripcion'       => $row['descripcion']
            ];
        }, $filasPrendas);

        responderJSON([
            'exito'   => true,
            'prendas' => $prendasPublicas
        ]);
    }

    // El siguiente bloque restringe la consulta completa de inventario y movimientos exclusivamente a roles administrativos y operativos.
    requerirRol(['admin', 'operario']);

    // Esta sección recupera los insumos aprovechando idx_insumo_clase_stock (clase, cantidad_actual, stock_minimo) cuando se filtra.
    $condIns = [];
    $paramIns = [];
    if (!empty($_GET['clase']) && in_array($_GET['clase'], ['tela', 'hilo', 'cierre'], true)) {
        $condIns[] = "clase = ?";
        $paramIns[] = $_GET['clase'];
    }
    if (!empty($_GET['solo_criticos'])) {
        if (empty($condIns)) {
            $condIns[] = "clase IN ('tela', 'hilo', 'cierre')";
        }
        $condIns[] = "cantidad_actual <= stock_minimo";
    }
    $whereIns = !empty($condIns) ? ("WHERE " . implode(" AND ", $condIns)) : "";
    $stmtInsumos = $pdo->prepare("SELECT * FROM insumos {$whereIns} ORDER BY id_insumo ASC");
    $stmtInsumos->execute($paramIns);
    $filasInsumos = $stmtInsumos->fetchAll();

    $insumosFormateados = array_map(function ($row) {
        $usos = json_decode($row['sirve_para_json'] ?? '[]', true);
        return [
            'id'               => (int)$row['id_insumo'],
            'codigo'           => $row['codigo'],
            'clase'            => $row['clase'],
            'nombre'           => $row['nombre'],
            'tipo'             => $row['tipo_categoria'],
            'calidad'          => $row['calidad_tela'] ?? 'Estándar Escolar / Deportiva',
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

    // El siguiente conjunto de instrucciones obtiene y estructura la totalidad de las prendas escolares (activas e inactivas).
    $filasPrendas = $pdo->query("SELECT * FROM prendas_escolares ORDER BY id_prenda_stock DESC")->fetchAll();

    $prendasFormateadas = array_map(function ($row) {
        $tallas = json_decode($row['stock_tallas_json'] ?? '{}', true);
        $precios = normalizarPreciosPrendaStock($row['precios_tallas_json'] ?? null, (string)$row['nombre'], (string)$row['descripcion']);
        return [
            'id'                => (int)$row['id_prenda_stock'],
            'institucion'       => $row['institucion'],
            'nombre'            => $row['nombre'],
            'estilo'            => $row['estilo'],
            'color'             => $precios['color'],
            'modoPrecio'        => $precios['modo'],
            'precioGeneral'     => $precios['precioGeneral'],
            'preciosPorTalla'   => $precios['porTalla'],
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
            'imagen'            => $row['imagen'] ?: '../assets/img/prenda-colegio.jpg',
            'descripcion'       => $row['descripcion']
        ];
    }, $filasPrendas);

    // Esta sección consulta el historial Kardex aprovechando idx_mov_insumo_tipo_fecha (id_insumo, tipo_movimiento, fecha_movimiento).
    $condMov = [];
    $paramMov = [];
    if (!empty($_GET['id_insumo'])) {
        $condMov[] = "m.id_insumo = ?";
        $paramMov[] = (int)$_GET['id_insumo'];
    }
    if (!empty($_GET['tipo']) && in_array($_GET['tipo'], ['entrada', 'salida_orden', 'ajuste_manual', 'merma'], true)) {
        $condMov[] = "m.tipo_movimiento = ?";
        $paramMov[] = $_GET['tipo'];
    }
    if (!empty($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['desde'])) {
        $condMov[] = "m.fecha_movimiento >= ?";
        $paramMov[] = $_GET['desde'] . ' 00:00:00';
    }
    if (!empty($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['hasta'])) {
        $condMov[] = "m.fecha_movimiento <= ?";
        $paramMov[] = $_GET['hasta'] . ' 23:59:59';
    }
    $whereMov = !empty($condMov) ? ("WHERE " . implode(" AND ", $condMov)) : "";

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
            i.clase AS clase_insumo
        FROM movimientos_inventario m
        INNER JOIN insumos i ON m.id_insumo = i.id_insumo
        {$whereMov}
        ORDER BY m.fecha_movimiento DESC, m.id_movimiento DESC
        LIMIT 100
    ";
    $stmtMovs = $pdo->prepare($sqlMovs);
    $stmtMovs->execute($paramMov);
    $filasMovs = $stmtMovs->fetchAll();

    $movimientosFormateados = array_map(function ($m) {
        return [
            'id'              => (int)$m['id_movimiento'],
            'fecha'           => $m['fecha_formateada'],
            'codigo'          => $m['codigo_insumo'],
            'insumo'          => $m['nombre_insumo'] . ' (' . $m['color_insumo'] . ')',
            'clase'           => $m['clase_insumo'],
            'tipo'            => $m['tipo_movimiento'],
            'delta'           => (float)$m['cantidad_delta'],
            'stockResultante' => (float)$m['stock_resultante'],
            'motivo'          => $m['motivo']
        ];
    }, $filasMovs);

    responderJSON([
        'exito'       => true,
        'insumos'     => $insumosFormateados,
        'prendas'     => $prendasFormateadas,
        'movimientos' => $movimientosFormateados
    ]);
}

/**
 * Esta sección procesa las solicitudes HTTP POST destinadas a ejecutar operaciones transaccionales
 * sobre insumos de bodega, umbrales críticos y prendas confeccionadas, exigiendo rol autorizado.
 */
if ($metodo === 'POST') {
    $usuarioToken = requerirRol(['admin', 'operario']);
    $idUsuario = (int)$usuarioToken['id_usuario'];

    // El siguiente gancho evalúa al finalizar la transacción si algún insumo cayó bajo el mínimo para notificar al celular.
    require_once __DIR__ . '/../config/notificador_stock.php';
    register_shutdown_function(static function () use ($pdo): void {
        try { evaluarYNotificarFaltaStock($pdo); } catch (Throwable $e) {}
    });

    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!is_array($entrada) || empty($entrada['accion'])) {
        responderJSON(['exito' => false, 'mensaje' => 'Solicitud JSON inválida.'], 400);
    }

    $accion = $entrada['accion'];

    /**
     * Esta subsección registra un nuevo insumo textil, cono de hilo o cierre en el inventario,
     * asignando su código identificador único e insertando el movimiento inicial de entrada en el Kardex.
     */
    if ($accion === 'crear_insumo') {
        $claseReq    = $entrada['clase'] ?? 'tela';
        $clase       = in_array($claseReq, ['tela', 'hilo', 'cierre']) ? $claseReq : 'tela';
        $nombre      = trim($entrada['nombre'] ?? '');
        $tipo        = trim($entrada['tipo'] ?? 'Franela');
        $calidad     = trim($entrada['calidad'] ?? 'Estándar Escolar / Deportiva');
        $color       = trim($entrada['color'] ?? 'Azul Marino');
        $hexRaw      = trim((string)($entrada['hex'] ?? '#1b2a4a'));
        $hex         = preg_match('/^#[0-9a-fA-F]{3,6}$/', $hexRaw) ? $hexRaw : '#1b2a4a';
        $cantidad    = max(0, (float)($entrada['cantidad'] ?? 10));
        $minimo      = ($clase === 'hilo' || $clase === 'cierre') ? 8 : 15;
        $descripcion = trim($entrada['descripcion'] ?? '');
        $sirvePara   = $entrada['sirvePara'] ?? ['Confección general en taller'];

        if ($nombre === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El nombre del insumo es obligatorio.'], 400);
        }

        // El siguiente bloque determina el prefijo según clase de material y verifica la disponibilidad del código correlativo.
        $prefijo = $clase === 'hilo' ? 'HIL' : ($clase === 'cierre' ? 'CIE' : 'TEL');
        $totalActual = (int)$pdo->query("SELECT COUNT(*) FROM insumos")->fetchColumn();
        $codigo = $prefijo . '-' . str_pad((string)($totalActual + 1), 3, '0', STR_PAD_LEFT);

        $stmtCheck = $pdo->prepare("SELECT id_insumo FROM insumos WHERE codigo = ?");
        $stmtCheck->execute([$codigo]);
        if ($stmtCheck->fetch()) {
            $codigo = $prefijo . '-' . rand(100, 999);
        }

        $rendimiento = $clase === 'hilo' ? '~40 prendas por cono' : ($clase === 'cierre' ? '1 unidad por prenda con cierre' : '1.80m Polerón/Chaqueta | 0.80m Polera');
        $ultimoMov   = 'Ingreso inicial registrado por Administración.';

        // Esta sección persiste de manera atómica la ficha del insumo y su primer asiento en la tabla de movimientos.
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO insumos 
                (codigo, clase, nombre, tipo_categoria, calidad_tela, color, hex_color, cantidad_actual, stock_minimo, rendimiento_estimado, descripcion, sirve_para_json, ultimo_movimiento)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $codigo, $clase, $nombre, $tipo, $calidad, $color, $hex, $cantidad, $minimo,
                $rendimiento, $descripcion, json_encode($sirvePara, JSON_UNESCAPED_UNICODE), $ultimoMov
            ]);
            $nuevoId = (int)$pdo->lastInsertId();

            $stmtMov = $pdo->prepare("
                INSERT INTO movimientos_inventario (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                VALUES (?, ?, 'entrada', ?, ?, 'Ingreso inicial al registrar insumo')
            ");
            $stmtMov->execute([$nuevoId, $idUsuario, $cantidad, $cantidad]);

            $pdo->commit();
            responderJSON(['exito' => true, 'id' => $nuevoId, 'codigo' => $codigo], 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al guardar el insumo.'], 500);
        }
    }

    /**
     * Esta subsección ejecuta un ajuste cuantitativo positivo o negativo sobre las existencias de un insumo,
     * clasificando la naturaleza del movimiento y dejando constancia en el Kardex de inventario.
     */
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

        // El siguiente bloque calcula el saldo resultante no negativo y compone la glosa descriptiva del movimiento.
        $nuevoStock = max(0, (float)$insumo['cantidad_actual'] + $delta);
        $unidadTxt  = $insumo['clase'] === 'hilo' ? 'hilo(s)' : ($insumo['clase'] === 'cierre' ? 'cierre(s)' : 'm');
        $signoTxt   = $delta > 0 ? '+' . $delta . ' ' . $unidadTxt : $delta . ' ' . $unidadTxt;
        $textoMov   = "Ajuste rápido ($signoTxt) - $motivo.";

        $tipoMov = 'ajuste_manual';
        if ($delta > 0) {
            $tipoMov = 'entrada';
        } elseif (stripos($motivo, 'merma') !== false || stripos($motivo, 'error') !== false) {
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

            $pdo->commit();
            responderJSON(['exito' => true, 'cantidad' => $nuevoStock, 'ultimoMovimiento' => $textoMov]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudo actualizar el stock.'], 500);
        }
    }

    /**
     * Esta subsección actualiza la clasificación tipológica y el nivel de calidad textil de un insumo existente.
     */
    if ($accion === 'actualizar_clasificacion_insumo') {
        $idInsumo = (int)($entrada['id'] ?? 0);
        $tipo     = trim($entrada['tipo'] ?? 'Franela');
        $calidad  = trim($entrada['calidad'] ?? 'Estándar Escolar / Deportiva');

        if (!empty($entrada['color'])) {
            $color  = trim((string)$entrada['color']);
            $hexRaw = trim((string)($entrada['hex'] ?? '#1b2a4a'));
            $hex    = preg_match('/^#[0-9a-fA-F]{3,6}$/', $hexRaw) ? $hexRaw : '#1b2a4a';
            $upd = $pdo->prepare("UPDATE insumos SET tipo_categoria = ?, calidad_tela = ?, color = ?, hex_color = ? WHERE id_insumo = ?");
            $upd->execute([$tipo, $calidad, $color, $hex, $idInsumo]);
        } else {
            $upd = $pdo->prepare("UPDATE insumos SET tipo_categoria = ?, calidad_tela = ? WHERE id_insumo = ?");
            $upd->execute([$tipo, $calidad, $idInsumo]);
        }
        responderJSON(['exito' => true]);
    }

    /**
     * Esta subsección actualiza de manera masiva y transaccional los umbrales de stock mínimo de alerta para los insumos.
     */
    if ($accion === 'actualizar_umbrales') {
        $umbrales = $entrada['umbrales'] ?? [];
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE insumos SET stock_minimo = ? WHERE id_insumo = ?");
            foreach ($umbrales as $u) {
                $id  = (int)($u['id'] ?? 0);
                $min = max(1, (float)($u['minimo'] ?? 15));
                if ($id > 0) {
                    $upd->execute([$min, $id]);
                }
            }
            $pdo->commit();
            responderJSON(['exito' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false], 500);
        }
    }

    /**
     * Esta subsección elimina de forma permanente un insumo del catálogo de bodega según su identificador primario.
     */
    if ($accion === 'eliminar_insumo') {
        $idInsumo = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM insumos WHERE id_insumo = ?");
        $del->execute([$idInsumo]);
        responderJSON(['exito' => true]);
    }

    /**
     * Esta subsección crea o actualiza un registro en el catálogo de prendas escolares institucionales,
     * validando el formato seguro de la imagen asociada y normalizando la matriz de existencias por talla.
     */
    if ($accion === 'guardar_prenda') {
        $idEdicion   = (int)($entrada['id'] ?? 0);
        $institucion = trim($entrada['institucion'] ?? '');
        $nombre      = trim($entrada['nombre'] ?? '');
        $estilo      = ($entrada['estilo'] ?? 'Deportiva') === 'Formal' ? 'Formal' : 'Deportiva';
        $descripcion = trim($entrada['descripcion'] ?? '');
        $imagenRaw   = trim((string)($entrada['imagen'] ?? '../assets/img/prenda-colegio.jpg'));

        // El siguiente bloque valida que la fuente gráfica corresponda a una ruta local permitida, URL HTTP/HTTPS o cadena Base64 de imagen.
        $esImagenValida = preg_match('#^(\.\./assets/img/[a-zA-Z0-9._/\-]+|https?://[^\s"\'<>]+|data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+)$#i', $imagenRaw);
        $imagen      = $esImagenValida ? $imagenRaw : '../assets/img/prenda-colegio.jpg';
        $activa      = !empty($entrada['activa']) ? 1 : 0;
        $stockTallas = $entrada['stockPorTalla'] ?? ['S' => 0, 'M' => 0, 'L' => 0, 'XL' => 0, 'XXL' => 0];

        $jsonTallas = json_encode([
            'S'   => max(0, (int)($stockTallas['S'] ?? 0)),
            'M'   => max(0, (int)($stockTallas['M'] ?? 0)),
            'L'   => max(0, (int)($stockTallas['L'] ?? 0)),
            'XL'  => max(0, (int)($stockTallas['XL'] ?? 0)),
            'XXL' => max(0, (int)($stockTallas['XXL'] ?? 0))
        ]);

        $preciosConfig = normalizarPreciosPrendaStock([
            'modo'          => $entrada['modoPrecio'] ?? 'unico',
            'precioGeneral' => $entrada['precioGeneral'] ?? 14000,
            'porTalla'      => $entrada['preciosPorTalla'] ?? [],
            'color'         => $entrada['color'] ?? '',
        ], $nombre, $descripcion);
        $jsonPrecios = json_encode($preciosConfig, JSON_UNESCAPED_UNICODE);

        // Esta sección comprueba en la base de datos si el identificador recibido corresponde a una prenda existente.
        $existeEnBD = false;
        if ($idEdicion > 0 && $idEdicion < 2147483647) {
            $stmtExiste = $pdo->prepare("SELECT id_prenda_stock FROM prendas_escolares WHERE id_prenda_stock = ? LIMIT 1");
            $stmtExiste->execute([$idEdicion]);
            $existeEnBD = (bool)$stmtExiste->fetchColumn();
        }

        if ($existeEnBD) {
            $upd = $pdo->prepare("
                UPDATE prendas_escolares 
                SET institucion = ?, nombre = ?, estilo = ?, descripcion = ?, imagen = ?, stock_tallas_json = ?, precios_tallas_json = ?, activa = ?
                WHERE id_prenda_stock = ?
            ");
            $upd->execute([$institucion, $nombre, $estilo, $descripcion, $imagen, $jsonTallas, $jsonPrecios, $activa, $idEdicion]);
            responderJSON(['exito' => true, 'id' => $idEdicion, 'precios' => $preciosConfig]);
        } else {
            $ins = $pdo->prepare("
                INSERT INTO prendas_escolares 
                (institucion, nombre, estilo, talla_seleccionada, stock_tallas_json, precios_tallas_json, activa, ultima_merma, imagen, descripcion)
                VALUES (?, ?, ?, 'M', ?, ?, ?, 'Sin mermas registradas', ?, ?)
            ");
            $ins->execute([$institucion, $nombre, $estilo, $jsonTallas, $jsonPrecios, $activa, $imagen, $descripcion]);
            responderJSON(['exito' => true, 'id' => (int)$pdo->lastInsertId(), 'precios' => $preciosConfig], 201);
        }
    }

    /**
     * Esta subsección ajusta la cantidad disponible de una talla específica en una prenda escolar
     * y registra la glosa justificativa cuando la disminución obedece a una merma operativa.
     */
    if ($accion === 'ajustar_talla_prenda') {
        $idPrenda = (int)($entrada['id'] ?? 0);
        $talla    = strtoupper(trim($entrada['talla'] ?? 'M'));
        $delta    = (int)($entrada['delta'] ?? 0);
        $esMerma  = !empty($entrada['esMerma']);
        $motivo   = trim($entrada['motivo'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM prendas_escolares WHERE id_prenda_stock = ? LIMIT 1");
        $stmt->execute([$idPrenda]);
        $prenda = $stmt->fetch();

        if (!$prenda) {
            responderJSON(['exito' => false], 404);
        }

        // El siguiente bloque recalcula la disponibilidad para la talla seleccionada e incorpora el detalle de merma si aplica.
        $tallasActuales = json_decode($prenda['stock_tallas_json'] ?? '{}', true);
        $nuevoValor = max(0, (int)($tallasActuales[$talla] ?? 0) + $delta);
        $tallasActuales[$talla] = $nuevoValor;

        $ultimaMerma = $prenda['ultima_merma'];
        if ($esMerma && $delta < 0) {
            $cantMerma = abs($delta);
            $motivoTxt = $motivo !== '' ? $motivo : 'Falla o prenda dañada en taller';
            $ultimaMerma = "Merma (-{$cantMerma} ud. en Talla {$talla}): {$motivoTxt}";
        }

        $upd = $pdo->prepare("
            UPDATE prendas_escolares 
            SET stock_tallas_json = ?, talla_seleccionada = ?, ultima_merma = ?
            WHERE id_prenda_stock = ?
        ");
        $upd->execute([json_encode($tallasActuales), $talla, $ultimaMerma, $idPrenda]);

        responderJSON(['exito' => true, 'stockPorTalla' => $tallasActuales, 'ultimaMerma' => $ultimaMerma]);
    }

    /**
     * Esta subsección elimina una prenda escolar del catálogo mediante su clave primaria.
     */
    if ($accion === 'eliminar_prenda') {
        $idPrenda = (int)($entrada['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM prendas_escolares WHERE id_prenda_stock = ?");
        $del->execute([$idPrenda]);
        responderJSON(['exito' => true]);
    }

    // El siguiente bloque emite una respuesta HTTP 400 cuando el parámetro de acción no es válido.
    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida.'], 400);
}

/**
 * La siguiente instrucción finaliza con código HTTP 405 cualquier petición que utilice un método no admitido.
 */
responderJSON(['exito' => false, 'mensaje' => 'Método no permitido.'], 405);
