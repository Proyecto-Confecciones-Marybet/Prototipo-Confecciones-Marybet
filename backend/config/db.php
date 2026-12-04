<?php
/**
 * Módulo de Configuración y Conexión Centralizada a Base de Datos Relacional.
 *
 * El presente archivo establece las políticas de seguridad en cabeceras HTTP,
 * regula el acceso de origen cruzado (CORS), define los parámetros de conexión
 * al servidor MySQL y provee funciones auxiliares para la instanciación de PDO
 * bajo lineamientos de prevención de inyección SQL (OWASP) y emisión de respuestas JSON.
 *
 * Ruta: Prototipo/backend/config/db.php
 */

/**
 * El siguiente bloque establece las cabeceras de seguridad HTTP orientadas a mitigar
 * ataques de inferencia de tipos MIME, incrustación no autorizada en marcos externos
 * y exposición indebida de cabeceras de referencia, fijando además la salida en JSON UTF-8.
 */
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Content-Type: application/json; charset=UTF-8");

/**
 * Esta sección procesa la política de intercambio de recursos de origen cruzado (CORS),
 * validando mediante expresión regular que el origen solicitante pertenezca exclusivamente
 * al entorno de ejecución local o a segmentos autorizados de la red de área local privada.
 */
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origen !== '' && preg_match('#^https?://(localhost|127\.0\.0\.1|192\.168\.\d{1,3}\.\d{1,3}|10\.\d{1,3}\.\d{1,3}\.\d{1,3}|172\.(1[6-9]|2\d|3[0-1])\.\d{1,3}\.\d{1,3}|[a-z0-9\-]+(\.local)?)(:\d+)?$#i', $origen)) {
    header("Access-Control-Allow-Origin: " . $origen);
    header("Vary: Origin");
}
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/**
 * El siguiente bloque intercepta las solicitudes preliminares de verificación (preflight)
 * emitidas bajo el método HTTP OPTIONS y finaliza la ejecución con estado HTTP 200.
 */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/**
 * La siguiente constante define la dirección de red del servidor gestor de base de datos MySQL.
 */
define('DB_HOST', '127.0.0.1');

/**
 * La siguiente constante especifica el identificador del esquema relacional del sistema.
 */
define('DB_NAME', 'marybet_db');

/**
 * La siguiente constante establece el nombre de usuario empleado para autenticar la conexión a MySQL.
 */
define('DB_USER', 'root');

/**
 * La siguiente constante establece la credencial de acceso asociada al usuario de base de datos en entorno local.
 */
define('DB_PASS', '');

/**
 * La siguiente función instancia y retorna un objeto de conexión PDO hacia MySQL,
 * configurando el reporte de errores mediante excepciones, la extracción asociativa de filas
 * y la desactivación de consultas emuladas para garantizar sentencias preparadas nativas.
 *
 * @return PDO Instancia activa de conexión a la base de datos relacional.
 */
function obtenerConexionPDO(): PDO {
    try {
        // El siguiente conjunto de instrucciones construye la cadena de origen de datos (DSN) y las opciones del controlador PDO.
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $opciones = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);

        // El siguiente bloque verifica de manera silenciosa que exista el respaldo automático del mes en curso.
        $rutaMotorRespaldo = __DIR__ . '/respaldo_automatico.php';
        if (is_file($rutaMotorRespaldo)) {
            require_once $rutaMotorRespaldo;
            if (function_exists('verificarRespaldoMensualAutomatico')) {
                verificarRespaldoMensualAutomatico($pdo);
            }
        }

        return $pdo;
    } catch (PDOException $e) {
        // Esta sección registra el fallo técnico en la bitácora del servidor y retorna un mensaje controlado con estado HTTP 500.
        error_log("[Marybet DB Error] " . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            "exito"   => false,
            "mensaje" => "Error de conexión a la base de datos local MySQL. Verifica que MySQL esté iniciado en XAMPP."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/**
 * La siguiente función serializa un arreglo asociativo en formato JSON sin escape de caracteres Unicode,
 * asigna el código de estado HTTP indicado y finaliza de manera inmediata la ejecución del script.
 *
 * @param array $datos      Estructura asociativa con la carga de respuesta hacia el cliente.
 * @param int   $codigoHttp Código numérico de estado HTTP (200 por omisión).
 * @return void
 */
function responderJSON(array $datos, int $codigoHttp = 200): void {
    http_response_code($codigoHttp);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}
