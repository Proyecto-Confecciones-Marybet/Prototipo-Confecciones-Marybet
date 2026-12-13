<?php
/**
 * Endpoint API REST y Script CLI de Gestión de Respaldos Automáticos Configurables.
 *
 * El siguiente controlador permite modificar el intervalo de espera del respaldo automático
 * (por horas, días, semanas, meses o años), elegir la carpeta o unidad USB donde se guardará
 * la base de datos MySQL, abrir el selector nativo de carpetas en el computador anfitrión,
 * ejecutar copias inmediatas y descargar archivos .sql con autenticación administrativa.
 *
 * Ruta: Prototipo/backend/api/respaldos.php
 */

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';
require_once __DIR__ . '/../config/respaldo_automatico.php';

/**
 * La siguiente función traduce la cantidad y unidad temporal configuradas hacia una glosa
 * gramaticalmente concordante en español para mostrarla en el panel de Respaldo BD.
 *
 * @param int    $cantidad Número de intervalos configurado.
 * @param string $unidad   Clave de unidad ('horas', 'dias', 'semanas', 'meses', 'anos').
 * @return string Descripción legible de la frecuencia activa.
 */
function formatearTextoFrecuenciaRespaldo(int $cantidad, string $unidad): string {
    $cant = max(1, $cantidad);
    $etiquetas = [
        'horas'   => [$cant === 1 ? 'hora' : 'horas'],
        'dias'    => [$cant === 1 ? 'día' : 'días'],
        'semanas' => [$cant === 1 ? 'semana' : 'semanas'],
        'meses'   => [$cant === 1 ? 'mes' : 'meses'],
        'anos'    => [$cant === 1 ? 'año' : 'años'],
    ];
    $palabra = $etiquetas[$unidad][0] ?? ($cant === 1 ? 'mes' : 'meses');
    return "Cada {$cant} {$palabra}";
}

/**
 * La siguiente función construye el resumen completo de estado, programación, unidades USB
 * detectadas e historial de archivos SQL para entregarlo a la interfaz administrativa.
 *
 * @return array Estado consolidado del sistema de respaldos.
 */
function construirResumenEstadoRespaldos(): array {
    $cfg = leerConfigRespaldos();
    $dirPredeterminado = obtenerDirectorioRespaldos();
    $resolucion = resolverDirectorioDestinoActivo($cfg['rutaDestino']);
    $lista = listarRespaldosDisponibles();

    $cadaCant = max(1, (int)$cfg['cadaCantidad']);
    $unidad = (string)$cfg['unidadTiempo'];
    $ultimoEpoch = (int)($cfg['ultimoRespaldoEpoch'] ?? 0);
    $proximoEpoch = calcularSiguienteRespaldoEpoch($ultimoEpoch, $cadaCant, $unidad);
    $rutaDestinoStr = (string)$cfg['rutaDestino'];
    $rutaPersonalizada = (strcasecmp($rutaDestinoStr, $dirPredeterminado) === 0) ? '' : $rutaDestinoStr;

    return [
        'exito'             => true,
        'config'            => [
            'activo'            => (bool)$cfg['activo'],
            'cadaCantidad'      => $cadaCant,
            'unidadTiempo'      => $unidad,
            'rutaDestino'       => $rutaDestinoStr,
            'rutaPersonalizada' => $rutaPersonalizada,
        ],
        'frecuenciaTexto'   => formatearTextoFrecuenciaRespaldo($cadaCant, $unidad),
        'destinoEfectivo'   => $resolucion['directorio'],
        'enContingencia'    => $resolucion['enContingencia'],
        'mensajeDestino'    => $resolucion['mensajeEstado'],
        'ultimoRespaldoTxt' => $ultimoEpoch > 0 ? date('d/m/Y H:i', $ultimoEpoch) : 'Pendiente',
        'proximoRespaldo'   => $proximoEpoch > 0 ? date('d/m/Y H:i', $proximoEpoch) : 'Inmediato',
        'archivoReciente'   => $lista[0]['archivo'] ?? '',
        'unidades'          => detectarUnidadesAlmacenamiento(),
        'respaldos'         => $lista
    ];
}

/**
 * El siguiente bloque atiende la ejecución por consola (CLI) empleada por tareas programadas
 * de Windows o por el lanzador local del servidor.
 */
if (PHP_SAPI === 'cli') {
    $pdoCli = obtenerConexionPDO();
    $argumentos = $argv ?? [];
    if (in_array('--forzar', $argumentos, true)) {
        $info = generarRespaldoSQL($pdoCli);
        echo json_encode(['exito' => true, 'accion' => 'respaldo_forzado', 'detalle' => $info], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        $nuevo = verificarRespaldoMensualAutomatico($pdoCli);
        echo json_encode([
            'exito'  => true,
            'accion' => $nuevo ? 'respaldo_programado_creado' : 'respaldo_programado_vigente',
            'estado' => construirResumenEstadoRespaldos()
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
    exit;
}

/**
 * El siguiente bloque exige autenticación JWT válida con rol administrativo u operario.
 */
requerirRol(['admin', 'operario']);
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/**
 * El siguiente bloque procesa las solicitudes GET para descargar un archivo SQL específico
 * (desde la unidad USB activa o desde la carpeta local) o consultar la configuración vigente.
 */
if ($metodo === 'GET') {
    if (!empty($_GET['descargar'])) {
        $solicitado = basename((string)$_GET['descargar']);
        if (!preg_match('/^marybet_db_[0-9a-z_]+\.sql$/i', $solicitado)) {
            responderJSON(['exito' => false, 'mensaje' => 'Nombre de respaldo no válido.'], 400);
        }

        $rutaEncontrada = '';
        foreach (listarRespaldosDisponibles() as $item) {
            if ($item['archivo'] === $solicitado) {
                $candidata = rtrim($item['ubicacion'], '\\/') . DIRECTORY_SEPARATOR . $solicitado;
                if (is_file($candidata)) {
                    $rutaEncontrada = $candidata;
                    break;
                }
            }
        }

        if ($rutaEncontrada === '') {
            responderJSON(['exito' => false, 'mensaje' => 'El archivo de respaldo solicitado no se encuentra disponible.'], 404);
        }

        header('Content-Type: application/sql; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $solicitado . '"');
        header('Content-Length: ' . (string)filesize($rutaEncontrada));
        readfile($rutaEncontrada);
        exit;
    }

    verificarRespaldoMensualAutomatico($pdo);
    responderJSON(construirResumenEstadoRespaldos());
}

/**
 * El siguiente bloque procesa las solicitudes POST para modificar el período automático,
 * cambiar la unidad USB o carpeta de destino, abrir el explorador nativo en el PC o respaldar ahora.
 */
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $accion = (string)($entrada['accion'] ?? '');

    if ($accion === 'guardar_config_respaldo') {
        $cfg = leerConfigRespaldos();
        $cantidad = max(1, min(365, (int)($entrada['cadaCantidad'] ?? 1)));
        $unidad = strtolower(trim((string)($entrada['unidadTiempo'] ?? 'meses')));
        if (!in_array($unidad, UNIDADES_RESPALDO_VALIDAS, true)) {
            $unidad = 'meses';
        }

        $rutaPropuesta = trim((string)($entrada['rutaPersonalizada'] ?? $entrada['rutaDestino'] ?? ''));
        $valRuta = validarRutaDestinoRespaldo($rutaPropuesta);
        if (!$valRuta['valida']) {
            responderJSON(['exito' => false, 'mensaje' => $valRuta['mensaje']], 400);
        }

        $cfg['activo'] = isset($entrada['activo']) ? (bool)$entrada['activo'] : true;
        $cfg['cadaCantidad'] = $cantidad;
        $cfg['unidadTiempo'] = $unidad;
        $cfg['rutaDestino'] = $valRuta['ruta'];
        guardarConfigRespaldos($cfg);

        $resEstado = construirResumenEstadoRespaldos();
        $resEstado['mensaje'] = 'Configuración guardada: respaldo ' . mb_strtolower($resEstado['frecuenciaTexto'], 'UTF-8') . '.';
        responderJSON($resEstado);
    }

    if ($accion === 'explorar_carpeta_pc') {
        if (PHP_OS_FAMILY !== 'Windows' || !function_exists('shell_exec')) {
            responderJSON([
                'exito'   => false,
                'mensaje' => 'Selecciona una unidad de la lista o escribe la ruta manualmente.'
            ]);
        }

        // El siguiente comando abre el cuadro nativo de selección de carpetas en el computador servidor Windows.
        $ps = 'powershell -NoProfile -Sta -Command "Add-Type -AssemblyName System.Windows.Forms; $f = New-Object System.Windows.Forms.FolderBrowserDialog; $f.Description = \'Selecciona la carpeta o unidad USB para guardar los respaldos de Confecciones Marybet\'; $f.ShowNewFolderButton = $true; $top = New-Object System.Windows.Forms.Form; $top.TopMost = $true; if ($f.ShowDialog($top) -eq \'OK\') { Write-Output $f.SelectedPath }"';
        $seleccionada = trim((string)@shell_exec($ps));

        if ($seleccionada === '') {
            responderJSON([
                'exito'     => false,
                'cancelado' => true,
                'mensaje'   => 'No se seleccionó ninguna carpeta en el computador.'
            ]);
        }

        responderJSON([
            'exito'           => true,
            'rutaSeleccionada'=> $seleccionada,
            'mensaje'         => 'Carpeta seleccionada correctamente.'
        ]);
    }

    if ($accion === 'generar_respaldo_ahora') {
        $nombre = 'marybet_db_manual_' . date('Y_m_d_His') . '.sql';
        $creado = generarRespaldoSQL($pdo, $nombre);
        $resEstado = construirResumenEstadoRespaldos();
        $resEstado['creado'] = $creado;
        $resEstado['mensaje'] = $creado['enContingencia']
            ? $creado['mensajeEstado']
            : ('Respaldo guardado en: ' . $creado['rutaCompleta']);
        responderJSON($resEstado);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción de respaldo no reconocida.'], 400);
}
