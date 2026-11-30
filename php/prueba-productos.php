<?php

header('Content-Type: text/plain; charset=UTF-8');

try {
    $conexion = new PDO(
        'mysql:host=127.0.0.1;port=3306;dbname=zagari;charset=utf8mb4',
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $consulta = $conexion->query(
        'SELECT id, nombre, precio FROM productos ORDER BY id'
    );

    foreach ($consulta as $producto) {
        echo $producto['id'] . ' | ' . $producto['nombre'] . ' | $'
            . number_format((float) $producto['precio'], 2) . PHP_EOL;
    }
} catch (PDOException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo 'No se pudo consultar la base de datos de ZAGARI.';
}