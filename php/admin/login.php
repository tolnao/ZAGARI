<?php

$carpetaPadre = dirname(__DIR__);
$rutaConexion = $carpetaPadre . '/php/conexion.php';

if (!is_file($rutaConexion)) {
    $rutaConexion = $carpetaPadre . '/conexion.php';
}

require_once $rutaConexion;

ini_set('session.use_strict_mode', '1');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);

session_start();
header('Cache-Control: no-store');

$error = '';
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        exit('Recarga la página e inténtalo de nuevo.');
    }

    if (isset($_POST['salir'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php', true, 303);
        exit;
    }

    $usuario = $_POST['usuario'] ?? '';
    $contrasena = $_POST['contrasena'] ?? '';
    $error = 'Usuario o contraseña incorrectos.';

    if (is_string($usuario) && is_string($contrasena)
        && strlen($usuario) <= 50 && strlen($contrasena) <= 72) {
        try {
            $conexion = conectarBaseDatos();

            $consulta = $conexion->prepare(
                'SELECT id, usuario, contrasena_hash
                 FROM administradores
                 WHERE usuario = ?'
            );

            $usuario = trim($usuario);
            $consulta->bind_param('s', $usuario);
            $consulta->execute();

            $admin = $consulta->get_result()->fetch_assoc();

            if ($admin && password_verify($contrasena, $admin['contrasena_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_usuario'] = $admin['usuario'];
                $_SESSION['csrf'] = bin2hex(random_bytes(32));

                header('Location: login.php', true, 303);
                exit;
            }
        } catch (mysqli_sql_exception $excepcion) {
            error_log($excepcion->getMessage());
            $error = 'No se pudo consultar la base de datos. Revisa que MySQL esté encendido.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administración | ZAGARI</title>
</head>
<body>
    <main>
        <h1>Administración de ZAGARI</h1>

        <?php if (isset($_SESSION['admin_id'])): ?>
            <p>
                Sesión iniciada como
                <strong><?= htmlspecialchars($_SESSION['admin_usuario'], ENT_QUOTES, 'UTF-8') ?></strong>.
            </p>

            <p><a href="productos.php">Administrar productos</a></p>

            <form method="post">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <button type="submit" name="salir" value="1">Cerrar sesión</button>
            </form>
        <?php else: ?>
            <?php if ($error !== ''): ?>
                <p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

                <p>
                    <label for="usuario">Usuario</label>
                    <input id="usuario" name="usuario" autocomplete="username"
                           maxlength="50" required>
                </p>

                <p>
                    <label for="contrasena">Contraseña</label>
                    <input id="contrasena" name="contrasena" type="password"
                           autocomplete="current-password" maxlength="72" required>
                </p>

                <button type="submit">Iniciar sesión</button>
            </form>
        <?php endif; ?>

        <p><a href="../catalogo.html">Volver al catálogo</a></p>
    </main>
</body>
</html>