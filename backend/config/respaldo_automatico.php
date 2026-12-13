<?php
/**
 * Motor de Respaldo Automático Configurable de Base de Datos Relacional MySQL.
 *
 * El presente módulo administra la generación automática y bajo demanda de copias íntegras
 * en formato SQL de la base de datos activa en XAMPP, permitiendo configurar libremente el
 * intervalo de ejecución (horas, días, semanas, meses o años) así como el directorio de destino
 * personalizado, incluyendo unidades extraíbles USB conectadas al computador del taller.
 *
 * Ruta: Prototipo/backend/config/respaldo_automatico.php
 */

/**
 * La siguiente constante define las unidades temporales admitidas por el programador de respaldos.
 */
const UNIDADES_RESPALDO_VALIDAS = ['horas', 'dias', 'semanas', 'meses', 'anos'];

/**
 * La siguiente función retorna la ruta absoluta del directorio interno protegido del sistema,
 * empleado para almacenar configuraciones y copias locales por omisión o contingencia.
 *
 * @return string Ruta absoluta del directorio base interno de respaldos.
 */
function obtenerDirectorioRespaldos(): string {
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents(
            $htaccess,
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n"
        );
    }
    return $dir;
}

/**
 * La siguiente función obtiene la ruta del archivo JSON donde se persiste la programación
 * y carpeta de destino seleccionada por los administradores del taller.
 *
 * @return string Ruta absoluta del archivo de configuración de respaldos.
 */
function obtenerRutaConfigRespaldos(): string {
    return obtenerDirectorioRespaldos() . DIRECTORY_SEPARATOR . 'config_respaldos.json';
}

/**
 * La siguiente función lee la configuración vigente de periodicidad y destino de respaldos,
 * aplicando valores predeterminados seguros (cada 1 mes en la carpeta local protegida).
 *
 * @return array Estructura asociativa con la configuración activa.
 */
function leerConfigRespaldos(): array {
    $dirInterno = obtenerDirectorioRespaldos();
    $predeterminado = [
        'activo'                => true,
        'cadaCantidad'          => 1,
        'unidadTiempo'          => 'meses',
        'rutaDestino'           => $dirInterno,
        'ultimoRespaldoEpoch'   => 0,
        'ultimoArchivo'         => '',
        'ultimaRutaGuardada'    => ''
    ];

    $archivoCfg = obtenerRutaConfigRespaldos();
    if (!is_file($archivoCfg)) {
        return $predeterminado;
    }

    $leido = json_decode((string)@file_get_contents($archivoCfg), true);
    if (!is_array($leido)) {
        return $predeterminado;
    }

    $cfg = array_merge($predeterminado, $leido);
    $cfg['cadaCantidad'] = max(1, min(365, (int)$cfg['cadaCantidad']));
    if (!in_array($cfg['unidadTiempo'], UNIDADES_RESPALDO_VALIDAS, true)) {
        $cfg['unidadTiempo'] = 'meses';
    }
    $cfg['rutaDestino'] = trim((string)$cfg['rutaDestino']) !== ''
        ? trim((string)$cfg['rutaDestino'])
        : $dirInterno;

    return $cfg;
}

/**
 * La siguiente función almacena de manera atómica la configuración de respaldos en disco.
 *
 * @param array $config Arreglo asociativo con las preferencias actualizadas.
 * @return void
 */
function guardarConfigRespaldos(array $config): void {
    @file_put_contents(
        obtenerRutaConfigRespaldos(),
        json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * La siguiente función valida que una ruta de carpeta personalizada o unidad USB sea segura,
 * impidiendo escrituras accidentales sobre directorios críticos del sistema operativo.
 *
 * @param string $ruta Ruta de directorio propuesta por el usuario.
 * @return array Resultado de validación con bandera 'valida', ruta normalizada y mensaje.
 */
function validarRutaDestinoRespaldo(string $ruta): array {
    $limpia = trim(str_replace(['"', "'", "\0"], '', $ruta));
    if ($limpia === '') {
        return [
            'valida'  => true,
            'ruta'    => obtenerDirectorioRespaldos(),
            'mensaje' => 'Se utilizará la carpeta protegida predeterminada del proyecto.'
        ];
    }

    if (PHP_OS_FAMILY === 'Windows') {
        $limpia = str_replace('/', '\\', $limpia);
        if (strlen($limpia) > 3) {
            $limpia = rtrim($limpia, '\\');
        }
        if (!preg_match('/^[A-Za-z]:\\\\/', $limpia)) {
            return [
                'valida'  => false,
                'ruta'    => '',
                'mensaje' => 'Ingresa una ruta válida con letra de unidad (por ejemplo: E:\\Respaldos_Marybet).'
            ];
        }
        if (preg_match('/^[A-Za-z]:\\\\(Windows|Program Files|Program Files \(x86\)|ProgramData)(\\\\|$)/i', $limpia)) {
            return [
                'valida'  => false,
                'ruta'    => '',
                'mensaje' => 'Por seguridad no se permite guardar respaldos en carpetas internas de Windows.'
            ];
        }
    }

    return [
        'valida'  => true,
        'ruta'    => $limpia,
        'mensaje' => 'Ruta válida.'
    ];
}

/**
 * La siguiente función determina el directorio efectivo donde se escribirá el archivo SQL,
 * verificando si la unidad USB o carpeta elegida está conectada y recurriendo al directorio
 * local de contingencia cuando la unidad extraíble se encuentra desconectada temporalmente.
 *
 * @param string $rutaPreferida Ruta configurada por el administrador.
 * @return array Directorio efectivo, indicador de contingencia y descripción de estado.
 */
function resolverDirectorioDestinoActivo(string $rutaPreferida): array {
    $dirInterno = obtenerDirectorioRespaldos();
    $validacion = validarRutaDestinoRespaldo($rutaPreferida);
    if (!$validacion['valida'] || $validacion['ruta'] === $dirInterno) {
        return [
            'directorio'   => $dirInterno,
            'enContingencia' => false,
            'mensajeEstado'=> 'Carpeta local protegida del sistema'
        ];
    }

    $objetivo = $validacion['ruta'];
    if (PHP_OS_FAMILY === 'Windows' && preg_match('/^([A-Za-z]:\\\\)/', $objetivo, $mRaiz)) {
        $raizUnidad = $mRaiz[1];
        if (!is_dir($raizUnidad)) {
            return [
                'directorio'     => $dirInterno,
                'enContingencia' => true,
                'mensajeEstado'  => "La unidad {$raizUnidad} no está conectada en este momento; se respaldó temporalmente en la carpeta local segura."
            ];
        }
    }

    if (!is_dir($objetivo)) {
        @mkdir($objetivo, 0775, true);
    }

    if (is_dir($objetivo) && is_writable($objetivo)) {
        return [
            'directorio'     => $objetivo,
            'enContingencia' => false,
            'mensajeEstado'  => 'Guardando en ubicación personalizada: ' . $objetivo
        ];
    }

    return [
        'directorio'     => $dirInterno,
        'enContingencia' => true,
        'mensajeEstado'  => 'No fue posible escribir en la ruta seleccionada; se guardó en la carpeta local de contingencia.'
    ];
}

/**
 * La siguiente función calcula la marca de tiempo UNIX exacta en que corresponde ejecutar
 * el próximo respaldo automático a partir de la última copia y el intervalo configurado.
 *
 * @param int    $ultimoEpoch  Marca UNIX del último respaldo exitoso.
 * @param int    $cadaCantidad Número de unidades de espera (>= 1).
 * @param string $unidadTiempo Unidad temporal ('horas', 'dias', 'semanas', 'meses', 'anos').
 * @return int Marca UNIX programada para la siguiente ejecución.
 */
function calcularSiguienteRespaldoEpoch(int $ultimoEpoch, int $cadaCantidad, string $unidadTiempo): int {
    if ($ultimoEpoch <= 0) {
        return 0;
    }
    $cant = max(1, $cadaCantidad);
    $mapaModificador = [
        'horas'   => "+{$cant} hours",
        'dias'    => "+{$cant} days",
        'semanas' => "+{$cant} weeks",
        'meses'   => "+{$cant} months",
        'anos'    => "+{$cant} years"
    ];
    $expresion = $mapaModificador[$unidadTiempo] ?? "+1 months";
    try {
        $dt = (new DateTimeImmutable('@' . $ultimoEpoch))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        return $dt->modify($expresion)->getTimestamp();
    } catch (Throwable $e) {
        return $ultimoEpoch + ($cant * 86400 * 30);
    }
}

/**
 * La siguiente función detecta las unidades de almacenamiento montadas en el servidor Windows
 * (discos locales y memorias USB extraíbles) para ofrecerlas como destinos rápidos de respaldo.
 *
 * @return array Colección de unidades disponibles con letra, etiqueta, tipo y ruta sugerida.
 */
function detectarUnidadesAlmacenamiento(): array {
    $unidades = [
        [
            'etiqueta'     => 'Carpeta Protegida del Sistema (Por defecto)',
            'tipo'         => 'interno',
            'rutaSugerida' => obtenerDirectorioRespaldos(),
            'libreGb'      => round(((float)@disk_free_space(obtenerDirectorioRespaldos())) / 1073741824, 2)
        ]
    ];

    if (PHP_OS_FAMILY === 'Windows') {
        $detectadasPs = false;
        if (function_exists('shell_exec')) {
            $cmd = 'powershell -NoProfile -Command "Get-CimInstance Win32_LogicalDisk | Where-Object { $_.DriveType -in 2,3 } | Select-Object DeviceID,DriveType,VolumeName,FreeSpace | ConvertTo-Json -Compress"';
            $jsonRaw = @shell_exec($cmd);
            if (is_string($jsonRaw) && trim($jsonRaw) !== '') {
                $parsed = json_decode(trim($jsonRaw), true);
                if (is_array($parsed)) {
                    $filas = isset($parsed['DeviceID']) ? [$parsed] : $parsed;
                    foreach ($filas as $d) {
                        $letra = trim((string)($d['DeviceID'] ?? ''));
                        if ($letra === '') continue;
                        $esUsb = ((int)($d['DriveType'] ?? 3)) === 2;
                        $vol = trim((string)($d['VolumeName'] ?? ''));
                        $libre = round(((float)($d['FreeSpace'] ?? 0)) / 1073741824, 2);
                        $tipoTxt = $esUsb ? 'Memoria USB Extraíble' : 'Disco Local';
                        $nombreVol = $vol !== '' ? "{$vol} ({$letra})" : $letra;
                        $unidades[] = [
                            'etiqueta'     => "{$tipoTxt} - {$nombreVol} ({$libre} GB libres)",
                            'tipo'         => $esUsb ? 'usb' : 'disco',
                            'rutaSugerida' => $letra . '\\Respaldos_Marybet',
                            'libreGb'      => $libre
                        ];
                        $detectadasPs = true;
                    }
                }
            }
        }

        if (!$detectadasPs) {
            foreach (range('C', 'Z') as $letraChar) {
                $raiz = $letraChar . ':\\';
                if (@is_dir($raiz)) {
                    $libre = round(((float)@disk_free_space($raiz)) / 1073741824, 2);
                    $unidades[] = [
                        'etiqueta'     => "Unidad {$letraChar}: ({$libre} GB libres)",
                        'tipo'         => $letraChar === 'C' ? 'disco' : 'usb',
                        'rutaSugerida' => $raiz . 'Respaldos_Marybet',
                        'libreGb'      => $libre
                    ];
                }
            }
        }
    }

    return $unidades;
}

/**
 * La siguiente función construye y almacena en el directorio activo un volcado SQL completo
 * con la estructura DDL y los datos DML de todas las tablas existentes en MySQL.
 *
 * @param PDO    $pdo              Conexión PDO activa hacia MySQL.
 * @param string $nombreEspecifico Nombre opcional del archivo .sql.
 * @return array Metadatos del respaldo generado (archivo, ruta, fecha, tamaño y destino).
 */
function generarRespaldoSQL(PDO $pdo, string $nombreEspecifico = ''): array {
    $cfg = leerConfigRespaldos();
    $resolucion = resolverDirectorioDestinoActivo($cfg['rutaDestino']);
    $dir = $resolucion['directorio'];

    $marcaTiempo = date('Y_m_d_His');
    $nombreArchivo = $nombreEspecifico !== ''
        ? basename($nombreEspecifico)
        : ('marybet_db_auto_' . $marcaTiempo . '.sql');

    $rutaFinal = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $nombreArchivo;
    $rutaTemporal = $rutaFinal . '.tmp';

    // El siguiente bloque construye el encabezado técnico del volcado SQL asegurando compatibilidad UTF-8 e integridad referencial.
    $fechaLegible = date('Y-m-d H:i:s');
    $sql = "-- ==========================================================================\n";
    $sql .= "-- Respaldo Automático de Base de Datos - Confecciones Marybet\n";
    $sql .= "-- Base de datos: " . DB_NAME . "\n";
    $sql .= "-- Fecha de generación: {$fechaLegible}\n";
    $sql .= "-- Intervalo configurado: cada {$cfg['cadaCantidad']} {$cfg['unidadTiempo']}\n";
    $sql .= "-- ==========================================================================\n\n";
    $sql .= "SET NAMES utf8mb4;\n";
    $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n";
    $sql .= "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n";

    // El siguiente ciclo recorre todas las tablas del esquema actual para exportar su definición e inserciones.
    $tablas = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tablas as $tabla) {
        $tablaEsc = '`' . str_replace('`', '``', (string)$tabla) . '`';
        $filaCreate = $pdo->query("SHOW CREATE TABLE {$tablaEsc}")->fetch(PDO::FETCH_NUM);
        $ddlCreate = $filaCreate[1] ?? '';

        $sql .= "-- --------------------------------------------------------------------------\n";
        $sql .= "-- Estructura y registros de la tabla {$tablaEsc}\n";
        $sql .= "-- --------------------------------------------------------------------------\n";
        $sql .= "DROP TABLE IF EXISTS {$tablaEsc};\n";
        if ($ddlCreate !== '') {
            $sql .= $ddlCreate . ";\n\n";
        }

        $stmtFilas = $pdo->query("SELECT * FROM {$tablaEsc}");
        while ($fila = $stmtFilas->fetch(PDO::FETCH_ASSOC)) {
            $columnas = [];
            $valores = [];
            foreach ($fila as $col => $val) {
                $columnas[] = '`' . str_replace('`', '``', (string)$col) . '`';
                if ($val === null) {
                    $valores[] = 'NULL';
                } elseif (is_int($val) || is_float($val)) {
                    $valores[] = (string)$val;
                } else {
                    $valores[] = $pdo->quote((string)$val);
                }
            }
            $sql .= "INSERT INTO {$tablaEsc} (" . implode(', ', $columnas) . ") VALUES (" . implode(', ', $valores) . ");\n";
        }
        $sql .= "\n";
    }

    $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    // El siguiente bloque escribe el archivo de forma atómica y conserva hasta las 30 copias más recientes en el directorio.
    @file_put_contents($rutaTemporal, $sql, LOCK_EX);
    if (is_file($rutaTemporal)) {
        @rename($rutaTemporal, $rutaFinal);
    }

    $patronBusqueda = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . 'marybet_db_*.sql';
    $archivosExistentes = glob($patronBusqueda) ?: [];
    if (count($archivosExistentes) > 30) {
        usort($archivosExistentes, static function (string $a, string $b): int {
            return (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
        });
        foreach (array_slice($archivosExistentes, 30) as $antiguo) {
            @unlink($antiguo);
        }
    }

    $ahora = time();
    $cfg['ultimoRespaldoEpoch'] = $ahora;
    $cfg['ultimoArchivo'] = $nombreArchivo;
    $cfg['ultimaRutaGuardada'] = $rutaFinal;
    guardarConfigRespaldos($cfg);

    $tamanoBytes = is_file($rutaFinal) ? (int)filesize($rutaFinal) : 0;
    return [
        'archivo'        => $nombreArchivo,
        'directorio'     => $dir,
        'rutaCompleta'   => $rutaFinal,
        'enContingencia' => $resolucion['enContingencia'],
        'mensajeEstado'  => $resolucion['mensajeEstado'],
        'fecha'          => $fechaLegible,
        'tamanoBytes'    => $tamanoBytes,
        'tamanoKb'       => round($tamanoBytes / 1024, 2)
    ];
}

/**
 * La siguiente función evalúa de manera ligera en cada apertura de sesión si se ha cumplido
 * el período configurado (horas, días, semanas, meses o años) y ejecuta el respaldo automático.
 * Se conserva el nombre de función para compatibilidad directa con db.php.
 *
 * @param PDO $pdo Instancia activa de conexión PDO.
 * @return array|null Metadatos si se generó una nueva copia automática, o null si aún está vigente.
 */
function verificarRespaldoMensualAutomatico(PDO $pdo): ?array {
    try {
        $cfg = leerConfigRespaldos();
        if (empty($cfg['activo'])) {
            return null;
        }

        $ultimoEpoch = (int)($cfg['ultimoRespaldoEpoch'] ?? 0);

        // Si aún no hay marca registrada pero ya existe un archivo previo, se inicializa a partir del más reciente.
        if ($ultimoEpoch <= 0) {
            $existentes = listarRespaldosDisponibles();
            if (!empty($existentes) && !empty($existentes[0]['mtime'])) {
                $ultimoEpoch = (int)$existentes[0]['mtime'];
                $cfg['ultimoRespaldoEpoch'] = $ultimoEpoch;
                $cfg['ultimoArchivo'] = $existentes[0]['archivo'];
                guardarConfigRespaldos($cfg);
            }
        }

        $siguienteEpoch = calcularSiguienteRespaldoEpoch(
            $ultimoEpoch,
            (int)$cfg['cadaCantidad'],
            (string)$cfg['unidadTiempo']
        );

        if ($ultimoEpoch <= 0 || time() >= $siguienteEpoch) {
            return generarRespaldoSQL($pdo);
        }
    } catch (Throwable $e) {
        error_log('[Marybet Respaldo Automatico] ' . $e->getMessage());
    }
    return null;
}

/**
 * La siguiente función lista las copias de seguridad disponibles tanto en la carpeta o unidad USB
 * seleccionada como en el directorio interno de respaldos, ordenadas por antigüedad descendente.
 *
 * @return array Colección descriptiva de respaldos almacenados.
 */
function listarRespaldosDisponibles(): array {
    $cfg = leerConfigRespaldos();
    $directorios = [obtenerDirectorioRespaldos()];
    $resDestino = resolverDirectorioDestinoActivo($cfg['rutaDestino']);
    if (!in_array($resDestino['directorio'], $directorios, true)) {
        array_unshift($directorios, $resDestino['directorio']);
    }

    $rutasUnicas = [];
    foreach ($directorios as $dir) {
        $hallados = glob(rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . 'marybet_db_*.sql') ?: [];
        foreach ($hallados as $r) {
            $claveReal = realpath($r) ?: $r;
            $rutasUnicas[$claveReal] = $r;
        }
    }

    $archivos = array_values($rutasUnicas);
    usort($archivos, static function (string $a, string $b): int {
        return (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
    });

    $lista = [];
    foreach ($archivos as $ruta) {
        $bytes = (int)@filesize($ruta);
        $mtime = (int)@filemtime($ruta);
        $nombre = basename($ruta);
        $carpetaPadre = dirname($ruta);
        $lista[] = [
            'archivo'     => $nombre,
            'ubicacion'   => $carpetaPadre,
            'mtime'       => $mtime,
            'fecha'       => $mtime > 0 ? date('d/m/Y H:i', $mtime) : '',
            'tamanoBytes' => $bytes,
            'tamanoKb'    => round($bytes / 1024, 2)
        ];
    }
    return $lista;
}
