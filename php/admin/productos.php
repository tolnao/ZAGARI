<?php

$carpetaPadre = dirname(__DIR__);
$enPhp = basename($carpetaPadre) === 'php';
$raizProyecto = $enPhp ? dirname($carpetaPadre) : $carpetaPadre;

require_once $raizProyecto . '/php/conexion.php';

ini_set('session.use_strict_mode', '1');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);

session_start();
header('Cache-Control: no-store');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function escapar(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

$categorias = [
    'bolsas' => 'Bolsas',
    'carteras' => 'Carteras',
    'belleza' => 'Cuidado y belleza'
];

$campos = ['slug', 'nombre', 'descripcion', 'categoria', 'imagen'];
$producto = array_fill_keys($campos, '');
$error = '';
$editando = isset($_GET['editar']);

$id = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);

if ($editando && !$id) {
    http_response_code(400);
    exit('Identificador de producto inválido.');
}

try {
    $conexion = conectarBaseDatos();

    if ($editando) {
        $buscar = $conexion->prepare(
            'SELECT slug, nombre, descripcion, categoria, imagen
             FROM productos WHERE id = ?'
        );
        $buscar->bind_param('i', $id);
        $buscar->execute();

        $registro = $buscar->get_result()->fetch_assoc();

        if ($registro === null) {
            http_response_code(404);
            exit('Producto no encontrado.');
        }

        foreach ($campos as $campo) {
            $producto[$campo] = (string) ($registro[$campo] ?? '');
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            http_response_code(403);
            exit('Recarga la página e inténtalo de nuevo.');
        }

        if (isset($_POST['eliminar_id'])) {
            $idEliminar = filter_input(INPUT_POST, 'eliminar_id', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1]
            ]);

            if (!$idEliminar) {
                http_response_code(400);
                exit('Identificador de producto inválido.');
            }

            $eliminar = $conexion->prepare('DELETE FROM productos WHERE id = ?');
            $eliminar->bind_param('i', $idEliminar);
            $eliminar->execute();

            $_SESSION['aviso_productos'] = $eliminar->affected_rows === 1
                ? 'Producto eliminado.'
                : 'El producto ya no está disponible.';

            header('Location: productos.php', true, 303);
            exit;
        }

        foreach ($campos as $campo) {
            if ($editando && $campo === 'slug') {
                continue;
            }

            $valor = $_POST[$campo] ?? '';
            $producto[$campo] = is_string($valor) ? trim($valor) : '';
        }

        $slug = $producto['slug'];
        $nombreProducto = $producto['nombre'];
        $descripcion = $producto['descripcion'];
        $categoria = $producto['categoria'];
        $imagen = $producto['imagen'];

        if ($nombreProducto === '' || mb_strlen($nombreProducto, 'UTF-8') > 100
            || $descripcion === '' || strlen($descripcion) > 65535
            || !isset($categorias[$categoria])
            || (!$editando && (
                strlen($slug) > 80
                || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)
            ))) {
            $error = 'Revisa el nombre, la descripción, la categoría y el identificador.';
        } elseif (strlen($imagen) > 255
            || !preg_match('~\Aimg/[\p{L}0-9_./ -]+\.(?:jpe?g|png|webp)\z~iu', $imagen)
            || str_contains($imagen, '..')) {
            $error = 'Escribe la ruta de una foto dentro de img/.';
        } else {
            $rutaImagenes = realpath($raizProyecto . '/img');
            $rutaFoto = realpath($raizProyecto . '/' . $imagen);

            if ($rutaImagenes === false || $rutaFoto === false
                || !str_starts_with($rutaFoto, $rutaImagenes . DIRECTORY_SEPARATOR)
                || !is_file($rutaFoto)) {
                $error = 'La foto indicada no existe dentro de img/.';
            }
        }

        if ($error === '') {
            try {
                if ($editando) {
                    $guardar = $conexion->prepare(
                        'UPDATE productos
                         SET nombre = ?, descripcion = ?, categoria = ?, imagen = ?
                         WHERE id = ?'
                    );
                    $guardar->bind_param(
                        'ssssi', $nombreProducto, $descripcion, $categoria, $imagen, $id
                    );
                } else {
                    $guardar = $conexion->prepare(
                        'INSERT INTO productos (slug, nombre, descripcion, categoria, imagen)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $guardar->bind_param(
                        'sssss', $slug, $nombreProducto, $descripcion, $categoria, $imagen
                    );
                }

                $guardar->execute();
                $_SESSION['aviso_productos'] = 'Producto guardado.';

                header('Location: productos.php', true, 303);
                exit;
            } catch (mysqli_sql_exception $excepcion) {
                if (!$editando && $excepcion->getCode() === 1062) {
                    $error = 'Ese identificador ya está en uso. Elige otro.';
                } else {
                    throw $excepcion;
                }
            }
        }
    }

    $productos = $conexion->query(
        'SELECT id, nombre FROM productos ORDER BY id'
    )->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $excepcion) {
    error_log($excepcion->getMessage());
    http_response_code(500);
    exit('No se pudo procesar la operación en la base de datos.');
}

$aviso = $_SESSION['aviso_productos'] ?? '';
unset($_SESSION['aviso_productos']);

$titulo = $editando ? 'Editar producto' : 'Agregar producto';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Productos | Administración de ZAGARI</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f7f0e8;
            color: #251e18;
            font: 1rem/1.5 Georgia, serif;
        }

        main {
            width: min(760px, calc(100% - 2rem));
            margin: 2rem auto;
            padding: clamp(1rem, 4vw, 2.5rem);
            background: #fffdf9;
            border: 1px solid #ded2c3;
            border-top: 4px solid #c89f52;
            border-radius: 12px;
        }

        h1 {
            margin: 0 0 .5rem;
            font-size: clamp(1.8rem, 5vw, 2.6rem);
            line-height: 1.15;
        }

        h2 {
            margin: 1.5rem 0 .75rem;
        }

        a {
            color: #674719;
            text-underline-offset: 3px;
        }

        ul {
            padding: 0;
            list-style: none;
            border: 1px solid #ded2c3;
            border-radius: 8px;
        }

        li, .acciones-producto {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .5rem;
        }

        li {
            justify-content: space-between;
            padding: .75rem 1rem;
            overflow-wrap: anywhere;
        }

        li + li {
            border-top: 1px solid #ded2c3;
        }

        .acciones-producto form {
            margin: 0;
        }

        .formulario-producto {
            padding: 1rem;
            background: #faf6ef;
            border: 1px solid #ded2c3;
            border-radius: 8px;
        }

        .campo {
            margin: 0 0 1rem;
        }

        label {
            display: block;
            font-weight: bold;
        }

        input:not([type="hidden"]), textarea, select {
            width: 100%;
            margin-top: .25rem;
            padding: .6rem .75rem;
            border: 1px solid #aa9c8c;
            border-radius: 5px;
            background: #fff;
            color: inherit;
            font: inherit;
        }

        textarea {
            min-height: 6rem;
            resize: vertical;
        }

        button, .boton-editar {
            display: inline-block;
            padding: .45rem .8rem;
            border: 0;
            border-radius: 5px;
            font: inherit;
            cursor: pointer;
        }

        button {
            background: #282019;
            color: #fff;
        }

        .boton-editar {
            background: #f5ead4;
            text-decoration: none;
        }

        .boton-eliminar {
            background: #76291e;
        }

        :focus-visible {
            outline: 2px solid #7a521b;
            outline-offset: 3px;
        }

        [role="status"], [role="alert"] {
            padding: .6rem .8rem;
            border-radius: 5px;
        }

        [role="status"] {
            background: #eaf2e5;
            color: #284821;
        }

        [role="alert"] {
            background: #faeae6;
            color: #76291e;
        }
    </style>
</head>
<body>
    <main>
        <h1>Administrar productos</h1>
        <p><a href="login.php">Volver a mi sesión</a></p>

        <?php if ($aviso !== ''): ?>
            <p role="status"><?= escapar($aviso) ?></p>
        <?php endif; ?>

        <?php if ($productos === []): ?>
            <p>Todavía no hay productos registrados.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($productos as $fila): ?>
                    <li>
                        <span><?= escapar($fila['nombre']) ?></span>

                        <div class="acciones-producto">
                            <a class="boton-editar"
                               href="productos.php?editar=<?= (int) $fila['id'] ?>">
                                Editar
                            </a>

                            <form method="post" action="productos.php"
                                  onsubmit="return confirm('¿Quieres eliminar este producto del catálogo?');">
                                <input type="hidden" name="csrf"
                                       value="<?= escapar($_SESSION['csrf']) ?>">
                                <input type="hidden" name="eliminar_id"
                                       value="<?= (int) $fila['id'] ?>">
                                <button class="boton-eliminar" type="submit">
                                    Eliminar
                                </button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($editando): ?>
            <p><a href="productos.php">Agregar otro producto</a></p>
        <?php endif; ?>

        <h2><?= $titulo ?></h2>

        <?php if ($error !== ''): ?>
            <p role="alert"><?= escapar($error) ?></p>
        <?php endif; ?>

        <form class="formulario-producto" method="post">
            <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">

            <p class="campo">
                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" maxlength="100" required
                       value="<?= escapar($producto['nombre']) ?>">
            </p>

            <?php if (!$editando): ?>
                <p class="campo">
                    <label for="slug">Identificador para el enlace</label>
                    <input id="slug" name="slug" maxlength="80" required
                           pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                           placeholder="cartera-lila"
                           value="<?= escapar($producto['slug']) ?>">
                </p>
            <?php endif; ?>

            <p class="campo">
                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="4"
                          required><?= escapar($producto['descripcion']) ?></textarea>
            </p>

            <p class="campo">
                <label for="categoria">Categoría</label>
                <select id="categoria" name="categoria" required>
                    <option value="">Selecciona una categoría</option>
                    <?php foreach ($categorias as $valor => $nombre): ?>
                        <option value="<?= $valor ?>"
                            <?= $producto['categoria'] === $valor ? 'selected' : '' ?>>
                            <?= escapar($nombre) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p class="campo">
                <label for="imagen">Ruta de la foto</label>
                <input id="imagen" name="imagen" maxlength="255" required
                       placeholder="img/6.jpeg"
                       value="<?= escapar($producto['imagen']) ?>">
            </p>

            <button type="submit">Guardar producto</button>
        </form>
    </main>
</body>
</html>