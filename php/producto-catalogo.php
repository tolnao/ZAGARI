<?php

header('Content-Type: application/json; charset=UTF-8');

$slug = $_GET['id'] ?? '';

if (!is_string($slug) || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)
    || strlen($slug) > 80) {
    http_response_code(400);
    echo json_encode(['error' => 'Identificador de producto inválido.']);
    exit;
}

try {
    $conexion = new PDO(
        'mysql:host=127.0.0.1;port=3306;dbname=zagari;charset=utf8mb4',
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $consulta = $conexion->prepare(
        'SELECT nombre, descripcion, imagen FROM productos WHERE slug = :slug'
    );
    $consulta->execute(['slug' => $slug]);

    $producto = $consulta->fetch(PDO::FETCH_ASSOC);

    if ($producto === false) {
        http_response_code(404);
        echo json_encode(['error' => 'Producto no encontrado.']);
        exit;
    }

    echo json_encode($producto, JSON_UNESCAPED_UNICODE);
} catch (PDOException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo consultar el producto.']);
}