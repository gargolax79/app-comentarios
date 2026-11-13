<?php
// tests/evaluacion_f_mod_002.php — App de Comentarios
// Evaluador externo del criterio de evaluación de la Semana 9 (patrón Stop Hook).
//
// No confía en la impresión del agente: ejecuta los criterios verificables contra la
// aplicación en marcha y devuelve un resultado por criterio.
//
// Criterios de evaluación (EARS):
//   F-MOD-002 · CA-1 — el comentario reportado que el moderador borra deja de ser visible
//   y tampoco se muestran sus respuestas.
//   F-MOD-002 · CA-2 — el lector no encuentra ninguna acción para borrar un comentario.
//   F-MOD-002 · CA-3 — el comentario borrado no reaparece al recargar el listado.
//   F-MOD-002 · CA-4 — la lista de reportados muestra contenido, autor, fecha y cantidad de
//   reportes, ordenada del reporte más reciente al más antiguo.
//   F-MOD-002 · CA-5 — se muestra un aviso de confirmación y el comentario deja de figurar.
//   RN-009 · D-04 — borrado lógico: se conservan el registro, sus respuestas y sus reportes.
//
// Descomposición en preguntas de sí/no:
//   C1  ¿La API lista solo comentarios reportados y no borrados, con los campos requeridos?
//   C2  ¿El orden es del reporte más reciente al más antiguo, con desempate por id mayor?
//   C3  ¿El borrado es lógico, conserva reportes y respuestas y rechaza casos inválidos?
//   C4  ¿Tras el borrado el comentario y sus respuestas desaparecen del listado del lector?
//   C5  ¿La página del moderador muestra autor, contenido, fecha y cantidad de reportes?
//   C6  ¿El borrado server-side confirma con un aviso que sobrevive a la recarga?
//   C7  ¿La página del moderador no está enlazada desde index.php y el lector no ve borrar?
//   C8  ¿Linter limpio, sin DELETE físico y sin autenticación inventada?
//
// Cómo corre (dentro del contenedor web, que tiene PDO con MySQL y la extensión curl):
//   podman exec lamp_web_1 php /var/www/html/app-comentarios-moderacion/tests/evaluacion_f_mod_002.php
//
// Variables de entorno: APP_BASE_URL (por defecto http://127.0.0.1 + la ruta donde vive
// index.php), DB_* (las de la app).
//
// Los datos que crea son fixtures de la evaluación y se borran al final: es limpieza de
// laboratorio, no el borrado lógico de la moderación (D-04), que nunca borra físicamente.
// La marca es única para no tocar filas de otros procesos que usen la misma base.

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$raizApp = dirname(__DIR__);
$docRoot = getenv('DOCUMENT_ROOT') ?: dirname($raizApp);
$rutaApp = str_replace($docRoot, '', $raizApp);
$BASE = rtrim(getenv('APP_BASE_URL') ?: ('http://127.0.0.1' . $rutaApp), '/');
$MARCA = 'EVAL-FMOD-002-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

/** @var array<int, array{id: string, ok: bool, detalle: string}> $resultados */
$resultados = [];
/** @var string[] $fallos */
$fallos = [];
/** @var int[] $comentariosCreados */
$comentariosCreados = [];

function afirmar(bool $condicion, string $mensaje): void
{
    global $fallos;
    if (!$condicion) {
        $fallos[] = $mensaje;
    }
}

function evaluar(string $id, string $descripcion): void
{
    global $fallos, $resultados;
    $detalle = $fallos === [] ? $descripcion : implode(' | ', $fallos);
    $resultados[] = ['id' => $id, 'ok' => $fallos === [], 'detalle' => $detalle];
    printf("[%s] %-3s %s\n", $fallos === [] ? 'PASA' : 'NO PASA', $id, $detalle);
    $fallos = [];
}

/**
 * Petición HTTP JSON (método y cuerpo opcionales).
 * @return array{codigo: int, json: array, crudo: string, cabeceras: string, fallo: string}
 */
function peticion(string $metodo, string $ruta, ?array $cuerpo = null, array $extra = []): array
{
    global $BASE;

    $curl = curl_init($BASE . $ruta);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HEADER         => true,
    ] + $extra);
    if ($cuerpo !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
        curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    $respuesta = (string) curl_exec($curl);
    $codigo = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $tamanoCabecera = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $fallo = (string) curl_error($curl);
    curl_close($curl);

    $cabeceras = substr($respuesta, 0, $tamanoCabecera);
    $crudo = substr($respuesta, $tamanoCabecera);
    $json = json_decode($crudo, true);

    return [
        'codigo' => $codigo,
        'json' => is_array($json) ? $json : [],
        'crudo' => $crudo,
        'cabeceras' => $cabeceras,
        'fallo' => $fallo,
    ];
}

/**
 * Envía el formulario server-side de la página del moderador (urlencoded, sin seguir
 * el redirect) para poder comprobar la redirección con ?borrado=1.
 * @return array{codigo: int, crudo: string, cabeceras: string, fallo: string}
 */
function formulario(string $ruta, array $campos): array
{
    global $BASE;

    $curl = curl_init($BASE . $ruta);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($campos),
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HEADER         => true,
    ]);
    $respuesta = (string) curl_exec($curl);
    $codigo = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $tamanoCabecera = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $fallo = (string) curl_error($curl);
    curl_close($curl);

    return [
        'codigo' => $codigo,
        'crudo' => substr($respuesta, $tamanoCabecera),
        'cabeceras' => substr($respuesta, 0, $tamanoCabecera),
        'fallo' => $fallo,
    ];
}

function pagina(string $ruta = '/'): string
{
    global $BASE;

    $curl = curl_init($BASE . $ruta);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    $html = (string) curl_exec($curl);
    curl_close($curl);
    return $html;
}

/**
 * Devuelve el código PHP sin comentarios, para revisar mecanismos reales y no la
 * documentación que los declara fuera de alcance.
 */
function codigoSinComentarios(string $php): string
{
    $codigo = '';
    foreach (token_get_all($php) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $codigo .= $token[1];
            continue;
        }
        $codigo .= $token;
    }
    return $codigo;
}

function documento(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    return new DOMXPath($doc);
}

/**
 * Extrae el JSON del listado de la API de moderación.
 * @return array<int, array<string, mixed>>
 */
function comentariosReportados(): array
{
    $respuesta = peticion('GET', '/api/moderacion.php');
    $comentarios = $respuesta['json']['comentarios'] ?? null;
    return is_array($comentarios) ? $comentarios : [];
}

/**
 * @param array<int, array<string, mixed>> $comentarios
 * @return array<int, array<string, mixed>>|null
 */
function buscarComentario(array $comentarios, int $id): ?array
{
    foreach ($comentarios as $comentario) {
        if ((int) ($comentario['id'] ?? 0) === $id) {
            return $comentario;
        }
    }
    return null;
}

$pdo = obtenerConexion();

echo "=== Evaluación {$MARCA} — base {$BASE}\n\n";

// ---------------------------------------------------------------------------
// Fixtures: comentarios con y sin reportes, uno ya borrado y un empate de fecha
// de reporte. Se crean con PDO para fijar fechas y no depender de otros módulos.
// ---------------------------------------------------------------------------
$ahora = time();
$fechaComentario = static fn (int $desplazamiento): string => date('Y-m-d H:i:s', $ahora + 3600 + $desplazamiento);

/**
 * Crea un comentario de fixture y devuelve su id.
 */
function crearComentario(PDO $pdo, string $marca, string $etiqueta, string $fecha, bool $borrado): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO comentarios (autor, contenido, fecha_creacion, borrado)
         VALUES (:autor, :contenido, :fecha_creacion, :borrado)'
    );
    $stmt->execute([
        ':autor' => "Moderación {$etiqueta}",
        ':contenido' => "Comentario reportado {$etiqueta} {$marca}",
        ':fecha_creacion' => $fecha,
        ':borrado' => $borrado ? 1 : 0,
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * Inserta un reporte de fixture con una fecha explícita.
 */
function crearReporte(PDO $pdo, int $comentarioId, string $marca, string $fecha): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO reportes (comentario_id, motivo, fecha_reporte)
         VALUES (:comentario_id, :motivo, :fecha_reporte)'
    );
    $stmt->execute([
        ':comentario_id' => $comentarioId,
        ':motivo' => "Motivo de evaluación {$marca}",
        ':fecha_reporte' => $fecha,
    ]);
}

$idA = crearComentario($pdo, $MARCA, 'A', $fechaComentario(5), false);
$idB = crearComentario($pdo, $MARCA, 'B', $fechaComentario(4), false);
$idC = crearComentario($pdo, $MARCA, 'C', $fechaComentario(3), false);
$idD = crearComentario($pdo, $MARCA, 'D', $fechaComentario(2), true);
$idE = crearComentario($pdo, $MARCA, 'E', $fechaComentario(1), false);
$idF = crearComentario($pdo, $MARCA, 'F', $fechaComentario(0), false);

foreach ([$idA, $idB, $idC, $idD, $idE, $idF] as $id) {
    if ($id > 0) {
        $comentariosCreados[] = $id;
    }
}

crearReporte($pdo, $idA, $MARCA, '2020-01-01 10:00:00');
crearReporte($pdo, $idA, $MARCA, '2020-02-01 10:00:00');
crearReporte($pdo, $idB, $MARCA, '2030-01-01 10:00:00');
crearReporte($pdo, $idD, $MARCA, '2025-01-01 10:00:00');
crearReporte($pdo, $idE, $MARCA, '2021-05-05 10:00:00');
crearReporte($pdo, $idF, $MARCA, '2021-05-05 10:00:00');

// Una respuesta al comentario A: debe conservarse tras el borrado lógico (D-04, RN-009).
$stmt = $pdo->prepare(
    'INSERT INTO respuestas (comentario_id, autor, contenido, fecha_creacion)
     VALUES (:comentario_id, :autor, :contenido, :fecha_creacion)'
);
$stmt->execute([
    ':comentario_id' => $idA,
    ':autor' => 'Beto Evaluador',
    ':contenido' => "Respuesta del comentario reportado {$MARCA}",
    ':fecha_creacion' => $fechaComentario(6),
]);
$idRespuestaA = (int) $pdo->lastInsertId();

// ---------------------------------------------------------------------------
// C1 · La API lista solo reportados no borrados, con los campos requeridos
//      (F-MOD-002 CA-4, CA-3, RN-009)
// ---------------------------------------------------------------------------
$comentarios = comentariosReportados();
afirmar($comentarios !== [], 'la API no devolvió la lista de comentarios reportados (¿404 o JSON inválido?)');

$esperados = [
    $idA => 2,
    $idB => 1,
    $idE => 1,
    $idF => 1,
];

foreach ($esperados as $id => $total) {
    $encontrado = buscarComentario($comentarios, $id);
    afirmar($encontrado !== null, "el comentario reportado {$id} no aparece en la lista");
    if ($encontrado === null) {
        continue;
    }
    afirmar(($encontrado['totalReportes'] ?? null) === $total, "el comentario {$id} informa " . var_export($encontrado['totalReportes'] ?? null, true) . " reportes en lugar de {$total}");
    afirmar(is_string($encontrado['autor'] ?? null) && $encontrado['autor'] !== '', "el comentario {$id} no expone autor");
    afirmar(is_string($encontrado['contenido'] ?? null) && str_contains((string) $encontrado['contenido'], $MARCA), "el comentario {$id} no expone el contenido");
    afirmar(is_string($encontrado['fechaCreacion'] ?? null) && $encontrado['fechaCreacion'] !== '', "el comentario {$id} no expone fechaCreacion");
    afirmar(is_string($encontrado['ultimoReporte'] ?? null) && $encontrado['ultimoReporte'] !== '', "el comentario {$id} no expone ultimoReporte");
}

if ($idA > 0) {
    $encontradoA = buscarComentario($comentarios, $idA);
    afirmar(($encontradoA['ultimoReporte'] ?? '') === '2020-02-01 10:00:00', 'ultimoReporte no es el reporte más reciente del comentario A');
}
afirmar(buscarComentario($comentarios, $idC) === null, 'un comentario sin reportes aparece en la lista de reportados');
afirmar(buscarComentario($comentarios, $idD) === null, 'un comentario ya borrado aparece en la lista de reportados');

$sinReportes = array_filter($comentarios, static fn (array $c): bool => (int) ($c['totalReportes'] ?? 0) < 1);
afirmar($sinReportes === [], 'la lista incluye comentarios con menos de un reporte');
evaluar('C1', 'la API lista solo comentarios reportados y no borrados, con id, autor, contenido, fechaCreacion, totalReportes y ultimoReporte');

// ---------------------------------------------------------------------------
// C2 · Orden por reporte más reciente con desempate por id mayor (CA-4, D-03)
// ---------------------------------------------------------------------------
$idsPropios = array_keys($esperados);
$orden = [];
foreach ($comentarios as $comentario) {
    $id = (int) ($comentario['id'] ?? 0);
    if (in_array($id, $idsPropios, true)) {
        $orden[] = $id;
    }
}

afirmar(count($orden) === count($idsPropios), 'faltan comentarios propios en el listado para evaluar el orden');
afirmar(
    $orden === [$idB, $idF, $idE, $idA],
    'el orden no va del reporte más reciente al más antiguo con desempate por id mayor: ' . implode(',', $orden)
);
evaluar('C2', 'el orden es del reporte más reciente al más antiguo, con desempate por id mayor');

// ---------------------------------------------------------------------------
// C3 · Borrado lógico que conserva reportes y respuestas, y rechazos (CA-1, RN-009, D-04)
// ---------------------------------------------------------------------------
$respuestasAntes = (int) $pdo->query("SELECT COUNT(*) FROM respuestas WHERE comentario_id = {$idA}")->fetchColumn();
$reportesAntes = (int) $pdo->query("SELECT COUNT(*) FROM reportes WHERE comentario_id = {$idA}")->fetchColumn();

$borrado = peticion('POST', '/api/moderacion.php', ['comentarioId' => $idA, 'accion' => 'borrar']);
afirmar($borrado['codigo'] === 200, "el borrado respondió {$borrado['codigo']} y no 200");
afirmar(($borrado['json']['ok'] ?? null) === true, 'la respuesta del borrado no informa ok = true');
afirmar(($borrado['json']['mensaje'] ?? '') === 'El comentario se borró correctamente', 'el mensaje de confirmación de la API no es el esperado: "' . ($borrado['json']['mensaje'] ?? '') . '"');

$stmt = $pdo->prepare('SELECT borrado FROM comentarios WHERE id = :id');
$stmt->execute([':id' => $idA]);
$filaA = $stmt->fetch();
afirmar($filaA !== false, 'el comentario borrado se eliminó físicamente de la base');
afirmar($filaA !== false && (bool) $filaA['borrado'] === true, 'la columna borrado no quedó en TRUE');

$respuestasDespues = (int) $pdo->query("SELECT COUNT(*) FROM respuestas WHERE comentario_id = {$idA}")->fetchColumn();
$reportesDespues = (int) $pdo->query("SELECT COUNT(*) FROM reportes WHERE comentario_id = {$idA}")->fetchColumn();
afirmar($respuestasDespues === $respuestasAntes && $respuestasDespues > 0, "las respuestas no se conservaron: {$respuestasAntes} → {$respuestasDespues}");
afirmar($reportesDespues === $reportesAntes && $reportesDespues > 0, "los reportes no se conservaron: {$reportesAntes} → {$reportesDespues}");

// Casos rechazados: inexistente, ya borrado y sin reportes.
$idInexistente = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM comentarios')->fetchColumn() + 1000000;
$rechazos = [
    ['inexistente', $idInexistente, 'El comentario ya no está disponible'],
    ['ya borrado', $idD, 'El comentario ya no está disponible'],
    ['sin reportes', $idC, 'El comentario no tiene reportes'],
];
foreach ($rechazos as [$nombre, $id, $esperado]) {
    $r = peticion('POST', '/api/moderacion.php', ['comentarioId' => $id, 'accion' => 'borrar']);
    afirmar(in_array($r['codigo'], [409, 422], true), "{$nombre}: se respondió {$r['codigo']} en lugar de 409/422");
    afirmar(($r['json']['error'] ?? '') === $esperado, "{$nombre}: mensaje \"" . ($r['json']['error'] ?? '') . "\" en lugar de \"{$esperado}\"");
}

$stmt = $pdo->prepare('SELECT borrado FROM comentarios WHERE id = :id');
$stmt->execute([':id' => $idC]);
afirmar((bool) $stmt->fetchColumn() === false, 'un comentario sin reportes quedó borrado');
evaluar('C3', 'el borrado es lógico, conserva reportes y respuestas y rechaza inexistente, ya borrado y sin reportes');

// ---------------------------------------------------------------------------
// C4 · El comentario borrado y sus respuestas desaparecen del listado del lector
//      (CA-1, CA-3, RN-009)
// ---------------------------------------------------------------------------
$comentarios = comentariosReportados();
afirmar(buscarComentario($comentarios, $idA) === null, 'el comentario borrado sigue en la lista de reportados');

$dom = documento(pagina('/'));
afirmar($dom->query("//article[@data-comentario-id='{$idA}']")->length === 0, 'el comentario borrado sigue en el listado del lector');
afirmar($dom->query("//*[@data-comentario-padre='{$idA}']")->length === 0, 'las respuestas del comentario borrado siguen visibles en el lector');
afirmar(!str_contains(pagina('/'), "Comentario reportado A {$MARCA}"), 'el contenido del comentario borrado sigue en el HTML del lector');
evaluar('C4', 'el comentario borrado y sus respuestas desaparecen del listado del lector y de la lista de reportados');

// ---------------------------------------------------------------------------
// C5 · La página del moderador muestra los datos de CA-4 y ofrece borrar
// ---------------------------------------------------------------------------
$htmlModeracion = pagina('/moderacion.php');
$domModeracion = documento($htmlModeracion);

foreach ([$idB, $idE, $idF] as $id) {
    $articulo = $domModeracion->query("//article[@data-comentario-id='{$id}']")->item(0);
    afirmar($articulo instanceof DOMNode, "la página del moderador no lista el comentario reportado {$id}");
    if (!$articulo instanceof DOMNode) {
        continue;
    }
    $texto = $articulo->textContent;
    afirmar(str_contains($texto, "Moderación "), "el comentario {$id} no muestra su autor");
    afirmar(str_contains($texto, $MARCA), "el comentario {$id} no muestra su contenido");
    afirmar($articulo->getElementsByTagName('time')->length > 0, "el comentario {$id} no muestra su fecha de creación");
    $reportes = $articulo->getElementsByTagName('*');
    $muestraReportes = false;
    foreach ($reportes as $nodo) {
        if (str_contains($nodo->textContent, '1 reporte')) {
            $muestraReportes = true;
            break;
        }
    }
    afirmar($muestraReportes, "el comentario {$id} no muestra la cantidad de reportes");
    afirmar($domModeracion->query("//article[@data-comentario-id='{$id}']//form[@data-form='borrar']//input[@name='comentarioId'][@value='{$id}']")->length === 1, "el comentario {$id} no ofrece la acción de borrar");
}

afirmar($domModeracion->query("//article[@data-comentario-id='{$idC}']")->length === 0, 'la página del moderador lista un comentario sin reportes');
afirmar($domModeracion->query("//article[@data-comentario-id='{$idD}']")->length === 0, 'la página del moderador lista un comentario ya borrado');
evaluar('C5', 'la página del moderador muestra autor, contenido, fecha y cantidad de reportes y ofrece borrar');

// ---------------------------------------------------------------------------
// C6 · Borrado server-side con aviso de confirmación que sobrevive a la recarga
//      (CA-5)
// ---------------------------------------------------------------------------
$envio = formulario('/moderacion.php', ['comentarioId' => $idB]);
afirmar(in_array($envio['codigo'], [302, 303], true), "el formulario respondió {$envio['codigo']} en lugar de una redirección 302/303");
afirmar((bool) preg_match('/Location:.*borrado=1/i', $envio['cabeceras']), 'la redirección no lleva ?borrado=1');

$destino = '/moderacion.php?borrado=1';
$confirmacion = pagina($destino);
afirmar(str_contains($confirmacion, 'El comentario se borró correctamente'), 'la página no muestra el aviso de confirmación');
$domConfirmacion = documento($confirmacion);
afirmar($domConfirmacion->query("//article[@data-comentario-id='{$idB}']")->length === 0, 'el comentario borrado sigue figurando en la lista del moderador');
afirmar(!str_contains(pagina('/moderacion.php'), 'El comentario se borró correctamente'), 'la página muestra la confirmación sin que se haya borrado nada');
afirmar(str_contains(pagina($destino), 'El comentario se borró correctamente'), 'la confirmación no sobrevive a la recarga');

$stmt = $pdo->prepare('SELECT borrado FROM comentarios WHERE id = :id');
$stmt->execute([':id' => $idB]);
afirmar((bool) $stmt->fetchColumn() === true, 'el borrado desde la página del moderador no marcó borrado = TRUE');
evaluar('C6', 'el borrado server-side muestra el aviso de confirmación y el comentario deja de figurar tras la recarga');

// ---------------------------------------------------------------------------
// C7 · El lector no encuentra la acción de borrar ni el enlace al moderador
//      (CA-2)
// ---------------------------------------------------------------------------
// CA-2 prohíbe una acción de borrar, no la presencia del campo comentarioId: el
// formulario de reporte de F-MOD-001 lo usa legítimamente para api/reportes.php. Por eso
// la comprobación mira el destino y la etiqueta de cada control, no el nombre del campo.
/**
 * Devuelve las violaciones de F-MOD-002 CA-2 en el HTML de un listado del lector.
 *
 * Es una función pura para poder correrla también contra HTML sintético como control
 * negativo del propio chequeo: debe rechazar un formulario de borrado, un envío a los
 * endpoints de moderación y un enlace a la página del moderador, y debe aceptar el
 * formulario de reporte de F-MOD-001 aunque envíe comentarioId.
 *
 * @return string[]
 */
function violacionesDeBorradoEnLector(string $html): array
{
    $dom = documento($html);
    $violaciones = [];

    if (stripos($html, 'moderacion.php') !== false) {
        $violaciones[] = 'el listado del lector referencia la página o el endpoint de moderación';
    }

    if ($dom->query("//form[@data-form='borrar']")->length > 0) {
        $violaciones[] = 'el listado del lector ofrece un formulario de borrado';
    }

    // Ningún formulario del lector puede enviar a la moderación, ni por action ni por
    // data-endpoint (así también se detecta un borrado por JavaScript).
    foreach ($dom->query('//form') as $formulario) {
        $destino = strtolower($formulario->getAttribute('action') . ' ' . $formulario->getAttribute('data-endpoint'));
        if (str_contains($destino, 'moderacion')) {
            $violaciones[] = 'un formulario del listado del lector envía a la moderación';
        }
    }

    // Ningún control del lector puede ofrecer la acción de borrar. Se mira la etiqueta de
    // los controles y no el texto libre: el contenido de un comentario puede decir "borrar".
    foreach ($dom->query('//button|//input[@type="submit"]|//input[@type="button"]') as $control) {
        $etiqueta = strtolower($control instanceof DOMElement && strtolower($control->tagName) === 'input'
            ? $control->getAttribute('value')
            : $control->textContent);
        if (preg_match('/\bborrar\b/u', $etiqueta) === 1) {
            $violaciones[] = 'el listado del lector muestra la acción de borrar';
        }
    }

    // Si aparece comentarioId, su único destino legítimo es el formulario de reporte.
    foreach ($dom->query("//*[@name='comentarioId']") as $campo) {
        $formulario = $campo->parentNode;
        while ($formulario instanceof DOMNode && !($formulario instanceof DOMElement && strtolower($formulario->tagName) === 'form')) {
            $formulario = $formulario->parentNode;
        }
        if (!$formulario instanceof DOMElement) {
            $violaciones[] = 'el listado del lector envía un comentarioId fuera de un formulario';
            continue;
        }
        $destino = strtolower($formulario->getAttribute('data-endpoint') . ' ' . $formulario->getAttribute('action'));
        if (!str_contains($destino, 'api/reportes.php')) {
            $violaciones[] = 'el listado del lector envía comentarioId a un destino que no es api/reportes.php';
        }
    }

    return $violaciones;
}

$htmlLector = pagina('/');
foreach (violacionesDeBorradoEnLector($htmlLector) as $violacion) {
    afirmar(false, $violacion);
}

// Control negativo del chequeo: el formulario de reporte de F-MOD-001 con comentarioId no
// es una violación, y las variantes de borrado sí lo son. Si mañana alguien agrega el
// botón de borrar o el enlace al moderador en index.php, C7 vuelve a fallar.
$reporteValido = '<main><article><form class="formulario form-reporte" data-form="reporte"'
    . ' data-endpoint="api/reportes.php" method="post">'
    . '<input type="hidden" name="comentarioId" value="7">'
    . '<textarea name="motivo"></textarea>'
    . '<button type="submit">Reportar comentario</button></form></article></main>';
afirmar(violacionesDeBorradoEnLector($reporteValido) === [], 'C7 da un falso positivo con el formulario de reporte de F-MOD-001');

$conBotonBorrar = $reporteValido . '<form data-form="borrar" data-endpoint="api/moderacion.php" method="post">'
    . '<input type="hidden" name="comentarioId" value="7"><button type="submit">Borrar comentario</button></form>';
afirmar(violacionesDeBorradoEnLector($conBotonBorrar) !== [], 'C7 no detecta un formulario de borrado agregado al listado del lector');

$conEnlaceModerador = $reporteValido . '<p><a href="moderacion.php">Moderar comentarios</a></p>';
afirmar(violacionesDeBorradoEnLector($conEnlaceModerador) !== [], 'C7 no detecta un enlace a la página del moderador');

$conComentarioIdAjeno = '<form data-form="otro" action="api/moderacion.php" method="post">'
    . '<input type="hidden" name="comentarioId" value="7"></form>';
afirmar(violacionesDeBorradoEnLector($conComentarioIdAjeno) !== [], 'C7 no detecta un comentarioId enviado fuera del formulario de reporte');
evaluar('C7', 'la página del moderador no está enlazada desde index.php y el lector no ve ninguna acción de borrar');

// ---------------------------------------------------------------------------
// C8 · Linter limpio, sin DELETE físico y sin autenticación inventada
//      (D-04, RN-005, RN-008)
// ---------------------------------------------------------------------------
$archivos = [
    __DIR__ . '/../api/moderacion.php',
    __DIR__ . '/../moderacion.php',
    __FILE__,
];
foreach ($archivos as $archivo) {
    afirmar(is_file($archivo), 'falta el archivo ' . basename($archivo));
    $salida = (string) shell_exec('php -l ' . escapeshellarg($archivo) . ' 2>&1');
    afirmar(str_contains($salida, 'No syntax errors detected'), basename($archivo) . ': ' . trim($salida));
}

$codigoApi = (string) @file_get_contents(__DIR__ . '/../api/moderacion.php');
afirmar(!preg_match('/\bDELETE\s+FROM\b/i', $codigoApi), 'api/moderacion.php contiene un DELETE físico');
$codigoPagina = (string) @file_get_contents(__DIR__ . '/../moderacion.php');
afirmar(!preg_match('/\bDELETE\s+FROM\b/i', $codigoPagina), 'moderacion.php contiene un DELETE físico');
$codigoModeracion = codigoSinComentarios($codigoApi . $codigoPagina);
foreach (['session_start(', 'MODERATOR_KEY', 'password_verify(', '$_SESSION', 'setcookie('] as $mecanismo) {
    afirmar(stripos($codigoModeracion, $mecanismo) === false, "se inventó un mecanismo de autenticación: {$mecanismo}");
}
afirmar(stripos($codigoModeracion, 'login') === false, 'se inventó un mecanismo de autenticación: login');

// Inyección: un id malformado se rechaza y las tablas sobreviven (consultas preparadas).
$r = peticion('POST', '/api/moderacion.php', ['comentarioId' => "{$idE}; DROP TABLE comentarios; --", 'accion' => 'borrar']);
afirmar(in_array($r['codigo'], [409, 422], true), "un id malformado respondió {$r['codigo']} en lugar de 409/422");
afirmar($pdo->query("SHOW TABLES LIKE 'comentarios'")->fetchColumn() === 'comentarios', 'la tabla comentarios no existe: la consulta no estaba preparada');
afirmar(buscarComentario(comentariosReportados(), $idE) !== null, 'el comentario E dejó de estar reportado tras el intento de inyección');
evaluar('C8', 'linter limpio, sin DELETE físico, sin autenticación inventada y consultas preparadas');

// ---------------------------------------------------------------------------
// Limpieza de los fixtures de la evaluación (solo filas propias)
// ---------------------------------------------------------------------------
if ($comentariosCreados !== []) {
    $ids = implode(',', array_map('intval', $comentariosCreados));
    $pdo->exec("DELETE FROM reportes WHERE comentario_id IN ({$ids})");
    $pdo->exec("DELETE FROM respuestas WHERE comentario_id IN ({$ids})");
    $pdo->exec("DELETE FROM comentarios WHERE id IN ({$ids})");
}

$restantes = (int) $pdo->query(
    'SELECT COUNT(*) FROM comentarios WHERE contenido LIKE ' . $pdo->quote('%' . $MARCA . '%')
)->fetchColumn();
echo "\n--- Fixtures propios restantes en la base: {$restantes}\n";

// ---------------------------------------------------------------------------
// Resultado
// ---------------------------------------------------------------------------
$fallosTotales = count(array_filter($resultados, static fn (array $r): bool => !$r['ok']));
echo '--- Resultado: ' . (count($resultados) - $fallosTotales) . '/' . count($resultados) . " criterios en verde\n";
exit($fallosTotales === 0 ? 0 : 1);
