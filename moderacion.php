<?php
// moderacion.php — App de Comentarios
// Página del moderador (F-MOD-002). Es independiente del listado del lector y no se
// enlaza desde index.php (F-MOD-002 CA-2): el lector no encuentra la acción de borrar.
//
//   - GET  — lista los comentarios reportados con contenido, autor, fecha de creación y
//            cantidad de reportes, del reporte más reciente al más antiguo (CA-4).
//   - POST — borra lógicamente el comentario elegido desde el propio formulario y
//            redirige con ?borrado=1 para que el aviso de confirmación (CA-5) sobreviva
//            a la recarga.
//
// El formulario es server-side a propósito: no depende de js/app.js y la confirmación se
// muestra también cuando el navegador recarga la página.
//
// RN-005 queda declarada y su verificación diferida (D-04, design.md §5): esta página no
// implementa login, sesiones, claves ni roles. La decisión de quién es moderador sigue
// pendiente en la spec.

declare(strict_types=1);

require_once __DIR__ . '/api/moderacion.php';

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
 * horaria de referencia. Se usa el mismo criterio que index.php: d/m/Y H:i.
 */
function fechaLegible(string $fecha): string
{
    $momento = strtotime($fecha);
    return $momento === false ? $fecha : date('d/m/Y H:i', $momento);
}

/** @var array<int, array<string, mixed>> $comentarios */
$comentarios = [];
$aviso = null;
$error = null;

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'POST') {
    try {
        $resultado = borrarComentarioReportado(obtenerConexion(), $_POST['comentarioId'] ?? null);
        if ($resultado['ok']) {
            // CA-5: la confirmación viaja en la URL para sobrevivir a la recarga.
            header('Location: moderacion.php?borrado=1', true, 303);
            exit;
        }
        $error = $resultado['mensaje'];
    } catch (Throwable $fallo) {
        // PENDIENTE: la spec no fija el texto para un fallo del servidor al borrar.
        $error = 'No se pudo borrar el comentario';
    }
}

// CA-5: el aviso se muestra al volver de la redirección posterior al borrado.
if ($metodo === 'GET' && ($_GET['borrado'] ?? '') === '1') {
    $aviso = MENSAJE_BORRADO_CONFIRMADO;
}

try {
    $comentarios = listarComentariosReportados(obtenerConexion());
} catch (Throwable $fallo) {
    // PENDIENTE: la spec no fija el texto para un fallo al cargar la lista.
    $error ??= 'No se pudo cargar la lista de comentarios reportados';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moderación — Comentarios reportados</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body>
    <main>
        <h1>Comentarios reportados</h1>
        <p><a href="./">Volver a los comentarios del artículo</a></p>

        <section id="listado-reportados">
            <?php if ($aviso !== null): ?>
                <p class="aviso confirmacion" role="status"><?= e($aviso) ?></p>
            <?php endif; ?>

            <?php if ($error !== null): ?>
                <p class="error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>

            <?php if (empty($comentarios)): ?>
                <p class="vacio">No hay comentarios reportados</p>
            <?php else: ?>
                <?php foreach ($comentarios as $comentario): ?>
                    <article class="comentario reportado" data-comentario-id="<?= (int) $comentario['id'] ?>">
                        <header class="cabecera">
                            <span class="autor"><?= e($comentario['autor']) ?></span>
                            <time datetime="<?= e($comentario['fechaCreacion']) ?>"><?= e(fechaLegible($comentario['fechaCreacion'])) ?></time>
                            <span class="reportes"><?= (int) $comentario['totalReportes'] ?> reporte<?= $comentario['totalReportes'] === 1 ? '' : 's' ?></span>
                        </header>

                        <p class="contenido"><?= e($comentario['contenido']) ?></p>

                        <p class="ultimo-reporte">
                            Último reporte:
                            <time datetime="<?= e($comentario['ultimoReporte']) ?>"><?= e(fechaLegible($comentario['ultimoReporte'])) ?></time>
                        </p>

                        <!-- F-MOD-002 CA-1 · borrado lógico desde la página del moderador -->
                        <form class="formulario form-borrar" data-form="borrar" method="post" action="moderacion.php">
                            <input type="hidden" name="comentarioId" value="<?= (int) $comentario['id'] ?>">
                            <button type="submit">Borrar comentario</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
