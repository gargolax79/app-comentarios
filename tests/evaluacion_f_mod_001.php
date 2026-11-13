<?php
// tests/evaluacion_f_mod_001.php — App de Comentarios
// Evaluador externo del frente "reportes del lector" (patrón Stop Hook de la Semana 6).
//
// No confía en la impresión del agente: ejecuta los criterios verificables contra la
// aplicación en marcha y devuelve un resultado por criterio.
//
// Criterio de evaluación (EARS):
//   F-MOD-001 · CA-1 — "CUANDO el lector reporta un comentario e indica un motivo de
//   entre 3 y 300 caracteres, EL SISTEMA DEBERÁ registrar el reporte y mostrar el
//   comentario con la cantidad de reportes que tiene."
//   Complementarios: F-MOD-001 CA-2, CA-3 y CA-4; RN-010 (tope de 5); RN-010/RN-009
//   (no reportar comentarios borrados); F-COM-002 CA-5 (contador visible).
//
// Descomposición en preguntas de sí/no:
//   C1  ¿El reporte válido se persiste y se asocia a su comentario? (CA-1, D-02)
//   C2  ¿El comentario pasa a mostrar su cantidad de reportes? (CA-1, F-COM-002 CA-5)
//   C3  ¿El motivo inválido se rechaza sin persistir y los bordes 3/300 se aceptan?
//       (CA-2, requirements.md §3 Reporte)
//   C4  ¿Un comentario acepta como máximo 5 reportes y el sexto no se registra? (CA-3, RN-010)
//   C5  ¿Reportar un comentario borrado o inexistente se rechaza sin persistir?
//       (RN-009, D-04)
//   C6  ¿El formulario de reporte está en el HTML de cada comentario (y no en respuestas)?
//       (CA-1, CA-4, fuera de alcance: reportar respuestas)
//   C7  ¿Solo POST, y dos reportes simultáneos sobre un comentario con 4 no superan 5?
//       (RN-010, D-02)
//   C8  ¿php -l limpio y consultas preparadas (la inyección no destruye nada)? (D-01)
//
// Cómo corre (dentro del contenedor web, que tiene PDO con MySQL y la extensión curl):
//   podman exec lamp_web_1 php /var/www/html/app-comentarios-reportes/tests/evaluacion_f_mod_001.php
//
// Variables de entorno: APP_BASE_URL (por defecto http://127.0.0.1 + la ruta donde vive
// index.php), DB_* (las de la app).
//
// Los datos que crea son fixtures de la evaluación con una marca única y se borran
// físicamente al final: es limpieza de laboratorio, no el borrado lógico de la
// moderación (D-04), que nunca borra físicamente. No toca filas ajenas ni depende de
// conteos globales: la base app_comentarios es compartida con otros procesos.

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$raizApp = dirname(__DIR__);
$docRoot = getenv('DOCUMENT_ROOT') ?: dirname($raizApp);
$rutaApp = str_replace($docRoot, '', $raizApp);
$BASE = rtrim(getenv('APP_BASE_URL') ?: ('http://127.0.0.1' . $rutaApp), '/');
$MARCA = 'EVAL-FMOD-001-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

/** @var array<int, array{id: string, ok: bool, detalle: string}> $resultados */
$resultados = [];
/** @var string[] $fallos */
$fallos = [];
/** @var int[] $comentariosCreados */
$comentariosCreados = [];
/** @var int[] $reportesCreados */
$reportesCreados = [];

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

function peticion(string $metodo, string $ruta, ?array $cuerpo = null): array
{
    global $BASE;

    $curl = curl_init($BASE . $ruta);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_TIMEOUT        => 20,
    ]);
    if ($cuerpo !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
        curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    $crudo = (string) curl_exec($curl);
    $codigo = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $fallo = curl_error($curl);
    curl_close($curl);
    $json = json_decode($crudo, true);

    return [
        'codigo' => $codigo,
        'json' => is_array($json) ? $json : [],
        'crudo' => $crudo,
        'fallo' => $fallo,
    ];
}

/**
 * Envía varios reportes en paralelo sobre el mismo endpoint.
 * Sirve para verificar que el tope de RN-010 no se supere con dos envíos simultáneos.
 *
 * @param array<int, array> $cuerpos
 * @return array<int, array{codigo: int, json: array}>
 */
function peticionesSimultaneas(array $cuerpos): array
{
    global $BASE;

    $multi = curl_multi_init();
    $manejadores = [];
    foreach ($cuerpos as $indice => $cuerpo) {
        $curl = curl_init($BASE . '/api/reportes.php');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 20,
        ]);
        curl_multi_add_handle($multi, $curl);
        $manejadores[$indice] = $curl;
    }

    do {
        $estado = curl_multi_exec($multi, $activos);
        if ($activos > 0) {
            curl_multi_select($multi, 1.0);
        }
    } while ($activos > 0 && $estado === CURLM_OK);

    $salidas = [];
    foreach ($manejadores as $indice => $curl) {
        $json = json_decode((string) curl_multi_getcontent($curl), true);
        $salidas[$indice] = [
            'codigo' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE),
            'json' => is_array($json) ? $json : [],
        ];
        curl_multi_remove_handle($multi, $curl);
    }
    curl_multi_close($multi);

    return $salidas;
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
 * Cantidad de reportes de un comentario, contada solo para esa fila: no depende del
 * total global de la tabla compartida.
 */
function totalReportes(PDO $pdo, int $comentarioId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM reportes WHERE comentario_id = :id');
    $stmt->execute([':id' => $comentarioId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Crea un comentario fixture y devuelve su id (0 si falló).
 */
function crearComentario(PDO $pdo, string $marca, string $sufijo): int
{
    global $comentariosCreados;

    $r = peticion('POST', '/api/comentarios.php', [
        'autor' => 'Eva Evaluadora',
        'contenido' => "Comentario {$sufijo} {$marca}",
    ]);
    $id = (int) ($r['json']['id'] ?? 0);
    if ($id > 0) {
        $comentariosCreados[] = $id;
    }
    return $id;
}

$pdo = obtenerConexion();

echo "=== Evaluación {$MARCA} — base {$BASE}\n\n";

// ---------------------------------------------------------------------------
// C1 · El reporte válido se persiste y se asocia a su comentario (F-MOD-001 CA-1,
//      D-02: o se guarda el reporte completo o no se guarda nada)
// ---------------------------------------------------------------------------
$idComentario = crearComentario($pdo, $MARCA, 'principal');
afirmar($idComentario > 0, 'no se pudo crear el comentario fixture');

$motivo = "Motivo de evaluación {$MARCA}";
$r = peticion('POST', '/api/reportes.php', [
    'comentarioId' => $idComentario,
    'motivo' => $motivo,
]);
$idReporte = (int) ($r['json']['id'] ?? 0);
if ($idReporte > 0) {
    $reportesCreados[] = $idReporte;
}

afirmar($r['codigo'] === 201, "el reporte no se registró (código {$r['codigo']}, cuerpo {$r['crudo']})");
afirmar(($r['json']['ok'] ?? null) === true, 'la respuesta no incluye ok: true');
afirmar($idReporte > 0, 'la respuesta no devuelve el id del reporte');
afirmar(($r['json']['totalReportes'] ?? null) === 1, 'la respuesta no informa totalReportes = 1');

$stmt = $pdo->prepare('SELECT comentario_id, motivo, fecha_reporte FROM reportes WHERE id = :id');
$stmt->execute([':id' => $idReporte]);
$fila = $stmt->fetch();
afirmar($fila !== false, 'el reporte no está en la base');
if ($fila !== false) {
    afirmar((int) $fila['comentario_id'] === $idComentario, 'el reporte apunta a otro comentario');
    afirmar($fila['motivo'] === $motivo, 'el motivo no se guardó literal');
    afirmar($fila['fecha_reporte'] !== '' && $fila['fecha_reporte'] !== null, 'el reporte no guardó su fecha');
}
evaluar('C1', 'el reporte válido se persiste, se asocia al comentario y devuelve 201 con ok, id y totalReportes');

// ---------------------------------------------------------------------------
// C2 · El comentario pasa a mostrar su cantidad de reportes (F-MOD-001 CA-1,
//      F-COM-002 CA-5). Se refresca la fecha del fixture para que quede en el tope de
//      20 del listado aunque otro proceso cree comentarios en paralelo.
// ---------------------------------------------------------------------------
$artComentario = null;
for ($intento = 0; $intento < 3 && !($artComentario instanceof DOMNode); $intento++) {
    $stmt = $pdo->prepare('UPDATE comentarios SET fecha_creacion = :fecha WHERE id = :id');
    $stmt->execute([':fecha' => date('Y-m-d H:i:s'), ':id' => $idComentario]);

    $dom = documento(pagina('/'));
    $artComentario = $dom->query("//article[@class='comentario'][@data-comentario-id='{$idComentario}']")->item(0);
}

afirmar($artComentario instanceof DOMNode, 'el comentario reportado no aparece en el listado');
if ($artComentario instanceof DOMNode) {
    $contador = $dom->query('.//span[contains(@class, "reportes")]', $artComentario)->item(0);
    afirmar($contador instanceof DOMNode, 'el comentario no muestra su cantidad de reportes');
    if ($contador instanceof DOMNode) {
        afirmar(trim($contador->textContent) !== '' && str_contains($contador->textContent, '1'), 'el contador no muestra 1 reporte: "' . trim($contador->textContent) . '"');
    }
}
evaluar('C2', 'el comentario pasa a mostrarse con la cantidad de reportes que tiene');

// ---------------------------------------------------------------------------
// C3 · Motivo inválido rechazado sin persistir; bordes 3 y 300 aceptados
//      (F-MOD-001 CA-2, requirements.md §3 Reporte: motivo de 3 a 300 caracteres)
// ---------------------------------------------------------------------------
$antes = totalReportes($pdo, $idComentario);

$casos = [
    ['vacío', ['motivo' => ''], 'El motivo es obligatorio'],
    ['solo espacios', ['motivo' => '     '], 'El motivo es obligatorio'],
    ['menos de 3 caracteres', ['motivo' => 'ab'], 'El motivo es obligatorio'],
    ['301 caracteres', ['motivo' => str_repeat('x', 301)], 'El motivo no puede superar los 300 caracteres'],
];

foreach ($casos as [$nombre, $cambios, $esperado]) {
    $cuerpo = array_merge(['comentarioId' => $idComentario, 'motivo' => "Motivo válido {$MARCA}"], $cambios);
    $r = peticion('POST', '/api/reportes.php', $cuerpo);
    afirmar($r['codigo'] === 422, "{$nombre}: se respondió {$r['codigo']} en lugar de 422");
    afirmar(($r['json']['error'] ?? '') === $esperado, "{$nombre}: mensaje \"" . ($r['json']['error'] ?? '') . "\" en lugar de \"{$esperado}\"");
}

// Sin el campo motivo en el cuerpo del pedido (F-MOD-001 CA-2, CA-4).
$r = peticion('POST', '/api/reportes.php', ['comentarioId' => $idComentario]);
afirmar($r['codigo'] === 422, "sin motivo: se respondió {$r['codigo']} en lugar de 422");
afirmar(($r['json']['error'] ?? '') === 'El motivo es obligatorio', 'sin motivo: mensaje "' . ($r['json']['error'] ?? '') . '" en lugar de "El motivo es obligatorio"');

afirmar(totalReportes($pdo, $idComentario) === $antes, 'se registraron reportes con motivo inválido');

// Bordes válidos: 3 y 300 caracteres se aceptan (requirements.md §3).
$r3 = peticion('POST', '/api/reportes.php', ['comentarioId' => $idComentario, 'motivo' => 'abc']);
afirmar($r3['codigo'] === 201, "3 caracteres: se respondió {$r3['codigo']} en lugar de 201");
if (($r3['json']['id'] ?? 0) > 0) {
    $reportesCreados[] = (int) $r3['json']['id'];
}

$r300 = peticion('POST', '/api/reportes.php', ['comentarioId' => $idComentario, 'motivo' => str_repeat('m', 300)]);
afirmar($r300['codigo'] === 201, "300 caracteres: se respondió {$r300['codigo']} en lugar de 201");
if (($r300['json']['id'] ?? 0) > 0) {
    $reportesCreados[] = (int) $r300['json']['id'];
}
evaluar('C3', 'el motivo fuera de 3..300 se rechaza con el mensaje esperado y no persiste; los bordes se aceptan');

// ---------------------------------------------------------------------------
// C4 · Tope de 5 reportes por comentario (F-MOD-001 CA-3, RN-010)
// ---------------------------------------------------------------------------
$idTope = crearComentario($pdo, $MARCA, 'tope');
afirmar($idTope > 0, 'no se pudo crear el comentario del tope');

for ($i = 1; $i <= 5; $i++) {
    $r = peticion('POST', '/api/reportes.php', [
        'comentarioId' => $idTope,
        'motivo' => "Reporte del tope {$i} {$MARCA}",
    ]);
    afirmar($r['codigo'] === 201, "reporte {$i} de 5: se respondió {$r['codigo']} en lugar de 201");
    afirmar(($r['json']['totalReportes'] ?? null) === $i, "reporte {$i}: totalReportes incorrecto");
    if (($r['json']['id'] ?? 0) > 0) {
        $reportesCreados[] = (int) $r['json']['id'];
    }
}

$r = peticion('POST', '/api/reportes.php', [
    'comentarioId' => $idTope,
    'motivo' => "Sexto reporte {$MARCA}",
]);
afirmar($r['codigo'] === 422, "el sexto reporte respondió {$r['codigo']} en lugar de 422");
afirmar(($r['json']['error'] ?? '') === 'El comentario ya alcanzó el máximo de reportes', 'mensaje del tope incorrecto: "' . ($r['json']['error'] ?? '') . '"');
afirmar(totalReportes($pdo, $idTope) === 5, 'el comentario no quedó con exactamente 5 reportes');
evaluar('C4', 'el comentario acepta 5 reportes y el sexto se rechaza sin registrarse');

// ---------------------------------------------------------------------------
// C5 · Comentario borrado o inexistente: no se puede reportar (RN-009, D-04)
// ---------------------------------------------------------------------------
$idBorrado = crearComentario($pdo, $MARCA, 'borrado');
afirmar($idBorrado > 0, 'no se pudo crear el comentario que se va a borrar');

$stmt = $pdo->prepare('UPDATE comentarios SET borrado = TRUE WHERE id = :id');
$stmt->execute([':id' => $idBorrado]);

$r = peticion('POST', '/api/reportes.php', [
    'comentarioId' => $idBorrado,
    'motivo' => "Reporte a comentario borrado {$MARCA}",
]);
afirmar($r['codigo'] === 422, "reportar un comentario borrado respondió {$r['codigo']} en lugar de 422");
afirmar(($r['json']['error'] ?? '') === 'El comentario ya no está disponible', 'mensaje del comentario borrado incorrecto: "' . ($r['json']['error'] ?? '') . '"');
afirmar(totalReportes($pdo, $idBorrado) === 0, 'se registró un reporte sobre un comentario borrado');

$idInexistente = 4294967295; // extremo superior de INT UNSIGNED: nunca es un id real
$r = peticion('POST', '/api/reportes.php', [
    'comentarioId' => $idInexistente,
    'motivo' => "Reporte a comentario inexistente {$MARCA}",
]);
afirmar($r['codigo'] === 422, "reportar un comentario inexistente respondió {$r['codigo']} en lugar de 422");
afirmar(($r['json']['error'] ?? '') === 'El comentario ya no está disponible', 'mensaje del comentario inexistente incorrecto: "' . ($r['json']['error'] ?? '') . '"');

$r = peticion('POST', '/api/reportes.php', [
    'comentarioId' => 'no-es-un-id',
    'motivo' => "Reporte con id inválido {$MARCA}",
]);
afirmar($r['codigo'] === 422, "un comentarioId no numérico respondió {$r['codigo']} en lugar de 422");
afirmar(($r['json']['error'] ?? '') === 'El comentario ya no está disponible', 'mensaje del comentarioId inválido incorrecto');
evaluar('C5', 'reportar un comentario borrado o inexistente se rechaza sin persistir');

// ---------------------------------------------------------------------------
// C6 · El formulario de reporte está en cada comentario (F-MOD-001 CA-1 y CA-4:
//      el reporte solo existe si se envía; fuera de alcance: reportar respuestas)
// ---------------------------------------------------------------------------
$dom = documento(pagina('/'));
$form = $dom->query("//article[@class='comentario'][@data-comentario-id='{$idComentario}']//form[@data-form='reporte']")->item(0);
afirmar($form instanceof DOMNode, 'no hay formulario de reporte dentro del comentario');

if ($form instanceof DOMNode) {
    afirmar($form->getAttribute('data-endpoint') === 'api/reportes.php', 'el formulario no apunta a api/reportes.php');

    $oculto = $dom->query(".//input[@type='hidden'][@name='comentarioId']", $form)->item(0);
    afirmar($oculto instanceof DOMNode, 'el formulario no tiene el campo oculto comentarioId');
    if ($oculto instanceof DOMNode) {
        afirmar($oculto->getAttribute('value') === (string) $idComentario, 'el campo oculto comentarioId no lleva el id del comentario');
    }

    afirmar($dom->query(".//textarea[@name='motivo']", $form)->length > 0, 'el formulario no tiene el textarea motivo');

    $boton = $dom->query(".//button[@type='submit']", $form)->item(0);
    afirmar($boton instanceof DOMNode, 'el formulario no tiene botón de envío');
    if ($boton instanceof DOMNode) {
        afirmar(str_contains($boton->textContent, 'Reportar'), 'el botón no dice "Reportar": "' . trim($boton->textContent) . '"');
    }
}

afirmar($dom->query("//article[@class='respuesta']//*[@data-form='reporte']")->length === 0, 'hay una acción de reporte dentro de una respuesta (fuera de alcance)');
evaluar('C6', 'el formulario de reporte está dentro de cada comentario con comentarioId, motivo y botón Reportar');

// ---------------------------------------------------------------------------
// C7 · Solo POST y tope de 5 ante reportes simultáneos (RN-010, D-02)
// ---------------------------------------------------------------------------
foreach (['GET', 'PUT', 'DELETE'] as $metodo) {
    $r = peticion($metodo, '/api/reportes.php');
    afirmar($r['codigo'] === 405, "{$metodo} respondió {$r['codigo']} en lugar de 405");
}

$idConcurrente = crearComentario($pdo, $MARCA, 'concurrente');
afirmar($idConcurrente > 0, 'no se pudo crear el comentario de concurrencia');

for ($i = 1; $i <= 4; $i++) {
    $r = peticion('POST', '/api/reportes.php', [
        'comentarioId' => $idConcurrente,
        'motivo' => "Reporte previo {$i} {$MARCA}",
    ]);
    afirmar($r['codigo'] === 201, "reporte previo {$i}: se respondió {$r['codigo']} en lugar de 201");
    if (($r['json']['id'] ?? 0) > 0) {
        $reportesCreados[] = (int) $r['json']['id'];
    }
}

$simultaneos = peticionesSimultaneas([
    ['comentarioId' => $idConcurrente, 'motivo' => "Reporte simultáneo A {$MARCA}"],
    ['comentarioId' => $idConcurrente, 'motivo' => "Reporte simultáneo B {$MARCA}"],
]);
$codigos = array_column($simultaneos, 'codigo');
sort($codigos);
afirmar($codigos === [201, 422], 'con 4 reportes previos, dos envíos simultáneos devolvieron [' . implode(', ', $codigos) . '] en lugar de [201, 422]');
foreach ($simultaneos as $salida) {
    if ($salida['codigo'] === 201 && ($salida['json']['id'] ?? 0) > 0) {
        $reportesCreados[] = (int) $salida['json']['id'];
    }
}
afirmar(totalReportes($pdo, $idConcurrente) === 5, 'los reportes simultáneos dejaron ' . totalReportes($pdo, $idConcurrente) . ' reportes en lugar de 5');
evaluar('C7', 'solo POST y el tope de 5 se respeta también con dos reportes simultáneos');

// ---------------------------------------------------------------------------
// C8 · Linter limpio y consultas preparadas (D-01, api/AGENTS.md)
// ---------------------------------------------------------------------------
$archivos = [];
$iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/..'));
foreach ($iterador as $archivo) {
    if ($archivo->isFile() && $archivo->getExtension() === 'php') {
        $archivos[] = $archivo->getPathname();
    }
}
sort($archivos);
foreach ($archivos as $archivo) {
    $salida = (string) shell_exec('php -l ' . escapeshellarg($archivo) . ' 2>&1');
    afirmar(str_contains($salida, 'No syntax errors detected'), basename($archivo) . ': ' . trim($salida));
}

// Inyección: el motivo se guarda literal y la tabla sobrevive.
$inyeccion = "'; DROP TABLE reportes; -- {$MARCA}";
$r = peticion('POST', '/api/reportes.php', [
    'comentarioId' => $idComentario,
    'motivo' => $inyeccion,
]);
afirmar($r['codigo'] === 201, "el reporte con intento de inyección no se guardó (código {$r['codigo']})");
if (($r['json']['id'] ?? 0) > 0) {
    $reportesCreados[] = (int) $r['json']['id'];
    $stmt = $pdo->prepare('SELECT motivo FROM reportes WHERE id = :id');
    $stmt->execute([':id' => (int) $r['json']['id']]);
    afirmar($stmt->fetchColumn() === $inyeccion, 'el motivo no se guardó literal');
}
$tabla = $pdo->query("SHOW TABLES LIKE 'reportes'")->fetchColumn();
afirmar($tabla === 'reportes', 'la tabla reportes no existe: la consulta no estaba preparada');
evaluar('C8', 'linter limpio en todos los archivos y consultas preparadas (la inyección no destruye nada)');

// ---------------------------------------------------------------------------
// Limpieza de los fixtures de la evaluación: solo las filas propias
// ---------------------------------------------------------------------------
if ($reportesCreados !== []) {
    $ids = implode(',', array_map('intval', $reportesCreados));
    $pdo->exec("DELETE FROM reportes WHERE id IN ({$ids})");
}
if ($comentariosCreados !== []) {
    $ids = implode(',', array_map('intval', $comentariosCreados));
    $pdo->exec("DELETE FROM reportes WHERE comentario_id IN ({$ids})");
    $pdo->exec("DELETE FROM respuestas WHERE comentario_id IN ({$ids})");
    $pdo->exec("DELETE FROM comentarios WHERE id IN ({$ids})");
}

// ---------------------------------------------------------------------------
// Resultado
// ---------------------------------------------------------------------------
$fallosTotales = count(array_filter($resultados, static fn (array $r): bool => !$r['ok']));
echo "\n--- Resultado: " . (count($resultados) - $fallosTotales) . '/' . count($resultados) . " criterios en verde\n";
exit($fallosTotales === 0 ? 0 : 1);
