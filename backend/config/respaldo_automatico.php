<?php
/**
 * Motor de Respaldo Mensual Automático de Base de Datos Relacional MySQL.
 *
 * El presente módulo genera copias íntegras de seguridad en formato SQL de todas las tablas
 * y registros de la base de datos activa en XAMPP, garantizando de manera automática al menos
 * un respaldo completo por cada mes calendario sin requerir intervención manual.
 *
 * Ruta: Prototipo/backend/config/respaldo_automatico.php
 */

/**
 * La siguiente función retorna la ruta absoluta hacia el directorio protegido donde se
 * almacenan las copias de seguridad de la base de datos, creándolo si aún no existe.
 *
 * @return string Ruta absoluta del directorio de respaldos.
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
 * La siguiente función construye y almacena en disco un archivo SQL completo con la estructura
 * DDL y los datos DML de todas las tablas existentes en la base de datos conectada.
 *
 * @param PDO    $pdo              Conexión PDO activa hacia MySQL.
 * @param string $nombreEspecifico Nombre opcional de archivo; por omisión usa el período mensual YYYY_MM.
 * @return array Metadatos del respaldo generado (archivo, ruta, fecha y tamaño).
 */
function generarRespaldoSQL(PDO $pdo, string $nombreEspecifico = ''): array {
    $dir = obtenerDirectorioRespaldos();
    $periodoActual = date('Y_m');
    $nombreArchivo = $nombreEspecifico !== ''
        ? $nombreEspecifico
        : ('marybet_db_' . $periodoActual . '.sql');

    $rutaFinal = $dir . DIRECTORY_SEPARATOR . $nombreArchivo;
    $rutaTemporal = $rutaFinal . '.tmp';

    // El siguiente bloque construye el encabezado técnico del volcado SQL asegurando compatibilidad UTF-8 e integridad referencial.
    $fechaLegible = date('Y-m-d H:i:s');
    $sql = "-- ==========================================================================\n";
    $sql .= "-- Respaldo Automático de Base de Datos - Confecciones Marybet\n";
    $sql .= "-- Base de datos: " . DB_NAME . "\n";
    $sql .= "-- Fecha de generación: {$fechaLegible}\n";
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

    // El siguiente bloque escribe el archivo de forma atómica y depura respaldos antiguos superando los 24 meses de retención.
    @file_put_contents($rutaTemporal, $sql, LOCK_EX);
    if (is_file($rutaTemporal)) {
        @rename($rutaTemporal, $rutaFinal);
    }

    $archivosExistentes = glob($dir . DIRECTORY_SEPARATOR . 'marybet_db_*.sql') ?: [];
    if (count($archivosExistentes) > 24) {
        usort($archivosExistentes, static function (string $a, string $b): int {
            return (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
        });
        foreach (array_slice($archivosExistentes, 24) as $antiguo) {
            @unlink($antiguo);
        }
    }

    $tamanoBytes = is_file($rutaFinal) ? (int)filesize($rutaFinal) : 0;
    return [
        'archivo'     => $nombreArchivo,
        'periodo'     => $periodoActual,
        'fecha'       => $fechaLegible,
        'tamanoBytes' => $tamanoBytes,
        'tamanoKb'    => round($tamanoBytes / 1024, 2)
    ];
}

/**
 * La siguiente función comprueba de manera ligera si ya existe la copia de seguridad
 * correspondiente al mes en curso y, en caso contrario, ejecuta el respaldo automáticamente.
 *
 * @param PDO $pdo Instancia activa de conexión PDO.
 * @return array|null Metadatos si se acaba de crear el respaldo mensual, o null si ya existía.
 */
function verificarRespaldoMensualAutomatico(PDO $pdo): ?array {
    try {
        $dir = obtenerDirectorioRespaldos();
        $nombreMensual = 'marybet_db_' . date('Y_m') . '.sql';
        $rutaMensual = $dir . DIRECTORY_SEPARATOR . $nombreMensual;

        if (!is_file($rutaMensual) || (int)@filesize($rutaMensual) < 120) {
            return generarRespaldoSQL($pdo, $nombreMensual);
        }
    } catch (Throwable $e) {
        error_log('[Marybet Respaldo Automatico] ' . $e->getMessage());
    }
    return null;
}

/**
 * La siguiente función lista todas las copias de seguridad disponibles en el directorio
 * protegido ordenadas desde la más reciente hacia la más antigua.
 *
 * @return array Colección descriptiva de respaldos almacenados.
 */
function listarRespaldosDisponibles(): array {
    $dir = obtenerDirectorioRespaldos();
    $archivos = glob($dir . DIRECTORY_SEPARATOR . 'marybet_db_*.sql') ?: [];
    usort($archivos, static function (string $a, string $b): int {
        return (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
    });

    $lista = [];
    foreach ($archivos as $ruta) {
        $bytes = (int)@filesize($ruta);
        $mtime = (int)@filemtime($ruta);
        $nombre = basename($ruta);
        $lista[] = [
            'archivo'     => $nombre,
            'esMensual'   => (bool)preg_match('/^marybet_db_\d{4}_\d{2}\.sql$/', $nombre),
            'fecha'       => $mtime > 0 ? date('d/m/Y H:i', $mtime) : '',
            'tamanoBytes' => $bytes,
            'tamanoKb'    => round($bytes / 1024, 2)
        ];
    }
    return $lista;
}
