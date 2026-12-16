<?php
/**
 * Endpoint API REST de Gestión de Clientes, Carrito de Prendas y Medidas Antropométricas.
 *
 * El presente controlador administra el ciclo completo de las fichas de clientes en MySQL,
 * incluyendo el almacenamiento estructurado en JSON del carrito de confección y de las medidas
 * corporales, la sincronización transaccional (ACID) con las órdenes de producción del taller
 * y la deducción automatizada de existencias textiles en el inventario con registro en Kardex.
 *
 * Ruta: Prototipo/backend/api/clientes.php
 */

/**
 * El siguiente bloque establece directivas HTTP para impedir el almacenamiento en caché
 * de listados de clientes, estados de producción y saldos financieros.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/**
 * El siguiente conjunto de instrucciones incorpora los módulos de acceso a datos y seguridad JWT/RBAC.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

/**
 * La siguiente constante define el catálogo cerrado de perfiles de clasificación admitidos para cada ficha de cliente.
 */
const PERFILES_VALIDOS = [
    'Particular',
    'Salud / Clínico',
    'Escolar Individual',
    'Institución / Colegio',
];

const MEDIOS_PAGO_VALIDOS = [
    'Transferencia',
    'Efectivo',
    'Terminal POS',
];

/**
 * La siguiente constante enumera los estados operativos válidos dentro del flujo de confección y entrega al cliente.
 */
const ESTADOS_TRABAJO_VALIDOS = [
    'Pendiente',
    'Molde Cortado',
    'Bordado / Estampado',
    'En Costura',
    'Confeccionado',
    'Listo para Entrega',
    'Entregado',
    'Modificación',
];

/**
 * La siguiente constante establece la correspondencia biunívoca entre el estado de la ficha del cliente
 * y la etapa equivalente registrada en la tabla de órdenes de confección del taller.
 */
const MAPA_ESTADO_ORDEN = [
    'Pendiente'           => 'Pendiente',
    'Molde Cortado'       => 'En Corte',
    'Bordado / Estampado' => 'Confección',
    'En Costura'          => 'Confección',
    'Confeccionado'       => 'Confección',
    'Listo para Entrega'  => 'Terminaciones',
    'Entregado'           => 'Terminada',
    'Modificación'        => 'Confección',
];

/**
 * La siguiente función verifica y garantiza la existencia de la tabla relacional de clientes
 * con la totalidad de las columnas y tipos de datos requeridos por el modelo de dominio.
 *
 * @param PDO $pdo Instancia activa de conexión a la base de datos.
 * @return void
 */
function inicializarTablaClientes(PDO $pdo): void {
    // El siguiente bloque ejecuta la definición estructural de la tabla de clientes en caso de no existir.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS clientes (
            id_cliente INT AUTO_INCREMENT PRIMARY KEY,
            codigo_ficha VARCHAR(30) NOT NULL UNIQUE,
            nombre VARCHAR(120) NOT NULL,
            apellido VARCHAR(120) NOT NULL,
            telefono VARCHAR(30) NOT NULL,
            correo VARCHAR(150) DEFAULT '',
            perfil VARCHAR(80) NOT NULL DEFAULT 'Particular',
            tipo_trabajo VARCHAR(255) DEFAULT '',
            total_unidades INT NOT NULL DEFAULT 1,
            carrito_json JSON DEFAULT NULL,
            insumo_asociado VARCHAR(120) DEFAULT '',
            descripcion_trabajo TEXT,
            medidas_json JSON DEFAULT NULL,
            fecha_entrega DATE DEFAULT NULL,
            valor_total INT NOT NULL DEFAULT 0,
            abono_pagado INT NOT NULL DEFAULT 0,
            estado_trabajo VARCHAR(50) NOT NULL DEFAULT 'Pendiente',
            fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Esta sección inspecciona los metadatos de columnas existentes y asegura la integridad del esquema relacional.
    try {
        $columnas = $pdo->query("SHOW COLUMNS FROM clientes")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('codigo_orden_activa', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN codigo_orden_activa VARCHAR(30) DEFAULT NULL AFTER codigo_ficha");
        }
        if (!in_array('total_unidades', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN total_unidades INT NOT NULL DEFAULT 1 AFTER tipo_trabajo");
        }
        if (!in_array('carrito_json', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN carrito_json JSON DEFAULT NULL AFTER total_unidades");
        }
        if (!in_array('historial_pedidos_json', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN historial_pedidos_json LONGTEXT DEFAULT NULL AFTER estado_trabajo");
        }
        if (!in_array('medio_pago', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN medio_pago ENUM('Transferencia', 'Efectivo', 'Terminal POS') NOT NULL DEFAULT 'Transferencia' AFTER abono_pagado");
        }
        $pdo->exec("ALTER TABLE clientes MODIFY COLUMN tipo_trabajo VARCHAR(255) DEFAULT ''");
        $pdo->exec("ALTER TABLE clientes MODIFY COLUMN codigo_ficha VARCHAR(30) NOT NULL");
        $pdo->exec("ALTER TABLE clientes MODIFY COLUMN estado_trabajo VARCHAR(50) NOT NULL DEFAULT 'Pendiente'");
        $pdo->exec("UPDATE clientes SET codigo_orden_activa = codigo_ficha WHERE codigo_orden_activa IS NULL OR codigo_orden_activa = ''");
    } catch (Exception $e) {
        // El siguiente bloque captura excepciones no críticas de alteración cuando la definición de columnas ya se encuentra vigente.
    }
}

/**
 * La siguiente función transforma un registro relacional de la tabla clientes en la estructura
 * asociativa normalizada requerida por el contrato de comunicación JSON de la capa de presentación.
 *
 * @param array $row Fila asociativa obtenida desde la consulta SQL sobre la tabla clientes.
 * @return array Estructura de datos formateada con campos tipados y objetos JSON decodificados.
 */
function formatearCliente(array $row): array {
    // El siguiente bloque decodifica las estructuras JSON correspondientes al carrito activo, medidas e historial de pedidos de la cuenta.
    $carrito = json_decode($row['carrito_json'] ?? '[]', true);
    $medidas = json_decode($row['medidas_json'] ?? '{}', true);
    $historial = json_decode($row['historial_pedidos_json'] ?? '[]', true);
    $codigoOrdenActiva = !empty($row['codigo_orden_activa']) ? $row['codigo_orden_activa'] : $row['codigo_ficha'];

    return [
        'id'                => (int)$row['id_cliente'],
        'ficha'             => $row['codigo_ficha'],
        'codigoOrdenActiva' => $codigoOrdenActiva,
        'nombre'            => $row['nombre'],
        'apellido'          => $row['apellido'],
        'telefono'          => $row['telefono'],
        'correo'            => $row['correo'] ?? '',
        'perfil'            => $row['perfil'] ?: 'Particular',
        'tipoTrabajo'       => $row['tipo_trabajo'] ?? '',
        'totalUnidades'     => max(1, (int)($row['total_unidades'] ?? 1)),
        'carrito'           => is_array($carrito) ? $carrito : [],
        'insumo'            => $row['insumo_asociado'] ?? '',
        'descripcion'       => $row['descripcion_trabajo'] ?? '',
        'medidas'           => (is_array($medidas) && count($medidas) > 0) ? $medidas : new stdClass(),
        'fechaEntrega'      => $row['fecha_entrega'] ?: date('Y-m-d'),
        'total'             => (int)$row['valor_total'],
        'abono'             => (int)$row['abono_pagado'],
        'medioPago'         => in_array(($row['medio_pago'] ?? ''), MEDIOS_PAGO_VALIDOS, true) ? $row['medio_pago'] : 'Transferencia',
        'estado'            => $row['estado_trabajo'] ?: 'Pendiente',
        'historialPedidos'  => is_array($historial) ? $historial : [],
    ];
}

/**
 * La siguiente función depura y valida los elementos recibidos en el carrito de prendas,
 * consolidando el número total de unidades confeccionables y el requerimiento acumulado de metraje textil.
 *
 * @param mixed $carritoRaw Estructura de entrada con el listado de prendas solicitadas.
 * @return array Arreglo asociativo con la lista depurada de ítems, total de unidades y metraje redondeado.
 */
function sanitizarCarrito($carritoRaw): array {
    if (!is_array($carritoRaw)) {
        return ['items' => [], 'unidades' => 0, 'metros' => 0.0];
    }

    $items = [];
    $unidades = 0;
    $metros = 0.0;

    // El siguiente bucle valida individualmente cada línea de prenda y acumula sus magnitudes físicas.
    foreach ($carritoRaw as $item) {
        if (!is_array($item)) {
            continue;
        }
        $prenda = trim((string)($item['prenda'] ?? ''));
        if ($prenda === '') {
            continue;
        }
        $talla = trim((string)($item['talla'] ?? 'Estándar'));
        $cantidad = max(1, (int)($item['cantidad'] ?? 1));
        $precioUnitario = max(0, (int)($item['precioUnitario'] ?? 0));
        $gastoTela = max(0.0, (float)($item['gastoTelaUnitario'] ?? 0));

        $esPrendaStock = !empty($item['esPrendaStock']) && ((int)($item['idPrendaStock'] ?? 0) > 0);
        if ($esPrendaStock) {
            $gastoTela = 0.0;
        }

        // Bloque: Preservación de configuración gráfica cuando la prenda proviene del Previsualizador 2D
        $esDiseno2D = !$esPrendaStock && (!empty($item['esDiseno2D']) || !empty($item['boceto2D']));
        $boceto2DLimpio = null;
        if ($esDiseno2D && is_array($item['boceto2D'] ?? null)) {
            $rawB = $item['boceto2D'];
            $colRaw = is_array($rawB['colores'] ?? null) ? $rawB['colores'] : [];
            $pzsRaw = is_array($rawB['piezas'] ?? null) ? $rawB['piezas'] : [];
            $elemLimpios = [];
            if (is_array($rawB['elementos'] ?? null)) {
                foreach (array_slice($rawB['elementos'], 0, 30) as $el) {
                    if (!is_array($el)) {
                        continue;
                    }
                    $elemLimpios[] = [
                        'id'                => (int)($el['id'] ?? 0),
                        'tipo'              => mb_substr(trim((string)($el['tipo'] ?? 'emoji')), 0, 24),
                        'vista'             => (($el['vista'] ?? 'frente') === 'espalda') ? 'espalda' : 'frente',
                        'contenido'         => mb_substr(trim((string)($el['contenido'] ?? '')), 0, 120),
                        'x'                 => max(40, min(610, (int)($el['x'] ?? 325))),
                        'y'                 => max(40, min(550, (int)($el['y'] ?? 240))),
                        'tamano'            => max(10, min(180, (int)($el['tamano'] ?? 40))),
                        'color'             => mb_substr(trim((string)($el['color'] ?? '#FBE292')), 0, 20),
                        'fuente'            => mb_substr(trim((string)($el['fuente'] ?? 'Georgia, serif')), 0, 60),
                        'esLogoEspaldaComun'=> !empty($el['esLogoEspaldaComun']),
                    ];
                }
            }
            $boceto2DLimpio = [
                'categoria'      => mb_substr(trim((string)($rawB['categoria'] ?? 'poleron')), 0, 30),
                'modeloNombre'   => mb_substr(trim((string)($rawB['modeloNombre'] ?? $prenda)), 0, 140),
                'tela'           => mb_substr(trim((string)($rawB['tela'] ?? ($item['tipoTela'] ?? 'Franela'))), 0, 100),
                'varianteCierre' => mb_substr(trim((string)($rawB['varianteCierre'] ?? '')), 0, 40),
                'varianteGorro'  => mb_substr(trim((string)($rawB['varianteGorro'] ?? '')), 0, 40),
                'colores'        => [
                    'torso'    => mb_substr(trim((string)($colRaw['torso'] ?? '#1b2a4a')), 0, 20),
                    'mangas'   => mb_substr(trim((string)($colRaw['mangas'] ?? '#f4efe6')), 0, 20),
                    'gorro'    => mb_substr(trim((string)($colRaw['gorro'] ?? '#1b2a4a')), 0, 20),
                    'punos'    => mb_substr(trim((string)($colRaw['punos'] ?? '#1b2a4a')), 0, 20),
                    'bolsillo' => mb_substr(trim((string)($colRaw['bolsillo'] ?? '#f4efe6')), 0, 20),
                    'botones'  => mb_substr(trim((string)($colRaw['botones'] ?? '#FBE292')), 0, 20),
                    'corte1'   => mb_substr(trim((string)($colRaw['corte1'] ?? '#FBE292')), 0, 20),
                ],
                'piezas'         => [
                    'cuello'        => mb_substr(trim((string)($pzsRaw['cuello'] ?? 'capucha')), 0, 30),
                    'frente'        => mb_substr(trim((string)($pzsRaw['frente'] ?? 'botones_full')), 0, 30),
                    'bolsillo'      => mb_substr(trim((string)($pzsRaw['bolsillo'] ?? 'laterales')), 0, 30),
                    'punos'         => mb_substr(trim((string)($pzsRaw['punos'] ?? 'dos_franjas')), 0, 30),
                    'cortePecho'    => mb_substr(trim((string)($pzsRaw['cortePecho'] ?? 'ninguno')), 0, 30),
                    'franjasMangas' => !empty($pzsRaw['franjasMangas']),
                ],
                'nombresEspalda' => is_array($rawB['nombresEspalda'] ?? null) ? [
                    'activo'   => !empty($rawB['nombresEspalda']['activo']),
                    'cantidad' => max(0, min(60, (int)($rawB['nombresEspalda']['cantidad'] ?? 0))),
                    'color'    => mb_substr(trim((string)($rawB['nombresEspalda']['color'] ?? '#FBE292')), 0, 20),
                ] : ['activo' => false],
                'elementos'      => $elemLimpios,
            ];
        }

        $items[] = [
            'prenda'            => $prenda,
            'talla'             => $talla,
            'cantidad'          => $cantidad,
            'precioUnitario'    => $precioUnitario,
            'gastoTelaUnitario' => $gastoTela,
            'esPrendaStock'     => $esPrendaStock,
            'idPrendaStock'     => $esPrendaStock ? (int)$item['idPrendaStock'] : 0,
            'imagenMiniatura'   => $esPrendaStock ? mb_substr(trim((string)($item['imagenMiniatura'] ?? '')), 0, 260) : '',
            'esDiseno2D'        => ($esDiseno2D && $boceto2DLimpio !== null),
            'idDiseno2D'        => max(0, (int)($item['idDiseno2D'] ?? 0)),
            'codigoDiseno2D'    => mb_substr(trim((string)($item['codigoDiseno2D'] ?? '')), 0, 40),
            'boceto2D'          => $boceto2DLimpio,
            'idInsumo'          => max(0, (int)($item['idInsumo'] ?? 0)),
            'codigoInsumo'      => trim((string)($item['codigoInsumo'] ?? '')),
            'tipoTela'          => trim((string)($item['tipoTela'] ?? '')),
            'colorTela'         => trim((string)($item['colorTela'] ?? '')),
            'hexColor'          => trim((string)($item['hexColor'] ?? '')),
        ];

        $unidades += $cantidad;
        $metros += $cantidad * $gastoTela;
    }

    return [
        'items'    => $items,
        'unidades' => $unidades,
        'metros'   => round($metros, 2),
    ];
}

/**
 * La siguiente función genera un identificador correlativo único de ficha de cliente bajo el formato CLI-XXX,
 * aplicando un mecanismo de respaldo aleatorio criptográficamente seguro en caso de colisión.
 *
 * @param PDO $pdo Instancia activa de conexión a la base de datos.
 * @return string Código alfanumérico único asignado a la nueva ficha.
 */
function generarCodigoFichaUnico(PDO $pdo): string {
    $siguiente = (int)$pdo->query("SELECT COALESCE(MAX(id_cliente), 0) + 1 FROM clientes")->fetchColumn();
    $codigo = 'CLI-' . str_pad((string)$siguiente, 3, '0', STR_PAD_LEFT);

    // El siguiente bloque comprueba la inexistencia previa del código generado dentro de la tabla.
    $stmt = $pdo->prepare("SELECT 1 FROM clientes WHERE codigo_ficha = ? LIMIT 1");
    $stmt->execute([$codigo]);
    if ($stmt->fetchColumn()) {
        $codigo = 'CLI-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
    }

    return $codigo;
}

/**
 * La siguiente función valida que una cadena de fecha cumpla el formato estándar ISO 8601 (YYYY-MM-DD),
 * asignando una fecha estimada a cinco días corridos cuando el valor recibido es nulo o inválido.
 *
 * @param string|null $fecha Cadena de fecha recibida desde el formulario.
 * @return string Fecha de entrega normalizada en formato YYYY-MM-DD.
 */
function normalizarFechaEntrega(?string $fecha): string {
    $fecha = trim((string)$fecha);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return $fecha;
    }
    return date('Y-m-d', strtotime('+5 days'));
}

/**
 * La siguiente función deduce del inventario de bodega el metraje textil requerido por un pedido de cliente,
 * actualizando las existencias del insumo seleccionado, registrando el movimiento en el historial Kardex
 * y determinando si el stock resultante alcanza el umbral de alerta crítica.
 *
 * @param PDO      $pdo            Instancia activa de conexión a la base de datos.
 * @param string   $insumoAsociado Denominación referencial de la tela asociada al pedido.
 * @param float    $metros         Cantidad total de metros lineales que deben descontarse.
 * @param string   $codigoFicha    Identificador único de la ficha de cliente vinculada.
 * @param string   $nombreCompleto Nombre completo del cliente titular del encargo.
 * @param int|null $idUsuario      Identificador del operador autenticado que ejecuta la transacción.
 * @return array Resumen asociativo con el metraje descontado, la tela afectada y el indicador de alerta crítica.
 */
/**
 * La siguiente función genera un código correlativo único para un nuevo pedido dentro de la cuenta
 * de un cliente ya registrado (formato CLI-XXX-P2, CLI-XXX-P3, etc.), preservando sus encargos previos.
 *
 * @param PDO    $pdo          Instancia activa de conexión a la base de datos.
 * @param string $codigoFicha  Código permanente de la cuenta del cliente.
 * @param int    $numeroPedido Número correlativo sugerido para el nuevo encargo.
 * @return string Código único para la nueva orden asociada a la cuenta del cliente.
 */
function generarCodigoPedidoCuenta(PDO $pdo, string $codigoFicha, int $numeroPedido): string {
    $n = max(2, $numeroPedido);
    $stmt = $pdo->prepare("SELECT 1 FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
    while (true) {
        $candidato = "{$codigoFicha}-P{$n}";
        $stmt->execute([$candidato]);
        if (!$stmt->fetchColumn()) {
            return $candidato;
        }
        $n++;
    }
}

/**
 * La siguiente función deduce del inventario exactamente los rollos de tela (y cierres cuando aplica)
 * según el tipo y color seleccionados en cada línea del carrito del cliente, registrando cada salida en Kardex.
 *
 * @param PDO      $pdo            Instancia activa de conexión a la base de datos.
 * @param array    $itemsCarrito   Ítems depurados del carrito con idInsumo, tipoTela y colorTela.
 * @param string   $insumoAsociado Denominación general de respaldo si una línea no especifica idInsumo.
 * @param float    $metrosFallback Metraje total de respaldo.
 * @param string   $codigoOrdenRef Identificador del pedido que origina el descuento.
 * @param string   $nombreCompleto Nombre completo del cliente titular de la cuenta.
 * @param int|null $idUsuario      Identificador del operador autenticado.
 * @return array Resumen con metraje total descontado, detalle de telas/colores afectados e indicador de alerta crítica.
 */
function descontarCarritoInventario(
    PDO $pdo,
    array $itemsCarrito,
    string $insumoAsociado,
    float $metrosFallback,
    string $codigoOrdenRef,
    string $nombreCompleto,
    ?int $idUsuario
): array {
    $consumosPorInsumo = [];

    $stmtPorId = $pdo->prepare("
        SELECT id_insumo, codigo, clase, nombre, color, cantidad_actual, stock_minimo
        FROM insumos
        WHERE id_insumo = ?
        LIMIT 1
    ");

    $stmtPorTipoColor = $pdo->prepare("
        SELECT id_insumo, codigo, clase, nombre, color, cantidad_actual, stock_minimo
        FROM insumos
        WHERE clase = 'tela'
          AND (LOWER(tipo_categoria) LIKE LOWER(?) OR LOWER(nombre) LIKE LOWER(?))
          AND LOWER(color) = LOWER(?)
        ORDER BY cantidad_actual DESC
        LIMIT 1
    ");

    $stmtPorTipo = $pdo->prepare("
        SELECT id_insumo, codigo, clase, nombre, color, cantidad_actual, stock_minimo
        FROM insumos
        WHERE clase = 'tela'
          AND (LOWER(tipo_categoria) LIKE LOWER(?) OR LOWER(nombre) LIKE LOWER(?))
        ORDER BY cantidad_actual DESC
        LIMIT 1
    ");

    foreach ($itemsCarrito as $item) {
        $idIns = (int)($item['idInsumo'] ?? 0);
        $cant = max(1, (int)($item['cantidad'] ?? 1));
        $gastoUnit = max(0.0, (float)($item['gastoTelaUnitario'] ?? 0));
        $metrosLinea = round($cant * $gastoUnit, 2);

        $filaInsumo = null;
        if ($idIns > 0) {
            $stmtPorId->execute([$idIns]);
            $filaInsumo = $stmtPorId->fetch() ?: null;
        }

        if (!$filaInsumo && $metrosLinea > 0) {
            $tipo = trim((string)($item['tipoTela'] ?? ''));
            $color = trim((string)($item['colorTela'] ?? ''));
            $termino = $tipo !== '' ? $tipo : trim(explode('(', $insumoAsociado)[0]);

            if ($termino !== '' && $color !== '') {
                $patron = '%' . $termino . '%';
                $stmtPorTipoColor->execute([$patron, $patron, $color]);
                $filaInsumo = $stmtPorTipoColor->fetch() ?: null;
            }
            if (!$filaInsumo && $termino !== '') {
                $patron = '%' . $termino . '%';
                $stmtPorTipo->execute([$patron, $patron]);
                $filaInsumo = $stmtPorTipo->fetch() ?: null;
            }
        }

        if (!$filaInsumo) {
            continue;
        }

        $idReal = (int)$filaInsumo['id_insumo'];
        $esCierre = ($filaInsumo['clase'] === 'cierre') && (mb_strpos(mb_strtolower((string)$item['prenda'], 'UTF-8'), 'cierre') !== false);
        $delta = $filaInsumo['clase'] === 'tela' ? $metrosLinea : ($esCierre ? (float)$cant : 0.0);

        if ($delta <= 0) {
            continue;
        }

        if (!isset($consumosPorInsumo[$idReal])) {
            $consumosPorInsumo[$idReal] = [
                'insumo'   => $filaInsumo,
                'cantidad' => 0.0,
            ];
        }
        $consumosPorInsumo[$idReal]['cantidad'] = round($consumosPorInsumo[$idReal]['cantidad'] + $delta, 2);
    }

    // Respaldo para pedidos antiguos sin desglose de insumos por ítem.
    if (empty($consumosPorInsumo) && $metrosFallback > 0) {
        $termino = trim(explode('(', $insumoAsociado)[0]);
        $filaFallback = null;
        if ($termino !== '') {
            $patron = '%' . $termino . '%';
            $stmtPorTipo->execute([$patron, $patron]);
            $filaFallback = $stmtPorTipo->fetch() ?: null;
        }
        if (!$filaFallback) {
            $filaFallback = $pdo->query("
                SELECT id_insumo, codigo, clase, nombre, color, cantidad_actual, stock_minimo
                FROM insumos
                WHERE clase = 'tela'
                ORDER BY cantidad_actual DESC
                LIMIT 1
            ")->fetch() ?: null;
        }
        if ($filaFallback) {
            $consumosPorInsumo[(int)$filaFallback['id_insumo']] = [
                'insumo'   => $filaFallback,
                'cantidad' => round($metrosFallback, 2),
            ];
        }
    }

    $metrosTotalesDescontados = 0.0;
    $etiquetasDescontadas = [];
    $alertaCritica = false;

    // Descuento directo de prendas confeccionadas en stock por talla y registro relacional en detalles_orden.
    $itemsPrendasStock = array_filter($itemsCarrito, static fn($it) => !empty($it['esPrendaStock']) && ((int)($it['idPrendaStock'] ?? 0) > 0));
    if (!empty($itemsPrendasStock)) {
        try {
            $idOrdenRef = null;
            $stOrd = $pdo->prepare("SELECT id_orden FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
            $stOrd->execute([$codigoOrdenRef]);
            $filaOrd = $stOrd->fetch();
            if ($filaOrd) {
                $idOrdenRef = (int)$filaOrd['id_orden'];
            }

            $colsDet = [];
            try {
                $colsDet = $pdo->query("SHOW COLUMNS FROM detalles_orden")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Exception $e) {}
            $tieneFkPrendaDet = in_array('id_prenda_stock', $colsDet, true);

            $stPrenda = $pdo->prepare("SELECT id_prenda_stock, nombre, institucion, stock_tallas_json FROM prendas_escolares WHERE id_prenda_stock = ? LIMIT 1");
            $updPrenda = $pdo->prepare("UPDATE prendas_escolares SET stock_tallas_json = ? WHERE id_prenda_stock = ?");

            foreach ($itemsPrendasStock as $itSt) {
                $idPr = (int)$itSt['idPrendaStock'];
                $tallaSt = strtoupper(trim((string)($itSt['talla'] ?? 'M')));
                if (!in_array($tallaSt, ['S', 'M', 'L', 'XL', 'XXL'], true)) {
                    $tallaSt = 'M';
                }
                $cantSt = max(1, (int)($itSt['cantidad'] ?? 1));
                $precioSt = max(0, (int)($itSt['precioUnitario'] ?? 0));

                $stPrenda->execute([$idPr]);
                $filaPr = $stPrenda->fetch();
                if (!$filaPr) {
                    continue;
                }

                $tallasMap = json_decode($filaPr['stock_tallas_json'] ?? '{}', true);
                if (!is_array($tallasMap)) {
                    $tallasMap = ['S' => 0, 'M' => 0, 'L' => 0, 'XL' => 0, 'XXL' => 0];
                }
                $dispActual = max(0, (int)($tallasMap[$tallaSt] ?? 0));
                $rebajaReal = min($dispActual, $cantSt);
                $tallasMap[$tallaSt] = max(0, $dispActual - $cantSt);
                $updPrenda->execute([json_encode($tallasMap), $idPr]);

                if ($tallasMap[$tallaSt] <= 0) {
                    $alertaCritica = true;
                }
                $etiquetasDescontadas[] = "{$filaPr['nombre']} (Talla {$tallaSt}: -{$rebajaReal} ud. stock)";

                if ($idOrdenRef !== null) {
                    if ($tieneFkPrendaDet) {
                        $insDet = $pdo->prepare("INSERT INTO detalles_orden (id_orden, id_prenda_stock, talla, cantidad, precio_unitario) VALUES (?, ?, ?, ?, ?)");
                        $insDet->execute([$idOrdenRef, $idPr, $tallaSt, $cantSt, $precioSt]);
                    } else {
                        $insDet = $pdo->prepare("INSERT INTO detalles_orden (id_orden, talla, cantidad, precio_unitario) VALUES (?, ?, ?, ?)");
                        $insDet->execute([$idOrdenRef, $tallaSt, $cantSt, $precioSt]);
                    }
                }
            }
        } catch (Exception $e) {}
    }

    if (empty($consumosPorInsumo)) {
        return [
            'descontado'    => 0.0,
            'tela'          => !empty($etiquetasDescontadas) ? implode(' | ', $etiquetasDescontadas) : null,
            'alertaCritica' => $alertaCritica,
        ];
    }

    $updInsumo = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
    $insMov = $pdo->prepare("
        INSERT INTO movimientos_inventario
            (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
        VALUES (?, ?, 'salida_orden', ?, ?, ?)
    ");

    foreach ($consumosPorInsumo as $idReal => $registro) {
        $ins = $registro['insumo'];
        $delta = (float)$registro['cantidad'];
        $stockRestante = max(0.0, round((float)$ins['cantidad_actual'] - $delta, 2));
        $unidadTxt = $ins['clase'] === 'tela' ? 'm' : 'ud.';
        $motivo = "Pedido {$codigoOrdenRef} ({$nombreCompleto}) - {$ins['color']} [-{$delta}{$unidadTxt}]";

        $updInsumo->execute([$stockRestante, $motivo, $idReal]);
        $insMov->execute([$idReal, $idUsuario, -$delta, $stockRestante, $motivo]);

        if ($ins['clase'] === 'tela') {
            $metrosTotalesDescontados = round($metrosTotalesDescontados + $delta, 2);
        }
        $etiquetasDescontadas[] = "{$ins['nombre']} ({$ins['color']}: -{$delta} {$unidadTxt})";
        if ($stockRestante <= (float)$ins['stock_minimo']) {
            $alertaCritica = true;
        }
    }

    return [
        'descontado'    => $metrosTotalesDescontados,
        'tela'          => implode(' | ', $etiquetasDescontadas),
        'alertaCritica' => $alertaCritica,
    ];
}

/**
 * La siguiente función sincroniza los datos comerciales y operativos de una ficha de cliente
 * con su registro homólogo en la tabla de órdenes de confección, reutilizando el mismo código identificador
 * para preservar la consistencia contable en los indicadores financieros del taller.
 *
 * @param PDO      $pdo       Instancia activa de conexión a la base de datos.
 * @param array    $datos     Conjunto asociativo con los atributos de la ficha del cliente a sincronizar.
 * @param int|null $idUsuario Identificador del usuario autenticado que origina la operación.
 * @return string|null Código identificador de la orden de confección creada o actualizada.
 */
/**
 * Bloque: Sincronización de abonos y pagos con la tabla relacional transacciones_pago
 */
function sincronizarTransaccionPagoCliente(PDO $pdo, int $idOrden, int $montoTotal, int $abonoPagado, string $medioPago): void {
    if ($idOrden <= 0 || $abonoPagado <= 0) {
        return;
    }
    $medioValido = in_array($medioPago, MEDIOS_PAGO_VALIDOS, true) ? $medioPago : 'Transferencia';
    try {
        $stmtSuma = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM transacciones_pago WHERE id_orden = ?");
        $stmtSuma->execute([$idOrden]);
        $sumaRegistrada = (int)$stmtSuma->fetchColumn();

        if ($abonoPagado > $sumaRegistrada) {
            $diferencia = $abonoPagado - $sumaRegistrada;
            $tipoPago = ($montoTotal > 0 && $abonoPagado >= $montoTotal)
                ? 'Pago Completo'
                : ($sumaRegistrada === 0 ? 'Anticipo' : 'Abono');

            $insPago = $pdo->prepare("
                INSERT INTO transacciones_pago (id_orden, monto, tipo_pago, medio_pago)
                VALUES (?, ?, ?, ?)
            ");
            $insPago->execute([$idOrden, $diferencia, $tipoPago, $medioValido]);
        } else {
            $updMedio = $pdo->prepare("
                UPDATE transacciones_pago
                SET medio_pago = ?
                WHERE id_orden = ?
                ORDER BY id_transaccion DESC
                LIMIT 1
            ");
            $updMedio->execute([$medioValido, $idOrden]);
        }
    } catch (Exception $e) {}
}

function sincronizarOrdenConfeccion(PDO $pdo, array $datos, ?int $idUsuario): ?string {
    $codigoOrdenObjetivo = !empty($datos['codigo_orden']) ? $datos['codigo_orden'] : $datos['codigo_ficha'];
    $medioPagoOrden = in_array(($datos['medio_pago'] ?? ''), MEDIOS_PAGO_VALIDOS, true)
        ? $datos['medio_pago']
        : 'Transferencia';

    // El siguiente bloque localiza específicamente la orden por su código único para no sobrescribir pedidos históricos del mismo cliente.
    $stmtExiste = $pdo->prepare("
        SELECT id_orden, codigo_orden, estado_orden
        FROM ordenes_confeccion
        WHERE codigo_orden = ?
        LIMIT 1
    ");
    $stmtExiste->execute([$codigoOrdenObjetivo]);
    $orden = $stmtExiste->fetch();

    $estadoOrden = MAPA_ESTADO_ORDEN[$datos['estado_trabajo']] ?? 'Pendiente';
    $tieneColPerfil = false;
    try {
        $colsOrd = $pdo->query("SHOW COLUMNS FROM ordenes_confeccion")->fetchAll(PDO::FETCH_COLUMN);
        $tieneColPerfil = in_array('perfil_venta', $colsOrd, true);
    } catch (Exception $e) {}
    $perfilVenta = $datos['perfil'] ?? 'Particular';

    // Si el vínculo existe previamente, esta sección actualiza sus importes, medio de pago, cantidades y etapa de confección.
    if ($orden) {
        $estabaEntregada = in_array((string)$orden['estado_orden'], ['Terminada', 'Entregado'], true);
        $pasaAEntregada = in_array($estadoOrden, ['Terminada', 'Entregado'], true) && !$estabaEntregada;
        $clausulaFecha = $pasaAEntregada ? ", fecha_orden = CURRENT_TIMESTAMP" : "";

        if ($tieneColPerfil) {
            $upd = $pdo->prepare("
                UPDATE ordenes_confeccion
                SET nombre_cliente_institucion = ?,
                    perfil_venta = ?,
                    telefono_contacto = ?,
                    descripcion_prenda = ?,
                    cantidad_prendas = ?,
                    aplica_tarifa_volumen = ?,
                    monto_total = ?,
                    anticipo_pagado = ?,
                    medio_pago = ?,
                    estado_orden = ?{$clausulaFecha}
                WHERE id_orden = ?
            ");
            $upd->execute([
                $datos['nombre_completo'],
                $perfilVenta,
                $datos['telefono'],
                $datos['tipo_trabajo'],
                $datos['total_unidades'],
                $datos['tarifa_volumen'],
                $datos['valor_total'],
                $datos['abono_pagado'],
                $medioPagoOrden,
                $estadoOrden,
                $orden['id_orden'],
            ]);
        } else {
            $upd = $pdo->prepare("
                UPDATE ordenes_confeccion
                SET nombre_cliente_institucion = ?,
                    telefono_contacto = ?,
                    descripcion_prenda = ?,
                    cantidad_prendas = ?,
                    aplica_tarifa_volumen = ?,
                    monto_total = ?,
                    anticipo_pagado = ?,
                    medio_pago = ?,
                    estado_orden = ?{$clausulaFecha}
                WHERE id_orden = ?
            ");
            $upd->execute([
                $datos['nombre_completo'],
                $datos['telefono'],
                $datos['tipo_trabajo'],
                $datos['total_unidades'],
                $datos['tarifa_volumen'],
                $datos['valor_total'],
                $datos['abono_pagado'],
                $medioPagoOrden,
                $estadoOrden,
                $orden['id_orden'],
            ]);
        }
        sincronizarTransaccionPagoCliente($pdo, (int)$orden['id_orden'], (int)$datos['valor_total'], (int)$datos['abono_pagado'], $medioPagoOrden);
        return $orden['codigo_orden'];
    }

    // En caso de tratarse de una primera vinculación, este bloque inserta la nueva orden de confección asociada.
    if ($tieneColPerfil) {
        $ins = $pdo->prepare("
            INSERT INTO ordenes_confeccion
                (codigo_orden, id_cliente, id_usuario, nombre_cliente_institucion, perfil_venta, telefono_contacto,
                 descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado,
                 medio_pago, estado_orden)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $codigoOrdenObjetivo,
            $datos['id_cliente'],
            $idUsuario,
            $datos['nombre_completo'],
            $perfilVenta,
            $datos['telefono'],
            $datos['tipo_trabajo'],
            $datos['total_unidades'],
            $datos['tarifa_volumen'],
            $datos['valor_total'],
            $datos['abono_pagado'],
            $medioPagoOrden,
            $estadoOrden,
        ]);
    } else {
        $ins = $pdo->prepare("
            INSERT INTO ordenes_confeccion
                (codigo_orden, id_cliente, id_usuario, nombre_cliente_institucion, telefono_contacto,
                 descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado,
                 medio_pago, estado_orden)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $codigoOrdenObjetivo,
            $datos['id_cliente'],
            $idUsuario,
            $datos['nombre_completo'],
            $datos['telefono'],
            $datos['tipo_trabajo'],
            $datos['total_unidades'],
            $datos['tarifa_volumen'],
            $datos['valor_total'],
            $datos['abono_pagado'],
            $medioPagoOrden,
            $estadoOrden,
        ]);
    }

    $nuevoIdOrden = (int)$pdo->lastInsertId();
    sincronizarTransaccionPagoCliente($pdo, $nuevoIdOrden, (int)$datos['valor_total'], (int)$datos['abono_pagado'], $medioPagoOrden);

    return $codigoOrdenObjetivo;
}

/**
 * El siguiente conjunto de instrucciones inicializa la conexión PDO, verifica la estructura
 * de la tabla relacional de clientes y obtiene el método HTTP de la solicitud entrante.
 */
$pdo = obtenerConexionPDO();
inicializarTablaClientes($pdo);

$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Esta sección procesa las peticiones HTTP GET destinadas a consultar el listado de fichas de clientes,
 * aplicando control de acceso para personal interno y filtros opcionales de estado, perfil y búsqueda textual.
 */
if ($metodo === 'GET') {
    requerirRol(['admin', 'operario']);
    $condiciones = [];
    $parametros = [];

    // El siguiente conjunto de bloques construye dinámicamente los predicados de filtrado parametrizados.
    if (!empty($_GET['estado']) && in_array($_GET['estado'], ESTADOS_TRABAJO_VALIDOS, true)) {
        $condiciones[] = "estado_trabajo = ?";
        $parametros[] = $_GET['estado'];
    }

    if (!empty($_GET['perfil']) && in_array($_GET['perfil'], PERFILES_VALIDOS, true)) {
        $condiciones[] = "perfil = ?";
        $parametros[] = $_GET['perfil'];
    }

    if (!empty($_GET['q'])) {
        $q = '%' . trim((string)$_GET['q']) . '%';
        $condiciones[] = "(nombre LIKE ? OR apellido LIKE ? OR codigo_ficha LIKE ? OR telefono LIKE ? OR descripcion_trabajo LIKE ?)";
        array_push($parametros, $q, $q, $q, $q, $q);
    }

    // Esta sección ejecuta la sentencia preparada ordenada de forma descendente por identificador y formatea la salida.
    $sql = "SELECT * FROM clientes";
    if (!empty($condiciones)) {
        $sql .= " WHERE " . implode(" AND ", $condiciones);
    }
    $sql .= " ORDER BY id_cliente DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $filas = $stmt->fetchAll();

    $clientes = array_map('formatearCliente', $filas);

    responderJSON([
        'exito'    => true,
        'total'    => count($clientes),
        'clientes' => $clientes,
    ]);
}

/**
 * Esta sección procesa las solicitudes HTTP POST orientadas al registro y edición de fichas de clientes,
 * actualización de estados de confección, abonos financieros y eliminación auditada de registros.
 */
if ($metodo === 'POST') {
    $usuarioToken = requerirRol(['admin', 'operario']);
    $idUsuario = (int)$usuarioToken['id_usuario'];

    // El siguiente gancho verifica tras cada descuento de metraje si debe despacharse alerta de falta de stock al celular.
    require_once __DIR__ . '/../config/notificador_stock.php';
    register_shutdown_function(static function () use ($pdo): void {
        try { evaluarYNotificarFaltaStock($pdo); } catch (Throwable $e) {}
    });

    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!is_array($entrada) || empty($entrada['accion'])) {
        responderJSON(['exito' => false, 'mensaje' => 'Solicitud JSON inválida o sin acción especificada.'], 400);
    }

    $accion = $entrada['accion'];

    /**
     * Esta subsección gestiona de forma atómica el alta o modificación de una ficha de cliente,
     * integrando la validación del carrito de prendas, las medidas antropométricas, la sincronización
     * con órdenes del taller y el descuento automático de tela en bodega.
     */
    if ($accion === 'guardar_cliente') {
        // El siguiente bloque extrae y normaliza los atributos recibidos en la carga JSON de entrada.
        $idEdicion    = (int)($entrada['id'] ?? 0);
        $nombre       = trim((string)($entrada['nombre'] ?? ''));
        $apellido     = trim((string)($entrada['apellido'] ?? ''));
        $telefono     = trim((string)($entrada['telefono'] ?? '569'));
        $correo       = trim((string)($entrada['correo'] ?? ''));
        $perfilRaw    = trim((string)($entrada['perfil'] ?? 'Particular'));
        $perfil       = in_array($perfilRaw, PERFILES_VALIDOS, true) ? $perfilRaw : 'Particular';
        $insumo       = trim((string)($entrada['insumo'] ?? ''));
        $descripcion  = trim((string)($entrada['descripcion'] ?? ''));
        $fechaEntrega = normalizarFechaEntrega($entrada['fechaEntrega'] ?? null);
        $valorTotal   = max(0, (int)($entrada['total'] ?? 0));
        $abonoPagado  = max(0, (int)($entrada['abono'] ?? 0));
        $medioPagoRaw = trim((string)($entrada['medioPago'] ?? 'Transferencia'));
        $medioPago    = in_array($medioPagoRaw, MEDIOS_PAGO_VALIDOS, true) ? $medioPagoRaw : 'Transferencia';
        // Bloque: Sincronización obligatoria de todos los pedidos de clientes con el Dashboard de Ventas
        $sincronizar  = true;
        $tarifaVol    = !empty($entrada['tarifaVolumen']) ? 1 : 0;

        if ($nombre === '' || $apellido === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El nombre y apellido/curso del cliente son obligatorios.'], 400);
        }

        // Esta sección procesa el carrito de prendas y sintetiza la descripción consolidada del trabajo requerido.
        $carritoProcesado = sanitizarCarrito($entrada['carrito'] ?? []);
        if ($insumo === '' && count($carritoProcesado['items']) > 0) {
            $etiquetasInsumos = [];
            foreach ($carritoProcesado['items'] as $itCar) {
                if (!empty($itCar['esPrendaStock'])) {
                    $etiquetasInsumos[] = 'Stock de Prendas';
                } elseif (!empty($itCar['tipoTela'])) {
                    $etiquetasInsumos[] = trim($itCar['tipoTela'] . (!empty($itCar['colorTela']) ? ' - ' . $itCar['colorTela'] : ''));
                }
            }
            $etiquetasInsumos = array_values(array_unique(array_filter($etiquetasInsumos)));
            $insumo = mb_substr(implode(' / ', $etiquetasInsumos) ?: 'Confección Taller', 0, 120);
        } elseif ($insumo === '') {
            $insumo = 'Confección Taller';
        }
        $totalUnidades = $carritoProcesado['unidades'] > 0
            ? $carritoProcesado['unidades']
            : max(1, (int)($entrada['totalUnidades'] ?? 1));

        $tipoTrabajo = trim((string)($entrada['tipoTrabajo'] ?? ''));
        if ($tipoTrabajo === '' && count($carritoProcesado['items']) > 0) {
            $tipoTrabajo = implode(' + ', array_map(
                fn($i) => "{$i['cantidad']}x {$i['prenda']} ({$i['talla']})",
                $carritoProcesado['items']
            ));
        }
        $tipoTrabajo = mb_substr($tipoTrabajo ?: 'Encargo de confección', 0, 255);

        $medidas = is_array($entrada['medidas'] ?? null) ? $entrada['medidas'] : [];
        $carritoJson = json_encode($carritoProcesado['items'], JSON_UNESCAPED_UNICODE);
        $medidasJson = json_encode($medidas, JSON_UNESCAPED_UNICODE);
        $nombreCompleto = trim("{$nombre} {$apellido}");

        // El siguiente bloque comprueba en la base de datos si el identificador proporcionado corresponde a una cuenta de cliente registrada.
        $esNuevoPedidoCuenta = !empty($entrada['esNuevoPedidoCuenta']);
        $clienteExistente = null;
        if ($idEdicion > 0 && $idEdicion < 2147483647) {
            $stmtExiste = $pdo->prepare("SELECT * FROM clientes WHERE id_cliente = ? LIMIT 1");
            $stmtExiste->execute([$idEdicion]);
            $clienteExistente = $stmtExiste->fetch() ?: null;
        }

        // Esta sección inicia una transacción ACID para garantizar atomicidad entre clientes, órdenes e inventario.
        $pdo->beginTransaction();
        try {
            $codigoOrden = null;
            $resultadoTela = ['descontado' => 0.0, 'tela' => null, 'alertaCritica' => false];

            // Caso A: Agregar un NUEVO pedido futuro a la cuenta de un cliente ya registrado, archivando su encargo anterior.
            if ($clienteExistente && $esNuevoPedidoCuenta) {
                $codigoFicha = (string)$clienteExistente['codigo_ficha'];
                $idFinal = (int)$clienteExistente['id_cliente'];
                $codigoOrdenAnterior = !empty($clienteExistente['codigo_orden_activa'])
                    ? (string)$clienteExistente['codigo_orden_activa']
                    : $codigoFicha;

                // Se asegura que el pedido anterior quede respaldado en ordenes_confeccion antes de archivar.
                if (!empty($clienteExistente['tipo_trabajo']) || (int)$clienteExistente['valor_total'] > 0) {
                    sincronizarOrdenConfeccion($pdo, [
                        'id_cliente'      => $idFinal,
                        'codigo_ficha'    => $codigoFicha,
                        'codigo_orden'    => $codigoOrdenAnterior,
                        'nombre_completo' => trim($clienteExistente['nombre'] . ' ' . $clienteExistente['apellido']),
                        'perfil'          => $clienteExistente['perfil'] ?: 'Particular',
                        'telefono'        => $clienteExistente['telefono'] ?: '569',
                        'tipo_trabajo'    => $clienteExistente['tipo_trabajo'] ?: 'Encargo anterior',
                        'total_unidades'  => max(1, (int)$clienteExistente['total_unidades']),
                        'tarifa_volumen'  => ((int)$clienteExistente['total_unidades'] >= 15) ? 1 : 0,
                        'valor_total'     => (int)$clienteExistente['valor_total'],
                        'abono_pagado'    => (int)$clienteExistente['abono_pagado'],
                        'medio_pago'      => $clienteExistente['medio_pago'] ?? 'Transferencia',
                        'estado_trabajo'  => $clienteExistente['estado_trabajo'] ?: 'Entregado',
                    ], $idUsuario);
                }

                $historialPrevio = json_decode($clienteExistente['historial_pedidos_json'] ?? '[]', true);
                if (!is_array($historialPrevio)) {
                    $historialPrevio = [];
                }

                // Se archiva el pedido anterior en el historial de la cuenta del cliente evitando duplicados.
                $carritoPrevio = json_decode($clienteExistente['carrito_json'] ?? '[]', true);
                $yaArchivado = false;
                foreach ($historialPrevio as $hp) {
                    if (($hp['codigoOrden'] ?? '') === $codigoOrdenAnterior) {
                        $yaArchivado = true;
                        break;
                    }
                }
                if (!$yaArchivado && (!empty($clienteExistente['tipo_trabajo']) || (int)$clienteExistente['valor_total'] > 0)) {
                    array_unshift($historialPrevio, [
                        'codigoOrden'   => $codigoOrdenAnterior,
                        'fechaEntrega'  => $clienteExistente['fecha_entrega'] ?: date('Y-m-d'),
                        'tipoTrabajo'   => $clienteExistente['tipo_trabajo'] ?: 'Encargo anterior',
                        'totalUnidades' => max(1, (int)$clienteExistente['total_unidades']),
                        'carrito'       => is_array($carritoPrevio) ? $carritoPrevio : [],
                        'insumo'        => $clienteExistente['insumo_asociado'] ?: '',
                        'descripcion'   => $clienteExistente['descripcion_trabajo'] ?: '',
                        'total'         => (int)$clienteExistente['valor_total'],
                        'abono'         => (int)$clienteExistente['abono_pagado'],
                        'estado'        => $clienteExistente['estado_trabajo'] ?: 'Entregado',
                    ]);
                }

                $nuevoCodigoOrden = generarCodigoPedidoCuenta($pdo, $codigoFicha, count($historialPrevio) + 1);
                $estadoNuevoPedido = (!empty($entrada['estado']) && in_array($entrada['estado'], ESTADOS_TRABAJO_VALIDOS, true))
                    ? $entrada['estado']
                    : 'Pendiente';
                $historialJson = json_encode($historialPrevio, JSON_UNESCAPED_UNICODE);

                $updNuevoPed = $pdo->prepare("
                    UPDATE clientes
                    SET codigo_orden_activa = ?, nombre = ?, apellido = ?, telefono = ?, correo = ?, perfil = ?,
                        tipo_trabajo = ?, total_unidades = ?, carrito_json = ?, insumo_asociado = ?,
                        descripcion_trabajo = ?, medidas_json = ?, fecha_entrega = ?,
                        valor_total = ?, abono_pagado = ?, medio_pago = ?, estado_trabajo = ?, historial_pedidos_json = ?
                    WHERE id_cliente = ?
                ");
                $updNuevoPed->execute([
                    $nuevoCodigoOrden, $nombre, $apellido, $telefono, $correo, $perfil,
                    $tipoTrabajo, $totalUnidades, $carritoJson, $insumo,
                    $descripcion, $medidasJson, $fechaEntrega,
                    $valorTotal, $abonoPagado, $medioPago, $estadoNuevoPedido, $historialJson,
                    $idFinal,
                ]);

                if ($sincronizar) {
                    $codigoOrden = sincronizarOrdenConfeccion($pdo, [
                        'id_cliente'      => $idFinal,
                        'codigo_ficha'    => $codigoFicha,
                        'codigo_orden'    => $nuevoCodigoOrden,
                        'nombre_completo' => $nombreCompleto,
                        'perfil'          => $perfil,
                        'telefono'        => $telefono,
                        'tipo_trabajo'    => $tipoTrabajo,
                        'total_unidades'  => $totalUnidades,
                        'tarifa_volumen'  => $tarifaVol,
                        'valor_total'     => $valorTotal,
                        'abono_pagado'    => $abonoPagado,
                        'medio_pago'      => $medioPago,
                        'estado_trabajo'  => $estadoNuevoPedido,
                    ], $idUsuario);
                }

                // Descuento exacto del inventario según el tipo y color de tela seleccionados en el nuevo pedido.
                $resultadoTela = descontarCarritoInventario(
                    $pdo,
                    $carritoProcesado['items'],
                    $insumo,
                    $carritoProcesado['metros'],
                    $nuevoCodigoOrden,
                    $nombreCompleto,
                    $idUsuario
                );

                registrarAuditoria(
                    $pdo,
                    $idUsuario,
                    'NUEVO_PEDIDO_CUENTA_CLIENTE',
                    'Clientes',
                    "Cuenta {$codigoFicha} ({$nombreCompleto}) agregó nuevo pedido {$nuevoCodigoOrden} | {$totalUnidades} uds. | \${$valorTotal}"
                );
                $pdo->commit();

                responderJSON([
                    'exito'              => true,
                    'id'                 => $idFinal,
                    'ficha'              => $codigoFicha,
                    'codigoOrden'        => $nuevoCodigoOrden,
                    'metrosDescontados'  => $resultadoTela['descontado'],
                    'telaUtilizada'      => $resultadoTela['tela'],
                    'alertaStockCritico' => $resultadoTela['alertaCritica'],
                    'mensaje'            => "Nuevo pedido {$nuevoCodigoOrden} agregado a la cuenta de {$nombreCompleto} ({$codigoFicha}).",
                ], 201);
            }

            // Caso B: Edición del pedido activo y datos de un cliente ya registrado.
            if ($clienteExistente) {
                $estadoTrabajo = (!empty($entrada['estado']) && in_array($entrada['estado'], ESTADOS_TRABAJO_VALIDOS, true))
                    ? $entrada['estado']
                    : $clienteExistente['estado_trabajo'];
                $codigoFicha = (string)$clienteExistente['codigo_ficha'];
                $codigoOrdenActiva = !empty($clienteExistente['codigo_orden_activa'])
                    ? (string)$clienteExistente['codigo_orden_activa']
                    : $codigoFicha;

                $upd = $pdo->prepare("
                    UPDATE clientes
                    SET nombre = ?, apellido = ?, telefono = ?, correo = ?, perfil = ?,
                        tipo_trabajo = ?, total_unidades = ?, carrito_json = ?, insumo_asociado = ?,
                        descripcion_trabajo = ?, medidas_json = ?, fecha_entrega = ?,
                        valor_total = ?, abono_pagado = ?, medio_pago = ?, estado_trabajo = ?
                    WHERE id_cliente = ?
                ");
                $upd->execute([
                    $nombre, $apellido, $telefono, $correo, $perfil,
                    $tipoTrabajo, $totalUnidades, $carritoJson, $insumo,
                    $descripcion, $medidasJson, $fechaEntrega,
                    $valorTotal, $abonoPagado, $medioPago, $estadoTrabajo,
                    $idEdicion,
                ]);

                $idFinal = $idEdicion;

                if ($sincronizar) {
                    $codigoOrden = sincronizarOrdenConfeccion($pdo, [
                        'id_cliente'      => $idFinal,
                        'codigo_ficha'    => $codigoFicha,
                        'codigo_orden'    => $codigoOrdenActiva,
                        'nombre_completo' => $nombreCompleto,
                        'perfil'          => $perfil,
                        'telefono'        => $telefono,
                        'tipo_trabajo'    => $tipoTrabajo,
                        'total_unidades'  => $totalUnidades,
                        'tarifa_volumen'  => $tarifaVol,
                        'valor_total'     => $valorTotal,
                        'abono_pagado'    => $abonoPagado,
                        'medio_pago'      => $medioPago,
                        'estado_trabajo'  => $estadoTrabajo,
                    ], $idUsuario);
                } else {
                    $updOrden = $pdo->prepare("
                        UPDATE ordenes_confeccion
                        SET monto_total = ?, anticipo_pagado = ?, medio_pago = ?, estado_orden = ?
                        WHERE codigo_orden = ?
                    ");
                    $updOrden->execute([
                        $valorTotal,
                        $abonoPagado,
                        $medioPago,
                        MAPA_ESTADO_ORDEN[$estadoTrabajo] ?? 'Pendiente',
                        $codigoOrdenActiva,
                    ]);
                    $stmtOrdId = $pdo->prepare("SELECT id_orden FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
                    $stmtOrdId->execute([$codigoOrdenActiva]);
                    $idOrdExist = (int)$stmtOrdId->fetchColumn();
                    if ($idOrdExist > 0) {
                        sincronizarTransaccionPagoCliente($pdo, $idOrdExist, $valorTotal, $abonoPagado, $medioPago);
                    }
                }

                registrarAuditoria($pdo, $idUsuario, 'ACTUALIZAR_CLIENTE', 'Clientes', "Ficha {$codigoFicha} ({$nombreCompleto}) actualizada.");
                $pdo->commit();

                responderJSON([
                    'exito'       => true,
                    'id'          => $idFinal,
                    'ficha'       => $codigoFicha,
                    'codigoOrden' => $codigoOrdenActiva,
                    'mensaje'     => "Ficha {$codigoFicha} actualizada correctamente.",
                ]);
            }

            // Caso C: Alta inicial de una nueva cuenta de cliente y su primer pedido.
            $codigoFicha = generarCodigoFichaUnico($pdo);
            $estadoInicial = (!empty($entrada['estado']) && in_array($entrada['estado'], ESTADOS_TRABAJO_VALIDOS, true))
                ? $entrada['estado']
                : 'Pendiente';

            $ins = $pdo->prepare("
                INSERT INTO clientes
                    (codigo_ficha, codigo_orden_activa, nombre, apellido, telefono, correo, perfil, tipo_trabajo,
                     total_unidades, carrito_json, insumo_asociado, descripcion_trabajo,
                     medidas_json, fecha_entrega, valor_total, abono_pagado, medio_pago, estado_trabajo, historial_pedidos_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]')
            ");
            $ins->execute([
                $codigoFicha, $codigoFicha, $nombre, $apellido, $telefono, $correo, $perfil, $tipoTrabajo,
                $totalUnidades, $carritoJson, $insumo, $descripcion,
                $medidasJson, $fechaEntrega, $valorTotal, $abonoPagado, $medioPago, $estadoInicial,
            ]);
            $idFinal = (int)$pdo->lastInsertId();

            if ($sincronizar) {
                $codigoOrden = sincronizarOrdenConfeccion($pdo, [
                    'id_cliente'      => $idFinal,
                    'codigo_ficha'    => $codigoFicha,
                    'codigo_orden'    => $codigoFicha,
                    'nombre_completo' => $nombreCompleto,
                    'perfil'          => $perfil,
                    'telefono'        => $telefono,
                    'tipo_trabajo'    => $tipoTrabajo,
                    'total_unidades'  => $totalUnidades,
                    'tarifa_volumen'  => $tarifaVol,
                    'valor_total'     => $valorTotal,
                    'abono_pagado'    => $abonoPagado,
                    'medio_pago'      => $medioPago,
                    'estado_trabajo'  => $estadoInicial,
                ], $idUsuario);
            }

            // Deducción inmediata en inventario del color y tipo de tela seleccionados al ingresar el cliente.
            $resultadoTela = descontarCarritoInventario(
                $pdo,
                $carritoProcesado['items'],
                $insumo,
                $carritoProcesado['metros'],
                $codigoFicha,
                $nombreCompleto,
                $idUsuario
            );

            registrarAuditoria(
                $pdo,
                $idUsuario,
                'CREAR_CLIENTE',
                'Clientes',
                "Nueva ficha {$codigoFicha} ({$nombreCompleto}) | {$totalUnidades} uds. | Total: \${$valorTotal}"
            );
            $pdo->commit();

            responderJSON([
                'exito'              => true,
                'id'                 => $idFinal,
                'ficha'              => $codigoFicha,
                'codigoOrden'        => $codigoOrden,
                'metrosDescontados'  => $resultadoTela['descontado'],
                'telaUtilizada'      => $resultadoTela['tela'],
                'alertaStockCritico' => $resultadoTela['alertaCritica'],
                'mensaje'            => "Ficha {$codigoFicha} registrada correctamente.",
            ], 201);
        } catch (Exception $e) {
            // Ante cualquier error durante la transacción, este bloque revierte los cambios y emite un estado HTTP 500.
            $pdo->rollBack();
            error_log("[Marybet Clientes Error] " . $e->getMessage());
            responderJSON([
                'exito'   => false,
                'mensaje' => 'Error al guardar la ficha del cliente en la base de datos.',
            ], 500);
        }
    }

    /**
     * Esta subsección actualiza el estado operativo del trabajo en la ficha del cliente y propaga
     * de forma transaccional la etapa equivalente hacia la tabla de órdenes de confección.
     */
    if ($accion === 'actualizar_estado') {
        $idCliente = (int)($entrada['id'] ?? 0);
        $estado = trim((string)($entrada['estado'] ?? ''));

        if ($idCliente <= 0 || !in_array($estado, ESTADOS_TRABAJO_VALIDOS, true)) {
            responderJSON(['exito' => false, 'mensaje' => 'ID de cliente o estado de trabajo no válido.'], 400);
        }

        $stmt = $pdo->prepare("SELECT * FROM clientes WHERE id_cliente = ? LIMIT 1");
        $stmt->execute([$idCliente]);
        $cli = $stmt->fetch();

        if (!$cli) {
            responderJSON(['exito' => false, 'mensaje' => 'Ficha de cliente no encontrada.'], 404);
        }

        $pdo->beginTransaction();
        try {
            $abonoEfectivo = ($estado === 'Entregado')
                ? max((int)$cli['valor_total'], (int)$cli['abono_pagado'])
                : (int)$cli['abono_pagado'];

            $upd = $pdo->prepare("UPDATE clientes SET estado_trabajo = ?, abono_pagado = ? WHERE id_cliente = ?");
            $upd->execute([$estado, $abonoEfectivo, $idCliente]);

            $codigoOrdenActiva = !empty($cli['codigo_orden_activa']) ? $cli['codigo_orden_activa'] : $cli['codigo_ficha'];

            // El siguiente bloque crea o actualiza específicamente la orden activa sin alterar pedidos históricos del cliente.
            sincronizarOrdenConfeccion($pdo, [
                'id_cliente'      => $idCliente,
                'codigo_ficha'    => $cli['codigo_ficha'],
                'codigo_orden'    => $codigoOrdenActiva,
                'nombre_completo' => trim($cli['nombre'] . ' ' . $cli['apellido']),
                'perfil'          => $cli['perfil'] ?: 'Particular',
                'telefono'        => $cli['telefono'] ?: '569',
                'tipo_trabajo'    => $cli['tipo_trabajo'] ?: ($cli['descripcion_trabajo'] ?: 'Confección a Pedido'),
                'total_unidades'  => max(1, (int)$cli['total_unidades']),
                'tarifa_volumen'  => ((int)$cli['total_unidades'] >= 15) ? 1 : 0,
                'valor_total'     => (int)$cli['valor_total'],
                'abono_pagado'    => $abonoEfectivo,
                'medio_pago'      => $cli['medio_pago'] ?? 'Transferencia',
                'estado_trabajo'  => $estado,
            ], $idUsuario);

            registrarAuditoria(
                $pdo,
                $idUsuario,
                'ACTUALIZAR_ESTADO_CLIENTE',
                'Clientes',
                "Ficha {$cli['codigo_ficha']} ({$cli['nombre']} {$cli['apellido']}) cambió a: {$estado}"
            );
            $pdo->commit();

            responderJSON([
                'exito'   => true,
                'id'      => $idCliente,
                'estado'  => $estado,
                'mensaje' => "Estado actualizado a '{$estado}'.",
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudo actualizar el estado del trabajo.'], 500);
        }
    }

    /**
     * Esta subsección actualiza los montos de valor total y abono pagado en la ficha del cliente,
     * sincronizando simultáneamente los importes financieros de la orden de confección asociada.
     */
    if ($accion === 'actualizar_pago') {
        $idCliente = (int)($entrada['id'] ?? 0);
        $abono = max(0, (int)($entrada['abono'] ?? 0));

        if ($idCliente <= 0) {
            responderJSON(['exito' => false, 'mensaje' => 'ID de cliente no válido.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id_cliente, codigo_ficha, codigo_orden_activa, valor_total, medio_pago FROM clientes WHERE id_cliente = ? LIMIT 1");
        $stmt->execute([$idCliente]);
        $cli = $stmt->fetch();

        if (!$cli) {
            responderJSON(['exito' => false, 'mensaje' => 'Ficha de cliente no encontrada.'], 404);
        }

        $total = isset($entrada['total']) ? max(0, (int)$entrada['total']) : (int)$cli['valor_total'];
        $medioPagoReq = trim((string)($entrada['medioPago'] ?? ($cli['medio_pago'] ?? 'Transferencia')));
        $medioPago = in_array($medioPagoReq, MEDIOS_PAGO_VALIDOS, true) ? $medioPagoReq : 'Transferencia';
        $codigoOrdenActiva = !empty($cli['codigo_orden_activa']) ? $cli['codigo_orden_activa'] : $cli['codigo_ficha'];

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE clientes SET valor_total = ?, abono_pagado = ?, medio_pago = ? WHERE id_cliente = ?");
            $upd->execute([$total, $abono, $medioPago, $idCliente]);

            $updOrden = $pdo->prepare("
                UPDATE ordenes_confeccion
                SET monto_total = ?, anticipo_pagado = ?, medio_pago = ?
                WHERE codigo_orden = ?
            ");
            $updOrden->execute([$total, $abono, $medioPago, $codigoOrdenActiva]);

            $stmtOrdId = $pdo->prepare("SELECT id_orden FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
            $stmtOrdId->execute([$codigoOrdenActiva]);
            $idOrdenPago = (int)$stmtOrdId->fetchColumn();
            if ($idOrdenPago > 0) {
                sincronizarTransaccionPagoCliente($pdo, $idOrdenPago, $total, $abono, $medioPago);
            }

            registrarAuditoria(
                $pdo,
                $idUsuario,
                'ACTUALIZAR_PAGO_CLIENTE',
                'Clientes',
                "Ficha {$cli['codigo_ficha']}: Abono actualizado a \${$abono} / Total \${$total}"
            );
            $pdo->commit();

            responderJSON([
                'exito'   => true,
                'id'      => $idCliente,
                'total'   => $total,
                'abono'   => $abono,
                'saldo'   => max(0, $total - $abono),
                'mensaje' => 'Pago actualizado correctamente.',
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudo actualizar el pago.'], 500);
        }
    }

    /**
     * Esta subsección actualiza el estado operativo de un pedido archivado dentro del historial
     * de la cuenta de un cliente y propaga el cambio hacia su orden homóloga en el Dashboard.
     */
    if ($accion === 'actualizar_pedido_historial') {
        $idCliente   = (int)($entrada['id'] ?? 0);
        $codigoOrden = trim((string)($entrada['codigoOrden'] ?? ''));
        $nuevoEstado = trim((string)($entrada['estado'] ?? ''));

        if ($idCliente <= 0 || $codigoOrden === '' || !in_array($nuevoEstado, ESTADOS_TRABAJO_VALIDOS, true)) {
            responderJSON(['exito' => false, 'mensaje' => 'Parámetros de pedido histórico inválidos.'], 400);
        }

        $stmt = $pdo->prepare("SELECT * FROM clientes WHERE id_cliente = ? LIMIT 1");
        $stmt->execute([$idCliente]);
        $cli = $stmt->fetch();
        if (!$cli) {
            responderJSON(['exito' => false, 'mensaje' => 'Cuenta de cliente no encontrada.'], 404);
        }

        $historial = json_decode($cli['historial_pedidos_json'] ?? '[]', true);
        if (!is_array($historial)) {
            $historial = [];
        }

        $pedidoObjetivo = null;
        foreach ($historial as &$itemHist) {
            if (($itemHist['codigoOrden'] ?? '') === $codigoOrden) {
                $itemHist['estado'] = $nuevoEstado;
                if ($nuevoEstado === 'Entregado') {
                    $itemHist['abono'] = max((int)($itemHist['total'] ?? 0), (int)($itemHist['abono'] ?? 0));
                }
                $pedidoObjetivo = $itemHist;
                break;
            }
        }
        unset($itemHist);

        if (!$pedidoObjetivo) {
            responderJSON(['exito' => false, 'mensaje' => 'Pedido histórico no encontrado en la cuenta.'], 404);
        }

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE clientes SET historial_pedidos_json = ? WHERE id_cliente = ?");
            $upd->execute([json_encode($historial, JSON_UNESCAPED_UNICODE), $idCliente]);

            sincronizarOrdenConfeccion($pdo, [
                'id_cliente'      => $idCliente,
                'codigo_ficha'    => $cli['codigo_ficha'],
                'codigo_orden'    => $codigoOrden,
                'nombre_completo' => trim($cli['nombre'] . ' ' . $cli['apellido']),
                'perfil'          => $cli['perfil'] ?: 'Particular',
                'telefono'        => $cli['telefono'] ?: '569',
                'tipo_trabajo'    => $pedidoObjetivo['tipoTrabajo'] ?: 'Encargo histórico',
                'total_unidades'  => max(1, (int)($pedidoObjetivo['totalUnidades'] ?? 1)),
                'tarifa_volumen'  => ((int)($pedidoObjetivo['totalUnidades'] ?? 1) >= 15) ? 1 : 0,
                'valor_total'     => (int)($pedidoObjetivo['total'] ?? 0),
                'abono_pagado'    => (int)($pedidoObjetivo['abono'] ?? 0),
                'estado_trabajo'  => $nuevoEstado,
            ], $idUsuario);

            registrarAuditoria($pdo, $idUsuario, 'ACTUALIZAR_PEDIDO_HISTORIAL', 'Clientes', "Pedido histórico {$codigoOrden} cambió a {$nuevoEstado}");
            $pdo->commit();

            responderJSON(['exito' => true, 'historialPedidos' => $historial]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al actualizar el pedido histórico.'], 500);
        }
    }

    /**
     * Esta subsección ejecuta la eliminación de una ficha de cliente de la base de datos
     * y registra el evento correspondiente en la tabla de auditoría del sistema.
     */
    if ($accion === 'eliminar_cliente') {
        $idCliente = (int)($entrada['id'] ?? 0);
        if ($idCliente <= 0) {
            responderJSON(['exito' => false, 'mensaje' => 'ID de cliente no válido.'], 400);
        }

        $stmt = $pdo->prepare("SELECT codigo_ficha, nombre, apellido FROM clientes WHERE id_cliente = ? LIMIT 1");
        $stmt->execute([$idCliente]);
        $cli = $stmt->fetch();

        if (!$cli) {
            responderJSON(['exito' => false, 'mensaje' => 'Ficha de cliente no encontrada.'], 404);
        }

        $del = $pdo->prepare("DELETE FROM clientes WHERE id_cliente = ?");
        $del->execute([$idCliente]);

        registrarAuditoria(
            $pdo,
            $idUsuario,
            'ELIMINAR_CLIENTE',
            'Clientes',
            "Ficha eliminada: {$cli['codigo_ficha']} ({$cli['nombre']} {$cli['apellido']})"
        );

        responderJSON([
            'exito'   => true,
            'mensaje' => "Ficha {$cli['codigo_ficha']} eliminada correctamente.",
        ]);
    }

    // El siguiente bloque retorna un estado HTTP 400 si la acción solicitada no pertenece al conjunto admitido.
    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida en clientes.php.'], 400);
}

/**
 * La siguiente instrucción deniega las peticiones realizadas con métodos HTTP no soportados por este controlador.
 */
responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);
