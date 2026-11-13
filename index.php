<?php
// index.php — App de Comentarios
// Módulo de interfaz (design.md §3): presenta los formularios, los listados y los
// mensajes de error definidos en los criterios de aceptación, incluidos los estados vacíos.
//
// Requisitos que sirve: F-COM-001, F-COM-002, F-RES-001, F-RES-002, F-MOD-001.
//
// El listado se arma en el servidor con el módulo de consulta y orden (api/consulta.php),
// de modo que el orden RN-007, el filtro de borrados y los topes con su aviso se aplican
// en un solo lugar (D-03). js/app.js solo envía los formularios y muestra el mensaje de
// error que devuelve el backend: la validación vive en la API (D-01).

declare(strict_types=1);

require_once __DIR__ . '/api/consulta.php';

/**
 * Escapa un valor para imprimirlo en HTML.
 */
function e(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Formato de fecha y hora visible en pantalla.
 * PENDIENTE: design.md §5 deja abierto el formato (24 h, con o sin segundos) y la zona
 * horaria de referencia. Se usa d/m/Y H:i mientras tanto.
 */
function fechaLegible(string $fecha): string
{
    $momento = strtotime($fecha);
    return $momento === false ? $fecha : date('d/m/Y H:i', $momento);
}

$listado = [
    'comentarios' => [],
    'totalComentarios' => 0,
    'comentariosOcultos' => 0,
];
$errorGeneral = null;

try {
    $listado = listarComentarios(obtenerConexion());
} catch (Throwable $fallo) {
    $errorGeneral = 'No se pudo cargar el listado de comentarios';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comentarios — Artículo</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body>
    <main>
        <h1>Comentarios del artículo</h1>

        <!-- F-COM-001 · formulario de publicación -->
        <section id="formulario-comentario">
            <h2>Publicar un comentario</h2>
            <form id="form-comentario" class="formulario" data-form="comentario"
                  data-endpoint="api/comentarios.php" method="post">
                <label for="comentario-autor">Tu nombre</label>
                <input type="text" id="comentario-autor" name="autor" autocomplete="off">

                <label for="comentario-contenido">Tu comentario</label>
                <textarea id="comentario-contenido" name="contenido" rows="4"></textarea>

                <button type="submit">Publicar comentario</button>
                <p class="error" data-error role="alert"></p>
            </form>
        </section>

        <!-- F-COM-002 · listado de comentarios -->
        <section id="listado-comentarios">
            <?php if ($errorGeneral !== null): ?>
                <p class="error" role="alert"><?= e($errorGeneral) ?></p>
            <?php elseif (empty($listado['comentarios'])): ?>
                <p class="vacio">Aún no hay comentarios</p>
            <?php else: ?>
                <?php foreach ($listado['comentarios'] as $comentario): ?>
                    <article class="comentario" data-comentario-id="<?= (int) $comentario['id'] ?>">
                        <header class="cabecera">
                            <span class="autor"><?= e($comentario['autor']) ?></span>
                            <time datetime="<?= e($comentario['fechaCreacion']) ?>"><?= e(fechaLegible($comentario['fechaCreacion'])) ?></time>
                            <?php if ($comentario['totalReportes'] > 0): ?>
                                <span class="reportes"><?= (int) $comentario['totalReportes'] ?> reporte<?= $comentario['totalReportes'] === 1 ? '' : 's' ?></span>
                            <?php endif; ?>
                        </header>

                        <p class="contenido"><?= e($comentario['contenido']) ?></p>

                        <!-- F-RES-002 · respuestas del comentario -->
                        <section class="respuestas" data-comentario-padre="<?= (int) $comentario['id'] ?>">
                            <?php if (empty($comentario['respuestas'])): ?>
                                <p class="vacio">Todavía no hay respuestas</p>
                            <?php else: ?>
                                <?php foreach ($comentario['respuestas'] as $respuesta): ?>
                                    <article class="respuesta" data-respuesta-id="<?= (int) $respuesta['id'] ?>"
                                             data-comentario-padre="<?= (int) $respuesta['comentarioPadre'] ?>">
                                        <header class="cabecera">
                                            <span class="autor"><?= e($respuesta['autor']) ?></span>
                                            <time datetime="<?= e($respuesta['fechaCreacion']) ?>"><?= e(fechaLegible($respuesta['fechaCreacion'])) ?></time>
                                        </header>
                                        <p class="contenido"><?= e($respuesta['contenido']) ?></p>
                                    </article>
                                <?php endforeach; ?>

                                <?php if ($comentario['respuestasOcultas'] > 0): ?>
                                    <p class="aviso">No se están mostrando <?= (int) $comentario['respuestasOcultas'] ?> respuestas anteriores a estas</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </section>

                        <!-- F-RES-001 · acción de responder (solo sobre comentarios: RN-004) -->
                        <form class="formulario form-respuesta" data-form="respuesta"
                              data-endpoint="api/respuestas.php" method="post">
                            <input type="hidden" name="comentarioPadre" value="<?= (int) $comentario['id'] ?>">
                            <h3>Responder</h3>

                            <label for="respuesta-autor-<?= (int) $comentario['id'] ?>">Tu nombre</label>
                            <input type="text" id="respuesta-autor-<?= (int) $comentario['id'] ?>" name="autor" autocomplete="off">

                            <label for="respuesta-contenido-<?= (int) $comentario['id'] ?>">Tu respuesta</label>
                            <textarea id="respuesta-contenido-<?= (int) $comentario['id'] ?>" name="contenido" rows="3"></textarea>

                            <button type="submit">Responder</button>
                            <p class="error" data-error role="alert"></p>
                        </form>

                        <!-- F-MOD-001 · acción de reportar (solo sobre comentarios: RN-010) -->
                        <form class="formulario form-reporte" data-form="reporte"
                              data-endpoint="api/reportes.php" method="post">
                            <input type="hidden" name="comentarioId" value="<?= (int) $comentario['id'] ?>">
                            <h3>Reportar</h3>

                            <label for="reporte-motivo-<?= (int) $comentario['id'] ?>">Motivo del reporte</label>
                            <textarea id="reporte-motivo-<?= (int) $comentario['id'] ?>" name="motivo" rows="2"></textarea>

                            <button type="submit">Reportar</button>
                            <p class="error" data-error role="alert"></p>
                        </form>
                    </article>
                <?php endforeach; ?>

                <?php if ($listado['comentariosOcultos'] > 0): ?>
                    <p class="aviso">No se están mostrando <?= (int) $listado['comentariosOcultos'] ?> comentarios anteriores</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <script src="js/app.js"></script>
</body>
</html>
