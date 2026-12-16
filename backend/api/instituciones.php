<?php
/**
 * Endpoint API REST de Gestion de Instituciones, Cursos y Chaquetas Generacionales.
 *
 * El presente controlador administra de forma integral los contratos institucionales y cursos
 * escolares (ej. 3ro Medio, 4to Medio), almacenando en MySQL los datos del establecimiento,
 * profesor encargado, modelo base de chaqueta conectado al Previsualizador 2D, emblema grupal
 * de espalda y la nomina detallada de alumnos con sus medidas fisicas individuales, emoji y
 * ubicacion deseada, etapa de desarrollo productivo, entregas masivas o reversibles y recargos
 * adicionales por modificaciones posteriores.
 *
 * Ruta: Prototipo/backend/api/instituciones.php
 */

/**
 * El siguiente bloque define las cabeceras HTTP para impedir el almacenamiento en cache
 * de nominas de cursos, etapas de confeccion y balances financieros institucionales.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/**
 * El siguiente conjunto de instrucciones incorpora la conexion PDO y el validador JWT/RBAC.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

/**
 * La siguiente constante enumera en orden cronologico los procesos validos del desarrollo
 * productivo de cada chaqueta generacional dentro del taller.
 */
const PROCESOS_CHAQUETA_VALIDOS = [
    'Toma de Medidas',
    'Molde Cortado',
    'Bordado / Estampado',
    'Confeccionado',
    'Control y Planchado',
    'Listo para Entrega',
    'Entregado',
    'Modificación',
];

/**
 * La siguiente constante define las zonas anatomicas de la prenda donde cada alumno
 * puede solicitar ubicar su emoji individual dentro del boceto 2D.
 */
const SECCIONES_EMOJI_VALIDAS = [
    'pecho_izq'     => ['etiqueta' => 'Pecho Izquierdo',    'vista' => 'frente',  'x' => 368, 'y' => 215],
    'pecho_der'     => ['etiqueta' => 'Pecho Derecho',      'vista' => 'frente',  'x' => 282, 'y' => 215],
    'manga_izq'     => ['etiqueta' => 'Manga Izquierda',    'vista' => 'frente',  'x' => 495, 'y' => 275],
    'manga_der'     => ['etiqueta' => 'Manga Derecha',      'vista' => 'frente',  'x' => 155, 'y' => 275],
    'bolsillo_izq'  => ['etiqueta' => 'Bolsillo Izquierdo', 'vista' => 'frente',  'x' => 375, 'y' => 395],
    'espalda_sup'   => ['etiqueta' => 'Espalda Superior',   'vista' => 'espalda', 'x' => 325, 'y' => 195],
    'espalda_inf'   => ['etiqueta' => 'Espalda Inferior',   'vista' => 'espalda', 'x' => 325, 'y' => 425],
    'personalizado' => ['etiqueta' => 'Posición Libre 2D',  'vista' => 'frente',  'x' => 368, 'y' => 215],
];

/**
 * La siguiente funcion retorna la configuracion grafica base predeterminada compatible
 * con el motor vectorial del Previsualizador 2D para chaquetas generacionales.
 *
 * @param string $logoEspalda Simbolo o texto del emblema grupal compartido en la espalda.
 * @param int    $cantidad    Cantidad de alumnos del curso para proyectar los nombres.
 * @return array Estructura asociativa de configuracion 2D lista para serializarse en JSON.
 */
function construirBocetoBasePredeterminado(string $logoEspalda = "\u{1F393}", int $cantidad = 28): array {
    return [
        'categoria'      => 'poleron',
        'modeloCodigo'   => 'americano',
        'modeloNombre'   => 'Polerón / Chaqueta Americana (Varsity)',
        'tela'           => 'Franela Algodón',
        'piezas'         => [
            'cuello'        => 'capucha',
            'frente'        => 'botones_full',
            'bolsillo'      => 'laterales',
            'punos'         => 'dos_franjas',
            'cortePecho'    => 'ninguno',
            'franjasMangas' => false,
        ],
        'colores'        => [
            'torso'    => '#1b2a4a',
            'mangas'   => '#f4efe6',
            'gorro'    => '#1b2a4a',
            'punos'    => '#1b2a4a',
            'bolsillo' => '#f4efe6',
            'botones'  => '#FBE292',
            'corte1'   => '#FBE292',
            'corte2'   => '#ffffff',
        ],
        'nombresEspalda' => [
            'activo'      => true,
            'disposicion' => 'circular',
            'cantidad'    => max(6, min(48, $cantidad)),
            'color'       => '#FBE292',
        ],
        'elementos'      => [
            [
                'id'        => 9001,
                'tipo'      => 'emoji',
                'vista'     => 'espalda',
                'contenido' => $logoEspalda !== '' ? $logoEspalda : "\u{1F393}",
                'x'         => 325,
                'y'         => 310,
                'tamano'    => 70,
                'color'     => '#FBE292',
                'fuente'    => 'Georgia, serif',
                'esLogoEspaldaComun' => true,
            ],
        ],
    ];
}

/**
 * La siguiente funcion garantiza la existencia de la tabla relacional de instituciones
 * generacionales e inserta un curso demostrativo inicial si la tabla se encuentra vacia.
 *
 * @param PDO $pdo Instancia activa de conexion a la base de datos.
 * @return void
 */
function inicializarTablaInstituciones(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS instituciones_generacionales (
            id_institucion INT AUTO_INCREMENT PRIMARY KEY,
            codigo_institucion VARCHAR(30) NOT NULL UNIQUE,
            nombre_institucion VARCHAR(160) NOT NULL,
            curso VARCHAR(90) NOT NULL,
            cantidad_alumnos INT NOT NULL DEFAULT 1,
            nombre_profesor VARCHAR(150) NOT NULL DEFAULT '',
            telefono_contacto VARCHAR(30) NOT NULL DEFAULT '569',
            fecha_entrega DATE DEFAULT NULL,
            chaqueta_modelo VARCHAR(180) NOT NULL DEFAULT 'Polerón / Chaqueta Americana (Varsity)',
            tela_base VARCHAR(100) NOT NULL DEFAULT 'Franela Algodón',
            variante_cierre VARCHAR(40) NOT NULL DEFAULT 'Con cierre',
            variante_gorro VARCHAR(40) NOT NULL DEFAULT 'Con gorro',
            logo_espalda_comun VARCHAR(120) NOT NULL DEFAULT '',
            mantener_logo_espalda TINYINT(1) NOT NULL DEFAULT 1,
            id_diseno_2d INT DEFAULT NULL,
            boceto_base_json JSON DEFAULT NULL,
            precio_base_total INT NOT NULL DEFAULT 0,
            recargos_cambios_total INT NOT NULL DEFAULT 0,
            valor_final_total INT NOT NULL DEFAULT 0,
            abono_pagado INT NOT NULL DEFAULT 0,
            historial_abonos_json JSON DEFAULT NULL,
            alumnos_json JSON NOT NULL,
            estado_general VARCHAR(40) NOT NULL DEFAULT 'En Desarrollo',
            fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Bloque: Migración automática en caliente para historial editable de abonos institucionales
    $colHistAb = $pdo->query("SHOW COLUMNS FROM instituciones_generacionales LIKE 'historial_abonos_json'")->fetch();
    if (!$colHistAb) {
        $pdo->exec("ALTER TABLE instituciones_generacionales ADD COLUMN historial_abonos_json JSON DEFAULT NULL AFTER abono_pagado");
    }

    // El siguiente bloque inserta un registro institucional inicial de ejemplo cuando no existen cursos previos.
    $conteo = (int)$pdo->query("SELECT COUNT(*) FROM instituciones_generacionales")->fetchColumn();
    if ($conteo === 0) {
        $logoComun = "\u{1F393}";
        $bocetoInicial = construirBocetoBasePredeterminado($logoComun, 6);
        $chaquetaTexto = 'Chaqueta Americana Varsity • Con cierre • Con gorro (Franela Algodón)';
        $alumnosDemo = [
            [
                'idAlumno' => 1,
                'nombreAlumno' => 'Valentina Soto',
                'talla' => 'S',
                'chaquetaDeseada' => $chaquetaTexto,
                'medidas' => ['anchoEspalda' => '41', 'busto' => '88', 'cintura' => '74', 'cadera' => '92', 'largoManga' => '58', 'largoTotal' => '64', 'cuello' => '37'],
                'emoji' => "\u{2B50}",
                'seccionEmoji' => 'pecho_izq',
                'vistaEmoji' => 'frente',
                'emojiX' => 368,
                'emojiY' => 215,
                'emojiTamano' => 42,
                'usarLogoEspaldaComun' => true,
                'logoEspaldaPersonalizado' => '',
                'proceso' => 'Confeccionado',
                'entregado' => false,
                'precioExtraCambio' => 0,
                'motivoCambio' => '',
            ],
            [
                'idAlumno' => 2,
                'nombreAlumno' => 'Matías Rojas',
                'talla' => 'L',
                'chaquetaDeseada' => $chaquetaTexto,
                'medidas' => ['anchoEspalda' => '47', 'busto' => '102', 'cintura' => '90', 'cadera' => '103', 'largoManga' => '64', 'largoTotal' => '71', 'cuello' => '41'],
                'emoji' => "\u{1F981}",
                'seccionEmoji' => 'pecho_izq',
                'vistaEmoji' => 'frente',
                'emojiX' => 368,
                'emojiY' => 215,
                'emojiTamano' => 44,
                'usarLogoEspaldaComun' => true,
                'logoEspaldaPersonalizado' => '',
                'proceso' => 'Entregado',
                'entregado' => true,
                'precioExtraCambio' => 0,
                'motivoCambio' => '',
            ],
            [
                'idAlumno' => 3,
                'nombreAlumno' => 'Camila Herrera',
                'talla' => 'M',
                'chaquetaDeseada' => $chaquetaTexto,
                'medidas' => ['anchoEspalda' => '43', 'busto' => '93', 'cintura' => '79', 'cadera' => '96', 'largoManga' => '60', 'largoTotal' => '66', 'cuello' => '38'],
                'emoji' => "\u{1F451}",
                'seccionEmoji' => 'manga_izq',
                'vistaEmoji' => 'frente',
                'emojiX' => 495,
                'emojiY' => 275,
                'emojiTamano' => 40,
                'usarLogoEspaldaComun' => true,
                'logoEspaldaPersonalizado' => '',
                'proceso' => 'Molde Cortado',
                'entregado' => false,
                'precioExtraCambio' => 0,
                'motivoCambio' => '',
            ],
            [
                'idAlumno' => 4,
                'nombreAlumno' => ' Benjamín Díaz',
                'talla' => 'M',
                'chaquetaDeseada' => 'Chaqueta Americana Varsity • Con cierre • Sin gorro (Franela Algodón)',
                'medidas' => ['anchoEspalda' => '45', 'busto' => '97', 'cintura' => '84', 'cadera' => '98', 'largoManga' => '62', 'largoTotal' => '68', 'cuello' => '39'],
                'emoji' => "\u{26BD}",
                'seccionEmoji' => 'pecho_der',
                'vistaEmoji' => 'frente',
                'emojiX' => 282,
                'emojiY' => 215,
                'emojiTamano' => 42,
                'usarLogoEspaldaComun' => true,
                'logoEspaldaPersonalizado' => '',
                'proceso' => 'Modificación',
                'entregado' => false,
                'precioExtraCambio' => 4500,
                'motivoCambio' => 'Cambio de emoji solicitado por el alumno tras prueba',
            ],
            [
                'idAlumno' => 5,
                'nombreAlumno' => 'Sofía Morales',
                'talla' => 'S',
                'chaquetaDeseada' => $chaquetaTexto,
                'medidas' => ['anchoEspalda' => '40', 'busto' => '86', 'cintura' => '72', 'cadera' => '90', 'largoManga' => '57', 'largoTotal' => '63', 'cuello' => '36'],
                'emoji' => "\u{1F98B}",
                'seccionEmoji' => 'pecho_izq',
                'vistaEmoji' => 'frente',
                'emojiX' => 368,
                'emojiY' => 215,
                'emojiTamano' => 42,
                'usarLogoEspaldaComun' => true,
                'logoEspaldaPersonalizado' => '',
                'proceso' => 'Bordado / Estampado',
                'entregado' => false,
                'precioExtraCambio' => 0,
                'motivoCambio' => '',
            ],
            [
                'idAlumno' => 6,
                'nombreAlumno' => 'Diego Valdés',
                'talla' => 'XL',
                'chaquetaDeseada' => $chaquetaTexto,
                'medidas' => ['anchoEspalda' => '49', 'busto' => '108', 'cintura' => '96', 'cadera' => '108', 'largoManga' => '65', 'largoTotal' => '73', 'cuello' => '43'],
                'emoji' => "\u{1F3C6}",
                'seccionEmoji' => 'pecho_izq',
                'vistaEmoji' => 'frente',
                'emojiX' => 368,
                'emojiY' => 215,
                'emojiTamano' => 42,
                'usarLogoEspaldaComun' => true,
                'logoEspaldaPersonalizado' => '',
                'proceso' => 'Listo para Entrega',
                'entregado' => false,
                'precioExtraCambio' => 0,
                'motivoCambio' => '',
            ],
        ];
        $alumnosDemo[3]['nombreAlumno'] = 'Benjamín Díaz';

        $stmtSeed = $pdo->prepare("
            INSERT INTO instituciones_generacionales
                (codigo_institucion, nombre_institucion, curso, cantidad_alumnos, nombre_profesor,
                 telefono_contacto, fecha_entrega, chaqueta_modelo, tela_base, variante_cierre,
                 variante_gorro, logo_espalda_comun, mantener_logo_espalda, boceto_base_json,
                 precio_base_total, recargos_cambios_total, valor_final_total, abono_pagado,
                 alumnos_json, estado_general)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, 'En Desarrollo')
        ");
        $stmtSeed->execute([
            'INS-001',
            'Colegio Bicentenario La Calera',
            '3ro Medio A',
            6,
            'Prof. Roberto Muñoz',
            '56988442211',
            date('Y-m-d', strtotime('+18 days')),
            'Polerón / Chaqueta Americana (Varsity)',
            'Franela Algodón',
            'Con cierre',
            'Con gorro',
            $logoComun,
            json_encode($bocetoInicial, JSON_UNESCAPED_UNICODE),
            150000,
            4500,
            154500,
            75000,
            json_encode($alumnosDemo, JSON_UNESCAPED_UNICODE),
        ]);
    }
}

/**
 * La siguiente funcion valida y normaliza la estructura individual de un alumno dentro de la nomina,
 * asegurando integridad de medidas fisicas, coordenadas 2D del emoji, etapa productiva y recargos.
 *
 * @param array  $al             Datos crudos recibidos para el alumno.
 * @param int    $indiceFallback Identificador correlativo por defecto.
 * @param string $chaquetaBase   Descripcion de la chaqueta base definida por la institucion.
 * @return array Registro de alumno depurado y tipado.
 */
function sanitizarRegistroAlumno(array $al, int $indiceFallback, string $chaquetaBase): array {
    $idAlumno = max(1, (int)($al['idAlumno'] ?? $indiceFallback));
    $nombreAlumno = trim((string)($al['nombreAlumno'] ?? ''));
    if ($nombreAlumno === '') {
        $nombreAlumno = 'Alumno ' . $indiceFallback;
    }

    $tallasValidas = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'A Medida'];
    $tallaRaw = trim((string)($al['talla'] ?? 'M'));
    $talla = in_array($tallaRaw, $tallasValidas, true) ? $tallaRaw : 'M';

    $chaquetaDeseada = trim((string)($al['chaquetaDeseada'] ?? ''));
    if ($chaquetaDeseada === '') {
        $chaquetaDeseada = $chaquetaBase;
    }

    $medRaw = is_array($al['medidas'] ?? null) ? $al['medidas'] : [];
    $limpiarCm = static fn($v): string => mb_substr(trim((string)($v ?? '')), 0, 16);
    $medidas = [
        'anchoEspalda' => $limpiarCm($medRaw['anchoEspalda'] ?? ''),
        'busto'        => $limpiarCm($medRaw['busto'] ?? ''),
        'cintura'      => $limpiarCm($medRaw['cintura'] ?? ''),
        'cadera'       => $limpiarCm($medRaw['cadera'] ?? ''),
        'largoManga'   => $limpiarCm($medRaw['largoManga'] ?? ''),
        'largoTotal'   => $limpiarCm($medRaw['largoTotal'] ?? ''),
        'cuello'       => $limpiarCm($medRaw['cuello'] ?? ''),
    ];

    $emoji = mb_substr(trim((string)($al['emoji'] ?? "\u{1F393}")), 0, 16);
    if ($emoji === '') {
        $emoji = "\u{1F393}";
    }

    $secRaw = trim((string)($al['seccionEmoji'] ?? 'pecho_izq'));
    $seccionEmoji = array_key_exists($secRaw, SECCIONES_EMOJI_VALIDAS) ? $secRaw : 'pecho_izq';
    $presetSec = SECCIONES_EMOJI_VALIDAS[$seccionEmoji];

    $vistaRaw = trim((string)($al['vistaEmoji'] ?? $presetSec['vista']));
    $vistaEmoji = ($vistaRaw === 'espalda') ? 'espalda' : 'frente';

    $emojiX = isset($al['emojiX']) ? max(70, min(580, (int)$al['emojiX'])) : $presetSec['x'];
    $emojiY = isset($al['emojiY']) ? max(80, min(510, (int)$al['emojiY'])) : $presetSec['y'];
    $emojiTamano = isset($al['emojiTamano']) ? max(16, min(140, (int)$al['emojiTamano'])) : 42;

    $usarLogoComun = array_key_exists('usarLogoEspaldaComun', $al) ? (bool)$al['usarLogoEspaldaComun'] : true;
    $logoPersonalizado = mb_substr(trim((string)($al['logoEspaldaPersonalizado'] ?? '')), 0, 60);

    $procesoRaw = trim((string)($al['proceso'] ?? 'Toma de Medidas'));
    $proceso = in_array($procesoRaw, PROCESOS_CHAQUETA_VALIDOS, true) ? $procesoRaw : 'Toma de Medidas';
    $entregado = ($proceso === 'Entregado');

    // Bloque: Normalización de la lista individual de modificaciones y saldos restantes del alumno
    $historialCambiosRaw = is_array($al['historialCambios'] ?? null) ? $al['historialCambios'] : [];
    $historialCambios = [];
    $sumaCambios = 0;
    $saldoCambiosPendiente = 0;
    $motivosAcumulados = [];

    foreach ($historialCambiosRaw as $idxCh => $ch) {
        if (!is_array($ch)) {
            continue;
        }
        $montoCh = max(0, (int)($ch['monto'] ?? 0));
        if ($montoCh <= 0) {
            continue;
        }
        $abonadoCh = min($montoCh, max(0, (int)($ch['abonado'] ?? 0)));
        if (!empty($ch['pagado'])) {
            $abonadoCh = $montoCh;
        }
        $restanteCh = max(0, $montoCh - $abonadoCh);
        $motivoCh = mb_substr(trim((string)($ch['motivo'] ?? '')), 0, 160);
        if ($motivoCh === '') {
            $motivoCh = 'Modificación #' . (count($historialCambios) + 1);
        }
        $historialCambios[] = [
            'idCambio'      => max(1, (int)($ch['idCambio'] ?? ($idxCh + 1))),
            'fecha'         => mb_substr(trim((string)($ch['fecha'] ?? date('d/m/Y'))), 0, 24),
            'motivo'        => $motivoCh,
            'monto'         => $montoCh,
            'abonado'       => $abonadoCh,
            'saldoRestante' => $restanteCh,
            'pagado'        => ($restanteCh === 0),
        ];
        $sumaCambios += $montoCh;
        $saldoCambiosPendiente += $restanteCh;
        $motivosAcumulados[] = $motivoCh;
    }

    if (count($historialCambios) > 0) {
        $precioExtra = $sumaCambios;
        $motivoCambio = mb_substr(implode(' + ', $motivosAcumulados), 0, 220);
    } else {
        $precioExtra = max(0, (int)($al['precioExtraCambio'] ?? 0));
        $motivoCambio = mb_substr(trim((string)($al['motivoCambio'] ?? '')), 0, 220);
        if ($precioExtra > 0) {
            $historialCambios[] = [
                'idCambio'      => 1,
                'fecha'         => date('d/m/Y'),
                'motivo'        => $motivoCambio !== '' ? $motivoCambio : 'Modificación solicitada',
                'monto'         => $precioExtra,
                'abonado'       => 0,
                'saldoRestante' => $precioExtra,
                'pagado'        => false,
            ];
            $saldoCambiosPendiente = $precioExtra;
        }
    }

    $bocetoPersonalizado = is_array($al['bocetoPersonalizado'] ?? null) ? $al['bocetoPersonalizado'] : null;

    return [
        'idAlumno'                 => $idAlumno,
        'nombreAlumno'             => mb_substr($nombreAlumno, 0, 120),
        'talla'                    => $talla,
        'chaquetaDeseada'          => mb_substr($chaquetaDeseada, 0, 190),
        'medidas'                  => $medidas,
        'emoji'                    => $emoji,
        'seccionEmoji'             => $seccionEmoji,
        'vistaEmoji'               => $vistaEmoji,
        'emojiX'                   => $emojiX,
        'emojiY'                   => $emojiY,
        'emojiTamano'              => $emojiTamano,
        'usarLogoEspaldaComun'     => $usarLogoComun,
        'logoEspaldaPersonalizado' => $logoPersonalizado,
        'bocetoPersonalizado'      => $bocetoPersonalizado,
        'proceso'                  => $proceso,
        'entregado'                => $entregado,
        'precioExtraCambio'        => $precioExtra,
        'motivoCambio'             => $motivoCambio,
        'historialCambios'         => $historialCambios,
        'saldoCambiosPendiente'    => $saldoCambiosPendiente,
    ];
}

/**
 * La siguiente funcion ajusta la longitud de la nomina de alumnos para coincidir con la cantidad
 * declarada por la institucion, preservando intactos los datos individuales ya registrados.
 *
 * @param array  $alumnosRaw      Listado actual o enviado de alumnos.
 * @param int    $cantidadObjetivo Cantidad total de alumnos definida en el curso.
 * @param string $chaquetaBase    Modelo base de chaqueta del establecimiento.
 * @return array Arreglo indexado de alumnos normalizados y suma de recargos adicionales.
 */
function normalizarNominaAlumnos(array $alumnosRaw, int $cantidadObjetivo, string $chaquetaBase, bool $sinChaquetas = false): array {
    if ($sinChaquetas || $cantidadObjetivo <= 0) {
        return [
            'alumnos'        => [],
            'cantidad'       => 0,
            'recargosTotal'  => 0,
            'entregados'     => 0,
            'estadoGeneral'  => 'Solo Compra Stock',
        ];
    }
    $cantidad = max(1, min(120, $cantidadObjetivo));
    $limpios = [];
    $recargosTotal = 0;
    $entregadosConteo = 0;
    $modificacionConteo = 0;

    $indice = 1;
    foreach ($alumnosRaw as $item) {
        if (!is_array($item)) {
            continue;
        }
        $reg = sanitizarRegistroAlumno($item, $indice, $chaquetaBase);
        $limpios[] = $reg;
        $indice++;
    }

    // Si la cantidad declarada supera los registros actuales, este bucle genera las fichas vacias faltantes.
    while (count($limpios) < $cantidad) {
        $nuevoIdx = count($limpios) + 1;
        $limpios[] = sanitizarRegistroAlumno(['idAlumno' => $nuevoIdx], $nuevoIdx, $chaquetaBase);
    }

    // Reasignacion de metricas globales sobre la nomina efectiva.
    $maxId = 0;
    foreach ($limpios as &$al) {
        if ($al['idAlumno'] <= $maxId) {
            $al['idAlumno'] = $maxId + 1;
        }
        $maxId = $al['idAlumno'];
        $recargosTotal += (int)$al['precioExtraCambio'];
        if ($al['proceso'] === 'Entregado') {
            $entregadosConteo++;
        } elseif ($al['proceso'] === 'Modificación') {
            $modificacionConteo++;
        }
    }
    unset($al);

    $totalEfectivo = count($limpios);
    $estadoGeneral = 'En Desarrollo';
    if ($totalEfectivo > 0 && $entregadosConteo === $totalEfectivo) {
        $estadoGeneral = 'Entregado';
    } elseif ($modificacionConteo > 0) {
        $estadoGeneral = 'En Modificación';
    }

    return [
        'alumnos'        => $limpios,
        'cantidad'       => $totalEfectivo,
        'recargosTotal'  => $recargosTotal,
        'entregados'     => $entregadosConteo,
        'enModificacion' => $modificacionConteo,
        'estadoGeneral'  => $estadoGeneral,
    ];
}

/**
 * La siguiente funcion sincroniza el contrato institucional y su balance financiero actualizado
 * con la tabla de ordenes de confeccion para reflejar los ingresos en el Dashboard de Ventas.
 *
 * @param PDO      $pdo       Instancia activa de conexion a la base de datos.
 * @param array    $inst      Atributos consolidados de la institucion generacional.
 * @param int|null $idUsuario Identificador del administrador que ejecuta la operacion.
 * @return void
 */
function sincronizarOrdenInstitucional(PDO $pdo, array $inst, ?int $idUsuario): void {
    $estadoOrden = ($inst['estado_general'] === 'Entregado') ? 'Entregado' : 'Confección';
    $clienteOrden = trim($inst['nombre_institucion'] . ' - ' . $inst['curso']);
    $descripcion = "{$inst['cantidad_alumnos']}x {$inst['chaqueta_modelo']} ({$inst['variante_cierre']}, {$inst['variante_gorro']} - {$inst['tela_base']})";

    $stmt = $pdo->prepare("SELECT id_orden, estado_orden FROM ordenes_confeccion WHERE codigo_orden = ? LIMIT 1");
    $stmt->execute([$inst['codigo_institucion']]);
    $existe = $stmt->fetch();

    if ($existe) {
        $estabaEntregada = in_array((string)$existe['estado_orden'], ['Terminada', 'Entregado'], true);
        $pasaAEntregada = ($estadoOrden === 'Entregado' && !$estabaEntregada);
        $clausulaFecha = $pasaAEntregada ? ", fecha_orden = CURRENT_TIMESTAMP" : "";

        $upd = $pdo->prepare("
            UPDATE ordenes_confeccion
            SET nombre_cliente_institucion = ?,
                telefono_contacto = ?,
                descripcion_prenda = ?,
                cantidad_prendas = ?,
                aplica_tarifa_volumen = ?,
                monto_total = ?,
                anticipo_pagado = ?,
                estado_orden = ?{$clausulaFecha}
            WHERE id_orden = ?
        ");
        $upd->execute([
            $clienteOrden,
            $inst['telefono_contacto'],
            mb_substr($descripcion, 0, 250),
            $inst['cantidad_alumnos'],
            $inst['cantidad_alumnos'] >= 15 ? 1 : 0,
            $inst['valor_final_total'],
            ($estadoOrden === 'Entregado') ? max((int)$inst['valor_final_total'], (int)$inst['abono_pagado']) : $inst['abono_pagado'],
            $estadoOrden,
            $existe['id_orden'],
        ]);
        return;
    }

    $ins = $pdo->prepare("
        INSERT INTO ordenes_confeccion
            (codigo_orden, id_usuario, nombre_cliente_institucion, telefono_contacto,
             descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total,
             anticipo_pagado, medio_pago, estado_orden)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Transferencia', ?)
    ");
    $ins->execute([
        $inst['codigo_institucion'],
        $idUsuario,
        $clienteOrden,
        $inst['telefono_contacto'],
        mb_substr($descripcion, 0, 250),
        $inst['cantidad_alumnos'],
        $inst['cantidad_alumnos'] >= 15 ? 1 : 0,
        $inst['valor_final_total'],
        ($estadoOrden === 'Entregado') ? max((int)$inst['valor_final_total'], (int)$inst['abono_pagado']) : $inst['abono_pagado'],
        $estadoOrden,
    ]);
}

/**
 * La siguiente funcion transforma una fila relacional de instituciones_generacionales
 * en el objeto JSON normalizado consumido por la interfaz administrativa y el Previsualizador 2D.
 *
 * @param array $row Registro asociativo proveniente de MySQL.
 * @return array Estructura tipada con boceto 2D y nomina de alumnos decodificados.
 */
function formatearInstitucion(array $row): array {
    $alumnos = json_decode($row['alumnos_json'] ?? '[]', true);
    if (!is_array($alumnos)) {
        $alumnos = [];
    }
    $logoComun = (string)($row['logo_espalda_comun'] ?: "\u{1F393}");
    $boceto = json_decode($row['boceto_base_json'] ?? '{}', true);
    if (!is_array($boceto) || empty($boceto['colores'])) {
        $boceto = construirBocetoBasePredeterminado($logoComun, (int)$row['cantidad_alumnos']);
    }

    $esSinChaquetas = (stripos((string)$row['chaqueta_modelo'], 'No requiere chaquetas') !== false);
    $cantAlumnos = $esSinChaquetas ? count($alumnos) : max(1, (int)$row['cantidad_alumnos'], count($alumnos));
    $entregadosConteo = 0;
    $listosConteo = 0;
    $recargosEntregados = 0;
    foreach ($alumnos as $al) {
        $proc = (string)($al['proceso'] ?? '');
        if (!empty($al['entregado']) || $proc === 'Entregado') {
            $entregadosConteo++;
            $recargosEntregados += (int)($al['precioExtraCambio'] ?? 0);
        } elseif ($proc === 'Listo para Entrega') {
            $listosConteo++;
        }
    }
    if ($cantAlumnos <= 0) {
        $montoEntregadoReal = ($row['estado_general'] === 'Entregado') ? (int)$row['valor_final_total'] : 0;
    } else {
        $montoEntregadoReal = ($entregadosConteo >= $cantAlumnos)
            ? (int)$row['valor_final_total']
            : ((int)round(((int)$row['precio_base_total'] / $cantAlumnos) * $entregadosConteo) + $recargosEntregados);
    }

    $chaquetaBaseFmt = "{$row['chaqueta_modelo']} • {$row['variante_cierre']} • {$row['variante_gorro']} ({$row['tela_base']})";
    $alumnosNormalizados = [];
    foreach ($alumnos as $idxAl => $alItem) {
        if (is_array($alItem)) {
            $alumnosNormalizados[] = sanitizarRegistroAlumno($alItem, $idxAl + 1, $chaquetaBaseFmt);
        }
    }
    $alumnos = $alumnosNormalizados;

    $abonoEntero = max(0, (int)$row['abono_pagado']);
    $histAbonosDec = json_decode($row['historial_abonos_json'] ?? 'null', true);
    $historialAbonos = [];
    if (is_array($histAbonosDec)) {
        foreach ($histAbonosDec as $idxAb => $abItem) {
            if (!is_array($abItem)) {
                continue;
            }
            $mAb = max(0, (int)($abItem['monto'] ?? 0));
            if ($mAb <= 0) {
                continue;
            }
            $historialAbonos[] = [
                'idAbono' => max(1, (int)($abItem['idAbono'] ?? ($idxAb + 1))),
                'fecha'   => mb_substr(trim((string)($abItem['fecha'] ?? '')), 0, 24),
                'monto'   => $mAb,
                'nota'    => mb_substr(trim((string)($abItem['nota'] ?? '')), 0, 120),
            ];
        }
    } elseif ($abonoEntero > 0) {
        $historialAbonos[] = [
            'idAbono' => 1,
            'fecha'   => date('d/m/Y', !empty($row['fecha_registro']) ? strtotime((string)$row['fecha_registro']) : time()),
            'monto'   => $abonoEntero,
            'nota'    => 'Abono inicial',
        ];
    }

    $fechaTs = !empty($row['fecha_registro']) ? strtotime((string)$row['fecha_registro']) : time();

    return [
        'id'                  => (int)$row['id_institucion'],
        'codigo'              => $row['codigo_institucion'],
        'nombreInstitucion'   => $row['nombre_institucion'],
        'curso'               => $row['curso'],
        'cantidadAlumnos'     => $cantAlumnos,
        'nombreProfesor'      => $row['nombre_profesor'] ?? '',
        'telefono'            => $row['telefono_contacto'] ?? '569',
        'fechaEntrega'        => $row['fecha_entrega'] ?: date('Y-m-d', strtotime('+15 days')),
        'fechaRegistro'       => date('d/m/Y', $fechaTs),
        'fechaIso'            => date('Y-m-d', $fechaTs),
        'chaquetaModelo'      => $row['chaqueta_modelo'],
        'telaBase'            => $row['tela_base'],
        'varianteCierre'      => $row['variante_cierre'],
        'varianteGorro'       => $row['variante_gorro'],
        'logoEspaldaComun'    => $logoComun,
        'mantenerLogoEspalda' => (int)($row['mantener_logo_espalda'] ?? 1) === 1,
        'idDiseno2D'          => $row['id_diseno_2d'] ? (int)$row['id_diseno_2d'] : null,
        'bocetoBase'          => $boceto,
        'precioBaseTotal'     => (int)$row['precio_base_total'],
        'recargosCambiosTotal'=> (int)$row['recargos_cambios_total'],
        'valorFinalTotal'     => (int)$row['valor_final_total'],
        'abonoPagado'         => $abonoEntero,
        'historialAbonos'     => $historialAbonos,
        'estadoGeneral'       => $row['estado_general'] ?: 'En Desarrollo',
        'entregadosCount'     => $entregadosConteo,
        'listosCount'         => $listosConteo,
        'montoEntregadoReal'  => $montoEntregadoReal,
        'alumnos'             => $alumnos,
    ];
}

/**
 * La siguiente funcion genera un codigo correlativo unico bajo el formato INS-XXX.
 *
 * @param PDO $pdo Instancia activa de conexion a la base de datos.
 * @return string Codigo unico institucional.
 */
function generarCodigoInstitucionUnico(PDO $pdo): string {
    $sig = (int)$pdo->query("SELECT COALESCE(MAX(id_institucion), 0) + 1 FROM instituciones_generacionales")->fetchColumn();
    $codigo = 'INS-' . str_pad((string)$sig, 3, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare("SELECT 1 FROM instituciones_generacionales WHERE codigo_institucion = ? LIMIT 1");
    $stmt->execute([$codigo]);
    if ($stmt->fetchColumn()) {
        $codigo = 'INS-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
    }
    return $codigo;
}

/**
 * Inicializacion de conexion PDO y verificacion estructural de la tabla de instituciones.
 */
$pdo = obtenerConexionPDO();
inicializarTablaInstituciones($pdo);
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Esta seccion procesa las peticiones HTTP GET para listar todas las instituciones registradas
 * o recuperar el detalle especifico de una institucion y su boceto 2D mediante su identificador.
 */
if ($metodo === 'GET') {
    requerirRol(['admin', 'operario']);

    if (!empty($_GET['id'])) {
        $idBuscar = (int)$_GET['id'];
        $stmt = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
        $stmt->execute([$idBuscar]);
        $fila = $stmt->fetch();
        if (!$fila) {
            responderJSON(['exito' => false, 'mensaje' => 'Institución no encontrada.'], 404);
        }
        responderJSON([
            'exito'       => true,
            'institucion' => formatearInstitucion($fila),
            'procesos'    => PROCESOS_CHAQUETA_VALIDOS,
            'secciones'   => SECCIONES_EMOJI_VALIDAS,
        ]);
    }

    $filas = $pdo->query("SELECT * FROM instituciones_generacionales ORDER BY id_institucion DESC")->fetchAll();
    $lista = array_map('formatearInstitucion', $filas);

    responderJSON([
        'exito'         => true,
        'total'         => count($lista),
        'instituciones' => $lista,
        'procesos'      => PROCESOS_CHAQUETA_VALIDOS,
        'secciones'     => SECCIONES_EMOJI_VALIDAS,
    ]);
}

/**
 * Esta seccion procesa las solicitudes HTTP POST para crear o editar instituciones, actualizar
 * medidas, emojis y procesos por alumno, modificar el precio total de todas las chaquetas,
 * marcar entregas masivas o desmarcar entregas con recargo por modificacion, y sincronizar con 2D.
 */
if ($metodo === 'POST') {
    $usuarioToken = requerirRol(['admin', 'operario']);
    $idUsuario = (int)$usuarioToken['id_usuario'];

    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!is_array($entrada) || empty($entrada['accion'])) {
        responderJSON(['exito' => false, 'mensaje' => 'Solicitud JSON inválida o sin acción.'], 400);
    }

    $accion = (string)$entrada['accion'];

    /**
     * Subseccion 1: Alta o edicion integral de una institucion y su nomina de alumnos.
     */
    if ($accion === 'guardar_institucion') {
        $idEdicion           = (int)($entrada['id'] ?? 0);
        $nombreInstitucion   = trim((string)($entrada['nombreInstitucion'] ?? ''));
        $curso               = trim((string)($entrada['curso'] ?? ''));
        $chaquetaModelo      = trim((string)($entrada['chaquetaModelo'] ?? 'Polerón / Chaqueta Americana (Varsity)'));
        $sinChaquetas        = !empty($entrada['noRequiereChaquetas']) || (stripos($chaquetaModelo, 'No requiere chaquetas') !== false);
        if ($sinChaquetas) {
            $chaquetaModelo = 'No requiere chaquetas';
        }
        $cantidadDeclarada   = $sinChaquetas ? 0 : max(1, min(120, (int)($entrada['cantidadAlumnos'] ?? 1)));
        $nombreProfesor      = trim((string)($entrada['nombreProfesor'] ?? ''));
        $telefono            = trim((string)($entrada['telefono'] ?? '+56 9 '));
        $fechaRaw            = trim((string)($entrada['fechaEntrega'] ?? ''));
        $hoyIso              = date('Y-m-d');
        $fechaEntrega        = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaRaw) ? $fechaRaw : date('Y-m-d', strtotime('+15 days'));
        if ($idEdicion === 0 && $fechaEntrega < $hoyIso) {
            responderJSON(['exito' => false, 'mensaje' => 'La fecha de entrega estimada debe ser igual o posterior a la fecha actual.'], 400);
        }
        $telaBase            = trim((string)($entrada['telaBase'] ?? 'Franela Algodón'));
        $varianteCierre      = trim((string)($entrada['varianteCierre'] ?? 'Con cierre'));
        $varianteGorro       = trim((string)($entrada['varianteGorro'] ?? 'Con gorro'));
        $logoEspaldaComun    = mb_substr(trim((string)($entrada['logoEspaldaComun'] ?? "\u{1F393}")), 0, 60);
        if ($logoEspaldaComun === '') {
            $logoEspaldaComun = "\u{1F393}";
        }
        $mantenerLogoEspalda = array_key_exists('mantenerLogoEspalda', $entrada) ? ((bool)$entrada['mantenerLogoEspalda'] ? 1 : 0) : 1;
        $idDiseno2D          = !empty($entrada['idDiseno2D']) ? (int)$entrada['idDiseno2D'] : null;
        $precioBaseTotal     = max(0, (int)($entrada['precioBaseTotal'] ?? 0));
        $abonoPagado         = max(0, (int)($entrada['abonoPagado'] ?? 0));

        if ($nombreInstitucion === '' || $curso === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El nombre de la institución y el curso son obligatorios.'], 400);
        }

        $chaquetaResumenBase = "{$chaquetaModelo} • {$varianteCierre} • {$varianteGorro} ({$telaBase})";

        $existente = null;
        if ($idEdicion > 0) {
            $stmtEx = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
            $stmtEx->execute([$idEdicion]);
            $existente = $stmtEx->fetch() ?: null;
        }

        $alumnosPrevios = [];
        if (isset($entrada['alumnos']) && is_array($entrada['alumnos'])) {
            $alumnosPrevios = $entrada['alumnos'];
        } elseif ($existente) {
            $alumnosPrevios = json_decode($existente['alumnos_json'] ?? '[]', true) ?: [];
        }

        // Si el administrador redujo explicitamente la cantidad y envio recortarNomina, se ajusta al tamano solicitado.
        if (!empty($entrada['ajustarCantidadExacta']) && count($alumnosPrevios) > $cantidadDeclarada) {
            $alumnosPrevios = array_slice($alumnosPrevios, 0, $cantidadDeclarada);
        }

        $nomina = normalizarNominaAlumnos($alumnosPrevios, $cantidadDeclarada, $chaquetaResumenBase, $sinChaquetas);

        $bocetoBase = null;
        if (isset($entrada['bocetoBase']) && is_array($entrada['bocetoBase']) && !empty($entrada['bocetoBase']['colores'])) {
            $bocetoBase = $entrada['bocetoBase'];
        } elseif ($existente && !empty($existente['boceto_base_json'])) {
            $bocetoBase = json_decode($existente['boceto_base_json'], true);
        }
        if (!is_array($bocetoBase) || empty($bocetoBase['colores'])) {
            $bocetoBase = construirBocetoBasePredeterminado($logoEspaldaComun, $nomina['cantidad']);
        }

        // Sincronizacion del emblema grupal de espalda y cantidad de nombres en el boceto 2D institucional.
        $bocetoBase['tela'] = $telaBase;
        $bocetoBase['modeloNombre'] = $chaquetaModelo;
        if (!isset($bocetoBase['nombresEspalda']) || !is_array($bocetoBase['nombresEspalda'])) {
            $bocetoBase['nombresEspalda'] = ['activo' => true, 'disposicion' => 'circular', 'color' => '#FBE292'];
        }
        $bocetoBase['nombresEspalda']['cantidad'] = max(6, min(48, $nomina['cantidad']));

        $elementosBoceto = is_array($bocetoBase['elementos'] ?? null) ? $bocetoBase['elementos'] : [];
        $actualizoLogoComun = false;
        foreach ($elementosBoceto as &$elB) {
            if (($elB['vista'] ?? '') === 'espalda' && (!empty($elB['esLogoEspaldaComun']) || ($elB['tipo'] ?? '') === 'emoji')) {
                $elB['contenido'] = $logoEspaldaComun;
                $elB['esLogoEspaldaComun'] = true;
                $actualizoLogoComun = true;
                break;
            }
        }
        unset($elB);
        if (!$actualizoLogoComun) {
            $elementosBoceto[] = [
                'id' => 9001,
                'tipo' => 'emoji',
                'vista' => 'espalda',
                'contenido' => $logoEspaldaComun,
                'x' => 325,
                'y' => 310,
                'tamano' => 70,
                'color' => '#FBE292',
                'fuente' => 'Georgia, serif',
                'esLogoEspaldaComun' => true,
            ];
        }
        $bocetoBase['elementos'] = $elementosBoceto;

        $recargosTotal = $nomina['recargosTotal'];
        $valorFinalTotal = $precioBaseTotal + $recargosTotal;

        $pdo->beginTransaction();
        try {
            if ($existente) {
                $codigoInst = $existente['codigo_institucion'];
                $upd = $pdo->prepare("
                    UPDATE instituciones_generacionales
                    SET nombre_institucion = ?, curso = ?, cantidad_alumnos = ?, nombre_profesor = ?,
                        telefono_contacto = ?, fecha_entrega = ?, chaqueta_modelo = ?, tela_base = ?,
                        variante_cierre = ?, variante_gorro = ?, logo_espalda_comun = ?, mantener_logo_espalda = ?,
                        id_diseno_2d = ?, boceto_base_json = ?, precio_base_total = ?, recargos_cambios_total = ?,
                        valor_final_total = ?, abono_pagado = ?, alumnos_json = ?, estado_general = ?
                    WHERE id_institucion = ?
                ");
                $upd->execute([
                    $nombreInstitucion, $curso, $nomina['cantidad'], $nombreProfesor,
                    $telefono, $fechaEntrega, $chaquetaModelo, $telaBase,
                    $varianteCierre, $varianteGorro, $logoEspaldaComun, $mantenerLogoEspalda,
                    $idDiseno2D, json_encode($bocetoBase, JSON_UNESCAPED_UNICODE),
                    $precioBaseTotal, $recargosTotal, $valorFinalTotal, $abonoPagado,
                    json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE), $nomina['estadoGeneral'],
                    $idEdicion,
                ]);
                $idFinal = $idEdicion;
            } else {
                $codigoInst = generarCodigoInstitucionUnico($pdo);
                if ($precioBaseTotal === 0 && !$sinChaquetas) {
                    $precioUnitRef = ($nomina['cantidad'] >= 15) ? 22880 : 26000;
                    $precioBaseTotal = $nomina['cantidad'] * $precioUnitRef;
                    $valorFinalTotal = $precioBaseTotal + $recargosTotal;
                }
                $ins = $pdo->prepare("
                    INSERT INTO instituciones_generacionales
                        (codigo_institucion, nombre_institucion, curso, cantidad_alumnos, nombre_profesor,
                         telefono_contacto, fecha_entrega, chaqueta_modelo, tela_base, variante_cierre,
                         variante_gorro, logo_espalda_comun, mantener_logo_espalda, id_diseno_2d,
                         boceto_base_json, precio_base_total, recargos_cambios_total, valor_final_total,
                         abono_pagado, alumnos_json, estado_general)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->execute([
                    $codigoInst, $nombreInstitucion, $curso, $nomina['cantidad'], $nombreProfesor,
                    $telefono, $fechaEntrega, $chaquetaModelo, $telaBase,
                    $varianteCierre, $varianteGorro, $logoEspaldaComun, $mantenerLogoEspalda, $idDiseno2D,
                    json_encode($bocetoBase, JSON_UNESCAPED_UNICODE),
                    $precioBaseTotal, $recargosTotal, $valorFinalTotal, $abonoPagado,
                    json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE), $nomina['estadoGeneral'],
                ]);
                $idFinal = (int)$pdo->lastInsertId();
            }

            sincronizarOrdenInstitucional($pdo, [
                'codigo_institucion' => $codigoInst,
                'nombre_institucion' => $nombreInstitucion,
                'curso'              => $curso,
                'cantidad_alumnos'   => $nomina['cantidad'],
                'telefono_contacto'  => $telefono,
                'chaqueta_modelo'    => $chaquetaModelo,
                'variante_cierre'    => $varianteCierre,
                'variante_gorro'     => $varianteGorro,
                'tela_base'          => $telaBase,
                'valor_final_total'  => $valorFinalTotal,
                'abono_pagado'       => $abonoPagado,
                'estado_general'     => $nomina['estadoGeneral'],
            ], $idUsuario);

            registrarAuditoria(
                $pdo,
                $idUsuario,
                $existente ? 'ACTUALIZAR_INSTITUCION' : 'CREAR_INSTITUCION',
                'Gestión de Instituciones',
                "{$codigoInst} ({$nombreInstitucion} - {$curso}) | {$nomina['cantidad']} alumnos | Total \${$valorFinalTotal}"
            );
            $pdo->commit();

            $stmtLeer = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
            $stmtLeer->execute([$idFinal]);

            responderJSON([
                'exito'       => true,
                'institucion' => formatearInstitucion($stmtLeer->fetch()),
                'mensaje'     => "Institución {$nombreInstitucion} ({$curso}) guardada correctamente.",
            ], $existente ? 200 : 201);
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("[Marybet Instituciones Error] " . $e->getMessage());
            responderJSON(['exito' => false, 'mensaje' => 'No fue posible guardar la institución en MySQL.'], 500);
        }
    }

    /**
     * Subseccion 2: Actualizacion individual o adicion/eliminacion de un alumno (medidas, chaqueta,
     * emoji + ubicacion, proceso productivo, desmarcar entregado y sumar recargo por cambio).
     */
    if ($accion === 'actualizar_alumno' || $accion === 'agregar_alumno_extra' || $accion === 'eliminar_alumno') {
        $idInst = (int)($entrada['idInstitucion'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
        $stmt->execute([$idInst]);
        $fila = $stmt->fetch();
        if (!$fila) {
            responderJSON(['exito' => false, 'mensaje' => 'Institución no encontrada.'], 404);
        }

        $chaquetaBase = "{$fila['chaqueta_modelo']} • {$fila['variante_cierre']} • {$fila['variante_gorro']} ({$fila['tela_base']})";
        $alumnos = json_decode($fila['alumnos_json'] ?? '[]', true) ?: [];

        if ($accion === 'agregar_alumno_extra') {
            $nuevoId = 1;
            foreach ($alumnos as $a) {
                $nuevoId = max($nuevoId, ((int)($a['idAlumno'] ?? 0)) + 1);
            }
            $datosNuevo = is_array($entrada['alumno'] ?? null) ? $entrada['alumno'] : [];
            $datosNuevo['idAlumno'] = $nuevoId;
            $alumnos[] = sanitizarRegistroAlumno($datosNuevo, count($alumnos) + 1, $chaquetaBase);
        } elseif ($accion === 'eliminar_alumno') {
            $idAl = (int)($entrada['idAlumno'] ?? 0);
            if (count($alumnos) <= 1) {
                responderJSON(['exito' => false, 'mensaje' => 'La institución debe conservar al menos 1 alumno en la nómina.'], 400);
            }
            $alumnos = array_values(array_filter($alumnos, static fn($a) => (int)($a['idAlumno'] ?? 0) !== $idAl));
        } else {
            $datosAl = is_array($entrada['alumno'] ?? null) ? $entrada['alumno'] : [];
            $idAl = (int)($datosAl['idAlumno'] ?? ($entrada['idAlumno'] ?? 0));
            $encontrado = false;
            foreach ($alumnos as $idx => $actual) {
                if ((int)($actual['idAlumno'] ?? 0) === $idAl) {
                    $fusion = array_merge($actual, $datosAl);
                    if (isset($datosAl['medidas']) && is_array($datosAl['medidas'])) {
                        $fusion['medidas'] = array_merge(is_array($actual['medidas'] ?? null) ? $actual['medidas'] : [], $datosAl['medidas']);
                    }
                    // Soporte para sumar un recargo incremental al recargo existente cuando el cliente pide un nuevo cambio.
                    if (!empty($entrada['sumarAlRecargoActual'])) {
                        $incremento = max(0, (int)($entrada['montoAdicionalCambio'] ?? 0));
                        $fusion['precioExtraCambio'] = max(0, (int)($actual['precioExtraCambio'] ?? 0)) + $incremento;
                    }
                    $alumnos[$idx] = sanitizarRegistroAlumno($fusion, $idx + 1, $chaquetaBase);
                    $encontrado = true;
                    break;
                }
            }
            if (!$encontrado) {
                responderJSON(['exito' => false, 'mensaje' => 'Alumno no encontrado en la nómina del curso.'], 404);
            }
        }

        $nomina = normalizarNominaAlumnos($alumnos, count($alumnos), $chaquetaBase);
        $precioBase = (int)$fila['precio_base_total'];
        $valorFinal = $precioBase + $nomina['recargosTotal'];

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE instituciones_generacionales
                SET cantidad_alumnos = ?, recargos_cambios_total = ?, valor_final_total = ?,
                    alumnos_json = ?, estado_general = ?
                WHERE id_institucion = ?
            ");
            $upd->execute([
                $nomina['cantidad'],
                $nomina['recargosTotal'],
                $valorFinal,
                json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE),
                $nomina['estadoGeneral'],
                $idInst,
            ]);

            $fila['cantidad_alumnos'] = $nomina['cantidad'];
            $fila['recargos_cambios_total'] = $nomina['recargosTotal'];
            $fila['valor_final_total'] = $valorFinal;
            $fila['alumnos_json'] = json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE);
            $fila['estado_general'] = $nomina['estadoGeneral'];

            sincronizarOrdenInstitucional($pdo, $fila, $idUsuario);
            registrarAuditoria($pdo, $idUsuario, 'ACTUALIZAR_ALUMNO_INSTITUCION', 'Gestión de Instituciones', "{$fila['codigo_institucion']}: Nómina actualizada (Total \${$valorFinal}).");
            $pdo->commit();

            responderJSON([
                'exito'       => true,
                'institucion' => formatearInstitucion($fila),
                'mensaje'     => 'Ficha del alumno y balance del curso actualizados correctamente.',
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudo actualizar el alumno en MySQL.'], 500);
        }
    }

    /**
     * Subseccion 3: Modificacion directa del precio base total de todas las chaquetas y/o del abono grupal.
     */
    if ($accion === 'actualizar_precio_total') {
        $idInst = (int)($entrada['idInstitucion'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
        $stmt->execute([$idInst]);
        $fila = $stmt->fetch();
        if (!$fila) {
            responderJSON(['exito' => false, 'mensaje' => 'Institución no encontrada.'], 404);
        }

        $nuevoPrecioBase = isset($entrada['precioBaseTotal']) ? max(0, (int)$entrada['precioBaseTotal']) : (int)$fila['precio_base_total'];
        $recargos = (int)$fila['recargos_cambios_total'];
        $valorFinal = $nuevoPrecioBase + $recargos;

        $historialAbonosGuardar = null;
        if (isset($entrada['historialAbonos']) && is_array($entrada['historialAbonos'])) {
            $historialAbonosGuardar = [];
            $sumaListaAbonos = 0;
            foreach ($entrada['historialAbonos'] as $idxAb => $abItem) {
                if (!is_array($abItem)) {
                    continue;
                }
                $mAb = max(0, (int)($abItem['monto'] ?? 0));
                if ($mAb <= 0) {
                    continue;
                }
                $historialAbonosGuardar[] = [
                    'idAbono' => max(1, (int)($abItem['idAbono'] ?? ($idxAb + 1))),
                    'fecha'   => mb_substr(trim((string)($abItem['fecha'] ?? date('d/m/Y'))), 0, 24),
                    'monto'   => $mAb,
                    'nota'    => mb_substr(trim((string)($abItem['nota'] ?? '')), 0, 120),
                ];
                $sumaListaAbonos += $mAb;
            }
            $nuevoAbono = $valorFinal > 0 ? min($valorFinal, $sumaListaAbonos) : $sumaListaAbonos;
        } else {
            $nuevoAbono = isset($entrada['abonoPagado']) ? max(0, (int)$entrada['abonoPagado']) : (int)$fila['abono_pagado'];
        }

        $estadoGeneralReq = trim((string)($entrada['estadoGeneral'] ?? ''));
        $nuevoEstadoGeneral = in_array($estadoGeneralReq, ['En Desarrollo', 'Saldo Completado', 'Pagado', 'Entregado', 'Solo Compra Stock'], true)
            ? $estadoGeneralReq
            : (string)$fila['estado_general'];

        $jsonHistorialGuardar = ($historialAbonosGuardar !== null)
            ? json_encode($historialAbonosGuardar, JSON_UNESCAPED_UNICODE)
            : ($fila['historial_abonos_json'] ?? null);

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE instituciones_generacionales
                SET precio_base_total = ?, valor_final_total = ?, abono_pagado = ?, historial_abonos_json = ?, estado_general = ?
                WHERE id_institucion = ?
            ");
            $upd->execute([$nuevoPrecioBase, $valorFinal, $nuevoAbono, $jsonHistorialGuardar, $nuevoEstadoGeneral, $idInst]);

            $fila['precio_base_total'] = $nuevoPrecioBase;
            $fila['valor_final_total'] = $valorFinal;
            $fila['abono_pagado'] = $nuevoAbono;
            $fila['historial_abonos_json'] = $jsonHistorialGuardar;
            $fila['estado_general'] = $nuevoEstadoGeneral;

            sincronizarOrdenInstitucional($pdo, $fila, $idUsuario);
            registrarAuditoria($pdo, $idUsuario, 'ACTUALIZAR_PRECIO_INSTITUCION', 'Gestión de Instituciones', "{$fila['codigo_institucion']}: Precio base \${$nuevoPrecioBase} + Recargos \${$recargos} = \${$valorFinal}");
            $pdo->commit();

            responderJSON([
                'exito'       => true,
                'institucion' => formatearInstitucion($fila),
                'mensaje'     => 'Precio total de las chaquetas y abono actualizados correctamente.',
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'Error al actualizar el precio total de las chaquetas.'], 500);
        }
    }

    /**
     * Subseccion 4: Accion masiva de 1 clic para colocar todas las chaquetas del curso como "Entregado".
     */
    if ($accion === 'marcar_todas_entregadas') {
        $idInst = (int)($entrada['idInstitucion'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
        $stmt->execute([$idInst]);
        $fila = $stmt->fetch();
        if (!$fila) {
            responderJSON(['exito' => false, 'mensaje' => 'Institución no encontrada.'], 404);
        }

        $chaquetaBase = "{$fila['chaqueta_modelo']} • {$fila['variante_cierre']} • {$fila['variante_gorro']} ({$fila['tela_base']})";
        $alumnos = json_decode($fila['alumnos_json'] ?? '[]', true) ?: [];
        foreach ($alumnos as &$al) {
            $al['proceso'] = 'Entregado';
            $al['entregado'] = true;
        }
        unset($al);

        $nomina = normalizarNominaAlumnos($alumnos, count($alumnos), $chaquetaBase);

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE instituciones_generacionales
                SET alumnos_json = ?, estado_general = 'Entregado'
                WHERE id_institucion = ?
            ");
            $upd->execute([json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE), $idInst]);

            $fila['alumnos_json'] = json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE);
            $fila['estado_general'] = 'Entregado';

            sincronizarOrdenInstitucional($pdo, $fila, $idUsuario);
            registrarAuditoria($pdo, $idUsuario, 'ENTREGAR_TODAS_CHAQUETAS', 'Gestión de Instituciones', "{$fila['codigo_institucion']}: Todas las chaquetas ({$nomina['cantidad']}) marcadas como Entregado.");
            $pdo->commit();

            responderJSON([
                'exito'       => true,
                'institucion' => formatearInstitucion($fila),
                'mensaje'     => "Las {$nomina['cantidad']} chaquetas del curso fueron marcadas como Entregado.",
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            responderJSON(['exito' => false, 'mensaje' => 'No se pudieron marcar todas las chaquetas como entregadas.'], 500);
        }
    }

    /**
     * Subseccion 5: Vinculacion directa desde el Previsualizador 2D para actualizar el boceto base
     * del curso (incluyendo el logo grupal de espalda) o el boceto/emoji especifico de un alumno.
     */
    if ($accion === 'vincular_boceto_2d') {
        $idInst = (int)($entrada['idInstitucion'] ?? 0);
        $idAlumno = !empty($entrada['idAlumno']) ? (int)$entrada['idAlumno'] : 0;
        $boceto = is_array($entrada['boceto'] ?? null) ? $entrada['boceto'] : null;

        if ($idInst <= 0 || !$boceto) {
            responderJSON(['exito' => false, 'mensaje' => 'Datos de vinculación 2D incompletos.'], 400);
        }

        $stmt = $pdo->prepare("SELECT * FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
        $stmt->execute([$idInst]);
        $fila = $stmt->fetch();
        if (!$fila) {
            responderJSON(['exito' => false, 'mensaje' => 'Institución no encontrada.'], 404);
        }

        $chaquetaBase = "{$fila['chaqueta_modelo']} • {$fila['variante_cierre']} • {$fila['variante_gorro']} ({$fila['tela_base']})";
        $alumnos = json_decode($fila['alumnos_json'] ?? '[]', true) ?: [];

        if ($idAlumno > 0) {
            // Actualizacion especifica de la posicion del emoji y boceto de un alumno individual.
            foreach ($alumnos as $idx => $al) {
                if ((int)($al['idAlumno'] ?? 0) === $idAlumno) {
                    if (!empty($entrada['emojiAlumno'])) {
                        $al['emoji'] = mb_substr(trim((string)$entrada['emojiAlumno']), 0, 16);
                    }
                    if (isset($entrada['emojiX'], $entrada['emojiY'])) {
                        $al['emojiX'] = max(70, min(580, (int)$entrada['emojiX']));
                        $al['emojiY'] = max(80, min(510, (int)$entrada['emojiY']));
                        $al['seccionEmoji'] = !empty($entrada['seccionEmoji']) ? (string)$entrada['seccionEmoji'] : 'personalizado';
                    }
                    if (!empty($entrada['vistaEmoji'])) {
                        $al['vistaEmoji'] = ($entrada['vistaEmoji'] === 'espalda') ? 'espalda' : 'frente';
                    }
                    if (!empty($entrada['emojiTamano'])) {
                        $al['emojiTamano'] = max(16, min(140, (int)$entrada['emojiTamano']));
                    }
                    if (array_key_exists('usarLogoEspaldaComun', $entrada)) {
                        $al['usarLogoEspaldaComun'] = (bool)$entrada['usarLogoEspaldaComun'];
                    }
                    if (isset($entrada['logoEspaldaPersonalizado'])) {
                        $al['logoEspaldaPersonalizado'] = mb_substr(trim((string)$entrada['logoEspaldaPersonalizado']), 0, 60);
                    }
                    $al['bocetoPersonalizado'] = $boceto;
                    $alumnos[$idx] = sanitizarRegistroAlumno($al, $idx + 1, $chaquetaBase);
                    break;
                }
            }

            $nomina = normalizarNominaAlumnos($alumnos, count($alumnos), $chaquetaBase);
            $upd = $pdo->prepare("UPDATE instituciones_generacionales SET alumnos_json = ? WHERE id_institucion = ?");
            $upd->execute([json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE), $idInst]);
            $fila['alumnos_json'] = json_encode($nomina['alumnos'], JSON_UNESCAPED_UNICODE);

            registrarAuditoria($pdo, $idUsuario, 'VINCULAR_BOCETO_ALUMNO_2D', 'Previsualizador 2D', "{$fila['codigo_institucion']}: Boceto y emoji 2D guardados para alumno #{$idAlumno}.");
            responderJSON([
                'exito'       => true,
                'institucion' => formatearInstitucion($fila),
                'mensaje'     => 'Boceto y posición del emoji guardados en la ficha del alumno.',
            ]);
        }

        // Actualizacion del boceto base de toda la institucion.
        $modeloNombre = trim((string)($entrada['modeloNombre'] ?? $fila['chaqueta_modelo']));
        $tela = trim((string)($entrada['tela'] ?? $fila['tela_base']));
        $vCierre = trim((string)($entrada['varianteCierre'] ?? $fila['variante_cierre']));
        $vGorro = trim((string)($entrada['varianteGorro'] ?? $fila['variante_gorro']));
        $logoComun = trim((string)($entrada['logoEspaldaComun'] ?? $fila['logo_espalda_comun']));
        if ($logoComun === '') {
            $logoComun = $fila['logo_espalda_comun'] ?: "\u{1F393}";
        }

        $upd = $pdo->prepare("
            UPDATE instituciones_generacionales
            SET chaqueta_modelo = ?, tela_base = ?, variante_cierre = ?, variante_gorro = ?,
                logo_espalda_comun = ?, boceto_base_json = ?
            WHERE id_institucion = ?
        ");
        $upd->execute([
            $modeloNombre,
            $tela,
            $vCierre,
            $vGorro,
            mb_substr($logoComun, 0, 60),
            json_encode($boceto, JSON_UNESCAPED_UNICODE),
            $idInst,
        ]);

        $fila['chaqueta_modelo'] = $modeloNombre;
        $fila['tela_base'] = $tela;
        $fila['variante_cierre'] = $vCierre;
        $fila['variante_gorro'] = $vGorro;
        $fila['logo_espalda_comun'] = mb_substr($logoComun, 0, 60);
        $fila['boceto_base_json'] = json_encode($boceto, JSON_UNESCAPED_UNICODE);

        registrarAuditoria($pdo, $idUsuario, 'VINCULAR_BOCETO_INSTITUCION_2D', 'Previsualizador 2D', "{$fila['codigo_institucion']}: Boceto base 2D actualizado.");
        responderJSON([
            'exito'       => true,
            'institucion' => formatearInstitucion($fila),
            'mensaje'     => 'Boceto base 2D vinculado correctamente a la institución.',
        ]);
    }

    /**
     * Subseccion 6: Eliminacion controlada de un registro institucional.
     */
    if ($accion === 'eliminar_institucion') {
        $idInst = (int)($entrada['idInstitucion'] ?? ($entrada['id'] ?? 0));
        $stmt = $pdo->prepare("SELECT codigo_institucion, nombre_institucion, curso FROM instituciones_generacionales WHERE id_institucion = ? LIMIT 1");
        $stmt->execute([$idInst]);
        $fila = $stmt->fetch();
        if (!$fila) {
            responderJSON(['exito' => false, 'mensaje' => 'Institución no encontrada.'], 404);
        }

        $del = $pdo->prepare("DELETE FROM instituciones_generacionales WHERE id_institucion = ?");
        $del->execute([$idInst]);

        registrarAuditoria($pdo, $idUsuario, 'ELIMINAR_INSTITUCION', 'Gestión de Instituciones', "Eliminada {$fila['codigo_institucion']} ({$fila['nombre_institucion']} - {$fila['curso']})");
        responderJSON([
            'exito'   => true,
            'mensaje' => "Institución {$fila['nombre_institucion']} ({$fila['curso']}) eliminada correctamente.",
        ]);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida en el controlador de instituciones.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);
