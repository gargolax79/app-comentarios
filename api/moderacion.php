<?php
// api/moderacion.php — App de Comentarios
// Módulo de reportes y moderación (design.md §3).
//
// Regla del AGENTS.md: "Mantené separados los módulos de comentarios, respuestas,
// reportes/moderación y consulta/orden, con las responsabilidades del design.md."
//
//   - GET  — lista de comentarios reportados (F-MOD-002 CA-4): contenido, autor, fecha de
//            creación, cantidad de reportes y fecha del reporte más reciente, ordenada del
//            reporte más reciente al más antiguo, con desempate por id mayor (D-03).
//   - POST — borrado lógico de un comentario reportado (F-MOD-002 CA-1, CA-5; RN-009; D-04).
//
// D-04: el borrado es lógico. Se hace UPDATE ... SET borrado = TRUE; nunca se borra el
// registro, de modo que el comentario, sus respuestas y sus reportes se conservan y la lista
// de reportados sigue siendo consultable. El comentario deja de ser visible porque
// api/consulta.php filtra borrado = FALSE (RN-009).
//
// RN-005 (solo un moderador borra) queda declarada y su verificación diferida a una etapa
// posterior (D-04, design.md §5): acá no hay login, sesiones, claves ni roles.
//
// Las consultas van preparadas con PDO (api/AGENTS.md).

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// F-MOD-002 CA-5: el criterio pide "un aviso de confirmación" sin fijar el texto.
// Texto del patrón acordado para la Semana 9. PENDIENTE de confirmación.
const MENSAJE_BORRADO_CONFIRMADO = 'El comentario se borró correctamente';

// RN-009 / F-RES-001 CA-4 usan "el comentario ya no está disponible" para el comentario que
// no existe o que no es visible. Se reutiliza el mismo patrón en la moderación. PENDIENTE:
// la spec no fija el texto para el borrado de F-MOD-002.
const MENSAJE_MODERACION_NO_DISPONIBLE = 'El comentario ya no está disponible';

// F-MOD-002 CA-1 condiciona el borrado a que el comentario tenga al menos un reporte, pero
// no fija el texto del rechazo. Texto del patrón acordado. PENDIENTE de confirmación.
const MENSAJE_MODERACION_SIN_REPORTES = 'El comentario no tiene reportes';

// El único payload válido del endpoint es {comentarioId, accion: "borrar"} (F-MOD-002).
// La spec no fija el texto para una acción desconocida; se marca PENDIENTE.
const MENSAJE_MODERACION_ACCION_INVALIDA = 'La acción de moderación no es válida';

/**
 * Indica si un id recibido desde el cliente es un entero positivo.
 */
function esIdComentarioValido(mixed $comentarioId): bool
{
    if (is_int($comentarioId)) {
        return $comentarioId > 0;
    }
    return is_string($comentarioId)
        && ctype_digit($comentarioId)
        && (int) $comentarioId > 0;
}

/**
 * Lista los comentarios reportados y no borrados (F-MOD-002 CA-4).
 *
 * Orden: del reporte más reciente al más antiguo; ante la misma fecha de reporte, el id
 * mayor primero (D-03, misma regla de desempate que RN-007).
 *
 * @return array<int, array{id: int, autor: string, contenido: string, fechaCreacion: string, totalReportes: int, ultimoReporte: string}>
 */
function listarComentariosReportados(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.autor, c.contenido, c.fecha_creacion,
                COUNT(r.id) AS total_reportes,
                MAX(r.fecha_reporte) AS ultimo_reporte
           FROM comentarios c
          INNER JOIN reportes r ON r.comentario_id = c.id
          WHERE c.borrado = FALSE
       GROUP BY c.id, c.autor, c.contenido, c.fecha_creacion
       ORDER BY ultimo_reporte DESC, c.id DESC'
    );
    $stmt->execute();

    $comentarios = [];
    foreach ($stmt->fetchAll() as $fila) {
        $comentarios[] = [
            'id' => (int) $fila['id'],
            'autor' => (string) $fila['autor'],
            'contenido' => (string) $fila['contenido'],
            'fechaCreacion' => (string) $fila['fecha_creacion'],
            'totalReportes' => (int) $fila['total_reportes'],
            'ultimoReporte' => (string) $fila['ultimo_reporte'],
        ];
    }

    return $comentarios;
}

/**
 * Aplica el borrado lógico de moderación sobre un comentario reportado.
 *
 * D-04 y RN-009: marca borrado = TRUE sin eliminar el registro; el comentario, sus
 * respuestas y sus reportes se conservan. F-MOD-002 CA-1 exige que el comentario tenga al
 * menos un reporte. La comprobación y el UPDATE van en una transacción para que la
 * decisión y el cambio sean atómicos (D-02).
 *
 * @return array{ok: bool, codigo: int, mensaje: string}
 */
function borrarComentarioReportado(PDO $pdo, mixed $comentarioId): array
{
    if (!esIdComentarioValido($comentarioId)) {
        return ['ok' => false, 'codigo' => 422, 'mensaje' => MENSAJE_MODERACION_NO_DISPONIBLE];
    }

    $id = (int) $comentarioId;

    $pdo->beginTransaction();
    try {
        // FOR UPDATE evita que dos borrados concurrentes lean el mismo estado.
        $stmt = $pdo->prepare('SELECT borrado FROM comentarios WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();

        // No existe o ya fue borrado: en ambos casos el comentario ya no está disponible.
        if ($fila === false || (bool) $fila['borrado']) {
            $pdo->rollBack();
            return ['ok' => false, 'codigo' => 422, 'mensaje' => MENSAJE_MODERACION_NO_DISPONIBLE];
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM reportes WHERE comentario_id = :id');
        $stmt->execute([':id' => $id]);
        if ((int) $stmt->fetchColumn() < 1) {
            $pdo->rollBack();
            return ['ok' => false, 'codigo' => 409, 'mensaje' => MENSAJE_MODERACION_SIN_REPORTES];
        }

        // D-04: borrado lógico. Nunca DELETE: se conservan el registro y sus relaciones.
        $stmt = $pdo->prepare('UPDATE comentarios SET borrado = TRUE WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $pdo->commit();

        return ['ok' => true, 'codigo' => 200, 'mensaje' => MENSAJE_BORRADO_CONFIRMADO];
    } catch (Throwable $fallo) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $fallo;
    }
}

// ---------------------------------------------------------------------------
// Endpoint JSON
// ---------------------------------------------------------------------------
// El archivo también expone las funciones a moderacion.php. El despacho del endpoint solo
// ocurre cuando PHP ejecuta este archivo como script solicitado, no al incluirlo.
$esEndpoint = PHP_SAPI !== 'cli'
    && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__;

if (!$esEndpoint) {
    return;
}

header('Content-Type: application/json; charset=utf-8');

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET') {
    try {
        $comentarios = listarComentariosReportados(obtenerConexion());
        http_response_code(200);
        echo json_encode(['comentarios' => $comentarios], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } catch (Throwable $error) {
        http_response_code(500);
        echo json_encode(['error' => 'No se pudo cargar la lista de comentarios reportados'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($metodo === 'POST') {
    $crudo = file_get_contents('php://input');
    $datos = json_decode($crudo === false ? '' : $crudo, true);
    if (!is_array($datos)) {
        $datos = [];
    }

    // El único payload definido por F-MOD-002 es {comentarioId, accion: "borrar"}.
    if (($datos['accion'] ?? '') !== 'borrar') {
        http_response_code(422);
        echo json_encode(['error' => MENSAJE_MODERACION_ACCION_INVALIDA], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $resultado = borrarComentarioReportado(obtenerConexion(), $datos['comentarioId'] ?? null);
    } catch (Throwable $fallo) {
        http_response_code(500);
        echo json_encode(['error' => 'No se pudo borrar el comentario'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code($resultado['codigo']);
    echo json_encode(
        $resultado['ok'] ? ['ok' => true, 'mensaje' => $resultado['mensaje']] : ['error' => $resultado['mensaje']],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
