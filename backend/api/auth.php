<?php
/**
 * Endpoint API REST de Autenticación, Registro de Usuarios y Gestión de Perfil Propio.
 *
 * El presente controlador gestiona la verificación de sesiones activas mediante JWT,
 * el inicio de sesión seguro con hash criptográfico Bcrypt, el alta de cuentas de clientes,
 * el registro auditado de solicitudes de recuperación de acceso y la administración
 * protegida de los datos personales del titular autenticado.
 *
 * Ruta: Prototipo/backend/api/auth.php
 */

/**
 * El siguiente bloque establece directivas HTTP de inhibición de almacenamiento en caché
 * para resguardar la confidencialidad de los tokens y datos de sesión transmitidos.
 */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/**
 * El siguiente conjunto de instrucciones carga las dependencias de conexión PDO y utilidades JWT.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt_helper.php';

/**
 * La siguiente constante define el valor hash criptográfico predefinido en los registros iniciales
 * de demostración, empleado exclusivamente para su transición controlada hacia Bcrypt estándar.
 */
const HASH_SEMILLA_LEGACY = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

/**
 * La siguiente función verifica la contraseña suministrada contra el hash Bcrypt almacenado
 * y ejecuta, cuando corresponde a registros iniciales de demostración, la actualización
 * criptográfica automática de la credencial en la base de datos.
 *
 * @param PDO    $pdo               Instancia activa de conexión a la base de datos.
 * @param array  $usuario           Registro asociativo del usuario recuperado desde MySQL.
 * @param string $passwordIngresada Contraseña en texto plano recibida en la petición de acceso.
 * @return bool Verdadero si la credencial es válida; falso en caso contrario.
 */
function verificarYMigrarPassword(PDO $pdo, array $usuario, string $passwordIngresada): bool {
    $hashGuardado = (string)($usuario['password_hash'] ?? '');

    // El siguiente bloque evalúa la correspondencia criptográfica directa mediante el verificador nativo de PHP.
    if ($hashGuardado !== '' && password_verify($passwordIngresada, $hashGuardado)) {
        return true;
    }

    // Esta sección comprueba en tiempo constante si el registro inicial carece de prefijo de algoritmo de hash.
    $esTextoPlanoCoincidente = !str_starts_with($hashGuardado, '$2y$')
        && !str_starts_with($hashGuardado, '$2a$')
        && !str_starts_with($hashGuardado, '$2b$')
        && !str_starts_with($hashGuardado, '$argon2')
        && $hashGuardado !== ''
        && hash_equals($hashGuardado, $passwordIngresada);

    // El siguiente bloque verifica si el registro corresponde al hash inicial de demostración con su clave asociada.
    $esSemillaLegacy = hash_equals(HASH_SEMILLA_LEGACY, $hashGuardado)
        && hash_equals('123456', $passwordIngresada);

    // Si se cumple alguna condición de transición inicial, este bloque genera y persiste un nuevo hash Bcrypt.
    if ($esTextoPlanoCoincidente || $esSemillaLegacy) {
        $nuevoHash = password_hash($passwordIngresada, PASSWORD_BCRYPT);
        $upd = $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id_usuario = ?");
        $upd->execute([$nuevoHash, (int)$usuario['id_usuario']]);
        return true;
    }

    return false;
}

/**
 * El siguiente bloque inicializa la conexión a la base de datos relacional y determina el método HTTP invocado.
 */
$pdo = obtenerConexionPDO();
$metodo = $_SERVER['REQUEST_METHOD'];

/**
 * Esta sección procesa las solicitudes HTTP GET destinadas a validar en tiempo real la vigencia
 * del token JWT y el estado activo de la cuenta del usuario frente a la base de datos MySQL.
 */
if ($metodo === 'GET') {
    $payload = verificarTokenJWT();
    if (!$payload) {
        limpiarCookieSesionJWT();
        responderJSON(['exito' => false, 'mensaje' => 'Sesión no válida o expirada.'], 401);
    }

    // El siguiente conjunto de instrucciones consulta los atributos vigentes de la cuenta asociada al token.
    $stmt = $pdo->prepare("
        SELECT id_usuario, nombre, correo, telefono, rol, activo
        FROM usuarios
        WHERE id_usuario = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$payload['id_usuario']]);
    $usr = $stmt->fetch();

    if (!$usr || (int)$usr['activo'] !== 1) {
        limpiarCookieSesionJWT();
        responderJSON(['exito' => false, 'mensaje' => 'Cuenta inactiva o inexistente.'], 401);
    }

    // Bloque: Sincronización automática de cookie HttpOnly cuando la sesión activa proviene de cabecera Bearer
    if (empty($_COOKIE[JWT_COOKIE_NAME])) {
        $cabeceraAuth = obtenerHeaderAuthorization();
        if (preg_match('/^Bearer\s+(\S+)$/i', $cabeceraAuth, $coincidenciaToken)) {
            establecerCookieSesionJWT($coincidenciaToken[1]);
        }
    }

    responderJSON([
        'exito'   => true,
        'usuario' => [
            'id_usuario' => (int)$usr['id_usuario'],
            'nombre'     => $usr['nombre'],
            'correo'     => $usr['correo'],
            'telefono'   => $usr['telefono'] ?? '',
            'rol'        => $usr['rol'],
        ]
    ]);
}

/**
 * Esta sección procesa las solicitudes HTTP POST que encapsulan operaciones de autenticación,
 * registro de clientes, solicitud de restablecimiento de clave y administración del perfil autenticado.
 */
if ($metodo === 'POST') {
    // El siguiente bloque decodifica el cuerpo JSON de la petición y verifica la existencia del parámetro de acción.
    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!is_array($entrada) || empty($entrada['accion'])) {
        responderJSON(['exito' => false, 'mensaje' => 'Solicitud JSON inválida.'], 400);
    }

    $accion = $entrada['accion'];

    // Bloque: Cierre de sesión en servidor mediante invalidación de la cookie HttpOnly
    if ($accion === 'logout') {
        limpiarCookieSesionJWT();
        responderJSON([
            'exito'   => true,
            'mensaje' => 'Sesión cerrada correctamente.'
        ]);
    }

    /**
     * Esta subsección ejecuta el proceso de autenticación de usuarios mediante correo electrónico o nombre,
     * validando credenciales con Bcrypt, registrando auditoría y emitiendo el token JWT correspondiente.
     */
    if ($accion === 'login') {
        $identificador = trim((string)($entrada['usuario'] ?? ''));
        $password = (string)($entrada['password'] ?? '');

        if ($identificador === '' || $password === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Por favor ingresa tu usuario/correo y contraseña.'], 400);
        }

        // El siguiente conjunto de instrucciones busca la cuenta mediante consulta preparada insensible a mayúsculas.
        $stmt = $pdo->prepare("
            SELECT id_usuario, nombre, correo, telefono, password_hash, rol, activo
            FROM usuarios
            WHERE LOWER(correo) = LOWER(?) OR LOWER(nombre) = LOWER(?)
            LIMIT 1
        ");
        $stmt->execute([$identificador, $identificador]);
        $usuario = $stmt->fetch();

        if (!$usuario) {
            responderJSON(['exito' => false, 'campo' => 'usuario', 'mensaje' => 'No existe ninguna cuenta asociada a ese usuario o correo.'], 401);
        }

        if ((int)$usuario['activo'] !== 1) {
            responderJSON(['exito' => false, 'mensaje' => 'Esta cuenta se encuentra deshabilitada.'], 403);
        }

        // El siguiente bloque verifica la contraseña suministrada y registra en auditoría cualquier intento fallido.
        if (!verificarYMigrarPassword($pdo, $usuario, $password)) {
            registrarAuditoria($pdo, (int)$usuario['id_usuario'], 'LOGIN_FALLIDO', 'Autenticación', 'Contraseña incorrecta');
            responderJSON(['exito' => false, 'campo' => 'password', 'mensaje' => 'Contraseña incorrecta. Verifica e intenta nuevamente.'], 401);
        }

        // Esta sección genera el token de sesión JWT, emite la cookie HttpOnly y documenta el acceso exitoso.
        $token = generarTokenJWT($usuario);
        establecerCookieSesionJWT($token);
        registrarAuditoria($pdo, (int)$usuario['id_usuario'], 'LOGIN_EXITOSO', 'Autenticación', 'Ingreso con rol: ' . $usuario['rol']);

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Sesión iniciada correctamente.',
            'token'   => $token,
            'usuario' => [
                'id_usuario' => (int)$usuario['id_usuario'],
                'nombre'     => $usuario['nombre'],
                'correo'     => $usuario['correo'],
                'telefono'   => $usuario['telefono'] ?? '',
                'rol'        => $usuario['rol']
            ]
        ]);
    }

    /**
     * Esta subsección procesa el registro de nuevas cuentas con perfil de cliente, aplicando validaciones
     * de formato, verificación de unicidad de correo electrónico y almacenamiento seguro mediante Bcrypt.
     */
    if ($accion === 'registro') {
        $nombre   = trim((string)($entrada['nombre'] ?? ''));
        $correo   = trim(strtolower((string)($entrada['correo'] ?? '')));
        $telefono = trim((string)($entrada['telefono'] ?? ''));
        $password = (string)($entrada['password'] ?? '');

        // El siguiente conjunto de bloques valida la completitud y consistencia sintáctica de los campos recibidos.
        if ($nombre === '' || $correo === '' || $password === '') {
            responderJSON(['exito' => false, 'mensaje' => 'Completa todos los campos obligatorios para registrarte.'], 400);
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            responderJSON(['exito' => false, 'mensaje' => 'El formato del correo electrónico no es válido.'], 400);
        }

        if (strlen($password) < 6) {
            responderJSON(['exito' => false, 'mensaje' => 'La contraseña debe tener al menos 6 caracteres.'], 400);
        }

        // Esta sección comprueba que el correo electrónico no se encuentre previamente registrado en el sistema.
        $stmtCheck = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE LOWER(correo) = ? LIMIT 1");
        $stmtCheck->execute([$correo]);
        if ($stmtCheck->fetch()) {
            responderJSON(['exito' => false, 'mensaje' => 'Este correo electrónico ya está registrado. Intenta identificarte.'], 409);
        }

        // El siguiente bloque aplica el hash criptográfico Bcrypt e inserta el nuevo registro con rol de cliente.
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
        establecerCookieSesionJWT($token);
        registrarAuditoria($pdo, $nuevoId, 'REGISTRO_CLIENTE', 'Autenticación', 'Nuevo cliente registrado: ' . $correo);

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Cuenta creada con éxito.',
            'token'   => $token,
            'usuario' => $nuevoUsuario
        ], 201);
    }

    /**
     * Esta subsección gestiona las solicitudes de recuperación de contraseña, registrando el evento
     * en auditoría cuando la cuenta existe y retornando una respuesta uniforme para evitar enumeración de usuarios.
     */
    if ($accion === 'recuperar') {
        $correo = trim(strtolower((string)($entrada['correo'] ?? '')));
        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            responderJSON(['exito' => false, 'mensaje' => 'Ingresa un correo electrónico válido para recuperar el acceso.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE LOWER(correo) = ? LIMIT 1");
        $stmt->execute([$correo]);
        $usr = $stmt->fetch();

        if ($usr) {
            registrarAuditoria($pdo, (int)$usr['id_usuario'], 'SOLICITUD_RECUPERACION_CLAVE', 'Autenticación', 'Solicitud para: ' . $correo);
        }

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Si el correo está registrado en el sistema, el administrador recibirá la solicitud de restablecimiento.'
        ]);
    }

    /**
     * Esta subsección recupera la información del perfil perteneciente exclusivamente al usuario
     * autenticado en el token JWT, previniendo vulnerabilidades de referencia directa insegura a objetos (IDOR).
     */
    if ($accion === 'obtener_perfil') {
        $payload = requerirAutenticacion();
        $idUsuario = (int)$payload['id_usuario'];

        $stmt = $pdo->prepare("SELECT id_usuario, nombre, correo, telefono, rol FROM usuarios WHERE id_usuario = ? AND activo = 1 LIMIT 1");
        $stmt->execute([$idUsuario]);
        $usr = $stmt->fetch();

        if (!$usr) {
            responderJSON(['exito' => false, 'mensaje' => 'Usuario no encontrado.'], 404);
        }
        responderJSON(['exito' => true, 'usuario' => $usr]);
    }

    /**
     * Esta subsección actualiza los datos de contacto y, de manera opcional, la contraseña de la cuenta
     * perteneciente al titular del token JWT, exigiendo verificación de la clave vigente antes de su cambio.
     */
    if ($accion === 'actualizar_perfil') {
        $payload    = requerirAutenticacion();
        $idUsuario  = (int)$payload['id_usuario'];
        $nombre     = trim((string)($entrada['nombre'] ?? ''));
        $correo     = trim(strtolower((string)($entrada['correo'] ?? '')));
        $telefono   = trim((string)($entrada['telefono'] ?? ''));
        $passActual = (string)($entrada['password_actual'] ?? '');
        $passNueva  = (string)($entrada['password_nueva'] ?? '');

        if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            responderJSON(['exito' => false, 'mensaje' => 'Ingresa un nombre y correo electrónico válidos.'], 400);
        }

        // El siguiente bloque verifica la existencia y vigencia activa de la cuenta a modificar.
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = ? AND activo = 1 LIMIT 1");
        $stmt->execute([$idUsuario]);
        $usr = $stmt->fetch();

        if (!$usr) {
            responderJSON(['exito' => false, 'mensaje' => 'No se encontró la cuenta a modificar.'], 404);
        }

        // Esta sección comprueba que el nuevo correo electrónico no colisione con el de otro usuario distinto.
        $checkCorreo = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE LOWER(correo) = ? AND id_usuario != ? LIMIT 1");
        $checkCorreo->execute([$correo, $idUsuario]);
        if ($checkCorreo->fetch()) {
            responderJSON(['exito' => false, 'mensaje' => 'Ese correo ya está en uso por otra cuenta.'], 409);
        }

        // El siguiente bloque distingue entre una actualización con rotación de contraseña y una actualización únicamente de metadatos.
        if ($passNueva !== '') {
            if (strlen($passNueva) < 6) {
                responderJSON(['exito' => false, 'mensaje' => 'La nueva contraseña debe tener al menos 6 caracteres.'], 400);
            }
            if (!verificarYMigrarPassword($pdo, $usr, $passActual)) {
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

        // Esta sección emite un token JWT renovado que refleja los atributos actualizados del usuario.
        $usuarioActualizado = [
            'id_usuario' => $idUsuario,
            'nombre'     => $nombre,
            'correo'     => $correo,
            'telefono'   => $telefono,
            'rol'        => $usr['rol']
        ];

        $tokenRenovado = generarTokenJWT($usuarioActualizado);
        establecerCookieSesionJWT($tokenRenovado);

        responderJSON([
            'exito'   => true,
            'mensaje' => 'Perfil actualizado correctamente.',
            'token'   => $tokenRenovado,
            'usuario' => $usuarioActualizado
        ]);
    }

    /**
     * Esta subsección ejecuta la baja definitiva de la cuenta propia del usuario autenticado,
     * condicionada a la confirmación explícita de su contraseña vigente.
     */
    if ($accion === 'eliminar_cuenta') {
        $payload   = requerirAutenticacion();
        $idUsuario = (int)$payload['id_usuario'];
        $password  = (string)($entrada['password'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = ? AND activo = 1 LIMIT 1");
        $stmt->execute([$idUsuario]);
        $usr = $stmt->fetch();

        if (!$usr) {
            responderJSON(['exito' => false, 'mensaje' => 'Cuenta no encontrada.'], 404);
        }

        if (!verificarYMigrarPassword($pdo, $usr, $password)) {
            responderJSON(['exito' => false, 'mensaje' => 'La contraseña ingresada es incorrecta. Inténtalo nuevamente.'], 401);
        }

        registrarAuditoria($pdo, $idUsuario, 'ELIMINACION_CUENTA', 'Usuarios', 'Cuenta eliminada: ' . $usr['correo']);
        $del = $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
        $del->execute([$idUsuario]);
        limpiarCookieSesionJWT();

        responderJSON(['exito' => true, 'mensaje' => 'Tu cuenta ha sido eliminada del sistema.']);
    }

    // El siguiente bloque responde con error HTTP 400 cuando el identificador de acción no coincide con las operaciones definidas.
    responderJSON(['exito' => false, 'mensaje' => 'Acción no reconocida por el servidor.'], 400);
}

/**
 * La siguiente instrucción rechaza cualquier solicitud realizada mediante métodos HTTP distintos de GET o POST.
 */
responderJSON(['exito' => false, 'mensaje' => 'Método HTTP no permitido.'], 405);
