<?php
/**
 * Endpoint API REST de Órdenes de Confección, Ventas Entregadas e Indicadores Consolidados del Dashboard.
 *
 * El presente controlador unifica todas las fuentes reales de ingresos del taller sobre MySQL:
 * ventas directas registradas en el Dashboard, órdenes de confección finalizadas, fichas de clientes
 * marcadas como entregadas y entregas totales o parciales de chaquetas generacionales por institución.
 *
 * Ruta: Prototipo/backend/api/ordenes.php
 */

/**
 * El siguiente bloque establece directivas HTTP contra almacenamiento en caché para garantizar
 * que los indicadores financieros y el historial de ventas reflejen el estado exacto de MySQL.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * La siguiente función normaliza el perfil comercial de una venta dentro de las cuatro categorías
 * analíticas utilizadas por los filtros y reportes del Dashboard administrativo.
 *
 * @param string      $codigo        Código identificador de la orden o ficha.
 * @param string      $descripcion   Detalle textual de las prendas entregadas.
 * @param string|null $perfilCliente Perfil proveniente de la ficha relacional del cliente.
 * @param string|null $perfilOrden   Perfil almacenado directamente en la orden de confección.
 * @return string Categoría comercial normalizada.
 */
function normalizarPerfilVenta(string $codigo, string $descripcion, ?string $perfilCliente = null, ?string $perfilOrden = null): string {
    $perfilesValidos = [
        'Institución / Colegio',
        'Salud / Clínico',
        'Venta Stock Prendas',
        'Particular',
    ];

    if ($perfilCliente !== null && in_array($perfilCliente, $perfilesValidos, true)) {
        return $perfilCliente;
    }
    if ($perfilOrden !== null && in_array($perfilOrden, $perfilesValidos, true)) {
        return $perfilOrden;
    }

    $texto = mb_strtolower($codigo . ' ' . $descripcion, 'UTF-8');
    if (strpos($codigo, 'INS-') === 0) {
        return 'Institución / Colegio';
    }
    if (mb_strpos($texto, 'clínic') !== false || mb_strpos($texto, 'clinic') !== false || mb_strpos($texto, 'antifluido') !== false || mb_strpos($texto, 'delantal') !== false) {
        return 'Salud / Clínico';
    }
    if (mb_strpos($texto, 'stock') !== false) {
        return 'Venta Stock Prendas';
    }
    if (mb_strpos($texto, 'compostura') !== false || mb_strpos($texto, 'cambio de cierre') !== false || mb_strpos($texto, 'basta') !== false) {
        return 'Particular';
    }

    return 'Institución / Colegio';
}

/**
 * La siguiente función adecua de forma idempotente la tabla ordenes_confeccion para almacenar
 * el perfil de origen de cada venta y completa los registros históricos preexistentes.
 *
 * @param PDO $pdo Instancia activa de conexión a la base de datos.
 * @return void
 */
function inicializarTablaOrdenes(PDO $pdo): void {
    try {
        $columnas = $pdo->query("SHOW COLUMNS FROM ordenes_confeccion")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('perfil_venta', $columnas, true)) {
            $pdo->exec("ALTER TABLE ordenes_confeccion ADD COLUMN perfil_venta VARCHAR(80) NOT NULL DEFAULT 'Institución / Colegio' AFTER nombre_cliente_institucion");

            $filas = $pdo->query("
                SELECT o.id_orden, o.codigo_orden, o.descripcion_prenda, c.perfil AS perfil_cliente
                FROM ordenes_confeccion o
                LEFT JOIN clientes c ON c.id_cliente = o.id_cliente OR (o.id_cliente IS NULL AND o.codigo_orden = c.codigo_ficha)
            ")->fetchAll();

            $upd = $pdo->prepare("UPDATE ordenes_confeccion SET perfil_venta = ? WHERE id_orden = ?");
            foreach ($filas as $f) {
                $perfilInferido = normalizarPerfilVenta(
                    (string)$f['codigo_orden'],
                    (string)$f['descripcion_prenda'],
                    $f['perfil_cliente'] ?? null,
                    null
                );
                $upd->execute([$perfilInferido, (int)$f['id_orden']]);
            }
        }
        // El siguiente índice compuesto B-Tree optimiza el filtrado por etapa productiva y rango cronológico del Dashboard.
        if (function_exists('asegurarIndiceCompuesto')) {
            asegurarIndiceCompuesto($pdo, 'ordenes_confeccion', 'idx_orden_estado_fecha', 'estado_orden, fecha_orden');
        }
    } catch (Exception $e) {
        // Se preserva la continuidad operativa si el esquema ya cuenta con la columna solicitada.
    }
}

/**
 * La siguiente función convierte una cadena de fecha en formato DD/MM/YYYY o YYYY-MM-DD
 * hacia una marca temporal SQL válida para mantener la coherencia cronológica de los gráficos.
 *
 * @param string $fechaTexto Fecha ingresada o editada por el administrador.
 * @return string|null Fecha normalizada en formato YYYY-MM-DD HH:MM:SS o null si no es válida.
 */
function parsearFechaVentaSQL(string $fechaTexto): ?string {
    $limpia = trim($fechaTexto);
    if ($limpia === '') {
        return null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $limpia, $m)) {
        if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return "{$m[1]}-{$m[2]}-{$m[3]} 12:00:00";
        }
    }
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $limpia, $m)) {
        $d = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        $mes = str_pad($m[2], 2, '0', STR_PAD_LEFT);
        $anio = $m[3];
        if (checkdate((int)$mes, (int)$d, (int)$anio)) {
            return "{$anio}-{$mes}-{$d} 12:00:00";
        }
    }
    return null;
}

/**
 * La siguiente función selecciona el rollo de tela más concordante en bodega según la descripción
 * de la prenda vendida para ejecutar un descuento de metraje fiel a la materia prima utilizada.
 *
 * @param PDO    $pdo         Instancia activa de conexión a la base de datos.
 * @param string $descripcion Descripción de la prenda confeccionada o vendida.
 * @return array|null Registro asociativo del insumo textil seleccionado o null si no existen telas.
 */
function seleccionarTelaParaOrden(PDO $pdo, string $descripcion): ?array {
    $telas = $pdo->query("
        SELECT id_insumo, nombre, tipo_categoria, color, cantidad_actual, stock_minimo
        FROM insumos
        WHERE clase = 'tela'
        ORDER BY cantidad_actual DESC
    ")->fetchAll();

    if (empty($telas)) {
        return null;
    }

    $texto = mb_strtolower($descripcion, 'UTF-8');
    $reglas = [
        'taslan'     => ['taslan', 'engomad', 'impermeable'],
        'piqu'       => ['piqué', 'pique', 'polo'],
        'jersey'     => ['jersey', 'panal', 'gimnasia', 'deportiv'],
        'antifluido' => ['antifluido', 'clínic', 'clinic', 'delantal'],
        'softshell'  => ['softshell', 'térmic', 'termic'],
        'franela'    => ['franela', 'polerón', 'poleron', 'varsity', 'americana', 'buzo'],
    ];

    foreach ($reglas as $claveInsumo => $palabrasPrenda) {
        $coincidePrenda = false;
        foreach ($palabrasPrenda as $palabra) {
            if (mb_strpos($texto, $palabra) !== false) {
                $coincidePrenda = true;
                break;
            }
        }
        if ($coincidePrenda) {
            foreach ($telas as $tela) {
                $metaTela = mb_strtolower($tela['nombre'] . ' ' . $tela['tipo_categoria'], 'UTF-8');
                if (mb_strpos($metaTela, $claveInsumo) !== false) {
                    return $tela;
                }
            }
        }
    }

    return $telas[0];
}

inicializarTablaOrdenes($pdo);

/**
 * Esta sección atiende las peticiones HTTP GET autenticadas, consolidando todas las ventas reales
 * entregadas (órdenes directas, fichas de clientes e instituciones generacionales) junto con los KPIs en vivo.
 */
if ($metodo === 'GET') {
    requerirRol(['admin', 'operario']);

    // El siguiente bloque aplica filtros opcionales aprovechando idx_orden_estado_fecha (estado_orden, fecha_orden).
    $condOrden = [];
    $paramOrden = [];
    $estadosPermitidos = ['Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada', 'Entregado'];
    if (!empty($_GET['estado']) && in_array($_GET['estado'], $estadosPermitidos, true)) {
        $condOrden[] = "o.estado_orden = ?";
        $paramOrden[] = $_GET['estado'];
    }
    if (!empty($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['desde'])) {
        $condOrden[] = "o.fecha_orden >= ?";
        $paramOrden[] = $_GET['desde'] . ' 00:00:00';
    }
    if (!empty($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['hasta'])) {
        $condOrden[] = "o.fecha_orden <= ?";
        $paramOrden[] = $_GET['hasta'] . ' 23:59:59';
    }
    $whereOrden = !empty($condOrden) ? ("WHERE " . implode(" AND ", $condOrden)) : "";

    $sqlOrdenes = "
        SELECT 
            o.id_orden,
            o.codigo_orden,
            o.id_cliente,
            o.nombre_cliente_institucion,
            o.perfil_venta,
            o.telefono_contacto,
            o.descripcion_prenda,
            o.cantidad_prendas,
            o.aplica_tarifa_volumen,
            o.monto_total,
            o.anticipo_pagado,
            o.medio_pago,
            o.estado_orden,
            DATE_FORMAT(o.fecha_orden, '%d/%m/%Y') AS fecha_formateada,
            DATE_FORMAT(o.fecha_orden, '%Y-%m-%d') AS fecha_iso,
            c.perfil AS perfil_cliente
        FROM ordenes_confeccion o
        LEFT JOIN clientes c ON c.id_cliente = o.id_cliente OR (o.id_cliente IS NULL AND o.codigo_orden = c.codigo_ficha)
        {$whereOrden}
        ORDER BY o.fecha_orden DESC, o.id_orden DESC
    ";
    $stmtOrd = $pdo->prepare($sqlOrdenes);
    $stmtOrd->execute($paramOrden);
    $filasOrdenes = $stmtOrd->fetchAll();

    $ordenesFormateadas = [];
    $ventasEntregadas = [];
    $codigosVentasRegistrados = [];

    foreach ($filasOrdenes as $row) {
        $perfilReal = normalizarPerfilVenta(
            (string)$row['codigo_orden'],
            (string)$row['descripcion_prenda'],
            $row['perfil_cliente'] ?? null,
            $row['perfil_venta'] ?? null
        );

        $itemOrden = [
            'id'            => (int)$row['id_orden'],
            'codigo'        => $row['codigo_orden'],
            'cliente'       => $row['nombre_cliente_institucion'],
            'perfil'        => $perfilReal,
            'telefono'      => $row['telefono_contacto'],
            'prenda'        => $row['descripcion_prenda'],
            'cantidad'      => (int)$row['cantidad_prendas'],
            'tarifaVolumen' => (int)$row['aplica_tarifa_volumen'] === 1,
            'total'         => (int)$row['monto_total'],
            'anticipo'      => (int)$row['anticipo_pagado'],
            'medioPago'     => $row['medio_pago'] ?: 'Transferencia',
            'estado'        => $row['estado_orden'],
            'fecha'         => $row['fecha_formateada'] ?: date('d/m/Y'),
            'fechaIso'      => $row['fecha_iso'] ?: date('Y-m-d'),
            'origen'        => 'orden',
        ];
        $ordenesFormateadas[] = $itemOrden;

        if (in_array($row['estado_orden'], ['Terminada', 'Entregado'], true)) {
            $ventasEntregadas[] = [
                'id'          => (int)$row['id_orden'],
                'codigo'      => $row['codigo_orden'],
                'fecha'       => $itemOrden['fecha'],
                'fechaIso'    => $itemOrden['fechaIso'],
                'cliente'     => $row['nombre_cliente_institucion'],
                'perfil'      => $perfilReal,
                'prenda'      => $row['descripcion_prenda'],
                'cantidad'    => max(1, (int)$row['cantidad_prendas']),
                'medioPago'   => $itemOrden['medioPago'],
                'totalGanado' => (int)$row['monto_total'],
                'origen'      => 'orden',
                'editable'    => true,
            ];
            $codigosVentasRegistrados[$row['codigo_orden']] = true;
        }
    }

    // El siguiente bloque consulta las fichas individuales de clientes para sumar indicadores operativos y entregas directas.
    $clientesEnTaller = 0;
    $clientesListos = 0;
    $abonosEnTaller = 0;

    try {
        $colsCli = $pdo->query("SHOW COLUMNS FROM clientes")->fetchAll(PDO::FETCH_COLUMN);
        $selOrdenAct = in_array('codigo_orden_activa', $colsCli, true) ? "codigo_orden_activa," : "NULL AS codigo_orden_activa,";
        $selHistJson = in_array('historial_pedidos_json', $colsCli, true) ? "historial_pedidos_json," : "NULL AS historial_pedidos_json,";

        $filasClientes = $pdo->query("
            SELECT
                id_cliente, codigo_ficha, {$selOrdenAct} nombre, apellido, perfil, tipo_trabajo,
                descripcion_trabajo, total_unidades, valor_total, abono_pagado,
                estado_trabajo, {$selHistJson}
                DATE_FORMAT(COALESCE(fecha_registro, CURRENT_TIMESTAMP), '%d/%m/%Y') AS fecha_reg_fmt,
                DATE_FORMAT(COALESCE(fecha_registro, CURRENT_TIMESTAMP), '%Y-%m-%d') AS fecha_reg_iso
            FROM clientes
            ORDER BY id_cliente DESC
        ")->fetchAll();

        foreach ($filasClientes as $cli) {
            $estadoCli = (string)$cli['estado_trabajo'];
            $codOrdenActiva = !empty($cli['codigo_orden_activa'])
                ? (string)$cli['codigo_orden_activa']
                : ($cli['codigo_ficha'] ?: ('CLI-' . $cli['id_cliente']));

            if ($estadoCli === 'Entregado') {
                if (empty($codigosVentasRegistrados[$codOrdenActiva])) {
                    $prendaCli = trim((string)($cli['tipo_trabajo'] ?: $cli['descripcion_trabajo'] ?: 'Confección a Pedido'));
                    $ventasEntregadas[] = [
                        'id'          => 100000 + (int)$cli['id_cliente'],
                        'idCliente'   => (int)$cli['id_cliente'],
                        'codigo'      => $codOrdenActiva,
                        'fecha'       => $cli['fecha_reg_fmt'] ?: date('d/m/Y'),
                        'fechaIso'    => $cli['fecha_reg_iso'] ?: date('Y-m-d'),
                        'cliente'     => trim($cli['nombre'] . ' ' . $cli['apellido']),
                        'perfil'      => normalizarPerfilVenta($codOrdenActiva, $prendaCli, $cli['perfil'] ?? null, null),
                        'prenda'      => $prendaCli,
                        'cantidad'    => max(1, (int)$cli['total_unidades']),
                        'medioPago'   => 'Transferencia',
                        'totalGanado' => (int)($cli['valor_total'] ?: $cli['abono_pagado']),
                        'origen'      => 'cliente',
                        'editable'    => true,
                    ];
                    $codigosVentasRegistrados[$codOrdenActiva] = true;
                }
            } elseif ($estadoCli === 'Listo para Entrega') {
                $clientesListos++;
                $abonosEnTaller += (int)$cli['abono_pagado'];
            } else {
                $clientesEnTaller++;
                $abonosEnTaller += (int)$cli['abono_pagado'];
            }

            // Se contabilizan también los pedidos anteriores archivados en la cuenta del cliente.
            $historialCli = json_decode($cli['historial_pedidos_json'] ?? '[]', true);
            if (is_array($historialCli)) {
                foreach ($historialCli as $idxH => $pedH) {
                    $codHist = (string)($pedH['codigoOrden'] ?? '');
                    $estHist = (string)($pedH['estado'] ?? 'Entregado');
                    if ($codHist === '') continue;

                    if ($estHist === 'Entregado') {
                        if (empty($codigosVentasRegistrados[$codHist])) {
                            $prendaH = trim((string)($pedH['tipoTrabajo'] ?? $pedH['descripcion'] ?? 'Pedido histórico'));
                            $fechaIsoH = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($pedH['fechaEntrega'] ?? ''))
                                ? $pedH['fechaEntrega']
                                : ($cli['fecha_reg_iso'] ?: date('Y-m-d'));
                            $ventasEntregadas[] = [
                                'id'          => 150000 + ((int)$cli['id_cliente'] * 50) + $idxH,
                                'idCliente'   => (int)$cli['id_cliente'],
                                'codigo'      => $codHist,
                                'fecha'       => date('d/m/Y', strtotime($fechaIsoH)),
                                'fechaIso'    => $fechaIsoH,
                                'cliente'     => trim($cli['nombre'] . ' ' . $cli['apellido']),
                                'perfil'      => normalizarPerfilVenta($codHist, $prendaH, $cli['perfil'] ?? null, null),
                                'prenda'      => $prendaH,
                                'cantidad'    => max(1, (int)($pedH['totalUnidades'] ?? 1)),
                                'medioPago'   => 'Transferencia',
                                'totalGanado' => (int)($pedH['total'] ?? 0),
                                'origen'      => 'cliente_historial',
                                'editable'    => true,
                            ];
                            $codigosVentasRegistrados[$codHist] = true;
                        }
                    } elseif ($estHist === 'Listo para Entrega') {
                        $clientesListos++;
                        $abonosEnTaller += (int)($pedH['abono'] ?? 0);
                    } else {
                        $clientesEnTaller++;
                        $abonosEnTaller += (int)($pedH['abono'] ?? 0);
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Se continúa con la consolidación si la tabla de clientes aún no ha sido inicializada.
    }

    // El siguiente bloque incorpora contratos de Gestión de Instituciones, contabilizando entregas completas y parciales por alumno.
    try {
        $existeInst = $pdo->query("SHOW TABLES LIKE 'instituciones_generacionales'")->fetchColumn();
        if ($existeInst) {
            $filasInst = $pdo->query("
                SELECT
                    id_institucion, codigo_institucion, nombre_institucion, curso,
                    cantidad_alumnos, chaqueta_modelo, tela_base, precio_base_total,
                    recargos_cambios_total, valor_final_total, abono_pagado,
                    alumnos_json, estado_general,
                    DATE_FORMAT(COALESCE(fecha_registro, CURRENT_TIMESTAMP), '%d/%m/%Y') AS fecha_fmt,
                    DATE_FORMAT(COALESCE(fecha_registro, CURRENT_TIMESTAMP), '%Y-%m-%d') AS fecha_iso
                FROM instituciones_generacionales
                ORDER BY id_institucion DESC
            ")->fetchAll();

            foreach ($filasInst as $inst) {
                $codInst = (string)$inst['codigo_institucion'];
                $alumnos = json_decode($inst['alumnos_json'] ?? '[]', true);
                if (!is_array($alumnos)) {
                    $alumnos = [];
                }

                $cantTotalAlumnos = max(1, (int)$inst['cantidad_alumnos'], count($alumnos));
                $entregadosInst = 0;
                $listosInst = 0;
                $recargosEntregados = 0;

                foreach ($alumnos as $al) {
                    $proc = (string)($al['proceso'] ?? '');
                    $fueEntregado = !empty($al['entregado']) || $proc === 'Entregado';
                    if ($fueEntregado) {
                        $entregadosInst++;
                        $recargosEntregados += (int)($al['precioExtraCambio'] ?? 0);
                    } elseif ($proc === 'Listo para Entrega') {
                        $listosInst++;
                    }
                }

                $cursoCompletoEntregado = ($inst['estado_general'] === 'Entregado') || ($entregadosInst >= $cantTotalAlumnos && $cantTotalAlumnos > 0);

                if ($cursoCompletoEntregado) {
                    if (empty($codigosVentasRegistrados[$codInst])) {
                        $ventasEntregadas[] = [
                            'id'            => 200000 + (int)$inst['id_institucion'],
                            'idInstitucion' => (int)$inst['id_institucion'],
                            'codigo'        => $codInst,
                            'fecha'         => $inst['fecha_fmt'] ?: date('d/m/Y'),
                            'fechaIso'      => $inst['fecha_iso'] ?: date('Y-m-d'),
                            'cliente'       => trim($inst['nombre_institucion'] . ' - ' . $inst['curso']),
                            'perfil'        => 'Institución / Colegio',
                            'prenda'        => "{$cantTotalAlumnos}x {$inst['chaqueta_modelo']} ({$inst['tela_base']})",
                            'cantidad'      => $cantTotalAlumnos,
                            'medioPago'     => 'Transferencia',
                            'totalGanado'   => (int)$inst['valor_final_total'],
                            'origen'        => 'institucion_completa',
                            'editable'      => false,
                        ];
                        $codigosVentasRegistrados[$codInst] = true;
                    }
                } else {
                    // El curso sigue activo en taller o con chaquetas listas para retiro.
                    $restantes = $cantTotalAlumnos - $entregadosInst;
                    if ($restantes > 0 && $listosInst === $restantes) {
                        $clientesListos++;
                    } else {
                        $clientesEnTaller++;
                    }
                    $abonosEnTaller += (int)$inst['abono_pagado'];

                    // Si ya existen chaquetas individuales entregadas a alumnos del curso, se acredita su ingreso proporcional real.
                    if ($entregadosInst > 0 && empty($codigosVentasRegistrados[$codInst])) {
                        $precioUnitarioBase = ((int)$inst['precio_base_total']) / $cantTotalAlumnos;
                        $montoParcial = (int)round($precioUnitarioBase * $entregadosInst) + $recargosEntregados;

                        $ventasEntregadas[] = [
                            'id'            => 200000 + (int)$inst['id_institucion'],
                            'idInstitucion' => (int)$inst['id_institucion'],
                            'codigo'        => $codInst,
                            'fecha'         => $inst['fecha_fmt'] ?: date('d/m/Y'),
                            'fechaIso'      => $inst['fecha_iso'] ?: date('Y-m-d'),
                            'cliente'       => trim($inst['nombre_institucion'] . ' - ' . $inst['curso']),
                            'perfil'        => 'Institución / Colegio',
                            'prenda'        => "{$entregadosInst}/{$cantTotalAlumnos} chaquetas entregadas — {$inst['chaqueta_modelo']} ({$inst['tela_base']})",
                            'cantidad'      => $entregadosInst,
                            'medioPago'     => 'Transferencia',
                            'totalGanado'   => $montoParcial,
                            'origen'        => 'institucion_parcial',
                            'editable'      => false,
                        ];
                        $codigosVentasRegistrados[$codInst] = true;
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Se preserva la respuesta del Dashboard si ocurre una excepción de lectura sobre instituciones.
    }

    // Ordenamiento cronológico descendente de todas las ventas entregadas consolidadas.
    usort($ventasEntregadas, static function (array $a, array $b): int {
        $cmp = strcmp((string)($b['fechaIso'] ?? ''), (string)($a['fechaIso'] ?? ''));
        if ($cmp !== 0) {
            return $cmp;
        }
        return ((int)($b['id'] ?? 0)) <=> ((int)($a['id'] ?? 0));
    });

    // Cálculo consolidado de indicadores financieros y operativos de inventario en vivo.
    $gananciasTotales = 0;
    $prendasEntregadasTotal = 0;
    foreach ($ventasEntregadas as $v) {
        $gananciasTotales += (int)$v['totalGanado'];
        $prendasEntregadasTotal += (int)$v['cantidad'];
    }

    // Conteo optimizado mediante lectura cubriente sobre idx_insumo_clase_stock (clase, cantidad_actual, stock_minimo).
    $criticosInsumos = (int)$pdo->query("
        SELECT COUNT(*)
        FROM insumos
        WHERE clase IN ('tela', 'hilo', 'cierre')
          AND cantidad_actual <= stock_minimo
    ")->fetchColumn();

    $prendasStockTotal = 0;
    $modelosActivos = 0;
    try {
        $existePrendas = $pdo->query("SHOW TABLES LIKE 'prendas_escolares'")->fetchColumn();
        if ($existePrendas) {
            $filasPrendas = $pdo->query("SELECT activa, stock_tallas_json FROM prendas_escolares")->fetchAll();
            foreach ($filasPrendas as $pr) {
                if ((int)$pr['activa'] === 1) {
                    $modelosActivos++;
                }
                $tallas = json_decode($pr['stock_tallas_json'] ?? '{}', true);
                if (is_array($tallas)) {
                    foreach (['S', 'M', 'L', 'XL', 'XXL'] as $t) {
                        $prendasStockTotal += max(0, (int)($tallas[$t] ?? 0));
                    }
                }
            }
        }
    } catch (Exception $e) {}

    responderJSON([
        'exito'            => true,
        'kpis'             => [
            'gananciasTotales'    => $gananciasTotales,
            'prendasEntregadas'   => $prendasEntregadasTotal,
            'registrosEntregados' => count($ventasEntregadas),
            'clientesEnTaller'    => $clientesEnTaller,
            'clientesListos'      => $clientesListos,
            'abonosEnTaller'      => $abonosEnTaller,
            'insumosCriticos'     => $criticosInsumos,
            'prendasStockTotal'   => $prendasStockTotal,
            'modelosActivos'      => $modelosActivos,
        ],
        'ventasEntregadas' => $ventasEntregadas,
        'ordenes'          => $ordenesFormateadas,
    ]);
}

/**
 * Esta sección procesa las peticiones HTTP POST destinadas a registrar nuevas ventas entregadas,
 * actualizar estados u importes y eliminar registros del historial, con trazabilidad en Kardex y auditoría.
 */
if ($metodo === 'POST') {
    $usuarioToken = requerirRol(['admin', 'operario']);
    $idUsuario = (int)$usuarioToken['id_usuario'];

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
     * Esta subsección registra una nueva orden o venta entregada en MySQL,
     * descontando el metraje del insumo textil concordante o unidades de stock escolar según el perfil.
     */
    if ($accion === 'crear_orden') {
        $cliente       = trim((string)($entrada['cliente'] ?? ''));
        $telefono      = trim((string)($entrada['telefono'] ?? '569'));
        $descripcion   = trim((string)($entrada['prenda'] ?? ''));
        $perfil        = normalizarPerfilVenta('', $descripcion, null, trim((string)($entrada['perfil'] ?? '')));
        $cantidad      = max(1, (int)($entrada['cantidad'] ?? 1));
        $tarifaVolumen = !empty($entrada['tarifaVolumen']) ? 1 : 0;
        $montoTotal    = max(0, (int)($entrada['total'] ?? 0));
        $anticipo      = max(0, (int)($entrada['anticipo'] ?? 0));
        $medioPagoReq  = (string)($entrada['medioPago'] ?? 'Transferencia');
        $mediosValidos = ['Transferencia', 'Efectivo', 'Terminal POS'];
        $medioPago     = in_array($medioPagoReq, $mediosValidos, true) ? $medioPagoReq : 'Transferencia';

        $estadoReq      = (string)($entrada['estadoInicial'] ?? 'Pendiente');
        $estadosValidos = ['Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada', 'Entregado'];
        $estadoOrden    = in_array($estadoReq, $estadosValidos, true) ? $estadoReq : 'Pendiente';

        $telaPorPrenda   = max(0.0, (float)($entrada['telaPorPrenda'] ?? 1.80));
        $metrosDescontar = round($telaPorPrenda * $cantidad, 2);
        $fechaSql        = parsearFechaVentaSQL((string)($entrada['fecha'] ?? ''));

        if ($cliente === '' || $descripcion === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El cliente y la prenda son obligatorios.'], 400);
        }

        $pdo->beginTransaction();
        try {
            $prefijo = in_array($estadoOrden, ['Terminada', 'Entregado'], true) ? 'VEN-' : 'ORD-';
            $sigNum  = (int)$pdo->query("SELECT COALESCE(MAX(id_orden), 0) + 1 FROM ordenes_confeccion")->fetchColumn();
            $codigoOrden = $prefijo . date('Y') . '-' . str_pad((string)$sigNum, 2, '0', STR_PAD_LEFT);

            $stmtCol = $pdo->prepare("SELECT 1 FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
            $stmtCol->execute([$codigoOrden]);
            if ($stmtCol->fetchColumn()) {
                $codigoOrden = $prefijo . date('Y') . '-' . str_pad((string)random_int(10, 999), 3, '0', STR_PAD_LEFT);
            }

            if ($fechaSql !== null) {
                $stmtIns = $pdo->prepare("
                    INSERT INTO ordenes_confeccion 
                        (codigo_orden, id_usuario, nombre_cliente_institucion, perfil_venta, telefono_contacto,
                         descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado,
                         medio_pago, estado_orden, fecha_orden)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtIns->execute([
                    $codigoOrden, $idUsuario, $cliente, $perfil, $telefono,
                    $descripcion, $cantidad, $tarifaVolumen, $montoTotal, $anticipo,
                    $medioPago, $estadoOrden, $fechaSql
                ]);
            } else {
                $stmtIns = $pdo->prepare("
                    INSERT INTO ordenes_confeccion 
                        (codigo_orden, id_usuario, nombre_cliente_institucion, perfil_venta, telefono_contacto,
                         descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado,
                         medio_pago, estado_orden)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtIns->execute([
                    $codigoOrden, $idUsuario, $cliente, $perfil, $telefono,
                    $descripcion, $cantidad, $tarifaVolumen, $montoTotal, $anticipo,
                    $medioPago, $estadoOrden
                ]);
            }
            $nuevoId = (int)$pdo->lastInsertId();

            // Descuento exacto de prendas en stock por ID y talla cuando la orden proviene del selector directo de Stock de Prendas.
            $stockPrendaDescontado = false;
            $resumenStockDescontado = [];
            $idPrendaStockDirecta = max(0, (int)($entrada['idPrendaStock'] ?? 0));
            $itemsStockLista = is_array($entrada['itemsStock'] ?? null) ? $entrada['itemsStock'] : [];

            if ($idPrendaStockDirecta > 0 && empty($itemsStockLista)) {
                $itemsStockLista[] = [
                    'idPrendaStock'  => $idPrendaStockDirecta,
                    'talla'          => strtoupper(trim((string)($entrada['tallaStock'] ?? 'M'))),
                    'cantidad'       => $cantidad,
                    'precioUnitario' => max(0, (int)($entrada['precioUnitario'] ?? round($montoTotal / max(1, $cantidad)))),
                ];
            }

            $colsDetOrd = [];
            try {
                $colsDetOrd = $pdo->query("SHOW COLUMNS FROM detalles_orden")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Exception $e) {}
            $tieneColPrendaDet = in_array('id_prenda_stock', $colsDetOrd, true);

            if (!empty($itemsStockLista)) {
                $stPr = $pdo->prepare("SELECT id_prenda_stock, nombre, institucion, stock_tallas_json FROM prendas_escolares WHERE id_prenda_stock = ? LIMIT 1");
                $upPr = $pdo->prepare("UPDATE prendas_escolares SET stock_tallas_json = ? WHERE id_prenda_stock = ?");

                foreach ($itemsStockLista as $itSt) {
                    $idPr = max(0, (int)($itSt['idPrendaStock'] ?? 0));
                    if ($idPr <= 0) continue;
                    $tallaSt = strtoupper(trim((string)($itSt['talla'] ?? 'M')));
                    if (!in_array($tallaSt, ['S', 'M', 'L', 'XL', 'XXL'], true)) {
                        $tallaSt = 'M';
                    }
                    $cantSt = max(1, (int)($itSt['cantidad'] ?? 1));
                    $precSt = max(0, (int)($itSt['precioUnitario'] ?? 0));

                    $stPr->execute([$idPr]);
                    $filaPr = $stPr->fetch();
                    if (!$filaPr) continue;

                    $tallas = json_decode($filaPr['stock_tallas_json'] ?? '{}', true);
                    if (!is_array($tallas)) {
                        $tallas = ['S' => 0, 'M' => 0, 'L' => 0, 'XL' => 0, 'XXL' => 0];
                    }
                    $disp = max(0, (int)($tallas[$tallaSt] ?? 0));
                    $tallas[$tallaSt] = max(0, $disp - $cantSt);
                    $upPr->execute([json_encode($tallas), $idPr]);

                    if ($tieneColPrendaDet) {
                        $insDet = $pdo->prepare("INSERT INTO detalles_orden (id_orden, id_prenda_stock, talla, cantidad, precio_unitario) VALUES (?, ?, ?, ?, ?)");
                        $insDet->execute([$nuevoId, $idPr, $tallaSt, $cantSt, $precSt]);
                    } else {
                        $insDet = $pdo->prepare("INSERT INTO detalles_orden (id_orden, talla, cantidad, precio_unitario) VALUES (?, ?, ?, ?)");
                        $insDet->execute([$nuevoId, $tallaSt, $cantSt, $precSt]);
                    }

                    $resumenStockDescontado[] = "{$filaPr['nombre']} (Talla {$tallaSt}: -{$cantSt} ud.)";
                    $stockPrendaDescontado = true;
                }
            } elseif ($perfil === 'Venta Stock Prendas') {
                $existePrendas = $pdo->query("SHOW TABLES LIKE 'prendas_escolares'")->fetchColumn();
                if ($existePrendas) {
                    $prendasActivas = $pdo->query("SELECT id_prenda_stock, institucion, nombre, stock_tallas_json FROM prendas_escolares WHERE activa = 1")->fetchAll();
                    $busqueda = mb_strtolower($cliente . ' ' . $descripcion, 'UTF-8');
                    $prendaElegida = null;

                    foreach ($prendasActivas as $pr) {
                        $instLower = mb_strtolower((string)$pr['institucion'], 'UTF-8');
                        $nomLower = mb_strtolower((string)$pr['nombre'], 'UTF-8');
                        if (($instLower !== '' && mb_strpos($busqueda, mb_substr($instLower, 0, 12)) !== false) ||
                            (mb_strpos($busqueda, 'piqué') !== false && mb_strpos($nomLower, 'piqué') !== false) ||
                            (mb_strpos($busqueda, 'gimnasia') !== false && mb_strpos($nomLower, 'gimnasia') !== false) ||
                            (mb_strpos($busqueda, 'pantalón') !== false && mb_strpos($nomLower, 'pantalón') !== false)) {
                            $prendaElegida = $pr;
                            break;
                        }
                    }

                    if ($prendaElegida) {
                        $tallas = json_decode($prendaElegida['stock_tallas_json'] ?? '{}', true);
                        if (is_array($tallas)) {
                            $porRebajar = $cantidad;
                            foreach (['M', 'L', 'S', 'XL', 'XXL'] as $tallaOrden) {
                                if ($porRebajar <= 0) break;
                                $disp = max(0, (int)($tallas[$tallaOrden] ?? 0));
                                if ($disp > 0) {
                                    $rebaja = min($disp, $porRebajar);
                                    $tallas[$tallaOrden] = $disp - $rebaja;
                                    $porRebajar -= $rebaja;
                                }
                            }
                            if ($porRebajar < $cantidad) {
                                $updPrenda = $pdo->prepare("UPDATE prendas_escolares SET stock_tallas_json = ? WHERE id_prenda_stock = ?");
                                $updPrenda->execute([json_encode($tallas), (int)$prendaElegida['id_prenda_stock']]);
                                $stockPrendaDescontado = ($porRebajar === 0);
                            }
                        }
                    }
                }
            }

            // Si corresponde a confección en taller (o remanente no cubierto por stock terminado), se descuenta de la tela adecuada.
            $alertaCritica = false;
            $telaDescontadaNombre = null;
            if (!$stockPrendaDescontado && $metrosDescontar > 0) {
                $insumoTela = seleccionarTelaParaOrden($pdo, $descripcion);
                if ($insumoTela) {
                    $idInsumo = (int)$insumoTela['id_insumo'];
                    $stockRestante = max(0, round((float)$insumoTela['cantidad_actual'] - $metrosDescontar, 2));
                    $motivoMov = "Descuento automático: {$codigoOrden} ({$cliente})";

                    $updTela = $pdo->prepare("UPDATE insumos SET cantidad_actual = ?, ultimo_movimiento = ? WHERE id_insumo = ?");
                    $updTela->execute([$stockRestante, $motivoMov, $idInsumo]);

                    $insMov = $pdo->prepare("
                        INSERT INTO movimientos_inventario 
                            (id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo)
                        VALUES (?, ?, 'salida_orden', ?, ?, ?)
                    ");
                    $insMov->execute([$idInsumo, $idUsuario, -$metrosDescontar, $stockRestante, $motivoMov]);

                    $alertaCritica = ($stockRestante <= (float)$insumoTela['stock_minimo']);
                    $telaDescontadaNombre = $insumoTela['nombre'] . ' (' . $insumoTela['color'] . ')';
                }
            }

            registrarAuditoria($pdo, $idUsuario, 'CREAR_ORDEN', 'Ventas', "Venta {$codigoOrden} para {$cliente} (\${$montoTotal})");
            $pdo->commit();

            responderJSON([
                'exito'                   => true,
                'id'                      => $nuevoId,
                'codigo'                  => $codigoOrden,
                'perfil'                  => $perfil,
                'alertaCritica'           => $alertaCritica,
                'telaDescontada'          => $telaDescontadaNombre,
                'stockPrendasDescontadas' => !empty($resumenStockDescontado) ? implode(' | ', $resumenStockDescontado) : null,
                'metros'                  => $stockPrendaDescontado ? 0.0 : $metrosDescontar,
            ], 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al registrar la venta en la base de datos.'], 500);
        }
    }

    /**
     * Esta subsección modifica el estado de producción de una orden de confección.
     */
    if ($accion === 'cambiar_estado') {
        $idOrden       = (int)($entrada['id'] ?? 0);
        $nuevoEstado   = (string)($entrada['estado'] ?? '');
        $estadosValidos = ['Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada', 'Entregado'];

        if ($idOrden <= 0 || !in_array($nuevoEstado, $estadosValidos, true)) {
            responderJSON(['exito' => false, 'mensaje' => 'Estado o ID inválido.'], 400);
        }

        $upd = $pdo->prepare("UPDATE ordenes_confeccion SET estado_orden = ? WHERE id_orden = ?");
        $upd->execute([$nuevoEstado, $idOrden]);

        registrarAuditoria($pdo, $idUsuario, 'CAMBIAR_ESTADO_ORDEN', 'Producción', "Orden ID {$idOrden} cambió a {$nuevoEstado}");
        responderJSON(['exito' => true]);
    }

    /**
     * Esta subsección actualiza los datos comerciales, perfil, fecha e importe de una venta entregada,
     * propagando los cambios hacia la ficha de cliente vinculada cuando corresponda.
     */
    if ($accion === 'editar_venta') {
        $idOrden     = (int)($entrada['id'] ?? 0);
        $codigoRef   = trim((string)($entrada['codigo'] ?? ''));
        $cliente     = trim((string)($entrada['cliente'] ?? ''));
        $descripcion = trim((string)($entrada['prenda'] ?? ''));
        $perfil      = normalizarPerfilVenta($codigoRef, $descripcion, null, trim((string)($entrada['perfil'] ?? '')));
        $cantidad    = max(1, (int)($entrada['cantidad'] ?? 1));
        $medioReq    = (string)($entrada['medioPago'] ?? 'Transferencia');
        $medioPago   = in_array($medioReq, ['Transferencia', 'Efectivo', 'Terminal POS'], true) ? $medioReq : 'Transferencia';
        $montoTotal  = max(0, (int)($entrada['total'] ?? 0));
        $fechaSql    = parsearFechaVentaSQL((string)($entrada['fecha'] ?? ''));

        if ($cliente === '' || $descripcion === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Datos de venta incompletos para actualizar.'], 400);
        }

        $pdo->beginTransaction();
        try {
            // Localización de la orden por clave primaria o código de ficha sincronizado.
            $ordenRow = null;
            if ($idOrden > 0 && $idOrden < 100000) {
                $st = $pdo->prepare("SELECT id_orden, codigo_orden, id_cliente FROM ordenes_confeccion WHERE id_orden = ? LIMIT 1");
                $st->execute([$idOrden]);
                $ordenRow = $st->fetch();
            }
            if (!$ordenRow && $codigoRef !== '') {
                $st = $pdo->prepare("SELECT id_orden, codigo_orden, id_cliente FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
                $st->execute([$codigoRef]);
                $ordenRow = $st->fetch();
            }

            if ($ordenRow) {
                if ($fechaSql !== null) {
                    $upd = $pdo->prepare("
                        UPDATE ordenes_confeccion
                        SET nombre_cliente_institucion = ?, perfil_venta = ?, descripcion_prenda = ?,
                            cantidad_prendas = ?, medio_pago = ?, monto_total = ?, anticipo_pagado = ?, fecha_orden = ?
                        WHERE id_orden = ?
                    ");
                    $upd->execute([$cliente, $perfil, $descripcion, $cantidad, $medioPago, $montoTotal, $montoTotal, $fechaSql, (int)$ordenRow['id_orden']]);
                } else {
                    $upd = $pdo->prepare("
                        UPDATE ordenes_confeccion
                        SET nombre_cliente_institucion = ?, perfil_venta = ?, descripcion_prenda = ?,
                            cantidad_prendas = ?, medio_pago = ?, monto_total = ?, anticipo_pagado = ?
                        WHERE id_orden = ?
                    ");
                    $upd->execute([$cliente, $perfil, $descripcion, $cantidad, $medioPago, $montoTotal, $montoTotal, (int)$ordenRow['id_orden']]);
                }
                $codigoRef = (string)$ordenRow['codigo_orden'];
            }

            // Si la venta coincide con el pedido activo de una cuenta de cliente, se sincronizan sus montos y perfil comercial.
            if ($codigoRef !== '' && strpos($codigoRef, 'CLI-') === 0) {
                $updCli = $pdo->prepare("
                    UPDATE clientes
                    SET perfil = ?, tipo_trabajo = ?, total_unidades = ?, valor_total = ?, abono_pagado = ?
                    WHERE COALESCE(NULLIF(codigo_orden_activa, ''), codigo_ficha) = ?
                ");
                $updCli->execute([$perfil, $descripcion, $cantidad, $montoTotal, $montoTotal, $codigoRef]);
            }

            registrarAuditoria($pdo, $idUsuario, 'EDITAR_VENTA', 'Ventas', "Venta {$codigoRef} actualizada (\${$montoTotal})");
            $pdo->commit();

            responderJSON(['exito' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al actualizar el registro de venta.'], 500);
        }
    }

    /**
     * Esta subsección elimina una orden de venta del historial y, si corresponde a una ficha de cliente,
     * revierte su estado a Listo para Entrega para conservar sus medidas sin duplicar ingresos.
     */
    if ($accion === 'eliminar_orden') {
        $idOrden   = (int)($entrada['id'] ?? 0);
        $codigoRef = trim((string)($entrada['codigo'] ?? ''));

        $pdo->beginTransaction();
        try {
            $ordenRow = null;
            if ($idOrden > 0 && $idOrden < 100000) {
                $st = $pdo->prepare("SELECT id_orden, codigo_orden, id_cliente FROM ordenes_confeccion WHERE id_orden = ? LIMIT 1");
                $st->execute([$idOrden]);
                $ordenRow = $st->fetch();
            }
            if (!$ordenRow && $codigoRef !== '') {
                $st = $pdo->prepare("SELECT id_orden, codigo_orden, id_cliente FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
                $st->execute([$codigoRef]);
                $ordenRow = $st->fetch();
            }

            if ($ordenRow) {
                $codigoRef = (string)$ordenRow['codigo_orden'];
                $del = $pdo->prepare("DELETE FROM ordenes_confeccion WHERE id_orden = ?");
                $del->execute([(int)$ordenRow['id_orden']]);
            }

            if ($codigoRef !== '' && strpos($codigoRef, 'CLI-') === 0) {
                $updCli = $pdo->prepare("
                    UPDATE clientes
                    SET estado_trabajo = 'Listo para Entrega'
                    WHERE COALESCE(NULLIF(codigo_orden_activa, ''), codigo_ficha) = ? AND estado_trabajo = 'Entregado'
                ");
                $updCli->execute([$codigoRef]);
            }

            registrarAuditoria($pdo, $idUsuario, 'ELIMINAR_ORDEN', 'Ventas', "Venta {$codigoRef} (ID {$idOrden}) eliminada del historial");
            $pdo->commit();

            responderJSON(['exito' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No fue posible eliminar el registro de venta.'], 500);
        }
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método no permitido.'], 405);
