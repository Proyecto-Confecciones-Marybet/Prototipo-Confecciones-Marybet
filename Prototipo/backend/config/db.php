<?php
/**
 * Conexión centralizada a MySQL mediante PDO (Prevención de Inyección SQL - OWASP)
 * Entorno Local XAMPP - Confecciones Marybet
 */

// Cabeceras estándar para API REST en JSON
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

// Responder rápido a preflight requests (OPTIONS) del navegador
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'marybet_db');
define('DB_USER', 'root'); // Usuario por defecto en XAMPP
define('DB_PASS', '');     // Contraseña vacía por defecto en XAMPP

function obtenerConexionPDO() {
    try {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $opciones = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // Consultas preparadas reales
        ];
        return new PDO($dsn, DB_USER, DB_PASS, $opciones);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "exito" => false,
            "mensaje" => "Error de conexión a la base de datos local MySQL (Verifica que MySQL esté iniciado en XAMPP).",
            "detalle" => $e->getMessage()
        ]);
        exit;
    }
}

function responderJSON($datos, $codigoHttp = 200) {
    http_response_code($codigoHttp);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}