<?php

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
    exit('Identificador inválido.');
}

try {
    $conexion = new PDO(
        'mysql:host=127.0.0.1;port=3306;dbname=zagari;charset=utf8mb4',
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    if ($editando) {
        $buscar = $conexion->prepare(
            'SELECT slug, nombre, descripcion, categoria, imagen
             FROM productos WHERE id = :id'
        );
        $buscar->execute(['id' => $id]);
        $producto = $buscar->fetch(PDO::FETCH_ASSOC);

        if ($producto === false) {
            http_response_code(404);
            exit('Producto no encontrado.');
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            http_response_code(403);
            exit('Recarga la página e inténtalo de nuevo.');
        }

        foreach ($campos as $campo) {
            if ($editando && $campo === 'slug') {
                continue;
            }

            $valor = $_POST[$campo] ?? '';
            $producto[$campo] = is_string($valor) ? trim($valor) : '';
        }

        $rutaImagenes = realpath(__DIR__ . '/../img');
        $rutaFoto = realpath(__DIR__ . '/../' . $producto['imagen']);

        if ($producto['nombre'] === '' || mb_strlen($producto['nombre']) > 100
            || $producto['descripcion'] === ''
            || strlen($producto['descripcion']) > 65535
            || !isset($categorias[$producto['categoria']])
            || strlen($producto['slug']) > 80
            || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $producto['slug'])) {
            $error = 'Revisa el nombre, la descripción, la categoría y el identificador.';
        } elseif (strlen($producto['imagen']) > 255
            || !preg_match('~\Aimg/[\p{L}0-9_./ -]+\.(?:jpe?g|png|webp)\z~iu', $producto['imagen'])
            || str_contains($producto['imagen'], '..')
            || $rutaImagenes === false || $rutaFoto === false
            || !str_starts_with($rutaFoto, $rutaImagenes . DIRECTORY_SEPARATOR)
            || !is_file($rutaFoto)) {
            $error = 'Escribe la ruta de una foto que ya exista dentro de img/.';
        } else {
            try {
                if ($editando) {
                    $guardar = $conexion->prepare(
                        'UPDATE productos
                         SET nombre = :nombre, descripcion = :descripcion,
                             categoria = :categoria, imagen = :imagen
                         WHERE id = :id'
                    );
                    $datos = $producto;
                    unset($datos['slug']);
                    $datos['id'] = $id;
                } else {
                    $guardar = $conexion->prepare(
                        'INSERT INTO productos (slug, nombre, descripcion, categoria, imagen)
                         VALUES (:slug, :nombre, :descripcion, :categoria, :imagen)'
                    );
                    $datos = $producto;
                }

                $guardar->execute($datos);
                $_SESSION['aviso_productos'] = 'Producto guardado.';
                header('Location: productos.php', true, 303);
                exit;
            } catch (PDOException $excepcion) {
                if (!$editando && $excepcion->getCode() === '23000') {
                    $error = 'Ese identificador ya está en uso. Elige otro.';
                } else {
                    throw $excepcion;
                }
            }
        }
    }

    $productos = $conexion->query(
        'SELECT id, nombre FROM productos ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $excepcion) {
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
</head>
<body>
    <main>
        <h1>Administrar productos</h1>
        <p><a href="login.php">Volver a mi sesión</a></p>

        <?php if ($aviso !== ''): ?>
            <p role="status"><?= escapar($aviso) ?></p>
        <?php endif; ?>

        <ul>
            <?php foreach ($productos as $fila): ?>
                <li>
                    <?= escapar($fila['nombre']) ?>
                    <a href="productos.php?editar=<?= (int) $fila['id'] ?>">Editar</a>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($editando): ?>
            <p><a href="productos.php">Agregar otro producto</a></p>
        <?php endif; ?>

        <h2><?= $titulo ?></h2>

        <?php if ($error !== ''): ?>
            <p role="alert"><?= escapar($error) ?></p>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">

            <p>
                <label for="nombre">Nombre</label><br>
                <input id="nombre" name="nombre" maxlength="100" required
                       value="<?= escapar($producto['nombre']) ?>">
            </p>

            <?php if (!$editando): ?>
                <p>
                    <label for="slug">Identificador para el enlace</label><br>
                    <input id="slug" name="slug" maxlength="80" required
                           pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                           placeholder="cartera-lila"
                           value="<?= escapar($producto['slug']) ?>">
                </p>
            <?php endif; ?>

            <p>
                <label for="descripcion">Descripción</label><br>
                <textarea id="descripcion" name="descripcion" rows="4"
                          required><?= escapar($producto['descripcion']) ?></textarea>
            </p>

            <p>
                <label for="categoria">Categoría</label><br>
                <select id="categoria" name="categoria" required>
                    <option value="">Selecciona una categoría</option>
                    <?php foreach ($categorias as $valor => $nombre): ?>
                        <option value="<?= $valor ?>" <?= $producto['categoria'] === $valor ? 'selected' : '' ?>>
                            <?= escapar($nombre) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>

            <p>
                <label for="imagen">Ruta de la foto</label><br>
                <input id="imagen" name="imagen" maxlength="255" required
                       placeholder="img/6.jpeg"
                       value="<?= escapar($producto['imagen']) ?>">
            </p>

            <button type="submit">Guardar producto</button>
        </form>
    </main>
</body>
</html>
