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

/**
 * La siguiente constante enumera los estados operativos válidos dentro del flujo de confección y entrega al cliente.
 */
const ESTADOS_TRABAJO_VALIDOS = [
    'Pendiente',
    'En Costura',
    'Listo para Entrega',
    'Entregado',
];

/**
 * La siguiente constante establece la correspondencia biunívoca entre el estado de la ficha del cliente
 * y la etapa equivalente registrada en la tabla de órdenes de confección del taller.
 */
const MAPA_ESTADO_ORDEN = [
    'Pendiente'          => 'Pendiente',
    'En Costura'         => 'Confección',
    'Listo para Entrega' => 'Terminaciones',
    'Entregado'          => 'Terminada',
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
            estado_trabajo ENUM('Pendiente', 'En Costura', 'Listo para Entrega', 'Entregado') NOT NULL DEFAULT 'Pendiente',
            fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Esta sección inspecciona los metadatos de columnas existentes y asegura la integridad del esquema relacional.
    try {
        $columnas = $pdo->query("SHOW COLUMNS FROM clientes")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('total_unidades', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN total_unidades INT NOT NULL DEFAULT 1 AFTER tipo_trabajo");
        }
        if (!in_array('carrito_json', $columnas, true)) {
            $pdo->exec("ALTER TABLE clientes ADD COLUMN carrito_json JSON DEFAULT NULL AFTER total_unidades");
        }
        $pdo->exec("ALTER TABLE clientes MODIFY COLUMN tipo_trabajo VARCHAR(255) DEFAULT ''");
        $pdo->exec("ALTER TABLE clientes MODIFY COLUMN codigo_ficha VARCHAR(30) NOT NULL");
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
    // El siguiente bloque decodifica las estructuras JSON correspondientes al detalle de prendas y medidas antropométricas.
    $carrito = json_decode($row['carrito_json'] ?? '[]', true);
    $medidas = json_decode($row['medidas_json'] ?? '{}', true);

    return [
        'id'            => (int)$row['id_cliente'],
        'ficha'         => $row['codigo_ficha'],
        'nombre'        => $row['nombre'],
        'apellido'      => $row['apellido'],
        'telefono'      => $row['telefono'],
        'correo'        => $row['correo'] ?? '',
        'perfil'        => $row['perfil'] ?: 'Particular',
        'tipoTrabajo'   => $row['tipo_trabajo'] ?? '',
        'totalUnidades' => max(1, (int)($row['total_unidades'] ?? 1)),
        'carrito'       => is_array($carrito) ? $carrito : [],
        'insumo'        => $row['insumo_asociado'] ?? '',
        'descripcion'   => $row['descripcion_trabajo'] ?? '',
        'medidas'       => (is_array($medidas) && count($medidas) > 0) ? $medidas : new stdClass(),
        'fechaEntrega'  => $row['fecha_entrega'] ?: date('Y-m-d'),
        'total'         => (int)$row['valor_total'],
        'abono'         => (int)$row['abono_pagado'],
        'estado'        => $row['estado_trabajo'] ?: 'Pendiente',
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

        $items[] = [
            'prenda'            => $prenda,
            'talla'             => $talla,
            'cantidad'          => $cantidad,
            'precioUnitario'    => $precioUnitario,
            'gastoTelaUnitario' => $gastoTela,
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
function descontarTelaInventario(
    PDO $pdo,
    string $insumoAsociado,
    float $metros,
    string $codigoFicha,
    string $nombreCompleto,
    ?int $idUsuario
): array {
    if ($metros <= 0) {
        return ['descontado' => 0.0, 'tela' => null, 'alertaCritica' => false];
    }

    // El siguiente bloque localiza prioritariamente un insumo de clase tela cuyo nombre o categoría coincida con la selección del pedido.
    $termino = trim(explode('(', $insumoAsociado)[0]);
    $insumoTela = null;

    if ($termino !== '') {
        $stmtBuscar = $pdo->prepare("
            SELECT id_insumo, nombre, color, cantidad_actual, stock_minimo
            FROM insumos
            WHERE clase = 'tela'
              AND (LOWER(tipo_categoria) LIKE LOWER(?) OR LOWER(nombre) LIKE LOWER(?))
            ORDER BY cantidad_actual DESC
            LIMIT 1
        ");
        $patron = '%' . $termino . '%';
        $stmtBuscar->execute([$patron, $patron]);
        $insumoTela = $stmtBuscar->fetch() ?: null;
    }

    // En ausencia de coincidencia nominal exacta, esta sección selecciona el insumo textil con mayor disponibilidad en bodega.
    if (!$insumoTela) {
        $insumoTela = $pdo->query("
            SELECT id_insumo, nombre, color, cantidad_actual, stock_minimo
            FROM insumos
            WHERE clase = 'tela'
            ORDER BY cantidad_actual DESC
            LIMIT 1
        ")->fetch() ?: null;
    }

    if (!$insumoTela) {
        return ['descontado' => 0.0, 'tela' => null, 'alertaCritica' => false];
    }

    // El siguiente conjunto de instrucciones actualiza el saldo físico del insumo e inserta el asiento de salida en el Kardex.
    $idInsumo = (int)$insumoTela['id_insumo'];
    $stockRestante = max(0.0, round((float)$insumoTela['cantidad_actual'] - $metros, 2));
    $motivo = "Pedido cliente {$codigoFicha} ({$nombreCompleto}) [-{$metros}m]";

    $upd = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
    $upd->execute([$stockRestante, $motivo, $idInsumo]);

    $insMov = $pdo->prepare("
        INSERT INTO movimientos_inventario
            (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
        VALUES (?, ?, 'salida_orden', ?, ?, ?)
    ");
    $insMov->execute([$idInsumo, $idUsuario, -$metros, $stockRestante, $motivo]);

    return [
        'descontado'    => $metros,
        'tela'          => $insumoTela['nombre'] . ' (' . $insumoTela['color'] . ')',
        'alertaCritica' => $stockRestante <= (float)$insumoTela['stock_minimo'],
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
function sincronizarOrdenConfeccion(PDO $pdo, array $datos, ?int $idUsuario): ?string {
    // El siguiente bloque verifica si ya existe una orden de confección vinculada a la ficha del cliente.
    $stmtExiste = $pdo->prepare("
        SELECT id_orden, codigo_orden
        FROM ordenes_confeccion
        WHERE id_cliente = ? OR codigo_orden = ?
        LIMIT 1
    ");
    $stmtExiste->execute([$datos['id_cliente'], $datos['codigo_ficha']]);
    $orden = $stmtExiste->fetch();

    $estadoOrden = MAPA_ESTADO_ORDEN[$datos['estado_trabajo']] ?? 'Pendiente';

    // Si el vínculo existe previamente, esta sección actualiza sus importes, cantidades y etapa de confección.
    if ($orden) {
        $upd = $pdo->prepare("
            UPDATE ordenes_confeccion
            SET nombre_cliente_institucion = ?,
                telefono_contacto = ?,
                descripcion_prenda = ?,
                cantidad_prendas = ?,
                aplica_tarifa_volumen = ?,
                monto_total = ?,
                anticipo_pagado = ?,
                estado_orden = ?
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
            $estadoOrden,
            $orden['id_orden'],
        ]);
        return $orden['codigo_orden'];
    }

    // En caso de tratarse de una primera vinculación, este bloque inserta la nueva orden de confección asociada.
    $ins = $pdo->prepare("
        INSERT INTO ordenes_confeccion
            (codigo_orden, id_cliente, id_usuario, nombre_cliente_institucion, telefono_contacto,
             descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado,
             medio_pago, estado_orden)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Transferencia', ?)
    ");
    $ins->execute([
        $datos['codigo_ficha'],
        $datos['id_cliente'],
        $idUsuario,
        $datos['nombre_completo'],
        $datos['telefono'],
        $datos['tipo_trabajo'],
        $datos['total_unidades'],
        $datos['tarifa_volumen'],
        $datos['valor_total'],
        $datos['abono_pagado'],
        $estadoOrden,
    ]);

    return $datos['codigo_ficha'];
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
        $sincronizar  = !empty($entrada['sincronizarDashboard']);
        $tarifaVol    = !empty($entrada['tarifaVolumen']) ? 1 : 0;

        if ($nombre === '' || $apellido === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El nombre y apellido/curso del cliente son obligatorios.'], 400);
        }

        // Esta sección procesa el carrito de prendas y sintetiza la descripción consolidada del trabajo requerido.
        $carritoProcesado = sanitizarCarrito($entrada['carrito'] ?? []);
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

        // El siguiente bloque comprueba en la base de datos si el identificador proporcionado corresponde a un registro preexistente.
        $clienteExistente = null;
        if ($idEdicion > 0 && $idEdicion < 2147483647) {
            $stmtExiste = $pdo->prepare("SELECT id_cliente, codigo_ficha, estado_trabajo FROM clientes WHERE id_cliente = ? LIMIT 1");
            $stmtExiste->execute([$idEdicion]);
            $clienteExistente = $stmtExiste->fetch() ?: null;
        }

        // Esta sección inicia una transacción ACID para garantizar atomicidad entre clientes, órdenes e inventario.
        $pdo->beginTransaction();
        try {
            $codigoOrden = null;
            $resultadoTela = ['descontado' => 0.0, 'tela' => null, 'alertaCritica' => false];

            // Si la ficha ya se encuentra registrada en MySQL, el siguiente bloque actualiza sus datos y su orden asociada.
            if ($clienteExistente) {
                $estadoTrabajo = (!empty($entrada['estado']) && in_array($entrada['estado'], ESTADOS_TRABAJO_VALIDOS, true))
                    ? $entrada['estado']
                    : $clienteExistente['estado_trabajo'];

                $upd = $pdo->prepare("
                    UPDATE clientes
                    SET nombre = ?, apellido = ?, telefono = ?, correo = ?, perfil = ?,
                        tipo_trabajo = ?, total_unidades = ?, carrito_json = ?, insumo_asociado = ?,
                        descripcion_trabajo = ?, medidas_json = ?, fecha_entrega = ?,
                        valor_total = ?, abono_pagado = ?, estado_trabajo = ?
                    WHERE id_cliente = ?
                ");
                $upd->execute([
                    $nombre, $apellido, $telefono, $correo, $perfil,
                    $tipoTrabajo, $totalUnidades, $carritoJson, $insumo,
                    $descripcion, $medidasJson, $fechaEntrega,
                    $valorTotal, $abonoPagado, $estadoTrabajo,
                    $idEdicion,
                ]);

                $codigoFicha = $clienteExistente['codigo_ficha'];
                $idFinal = $idEdicion;

                if ($sincronizar) {
                    $codigoOrden = sincronizarOrdenConfeccion($pdo, [
                        'id_cliente'      => $idFinal,
                        'codigo_ficha'    => $codigoFicha,
                        'nombre_completo' => $nombreCompleto,
                        'telefono'        => $telefono,
                        'tipo_trabajo'    => $tipoTrabajo,
                        'total_unidades'  => $totalUnidades,
                        'tarifa_volumen'  => $tarifaVol,
                        'valor_total'     => $valorTotal,
                        'abono_pagado'    => $abonoPagado,
                        'estado_trabajo'  => $estadoTrabajo,
                    ], $idUsuario);
                } else {
                    // Cuando no se solicita crear una nueva orden, este bloque mantiene sincronizados los montos y estados de la orden existente.
                    $updOrden = $pdo->prepare("
                        UPDATE ordenes_confeccion
                        SET monto_total = ?, anticipo_pagado = ?, estado_orden = ?
                        WHERE id_cliente = ? OR codigo_orden = ?
                    ");
                    $updOrden->execute([
                        $valorTotal,
                        $abonoPagado,
                        MAPA_ESTADO_ORDEN[$estadoTrabajo] ?? 'Pendiente',
                        $idFinal,
                        $codigoFicha,
                    ]);
                }

                registrarAuditoria($pdo, $idUsuario, 'ACTUALIZAR_CLIENTE', 'Clientes', "Ficha {$codigoFicha} ({$nombreCompleto}) actualizada.");
                $pdo->commit();

                responderJSON([
                    'exito'       => true,
                    'id'          => $idFinal,
                    'ficha'       => $codigoFicha,
                    'codigoOrden' => $codigoOrden,
                    'mensaje'     => "Ficha {$codigoFicha} actualizada correctamente.",
                ]);
            }

            // En ausencia de un registro previo, el siguiente bloque inserta una nueva ficha de cliente con código correlativo único.
            $codigoFicha = generarCodigoFichaUnico($pdo);
            $estadoInicial = (!empty($entrada['estado']) && in_array($entrada['estado'], ESTADOS_TRABAJO_VALIDOS, true))
                ? $entrada['estado']
                : 'Pendiente';

            $ins = $pdo->prepare("
                INSERT INTO clientes
                    (codigo_ficha, nombre, apellido, telefono, correo, perfil, tipo_trabajo,
                     total_unidades, carrito_json, insumo_asociado, descripcion_trabajo,
                     medidas_json, fecha_entrega, valor_total, abono_pagado, estado_trabajo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $codigoFicha, $nombre, $apellido, $telefono, $correo, $perfil, $tipoTrabajo,
                $totalUnidades, $carritoJson, $insumo, $descripcion,
                $medidasJson, $fechaEntrega, $valorTotal, $abonoPagado, $estadoInicial,
            ]);
            $idFinal = (int)$pdo->lastInsertId();

            // Si se indica vinculación con producción, esta sección registra la orden y ejecuta la deducción de metraje en bodega.
            if ($sincronizar) {
                $codigoOrden = sincronizarOrdenConfeccion($pdo, [
                    'id_cliente'      => $idFinal,
                    'codigo_ficha'    => $codigoFicha,
                    'nombre_completo' => $nombreCompleto,
                    'telefono'        => $telefono,
                    'tipo_trabajo'    => $tipoTrabajo,
                    'total_unidades'  => $totalUnidades,
                    'tarifa_volumen'  => $tarifaVol,
                    'valor_total'     => $valorTotal,
                    'abono_pagado'    => $abonoPagado,
                    'estado_trabajo'  => $estadoInicial,
                ], $idUsuario);

                $resultadoTela = descontarTelaInventario(
                    $pdo,
                    $insumo,
                    $carritoProcesado['metros'],
                    $codigoFicha,
                    $nombreCompleto,
                    $idUsuario
                );
            }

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

        $stmt = $pdo->prepare("SELECT id_cliente, codigo_ficha, nombre, apellido FROM clientes WHERE id_cliente = ? LIMIT 1");
        $stmt->execute([$idCliente]);
        $cli = $stmt->fetch();

        if (!$cli) {
            responderJSON(['exito' => false, 'mensaje' => 'Ficha de cliente no encontrada.'], 404);
        }

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE clientes SET estado_trabajo = ? WHERE id_cliente = ?");
            $upd->execute([$estado, $idCliente]);

            // El siguiente bloque refleja el cambio de etapa en la orden de confección vinculada a la ficha.
            $estadoOrden = MAPA_ESTADO_ORDEN[$estado] ?? 'Pendiente';
            $updOrden = $pdo->prepare("
                UPDATE ordenes_confeccion
                SET estado_orden = ?
                WHERE id_cliente = ? OR codigo_orden = ?
            ");
            $updOrden->execute([$estadoOrden, $idCliente, $cli['codigo_ficha']]);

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

        $stmt = $pdo->prepare("SELECT id_cliente, codigo_ficha, valor_total FROM clientes WHERE id_cliente = ? LIMIT 1");
        $stmt->execute([$idCliente]);
        $cli = $stmt->fetch();

        if (!$cli) {
            responderJSON(['exito' => false, 'mensaje' => 'Ficha de cliente no encontrada.'], 404);
        }

        $total = isset($entrada['total']) ? max(0, (int)$entrada['total']) : (int)$cli['valor_total'];

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE clientes SET valor_total = ?, abono_pagado = ? WHERE id_cliente = ?");
            $upd->execute([$total, $abono, $idCliente]);

            $updOrden = $pdo->prepare("
                UPDATE ordenes_confeccion
                SET monto_total = ?, anticipo_pagado = ?
                WHERE id_cliente = ? OR codigo_orden = ?
            ");
            $updOrden->execute([$total, $abono, $idCliente, $cli['codigo_ficha']]);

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
