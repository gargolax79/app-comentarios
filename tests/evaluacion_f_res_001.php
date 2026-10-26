<?php
// tests/evaluacion_f_res_001.php — App de Comentarios
// Evaluador externo del criterio de evaluación de la Semana 6 (patrón Stop Hook).
//
// No confía en la impresión del agente: ejecuta los criterios verificables contra la
// aplicación en marcha y devuelve un resultado por criterio.
//
// Criterio de evaluación (EARS):
//   F-RES-001 · CA-1 — "CUANDO el usuario responde a un comentario existente, EL SISTEMA
//   DEBERÁ asociar la respuesta al comentario original y mostrarla anidada debajo."
//   Complementario: F-RES-002 · CA-1 (respuestas de la más antigua a la más nueva, RN-007).
//
// Descomposición en preguntas de sí/no:
//   C1  ¿La respuesta queda asociada a su comentario padre?
//   C2  ¿La respuesta aparece debajo de su comentario padre, con autor y fecha?
//   C3  ¿El backend rechaza contenido y autor inválidos con el mensaje exacto?
//   C4  ¿Responder a un comentario borrado se rechaza sin guardar nada?
//   C5  ¿No existe ninguna forma de responder una respuesta?
//   C6  ¿Las respuestas se listan de la más antigua a la más nueva?
//   C7  ¿Tope de 10 respuestas visibles con aviso de cuántas quedan fuera?
//   C8  ¿Validación en backend, consultas preparadas y linter limpio?
//
// Cómo corre (dentro del contenedor web, que tiene PDO con MySQL y la extensión curl):
//   podman exec lamp_web_1 php /var/www/html/app-comentarios/tests/evaluacion_f_res_001.php
//
// Variables de entorno: APP_BASE_URL (por defecto http://127.0.0.1 + la ruta donde vive
// index.php), DB_* (las de la app). Ver tests/README.md para requisitos, límites y pendientes.
//
// Los datos que crea son fixtures de la evaluación y se borran al final: es limpieza de
// laboratorio, no el borrado lógico de la moderación (D-04), que nunca borra físicamente.

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$raizApp = dirname(__DIR__);
$docRoot = getenv('DOCUMENT_ROOT') ?: dirname($raizApp);
$rutaApp = str_replace($docRoot, '', $raizApp);
$BASE = rtrim(getenv('APP_BASE_URL') ?: ('http://127.0.0.1' . $rutaApp), '/');
$MARCA = 'EVAL-FRES-001-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

/** @var array<int, array{id: string, ok: bool, detalle: string}> $resultados */
$resultados = [];
/** @var string[] $fallos */
$fallos = [];
/** @var int[] $comentariosCreados */
$comentariosCreados = [];
/** @var int[] $respuestasCreadas */
$respuestasCreadas = [];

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

function totalRespuestas(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM respuestas')->fetchColumn();
}

$pdo = obtenerConexion();

echo "=== Evaluación {$MARCA} — base {$BASE}\n\n";

// ---------------------------------------------------------------------------
// C1 · La respuesta queda asociada a su comentario padre (F-RES-001 CA-1, RN-004)
// ---------------------------------------------------------------------------
$comentario = peticion('POST', '/api/comentarios.php', [
    'autor' => 'Ana Evaluadora',
    'contenido' => "Comentario de evaluación {$MARCA}",
]);
$idComentario = (int) ($comentario['json']['id'] ?? 0);
afirmar($comentario['codigo'] === 201, "el comentario padre no se creó (código {$comentario['codigo']})");

$respuesta = peticion('POST', '/api/respuestas.php', [
    'comentarioPadre' => $idComentario,
    'autor' => 'Beto Evaluador',
    'contenido' => "Respuesta de evaluación {$MARCA}",
]);
$idRespuesta = (int) ($respuesta['json']['id'] ?? 0);
afirmar($respuesta['codigo'] === 201, "la respuesta no se creó (código {$respuesta['codigo']})");

if ($idComentario > 0) {
    $comentariosCreados[] = $idComentario;
}
if ($idRespuesta > 0) {
    $respuestasCreadas[] = $idRespuesta;
}

$stmt = $pdo->prepare('SELECT comentario_id FROM respuestas WHERE id = :id');
$stmt->execute([':id' => $idRespuesta]);
$padreEnBase = (int) $stmt->fetchColumn();
afirmar($padreEnBase === $idComentario, "en la base la respuesta apunta a {$padreEnBase} y no a {$idComentario}");

$listado = peticion('GET', '/api/respuestas.php?comentarioPadre=' . $idComentario);
$idsEnApi = array_column($listado['json']['respuestas'] ?? [], 'id');
afirmar(in_array($idRespuesta, $idsEnApi, true), 'la respuesta no aparece en la API del comentario padre');

$json = $listado['json']['respuestas'][0] ?? [];
afirmar(($json['comentarioPadre'] ?? null) === $idComentario, 'el JSON no expone comentarioPadre con el id del padre');
evaluar('C1', 'respuesta persistida y asociada al comentario padre (base + API)');

// ---------------------------------------------------------------------------
// C2 · La respuesta se muestra debajo de su comentario padre (F-RES-001 CA-1)
// ---------------------------------------------------------------------------
$html = pagina('/');
$dom = documento($html);
$artRespuesta = $dom->query("//article[@class='respuesta'][@data-respuesta-id='{$idRespuesta}']")->item(0);
$artComentario = $dom->query("//article[@class='comentario'][@data-comentario-id='{$idComentario}']")->item(0);

afirmar($artRespuesta instanceof DOMNode, 'la respuesta no aparece en el HTML de la página');
afirmar($artComentario instanceof DOMNode, 'el comentario padre no aparece en el HTML de la página');

if ($artRespuesta instanceof DOMNode && $artComentario instanceof DOMNode) {
    $nodo = $artRespuesta;
    $anidada = false;
    while ($nodo instanceof DOMNode) {
        if ($nodo === $artComentario) {
            $anidada = true;
            break;
        }
        $nodo = $nodo->parentNode;
    }
    afirmar($anidada, 'la respuesta no está contenida dentro del comentario padre');

    $texto = $artRespuesta->textContent;
    afirmar(str_contains($texto, 'Beto Evaluador'), 'la respuesta no muestra su autor');
    afirmar(str_contains($texto, "Respuesta de evaluación {$MARCA}"), 'la respuesta no muestra su contenido');
    afirmar($artRespuesta->getElementsByTagName('time')->length > 0, 'la respuesta no muestra su fecha de creación');
}
evaluar('C2', 'la respuesta se muestra anidada debajo de su comentario padre, con autor y fecha');

// ---------------------------------------------------------------------------
// C3 · Validaciones en el backend con el mensaje exacto (F-RES-001 CA-2/CA-3, D-01)
// ---------------------------------------------------------------------------
$antes = totalRespuestas($pdo);

$casos = [
    ['501 caracteres', ['contenido' => str_repeat('x', 501)], 'La respuesta no puede superar los 500 caracteres'],
    ['solo espacios', ['contenido' => '     '], 'La respuesta no puede estar vacía'],
    ['menos de 3 caracteres', ['contenido' => 'ab'], 'La respuesta no puede estar vacía'],
    ['sin autor', ['autor' => ''], 'El nombre es obligatorio'],
    ['autor de 51 caracteres', ['autor' => str_repeat('n', 51)], 'El nombre no puede superar los 50 caracteres'],
];

foreach ($casos as [$nombre, $cambios, $esperado]) {
    $cuerpo = array_merge(
        ['comentarioPadre' => $idComentario, 'autor' => 'Beto Evaluador', 'contenido' => "Contenido válido {$MARCA}"],
        $cambios
    );
    $r = peticion('POST', '/api/respuestas.php', $cuerpo);
    afirmar($r['codigo'] === 422, "{$nombre}: se respondió {$r['codigo']} en lugar de 422");
    afirmar(($r['json']['error'] ?? '') === $esperado, "{$nombre}: mensaje \"" . ($r['json']['error'] ?? '') . "\" en lugar de \"{$esperado}\"");
}

$despues = totalRespuestas($pdo);
afirmar($despues === $antes, "se guardaron respuestas inválidas: el total pasó de {$antes} a {$despues}");

// Bordes válidos: 500 caracteres y 3 caracteres se aceptan (RN-001, RN-002).
$r500 = peticion('POST', '/api/respuestas.php', [
    'comentarioPadre' => $idComentario,
    'autor' => 'Beto Evaluador',
    'contenido' => str_repeat('y', 500),
]);
afirmar($r500['codigo'] === 201, "500 caracteres: se respondió {$r500['codigo']} en lugar de 201");
if (($r500['json']['id'] ?? 0) > 0) {
    $respuestasCreadas[] = (int) $r500['json']['id'];
}

$r3 = peticion('POST', '/api/respuestas.php', [
    'comentarioPadre' => $idComentario,
    'autor' => 'Beto Evaluador',
    'contenido' => 'abc',
]);
afirmar($r3['codigo'] === 201, "3 caracteres: se respondió {$r3['codigo']} en lugar de 201");
if (($r3['json']['id'] ?? 0) > 0) {
    $respuestasCreadas[] = (int) $r3['json']['id'];
}

// El mismo contrato del módulo de comentarios (F-COM-001 CA-2).
$rc = peticion('POST', '/api/comentarios.php', [
    'autor' => 'Ana Evaluadora',
    'contenido' => str_repeat('z', 501),
]);
afirmar(($rc['json']['error'] ?? '') === 'El comentario no puede superar los 500 caracteres', 'mensaje del módulo de comentarios incorrecto');
evaluar('C3', 'el backend rechaza contenido y autor inválidos con el mensaje exacto y no guarda nada');

// ---------------------------------------------------------------------------
// C4 · Responder a un comentario borrado se rechaza (F-RES-001 CA-4, RN-009, D-04)
// ---------------------------------------------------------------------------
$stmt = $pdo->prepare('UPDATE comentarios SET borrado = TRUE WHERE id = :id');
$stmt->execute([':id' => $idComentario]);

$antes = totalRespuestas($pdo);
$r = peticion('POST', '/api/respuestas.php', [
    'comentarioPadre' => $idComentario,
    'autor' => 'Beto Evaluador',
    'contenido' => "Respuesta a comentario borrado {$MARCA}",
]);
afirmar(($r['json']['error'] ?? '') === 'El comentario ya no está disponible', 'mensaje incorrecto: "' . ($r['json']['error'] ?? '') . '"');
afirmar(totalRespuestas($pdo) === $antes, 'se guardó una respuesta a un comentario borrado');

$listado = peticion('GET', '/api/comentarios.php');
$idsVisibles = array_column($listado['json']['comentarios'] ?? [], 'id');
afirmar(!in_array($idComentario, $idsVisibles, true), 'el comentario borrado sigue visible en el listado');
$visiblesEnBase = (int) $pdo->query('SELECT COUNT(*) FROM comentarios WHERE borrado = FALSE')->fetchColumn();
afirmar(($listado['json']['totalComentarios'] ?? -1) === $visiblesEnBase, 'el total de comentarios visibles incluye los borrados');

$stmt = $pdo->prepare('UPDATE comentarios SET borrado = FALSE WHERE id = :id');
$stmt->execute([':id' => $idComentario]);
evaluar('C4', 'responder a un comentario borrado se rechaza con el mensaje exacto y no guarda nada');

// ---------------------------------------------------------------------------
// C5 · No se puede responder una respuesta (F-RES-001 CA-5, RN-004)
// ---------------------------------------------------------------------------
// El criterio declarado es "no existe ninguna acción para responder una respuesta".
// Se comprueba por tres vías:
//   a) la interfaz no ofrece ninguna acción de respuesta dentro de una respuesta
//   b) el modelo de datos no puede representar una respuesta a una respuesta: la FK de
//      la tabla respuestas apunta a comentarios
//   c) la API solo admite comentarios como padre: un id que es respuesta y no comentario
//      se rechaza
$antes = totalRespuestas($pdo);

$stmt = $pdo->query(
    "SELECT REFERENCED_TABLE_NAME
       FROM information_schema.KEY_COLUMN_USAGE
      WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'respuestas'
        AND REFERENCED_TABLE_NAME IS NOT NULL"
);
$tablaReferenciada = (string) $stmt->fetchColumn();
afirmar($tablaReferenciada === 'comentarios', "la FK de respuestas apunta a '{$tablaReferenciada}' y no a comentarios");

// Se busca un id que exista como respuesta y no como comentario.
$stmt = $pdo->query(
    'SELECT r.id
       FROM respuestas r
       LEFT JOIN comentarios c ON c.id = r.id
      WHERE c.id IS NULL
      ORDER BY r.id DESC
      LIMIT 1'
);
$idSoloRespuesta = (int) ($stmt->fetchColumn() ?: 0);

for ($intentos = 0; $idSoloRespuesta === 0 && $intentos < 30; $intentos++) {
    $r = peticion('POST', '/api/respuestas.php', [
        'comentarioPadre' => $idComentario,
        'autor' => 'Beto Evaluador',
        'contenido' => "Respuesta auxiliar {$intentos} {$MARCA}",
    ]);
    if (($r['json']['id'] ?? 0) > 0) {
        $respuestasCreadas[] = (int) $r['json']['id'];
    }
    $stmt = $pdo->query(
        'SELECT r.id
           FROM respuestas r
           LEFT JOIN comentarios c ON c.id = r.id
          WHERE c.id IS NULL
          ORDER BY r.id DESC
          LIMIT 1'
    );
    $idSoloRespuesta = (int) ($stmt->fetchColumn() ?: 0);
}
afirmar($idSoloRespuesta > 0, 'no se pudo obtener un id de respuesta sin comentario homónimo');

if ($idSoloRespuesta > 0) {
    $r = peticion('POST', '/api/respuestas.php', [
        'comentarioPadre' => $idSoloRespuesta,
        'autor' => 'Beto Evaluador',
        'contenido' => "Respuesta a una respuesta {$MARCA}",
    ]);
    afirmar(($r['json']['error'] ?? '') === 'El comentario ya no está disponible', 'la API aceptó un padre que no es un comentario');
    afirmar(totalRespuestas($pdo) === $antes, 'se guardó una respuesta con un padre que no es un comentario');
}

$dom = documento(pagina('/'));
afirmar($dom->query("//article[@class='respuesta']//form")->length === 0, 'hay un formulario de respuesta dentro de una respuesta');
afirmar($dom->query("//article[@class='respuesta']//*[@data-form='respuesta']")->length === 0, 'hay una acción de respuesta dentro de una respuesta');
evaluar('C5', 'no existe ninguna acción para responder una respuesta (interfaz, modelo de datos y API)');

// ---------------------------------------------------------------------------
// C6 · Las respuestas se listan de la más antigua a la más nueva (RN-007, D-03)
// ---------------------------------------------------------------------------
$rA = peticion('POST', '/api/respuestas.php', [
    'comentarioPadre' => $idComentario,
    'autor' => 'Carla Evaluadora',
    'contenido' => "Respuesta A {$MARCA}",
]);
$rB = peticion('POST', '/api/respuestas.php', [
    'comentarioPadre' => $idComentario,
    'autor' => 'Carla Evaluadora',
    'contenido' => "Respuesta B {$MARCA}",
]);
$idA = (int) ($rA['json']['id'] ?? 0);
$idB = (int) ($rB['json']['id'] ?? 0);
foreach ([$idA, $idB] as $id) {
    if ($id > 0) {
        $respuestasCreadas[] = $id;
    }
}

// Se corre el reloj de B para que su orden dependa de la fecha, no del id.
$stmt = $pdo->prepare("UPDATE respuestas SET fecha_creacion = '2000-01-01 00:00:00' WHERE id = :id");
$stmt->execute([':id' => $idB]);

$listado = peticion('GET', '/api/respuestas.php?comentarioPadre=' . $idComentario);
$ids = array_column($listado['json']['respuestas'] ?? [], 'id');
$posA = array_search($idA, $ids, true);
$posB = array_search($idB, $ids, true);
afirmar($posA !== false && $posB !== false, 'faltan respuestas en el listado');
afirmar($posB !== false && $posA !== false && $posB < $posA, 'el listado no respeta el orden de más antigua a más nueva');

$dom = documento(pagina('/'));
$domRespuestas = $dom->query("//article[@data-comentario-id='{$idComentario}']//article[@class='respuesta']");
$ordenDom = [];
foreach ($domRespuestas as $nodo) {
    $ordenDom[] = (int) $nodo->getAttribute('data-respuesta-id');
}
$posADom = array_search($idA, $ordenDom, true);
$posBDom = array_search($idB, $ordenDom, true);
afirmar($posBDom !== false && $posADom !== false && $posBDom < $posADom, 'el HTML no respeta el orden de más antigua a más nueva');
evaluar('C6', 'las respuestas se listan de la más antigua a la más nueva, en la API y en el HTML');

// ---------------------------------------------------------------------------
// C7 · Tope de 10 respuestas visibles con aviso (F-RES-002 CA-3)
// ---------------------------------------------------------------------------
$comentarioTope = peticion('POST', '/api/comentarios.php', [
    'autor' => 'Ana Evaluadora',
    'contenido' => "Comentario del tope {$MARCA}",
]);
$idTope = (int) ($comentarioTope['json']['id'] ?? 0);
if ($idTope > 0) {
    $comentariosCreados[] = $idTope;
}

for ($i = 1; $i <= 11; $i++) {
    $r = peticion('POST', '/api/respuestas.php', [
        'comentarioPadre' => $idTope,
        'autor' => 'Beto Evaluador',
        'contenido' => "Respuesta del tope {$i} {$MARCA}",
    ]);
    if (($r['json']['id'] ?? 0) > 0) {
        $respuestasCreadas[] = (int) $r['json']['id'];
    }
}

$listado = peticion('GET', '/api/respuestas.php?comentarioPadre=' . $idTope);
afirmar(count($listado['json']['respuestas'] ?? []) === 10, 'se mostraron ' . count($listado['json']['respuestas'] ?? []) . ' respuestas en lugar de 10');
afirmar(($listado['json']['respuestasOcultas'] ?? -1) === 1, 'el aviso no informa que queda 1 respuesta fuera');
afirmar(($listado['json']['totalRespuestas'] ?? 0) === 11, 'el total de respuestas no es 11');

$dom = documento(pagina('/'));
afirmar($dom->query("//article[@data-comentario-id='{$idTope}']//article[@class='respuesta']")->length === 10, 'el HTML no muestra 10 respuestas');
$aviso = $dom->query("//article[@data-comentario-id='{$idTope}']//p[@class='aviso']")->item(0);
afirmar($aviso instanceof DOMNode, 'el HTML no muestra el aviso de respuestas ocultas');
if ($aviso instanceof DOMNode) {
    afirmar(str_contains($aviso->textContent, '1'), 'el aviso no dice cuántas respuestas quedan fuera');
}
evaluar('C7', 'se muestran 10 respuestas y un aviso con cuántas quedan fuera');

// ---------------------------------------------------------------------------
// C8 · Validación en backend, consultas preparadas y linter limpio (D-01)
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

// Inyección: el contenido se guarda literal y la tabla sobrevive.
$inyeccion = "'; DROP TABLE comentarios; -- {$MARCA}";
$r = peticion('POST', '/api/comentarios.php', ['autor' => 'Ana Evaluadora', 'contenido' => $inyeccion]);
afirmar($r['codigo'] === 201, "el comentario con intento de inyección no se guardó (código {$r['codigo']})");
if (($r['json']['id'] ?? 0) > 0) {
    $comentariosCreados[] = (int) $r['json']['id'];
    $stmt = $pdo->prepare('SELECT contenido FROM comentarios WHERE id = :id');
    $stmt->execute([':id' => (int) $r['json']['id']]);
    afirmar($stmt->fetchColumn() === $inyeccion, 'el contenido no se guardó literal');
}
$tabla = $pdo->query("SHOW TABLES LIKE 'comentarios'")->fetchColumn();
afirmar($tabla === 'comentarios', 'la tabla comentarios no existe: la consulta no estaba preparada');
evaluar('C8', 'linter limpio en todos los archivos y consultas preparadas (la inyección no destruye nada)');

// ---------------------------------------------------------------------------
// Limpieza de los fixtures de la evaluación
// ---------------------------------------------------------------------------
if ($respuestasCreadas !== []) {
    $ids = implode(',', array_map('intval', $respuestasCreadas));
    $pdo->exec("DELETE FROM respuestas WHERE id IN ({$ids})");
}
if ($comentariosCreados !== []) {
    $ids = implode(',', array_map('intval', $comentariosCreados));
    $pdo->exec("DELETE FROM comentarios WHERE id IN ({$ids})");
}

// ---------------------------------------------------------------------------
// Resultado
// ---------------------------------------------------------------------------
$fallosTotales = count(array_filter($resultados, static fn (array $r): bool => !$r['ok']));
echo "\n--- Resultado: " . (count($resultados) - $fallosTotales) . '/' . count($resultados) . " criterios en verde\n";
exit($fallosTotales === 0 ? 0 : 1);
