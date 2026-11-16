<?php
/**
 * Helper nativo para Tokens JWT (JSON Web Token) y Registro de Auditoría
 * No requiere instalar Composer ni librerías externas en XAMPP
 */

define('JWT_SECRET_KEY', 'Marybet_Taller_LaCalera_ClaveSecreta_2026!');

function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

function generarTokenJWT($usuario) {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'id_usuario' => $usuario['id_usuario'],
        'nombre'     => $usuario['nombre'],
        'correo'     => $usuario['correo'],
        'rol'        => $usuario['rol'],
        'iat'        => time(),
        'exp'        => time() + (60 * 60 * 12) // Expira en 12 horas (jornada del taller)
    ]);

    $base64Header = base64UrlEncode($header);
    $base64Payload = base64UrlEncode($payload);
    $firma = hash_hmac('sha256', $base64Header . "." . $base64Payload, JWT_SECRET_KEY, true);
    $base64Firma = base64UrlEncode($firma);

    return $base64Header . "." . $base64Payload . "." . $base64Firma;
}

function verificarTokenJWT() {
    $headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
    $authHeader = $headers['Authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
        return null;
    }

    $partes = explode('.', $matches[1]);
    if (count($partes) !== 3) return null;

    list($header64, $payload64, $firmaRecibida) = $partes;
    $firmaCalculada = base64UrlEncode(hash_hmac('sha256', $header64 . "." . $payload64, JWT_SECRET_KEY, true));

    if (!hash_equals($firmaCalculada, $firmaRecibida)) return null;

    $payload = json_decode(base64UrlDecode($payload64), true);
    if (!$payload || (isset($payload['exp']) && $payload['exp'] < time())) {
        return null;
    }

    return $payload;
}

function registrarAuditoria($pdo, $idUsuario, $accion, $modulo, $detalle = '') {
    $stmt = $pdo->prepare("INSERT INTO registro_auditoria (id_usuario, accion, modulo, detalle, ip_origen) VALUES (?, ?, ?, ?, ?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $stmt->execute([$idUsuario, $accion, $modulo, $detalle, $ip]);
}