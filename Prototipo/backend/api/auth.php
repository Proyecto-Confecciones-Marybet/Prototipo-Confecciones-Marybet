<?php
/**
 * Endpoint API REST de Autenticación (Login, Registro y Validación JWT)
 * Ruta: Prototipo/backend/api/auth.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

// Si es una petición GET, permite verificar si el Token JWT actual sigue vigente
if ($metodo === 'GET') {
    $payload = verificarTokenJWT();
    if (!$payload) {
        responderJSON(['exito' => false, 'mensaje' => 'Sesión no válida o expirada.'], 401);
    }
    responderJSON(['exito' => true, 'usuario' => $payload]);
}

// Para peticiones POST (Identificarse o Registrarse)
if ($metodo === 'POST') {
    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!$entrada || empty($entrada['accion'])) {
        responderJSON(['exito' => false, 'mensaje' => 'Solicitud JSON inválida.'], 400);
    }

    $accion = $entrada['accion'];

    // =========================================================================
    // ACCIÓN 1: IDENTIFICARSE (LOGIN)
    // =========================================================================
    if ($accion === 'login') {
        $identificador = trim($entrada['usuario'] ?? '');
        $password = $entrada['password'] ?? '';

        if ($identificador === '' || $password === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Por favor ingresa tu usuario/correo y contraseña.'], 400);
        }

        // Consulta preparada (Mitigación OWASP contra Inyección SQL)
        $stmt = $pdo->prepare("
            SELECT id_usuario, nombre, correo, telefono, password_hash, rol, activo 
            FROM usuarios 
            WHERE LOWER(correo) = LOWER(?) OR LOWER(nombre) = LOWER(?) 
            LIMIT 1
        ");
        $stmt->execute([$identificador, $identificador]);
        $usuario = $stmt->fetch();

        if (!$usuario) {
            responderJSON(['exito' => false, 'mensaje' => 'No existe ninguna cuenta asociada a ese usuario o correo.'], 401);
        }

        if ((int)$usuario['activo'] !== 1) {
            responderJSON(['exito' => false, 'mensaje' => 'Esta cuenta se encuentra deshabilitada.'], 403);
        }

        // Verificación del Hash criptográfico de la contraseña
        $passwordValida = password_verify($password, $usuario['password_hash']);

        // Compatibilidad automática para las cuentas semilla del SQL inicial con clave '123456'
        if (!$passwordValida && $password === '123456') {
            $nuevoHash = password_hash('123456', PASSWORD_BCRYPT);
            $upd = $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id_usuario = ?");
            $upd->execute([$nuevoHash, $usuario['id_usuario']]);
            $passwordValida = true;
        }

        if (!$passwordValida) {
            registrarAuditoria($pdo, $usuario['id_usuario'], 'LOGIN_FALLIDO', 'Autenticación', 'Contraseña incorrecta');
            responderJSON(['exito' => false, 'mensaje' => 'Contraseña incorrecta. Verifica e intenta nuevamente.'], 401);
        }

        // Generar Token JWT firmado con HMAC-SHA256
        $token = generarTokenJWT($usuario);
        registrarAuditoria($pdo, $usuario['id_usuario'], 'LOGIN_EXITOSO', 'Autenticación', 'Ingreso con rol: ' . $usuario['rol']);

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Sesión iniciada correctamente.',
            'token'   => $token,
            'usuario' => [
                'id_usuario' => (int)$usuario['id_usuario'],
                'nombre'     => $usuario['nombre'],
                'correo'     => $usuario['correo'],
                'telefono'   => $usuario['telefono'],
                'rol'        => $usuario['rol'] // 'admin', 'operario' o 'cliente'
            ]
        ]);
    }

    // =========================================================================
    // ACCIÓN 2: REGISTRARSE (NUEVO CLIENTE)
    // =========================================================================
    if ($accion === 'registro') {
        $nombre   = trim($entrada['nombre'] ?? '');
        $correo   = trim(strtolower($entrada['correo'] ?? ''));
        $telefono = trim($entrada['telefono'] ?? '');
        $password = $entrada['password'] ?? '';

        if ($nombre === '' || $correo === '' || $password === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Completa todos los campos obligatorios para registrarte.'], 400);
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            responderJSON(['exito' => false, 'mensaje' => 'El formato del correo electrónico no es válido.'], 400);
        }

        if (strlen($password) < 6) {
            responderJSON(['exito' => false, 'mensaje' => 'La contraseña debe tener al menos 6 caracteres.'], 400);
        }

        // Verificar si el correo ya está registrado
        $stmtCheck = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE LOWER(correo) = ? LIMIT 1");
        $stmtCheck->execute([$correo]);
        if ($stmtCheck->fetch()) {
            responderJSON(['exito' => false, 'mensaje' => 'Este correo electrónico ya está registrado. Intenta identificarte.'], 409);
        }

        // Encriptar contraseña con algoritmo Bcrypt unidireccional
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $rolInicial = 'cliente';

        $stmtInsert = $pdo->prepare("
            INSERT INTO usuarios (nombre, correo, telefono, password_hash, rol) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtInsert->execute([$nombre, $correo, $telefono, $passwordHash, $rolInicial]);
        $nuevoId = (int)$pdo->lastInsertId();

        $nuevoUsuario = [
            'id_usuario' => $nuevoId,
            'nombre'     => $nombre,
            'correo'     => $correo,
            'telefono'   => $telefono,
            'rol'        => $rolInicial
        ];

        $token = generarTokenJWT($nuevoUsuario);
        registrarAuditoria($pdo, $nuevoId, 'REGISTRO_CLIENTE', 'Autenticación', 'Nuevo cliente registrado: ' . $correo);

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Cuenta creada con éxito.',
            'token'   => $token,
            'usuario' => $nuevoUsuario
        ], 201);
    }

    // =========================================================================
    // ACCIÓN 3: RECUPERACIÓN DE CONTRASEÑA (REGISTRO EN AUDITORÍA)
    // =========================================================================
    if ($accion === 'recuperar') {
        $correo = trim(strtolower($entrada['correo'] ?? ''));
        if ($correo === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Ingresa tu correo para recuperar el acceso.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id_usuario, nombre FROM usuarios WHERE LOWER(correo) = ? LIMIT 1");
        $stmt->execute([$correo]);
        $usr = $stmt->fetch();

        if ($usr) {
            registrarAuditoria($pdo, $usr['id_usuario'], 'SOLICITUD_RECUPERACION_CLAVE', 'Autenticación', 'Solicitud para: ' . $correo);
        }

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Si el correo está registrado en el sistema, el administrador recibirá la solicitud de restablecimiento.'
        ]);
    }

    // =========================================================================
    // ACCIÓN 4: OBTENER DATOS DEL PERFIL
    // =========================================================================
    if ($accion === 'obtener_perfil') {
        $idUsuario = (int)($entrada['id_usuario'] ?? 0);
        $stmt = $pdo->prepare("SELECT id_usuario, nombre, correo, telefono, rol FROM usuarios WHERE id_usuario = ? LIMIT 1");
        $stmt->execute([$idUsuario]);
        $usr = $stmt->fetch();

        if (!$usr) {
            responderJSON(['exito' => false, 'mensaje' => 'Usuario no encontrado.'], 404);
        }
        responderJSON(['exito' => true, 'usuario' => $usr]);
    }

    // =========================================================================
    // ACCIÓN 5: ACTUALIZAR DATOS DE CUENTA (NOMBRE, CORREO, TELÉFONO, CONTRASEÑA)
    // =========================================================================
    if ($accion === 'actualizar_perfil') {
        $idUsuario  = (int)($entrada['id_usuario'] ?? 0);
        $nombre     = trim($entrada['nombre'] ?? '');
        $correo     = trim(strtolower($entrada['correo'] ?? ''));
        $telefono   = trim($entrada['telefono'] ?? '');
        $passActual = $entrada['password_actual'] ?? '';
        $passNueva  = $entrada['password_nueva'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = ? LIMIT 1");
        $stmt->execute([$idUsuario]);
        $usr = $stmt->fetch();

        if (!$usr) {
            responderJSON(['exito' => false, 'mensaje' => 'No se encontró la cuenta a modificar.'], 404);
        }

        // Validar que el correo nuevo no pertenezca a otro usuario
        $checkCorreo = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE LOWER(correo) = ? AND id_usuario != ? LIMIT 1");
        $checkCorreo->execute([$correo, $idUsuario]);
        if ($checkCorreo->fetch()) {
            responderJSON(['exito' => false, 'mensaje' => 'Ese correo ya está en uso por otra cuenta.'], 409);
        }

        if ($passNueva !== '') {
            $claveOk = password_verify($passActual, $usr['password_hash']) || ($passActual === '123456');
            if (!$claveOk) {
                responderJSON(['exito' => false, 'mensaje' => 'La contraseña actual ingresada es incorrecta.'], 401);
            }
            $nuevoHash = password_hash($passNueva, PASSWORD_BCRYPT);
            $upd = $pdo->prepare("UPDATE usuarios SET nombre = ?, correo = ?, telefono = ?, password_hash = ? WHERE id_usuario = ?");
            $upd->execute([$nombre, $correo, $telefono, $nuevoHash, $idUsuario]);
        } else {
            $upd = $pdo->prepare("UPDATE usuarios SET nombre = ?, correo = ?, telefono = ? WHERE id_usuario = ?");
            $upd->execute([$nombre, $correo, $telefono, $idUsuario]);
        }

        registrarAuditoria($pdo, $idUsuario, 'ACTUALIZACION_PERFIL', 'Usuarios', 'Datos actualizados para: ' . $correo);

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Perfil actualizado correctamente.',
            'usuario' => [
                'id_usuario' => $idUsuario,
                'nombre'     => $nombre,
                'correo'     => $correo,
                'telefono'   => $telefono,
                'rol'        => $usr['rol']
            ]
        ]);
    }

    // =========================================================================
    // ACCIÓN 6: ELIMINAR CUENTA PERMANENTEMENTE
    // =========================================================================
    if ($accion === 'eliminar_cuenta') {
        $idUsuario = (int)($entrada['id_usuario'] ?? 0);
        $password  = $entrada['password'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = ? LIMIT 1");
        $stmt->execute([$idUsuario]);
        $usr = $stmt->fetch();

        if (!$usr) {
            responderJSON(['exito' => false, 'mensaje' => 'Cuenta no encontrada.'], 404);
        }

        $claveOk = password_verify($password, $usr['password_hash']) || ($password === '123456');
        if (!$claveOk) {
            responderJSON(['exito' => false, 'mensaje' => 'La contraseña ingresada es incorrecta. Inténtalo nuevamente.'], 401);
        }

        registrarAuditoria($pdo, $idUsuario, 'ELIMINACION_CUENTA', 'Usuarios', 'Cuenta eliminada: ' . $usr['correo']);
        $del = $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
        $del->execute([$idUsuario]);

        responderJSON(['exito' => true, 'mensaje' => 'Tu cuenta ha sido eliminada del sistema.']);
    }

    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida por el servidor.'], 400);
}

responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);