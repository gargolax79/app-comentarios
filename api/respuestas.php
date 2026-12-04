<?php
// api/respuestas.php — App de Comentarios
// Módulo de respuestas (design.md §3).
//
//   - POST — crear una respuesta a un comentario visible (F-RES-001, RN-004,
//            rechaza respuesta a comentario borrado: F-RES-001 · CA-4 / RN-009)
//   - GET  — listar respuestas de un comentario (F-RES-002, orden RN-007)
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
    $crudo = $_GET['comentarioPadre'] ?? '';
    if (!is_string($crudo) || !ctype_digit($crudo) || (int) $crudo < 1) {
        http_response_code(422);
        echo json_encode(['error' => MENSAJE_COMENTARIO_NO_DISPONIBLE], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $pdo = obtenerConexion();
        $respuestas = listarRespuestas($pdo, (int) $crudo);
        http_response_code(200);
        // Respuesta JSON (Content-Type: application/json): el navegador no la interpreta
        // como HTML. Es un falso positivo de la regla echoed-request.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode($respuestas, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } catch (Throwable $error) {
        http_response_code(500);
        echo json_encode(['error' => 'No se pudieron cargar las respuestas'], JSON_UNESCAPED_UNICODE);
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
    $comentarioPadre = $datos['comentarioPadre'] ?? null;

    try {
        $pdo = obtenerConexion();

        // 1. El comentario padre tiene que existir y estar visible.
        //    RN-009: no se pueden crear respuestas nuevas a un comentario borrado.
        //    F-RES-001 CA-4: se informa que el comentario ya no está disponible.
        //    RN-004: una respuesta nunca tiene respuestas propias, y como el padre se
        //    busca contra la tabla de comentarios, un id de respuesta nunca es un padre
        //    válido (F-RES-001 CA-5).
        $esValido = is_int($comentarioPadre)
            || (is_string($comentarioPadre) && ctype_digit($comentarioPadre));

        if ($esValido) {
            $stmt = $pdo->prepare(
                'SELECT id FROM comentarios WHERE id = :id AND borrado = FALSE'
            );
            $stmt->execute([':id' => (int) $comentarioPadre]);
            $esValido = $stmt->fetchColumn() !== false;
        }

        if (!$esValido) {
            http_response_code(422);
            echo json_encode(['error' => MENSAJE_COMENTARIO_NO_DISPONIBLE], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 2. Autor y contenido, con los mensajes de F-RES-001 CA-2 y CA-3.
        $error = validarAutor($autor);
        if ($error === null) {
            $error = validarRespuesta($contenido);
        }

        if ($error !== null) {
            http_response_code(422);
            echo json_encode(['error' => $error], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $fecha = date('Y-m-d H:i:s');

        // D-02: la creación es atómica: o se guardan todos los campos validados o nada.
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO respuestas (comentario_id, autor, contenido, fecha_creacion)
             VALUES (:comentario_id, :autor, :contenido, :fecha_creacion)'
        );
        $stmt->execute([
            ':comentario_id' => (int) $comentarioPadre,
            ':autor' => $autor,
            ':contenido' => $contenido,
            ':fecha_creacion' => $fecha,
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();

        http_response_code(201);
        echo json_encode([
            'id' => $id,
            'comentarioPadre' => (int) $comentarioPadre,
            'autor' => $autor,
            'contenido' => $contenido,
            'fechaCreacion' => $fecha,
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $fallo) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['error' => 'No se pudo guardar la respuesta'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
