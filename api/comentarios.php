<?php
// api/comentarios.php — App de Comentarios
// Módulo de comentarios (design.md §3).
//
// Regla del AGENTS.md: "Mantené separados los módulos de comentarios, respuestas,
// reportes/moderación y consulta/orden, con las responsabilidades del design.md."
//
//   - GET  — listar comentarios visibles (F-COM-002, orden RN-007, tope y aviso CA-4)
//   - POST — crear un comentario (F-COM-001, validaciones D-01, atómico D-02)
//
// Las validaciones se ejecutan acá, antes de tocar la base: el backend es la autoridad
// (D-01). Las consultas van preparadas con PDO (api/AGENTS.md).

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/consulta.php';
require_once __DIR__ . '/validacion.php';

header('Content-Type: application/json; charset=utf-8');

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET') {
    try {
        $pdo = obtenerConexion();
        $listado = listarComentarios($pdo);
        http_response_code(200);
        echo json_encode($listado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } catch (Throwable $error) {
        http_response_code(500);
        echo json_encode(['error' => 'No se pudo cargar el listado de comentarios'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($metodo === 'POST') {
    $crudo = file_get_contents('php://input');
    $datos = json_decode($crudo === false ? '' : $crudo, true);
    if (!is_array($datos)) {
        $datos = [];
    }

    $autor = $datos['autor'] ?? '';
    $contenido = $datos['contenido'] ?? '';

    // Precedencia de validación: primero el autor (F-COM-001 CA-4), después el
    // contenido (F-COM-001 CA-2 y CA-3). Cada criterio se cumple por separado.
    $error = validarAutor($autor);
    if ($error === null) {
        $error = validarComentario($contenido);
    }

    if ($error !== null) {
        http_response_code(422);
        echo json_encode(['error' => $error], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $fecha = date('Y-m-d H:i:s');

    try {
        $pdo = obtenerConexion();
        // D-02: la creación es atómica: o se guardan todos los campos validados o nada.
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO comentarios (autor, contenido, fecha_creacion)
             VALUES (:autor, :contenido, :fecha_creacion)'
        );
        $stmt->execute([
            ':autor' => $autor,
            ':contenido' => $contenido,
            ':fecha_creacion' => $fecha,
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();

        http_response_code(201);
        echo json_encode([
            'id' => $id,
            'autor' => $autor,
            'contenido' => $contenido,
            'fechaCreacion' => $fecha,
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $fallo) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['error' => 'No se pudo guardar el comentario'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
