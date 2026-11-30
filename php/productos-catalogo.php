<?php

require_once __DIR__ . '/conexion.php';

header('Content-Type: application/json; charset=UTF-8');

try {
    $conexion = conectarBaseDatos();

    $resultado = $conexion->query(
        'SELECT slug, nombre, descripcion, categoria, imagen
         FROM productos
         ORDER BY id'
    );

    $productos = $resultado->fetch_all(MYSQLI_ASSOC);

    echo json_encode($productos, JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $error) {
    error_log($error->getMessage());
    http_response_code(500);

    echo json_encode(
        ['error' => 'No se pudieron consultar los productos.'],
        JSON_UNESCAPED_UNICODE
    );
}