<?php
// config/database.php — App de Comentarios
// Capa de conexión reutilizable (estructura creada en Semana 5).
// El esquema de referencia vive en sql/schema.sql.
//
// Credenciales por variables de entorno: no guardar jamás usuarios o
// contraseñas hardcodeados en el repositorio.

function obtenerConexion(): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: 'localhost',
        getenv('DB_NAME') ?: 'app_comentarios'
    );

    $opciones = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    return new PDO(
        $dsn,
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASS') ?: '',
        $opciones
    );
}
