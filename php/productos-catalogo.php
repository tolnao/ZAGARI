<?php

header('Content-Type: application/json; charset=UTF-8');

try {
    $conexion = new PDO(
        'mysql:host=127.0.0.1;port=3306;dbname=zagari;charset=utf8mb4',
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $consulta = $conexion->query(
        'SELECT slug, nombre, descripcion, categoria, imagen FROM productos ORDER BY id'
    );

    $productos = $consulta->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($productos, JSON_UNESCAPED_UNICODE);
} catch (PDOException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudieron consultar los productos.']);
}