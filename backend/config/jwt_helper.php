<?php
/**
 * Módulo Criptográfico de Autenticación JWT, Autorización Basada en Roles (RBAC) y Auditoría.
 *
 * El presente archivo implementa de forma nativa la codificación Base64URL, la emisión y verificación
 * de JSON Web Tokens firmados mediante HMAC-SHA256, las guardias de control de acceso según perfil
 * de usuario y el registro centralizado de eventos de trazabilidad en la base de datos.
 *
 * Ruta: Prototipo/backend/config/jwt_helper.php
 */

/**
 * La siguiente constante define la clave criptográfica simétrica empleada para firmar y verificar
 * la integridad de los tokens JWT, priorizando su obtención desde variables de entorno del sistema.
 */
define('JWT_SECRET_KEY', getenv('MARYBET_JWT_SECRET') ?: 'Marybet_Taller_LaCalera_ClaveSecreta_2026!');

/**
 * La siguiente constante define el nombre de la cookie HttpOnly empleada para validar el acceso
 * directo del navegador a las vistas administrativas protegidas en el servidor Apache/PHP.
 */
define('JWT_COOKIE_NAME', 'marybet_jwt');

/**
 * La siguiente función emite una cookie de sesión HttpOnly firmada con el token JWT vigente,
 * impidiendo su lectura mediante scripts maliciosos (XSS) y habilitando la verificación en servidor.
 *
 * @param string $token Token JWT firmado con HMAC-SHA256.
 * @return void
 */
function establecerCookieSesionJWT(string $token): void {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    setcookie(JWT_COOKIE_NAME, $token, [
        'expires'  => time() + (60 * 60 * 12),
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * La siguiente función invalida inmediatamente la cookie HttpOnly de sesión en el navegador cliente.
 *
 * @return void
 */
function limpiarCookieSesionJWT(): void {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    setcookie(JWT_COOKIE_NAME, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * La siguiente función codifica una secuencia de bytes al formato Base64URL conforme al estándar RFC 7515,
 * reemplazando los caracteres reservados de transporte y suprimiendo los signos de relleno finales.
 *
 * @param string $data Cadena de entrada pendiente de codificación.
 * @return string Cadena codificada en formato Base64URL.
 */
function base64UrlEncode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * La siguiente función decodifica una cadena en formato Base64URL restituyendo previamente
 * la longitud múltiplo de cuatro mediante caracteres de relleno estándar.
 *
 * @param string $data Cadena codificada en formato Base64URL.
 * @return string Contenido original decodificado.
 */
function base64UrlDecode(string $data): string {
    // El siguiente bloque calcula y añade el relleno requerido por el decodificador Base64.
    $resto = strlen($data) % 4;
    if ($resto > 0) {
        $data .= str_repeat('=', 4 - $resto);
    }
    return (string)base64_decode(strtr($data, '-_', '+/'));
}

/**
 * La siguiente función genera un token JWT firmado digitalmente mediante el algoritmo HMAC-SHA256,
 * incorporando los metadatos de identidad del usuario autenticado y un periodo de vigencia de doce horas.
 *
 * @param array $usuario Arreglo asociativo con los datos de identificación y rol del usuario.
 * @return string Token JWT estructurado en tres segmentos separados por punto.
 */
function generarTokenJWT(array $usuario): string {
    // El siguiente conjunto de instrucciones define el encabezado criptográfico y la carga útil del token.
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'id_usuario' => (int)$usuario['id_usuario'],
        'nombre'     => $usuario['nombre'],
        'correo'     => $usuario['correo'],
        'rol'        => $usuario['rol'],
        'iat'        => time(),
        'exp'        => time() + (60 * 60 * 12)
    ]);

    // Esta sección codifica los segmentos y calcula la firma criptográfica HMAC-SHA256.
    $base64Header = base64UrlEncode($header);
    $base64Payload = base64UrlEncode($payload);
    $firma = hash_hmac('sha256', $base64Header . "." . $base64Payload, JWT_SECRET_KEY, true);
    $base64Firma = base64UrlEncode($firma);

    return $base64Header . "." . $base64Payload . "." . $base64Firma;
}

/**
 * La siguiente función recupera el contenido de la cabecera HTTP Authorization inspeccionando
 * las distintas fuentes provistas por el servidor web Apache o el entorno de ejecución PHP.
 *
 * @return string Contenido limpio de la cabecera de autorización o cadena vacía si no se encuentra presente.
 */
function obtenerHeaderAuthorization(): string {
    // El siguiente bloque consulta las cabeceras nativas de Apache normalizadas a minúsculas.
    if (function_exists('apache_request_headers')) {
        $headers = array_change_key_case(apache_request_headers(), CASE_LOWER);
        if (!empty($headers['authorization'])) {
            return trim($headers['authorization']);
        }
    }

    // Esta sección evalúa las variables superglobales alternativas expuestas por el servidor HTTP.
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return trim($_SERVER['HTTP_AUTHORIZATION']);
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }
    return '';
}

/**
 * La siguiente función verifica la validez sintáctica, el algoritmo declarado, la firma criptográfica
 * en tiempo constante y la vigencia temporal del token Bearer suministrado en la petición HTTP.
 *
 * @return array|null Arreglo asociativo con la carga útil del token válido, o null ante cualquier inconsistencia.
 */
function verificarTokenJWT(): ?array {
    // Bloque: Extracción del token JWT desde cabecera Authorization Bearer o cookie HttpOnly de respaldo
    $tokenCrudo = '';
    $authHeader = obtenerHeaderAuthorization();
    if (preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches)) {
        $tokenCrudo = $matches[1];
    } elseif (!empty($_COOKIE[JWT_COOKIE_NAME]) && is_string($_COOKIE[JWT_COOKIE_NAME])) {
        $tokenCrudo = trim($_COOKIE[JWT_COOKIE_NAME]);
    }

    if ($tokenCrudo === '') {
        return null;
    }

    // Esta sección comprueba que la estructura del token contenga exactamente tres segmentos.
    $partes = explode('.', $tokenCrudo);
    if (count($partes) !== 3) {
        return null;
    }

    [$header64, $payload64, $firmaRecibida] = $partes;

    // El siguiente bloque verifica de manera estricta el algoritmo HS256 para prevenir ataques de degradación algorítmica.
    $header = json_decode(base64UrlDecode($header64), true);
    if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
        return null;
    }

    // Esta sección recalcula la firma HMAC-SHA256 y la compara en tiempo constante frente a la firma recibida.
    $firmaCalculada = base64UrlEncode(hash_hmac('sha256', $header64 . "." . $payload64, JWT_SECRET_KEY, true));
    if (!hash_equals($firmaCalculada, $firmaRecibida)) {
        return null;
    }

    // El siguiente bloque decodifica la carga útil y comprueba la presencia del identificador de usuario y la vigencia temporal.
    $payload = json_decode(base64UrlDecode($payload64), true);
    if (!is_array($payload) || empty($payload['id_usuario']) || !isset($payload['exp']) || (int)$payload['exp'] < time()) {
        return null;
    }

    return $payload;
}

/**
 * La siguiente función exige una sesión JWT válida para continuar la ejecución del endpoint;
 * en caso de ausencia o expiración del token, detiene el procesamiento con código HTTP 401.
 *
 * @return array Carga útil verificada del usuario autenticado.
 */
function requerirAutenticacion(): array {
    $payload = verificarTokenJWT();
    if (!$payload) {
        responderJSON([
            'exito'   => false,
            'mensaje' => 'Autenticación requerida. Inicia sesión para continuar.'
        ], 401);
    }
    return $payload;
}

/**
 * La siguiente función valida que el usuario autenticado posea uno de los roles explícitamente autorizados
 * bajo el modelo de control de acceso basado en roles (RBAC), emitiendo un código HTTP 403 ante permisos insuficientes.
 *
 * @param array $rolesPermitidos Lista de identificadores de rol autorizados para ejecutar la operación.
 * @return array Carga útil verificada del usuario autorizado.
 */
function requerirRol(array $rolesPermitidos): array {
    $payload = requerirAutenticacion();
    $rol = $payload['rol'] ?? '';
    if (!in_array($rol, $rolesPermitidos, true)) {
        responderJSON([
            'exito'   => false,
            'mensaje' => 'Acceso denegado. No tienes permisos suficientes para esta operación.'
        ], 403);
    }
    return $payload;
}

/**
 * La siguiente función inserta un registro de trazabilidad operativa y de seguridad en la tabla
 * de auditoría del sistema mediante sentencia SQL preparada, capturando la dirección IP de origen.
 *
 * @param PDO      $pdo       Instancia activa de conexión a la base de datos.
 * @param int|null $idUsuario Identificador del usuario ejecutor o null si no aplica sesión previa.
 * @param string   $accion    Código descriptivo de la operación realizada.
 * @param string   $modulo    Nombre funcional del módulo del sistema donde ocurre el evento.
 * @param string   $detalle   Información complementaria asociada a la transacción auditada.
 * @return void
 */
function registrarAuditoria(PDO $pdo, ?int $idUsuario, string $accion, string $modulo, string $detalle = ''): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO registro_auditoria (id_usuario, accion, modulo, detalle, ip_origen) VALUES (?, ?, ?, ?, ?)");
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt->execute([$idUsuario, $accion, $modulo, $detalle, $ip]);
    } catch (Exception $e) {
        error_log("[Marybet Auditoria Error] " . $e->getMessage());
    }
}
