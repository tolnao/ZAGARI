<?php

require_once __DIR__ . '/conexion.php';

header('Content-Type: application/json; charset=UTF-8');

$slug = $_GET['id'] ?? '';

if (!is_string($slug) || strlen($slug) > 80
    || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) {
    http_response_code(400);
    echo json_encode(
        ['error' => 'Identificador de producto inválido.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

try {
    $conexion = conectarBaseDatos();

    $consulta = $conexion->prepare(
        'SELECT nombre, descripcion, imagen FROM productos WHERE slug = ?'
    );
    $consulta->bind_param('s', $slug);
    $consulta->execute();

    $producto = $consulta->get_result()->fetch_assoc();

    if ($producto === null) {
        http_response_code(404);
        echo json_encode(['error' => 'Producto no encontrado.']);
        exit;
    }

    echo json_encode($producto, JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo consultar el producto.']);
}