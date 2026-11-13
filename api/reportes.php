<?php
// api/reportes.php — App de Comentarios
// Módulo de reportes y moderación (design.md §3), parte de reportes del lector.
//
//   - POST — registrar el reporte de un comentario visible (F-MOD-001, RN-010)
//
// Las validaciones se ejecutan acá, antes de tocar la base: el backend es la autoridad
// (D-01). Las consultas van preparadas con PDO (api/AGENTS.md).
//
// El tope de cinco reportes por comentario (RN-010) se controla dentro de una misma
// transacción y con la fila del comentario bloqueada (SELECT ... FOR UPDATE): el conteo
// y el INSERT son atómicos (D-02), de modo que dos reportes simultáneos no pueden
// superar el máximo. El bloqueo también impide reportar un comentario que un moderador
// borra al mismo tiempo (RN-009, D-04).

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/validacion.php';

// RN-010: un comentario puede recibir como máximo 5 reportes.
const TOPE_REPORTES = 5;

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$crudo = file_get_contents('php://input');
$datos = json_decode($crudo === false ? '' : $crudo, true);
if (!is_array($datos)) {
    $datos = [];
}

$comentarioId = $datos['comentarioId'] ?? null;
$motivo = $datos['motivo'] ?? '';

try {
    $pdo = obtenerConexion();

    // El comentario reportado tiene que ser un id válido. Si no lo es, el comentario no
    // existe a los ojos del lector: mismo mensaje que F-RES-001 CA-4.
    $esValido = is_int($comentarioId)
        || (is_string($comentarioId) && ctype_digit($comentarioId));
    if (!$esValido || (int) $comentarioId < 1) {
        http_response_code(422);
        echo json_encode(['error' => MENSAJE_COMENTARIO_NO_DISPONIBLE], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $idComentario = (int) $comentarioId;

    // D-02: la operación es atómica: o se guarda el reporte completo o no se guarda nada.
    $pdo->beginTransaction();

    // RN-009 / D-04: no se puede reportar un comentario inexistente ni uno borrado por
    // moderación. El FOR UPDATE bloquea la fila hasta el commit: si el moderador la borra
    // en paralelo, la transacción espera y relee el estado vigente.
    $stmt = $pdo->prepare('SELECT borrado FROM comentarios WHERE id = :id FOR UPDATE');
    $stmt->execute([':id' => $idComentario]);
    $fila = $stmt->fetch();

    if ($fila === false || (bool) $fila['borrado']) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode(['error' => MENSAJE_COMENTARIO_NO_DISPONIBLE], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // F-MOD-001 CA-2: el motivo es obligatorio y va de 3 a 300 caracteres.
    $error = validarMotivo($motivo);
    if ($error !== null) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode(['error' => $error], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // F-MOD-001 CA-3 / RN-010: los intentos que superan el máximo no se registran.
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM reportes WHERE comentario_id = :comentario_id');
    $stmt->execute([':comentario_id' => $idComentario]);
    $totalReportes = (int) $stmt->fetchColumn();

    if ($totalReportes >= TOPE_REPORTES) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode(['error' => MENSAJE_TOPE_REPORTES], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $fecha = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        'INSERT INTO reportes (comentario_id, motivo, fecha_reporte)
         VALUES (:comentario_id, :motivo, :fecha_reporte)'
    );
    $stmt->execute([
        ':comentario_id' => $idComentario,
        ':motivo' => $motivo,
        ':fecha_reporte' => $fecha,
    ]);
    $id = (int) $pdo->lastInsertId();
    $pdo->commit();

    // F-MOD-001 CA-1: el reporte queda registrado y se informa el nuevo total del
    // comentario (atributo derivado de la relación, requirements.md §3).
    http_response_code(201);
    echo json_encode([
        'ok' => true,
        'id' => $id,
        'totalReportes' => $totalReportes + 1,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $fallo) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo guardar el reporte'], JSON_UNESCAPED_UNICODE);
}
