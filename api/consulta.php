<?php
// api/consulta.php — App de Comentarios
// Módulo de consulta y orden (design.md §3).
//
// Regla del AGENTS.md: "Mantené separados los módulos de comentarios, respuestas,
// reportes/moderación y consulta/orden, con las responsabilidades del design.md."
//
// Responsabilidades:
//   - devolver los comentarios visibles ordenados según RN-007, con desempate por id mayor
//     (D-03)
//   - devolver las respuestas de un comentario ordenadas de la más antigua a la más nueva
//     (RN-007, F-RES-002 CA-1)
//   - aplicar el filtro de comentarios borrados por moderación (RN-009, D-04)
//   - aplicar el tope de 20 comentarios y de 10 respuestas, con el aviso de cuántos
//     elementos quedan fuera (F-COM-002 CA-4, F-RES-002 CA-3)
//
// Los nombres de campo devueltos son los de las entidades del requirements.md §3:
// id, autor, contenido, fechaCreacion, comentarioPadre. Las cantidades (totalReportes,
// totalRespuestas, respuestasOcultas) son atributos derivados, no campos de la entidad
// (requirements.md §3: "se obtienen a partir de las relaciones").

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// F-COM-002 CA-4: se muestran los 20 comentarios más recientes.
const TOPE_COMENTARIOS = 20;

// F-RES-002 CA-3: se muestran las 10 respuestas más antiguas.
const TOPE_RESPUESTAS = 10;

/**
 * Lista las respuestas de un comentario: de la más antigua a la más nueva.
 * @return array{respuestas: array, totalRespuestas: int, respuestasOcultas: int}
 */
function listarRespuestas(PDO $pdo, int $comentarioId): array
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM respuestas WHERE comentario_id = :comentario_id');
    $stmt->execute([':comentario_id' => $comentarioId]);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT id, comentario_id, autor, contenido, fecha_creacion
           FROM respuestas
          WHERE comentario_id = :comentario_id
       ORDER BY fecha_creacion ASC, id ASC
          LIMIT :limite'
    );
    $stmt->bindValue(':comentario_id', $comentarioId, PDO::PARAM_INT);
    $stmt->bindValue(':limite', TOPE_RESPUESTAS, PDO::PARAM_INT);
    $stmt->execute();

    $respuestas = array_map(
        static fn (array $fila): array => [
            'id' => (int) $fila['id'],
            'comentarioPadre' => (int) $fila['comentario_id'],
            'autor' => $fila['autor'],
            'contenido' => $fila['contenido'],
            'fechaCreacion' => $fila['fecha_creacion'],
        ],
        $stmt->fetchAll()
    );

    return [
        'respuestas' => $respuestas,
        'totalRespuestas' => $total,
        'respuestasOcultas' => max(0, $total - count($respuestas)),
    ];
}

/**
 * Lista los comentarios visibles con sus respuestas anidadas.
 * @return array{comentarios: array, totalComentarios: int, comentariosOcultos: int}
 */
function listarComentarios(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM comentarios WHERE borrado = FALSE');
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT c.id, c.autor, c.contenido, c.fecha_creacion,
                (SELECT COUNT(*) FROM reportes r WHERE r.comentario_id = c.id) AS total_reportes
           FROM comentarios c
          WHERE c.borrado = FALSE
       ORDER BY c.fecha_creacion DESC, c.id DESC
          LIMIT :limite'
    );
    $stmt->bindValue(':limite', TOPE_COMENTARIOS, PDO::PARAM_INT);
    $stmt->execute();

    $comentarios = [];
    foreach ($stmt->fetchAll() as $fila) {
        $id = (int) $fila['id'];
        $respuestas = listarRespuestas($pdo, $id);

        $comentarios[] = [
            'id' => $id,
            'autor' => $fila['autor'],
            'contenido' => $fila['contenido'],
            'fechaCreacion' => $fila['fecha_creacion'],
            'totalReportes' => (int) $fila['total_reportes'],
            'respuestas' => $respuestas['respuestas'],
            'totalRespuestas' => $respuestas['totalRespuestas'],
            'respuestasOcultas' => $respuestas['respuestasOcultas'],
        ];
    }

    return [
        'comentarios' => $comentarios,
        'totalComentarios' => $total,
        'comentariosOcultos' => max(0, $total - count($comentarios)),
    ];
}
