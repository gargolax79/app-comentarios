<?php
// tests/seguridad.php — App de Comentarios
// Evaluador de los requisitos de seguridad REQ-S01, REQ-S02 y REQ-S03
// (requirements.md · Anexo — Requisitos de seguridad).
//
// Mismo patrón que los evaluadores de las semanas 6 y 9: no confía en el relato del
// agente, ejecuta los criterios contra la aplicación en marcha y devuelve un resultado
// binario por requisito.
//
//   C1 · REQ-S01 — una entrada con carga de inyección SQL se guarda como texto literal
//                  y no altera el esquema ni el contenido.
//   C2 · REQ-S02 — un comentario con <script> se muestra escapado en el HTML.
//   C3 · REQ-S03 — el repositorio no contiene credenciales y la conexión las lee del
//                  entorno.
//
// Cómo corre (dentro del contenedor web, o con `php -S` en CI):
//   podman exec lamp_web_1 php /var/www/html/app-comentarios/tests/seguridad.php
//
// Variables de entorno: APP_BASE_URL (por defecto http://127.0.0.1 + la ruta de la app),
// DB_* (las de la app). Crea fixtures con una marca única y los borra al final: es
// limpieza de laboratorio, no el borrado lógico de la moderación (D-04).

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$raizApp = dirname(__DIR__);
$docRoot = getenv('DOCUMENT_ROOT') ?: dirname($raizApp);
$rutaApp = str_replace($docRoot, '', $raizApp);
$BASE = rtrim(getenv('APP_BASE_URL') ?: ('http://127.0.0.1' . $rutaApp), '/');
$MARCA = 'EVAL-SEG-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

/** @var array<int, array{id: string, ok: bool, detalle: string}> $resultados */
$resultados = [];
/** @var int[] $idsCreados */
$idsCreados = [];

/**
 * Ejecuta una petición HTTP contra la app en marcha.
 *
 * @return array{0:int, 1:string, 2:string} código, cuerpo y error de transporte
 */
function peticion(string $metodo, string $ruta, ?array $cuerpo = null): array
{
    global $BASE;

    $ch = curl_init($BASE . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    if ($cuerpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    }
    $respuesta = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    return [$codigo, $respuesta === false ? '' : (string) $respuesta, $error];
}

/**
 * Registra el resultado de un chequeo.
 */
function registrar(string $id, bool $ok, string $detalle): void
{
    global $resultados;
    $resultados[] = ['id' => $id, 'ok' => $ok, 'detalle' => $detalle];
}

/**
 * Crea un comentario de prueba y devuelve su id (o null si falla).
 */
function crearComentario(string $autor, string $contenido): ?int
{
    global $idsCreados;

    [$codigo, $cuerpo, $error] = peticion('POST', '/api/comentarios.php', [
        'autor' => $autor,
        'contenido' => $contenido,
    ]);

    if ($codigo !== 201) {
        return null;
    }

    $datos = json_decode($cuerpo, true);
    $id = is_array($datos) && isset($datos['id']) ? (int) $datos['id'] : 0;
    if ($id <= 0) {
        return null;
    }
    $idsCreados[] = $id;

    return $id;
}

$pdo = null;

try {
    $pdo = obtenerConexion();

    // ---------------------------------------------------------------------
    // C1 · REQ-S01 — consultas parametrizadas (SQLi)
    // ---------------------------------------------------------------------
    $carga = "' OR '1'='1";
    $idInyeccion = crearComentario($MARCA . '-S01', $carga);

    if ($idInyeccion === null) {
        registrar('C1', false, 'No se pudo crear el comentario de prueba para REQ-S01');
    } else {
        $stmt = $pdo->prepare('SELECT contenido FROM comentarios WHERE id = :id');
        $stmt->execute([':id' => $idInyeccion]);
        $guardado = $stmt->fetchColumn();

        $tabla = $pdo->query("SHOW TABLES LIKE 'comentarios'")->fetchColumn();

        $literal = ($guardado === $carga);
        $esquema = ($tabla !== false);
        registrar(
            'C1',
            $literal && $esquema,
            $literal
                ? 'REQ-S01: la carga SQL se guardó literal y el esquema sigue intacto'
                : 'REQ-S01: el contenido guardado no coincide con la entrada literal'
        );
    }

    // ---------------------------------------------------------------------
    // C2 · REQ-S02 — escape de salida (XSS)
    // ---------------------------------------------------------------------
    $cargaXss = '<script>alert("xss")</script>';
    $idXss = crearComentario($MARCA . '-S02', $cargaXss);

    if ($idXss === null) {
        registrar('C2', false, 'No se pudo crear el comentario de prueba para REQ-S02');
    } else {
        [$codigo, $html, $error] = peticion('GET', '/index.php');
        $esperado = htmlspecialchars($cargaXss, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $sinCrudo = strpos($html, $cargaXss) === false;
        $conEscape = strpos($html, $esperado) !== false;
        registrar(
            'C2',
            $codigo === 200 && $sinCrudo && $conEscape,
            $codigo !== 200
                ? "REQ-S02: el listado respondió {$codigo} ({$error})"
                : ($sinCrudo && $conEscape
                    ? 'REQ-S02: el <script> se muestra escapado y no como HTML'
                    : 'REQ-S02: el listado devolvió el texto sin escapar o no lo mostró')
        );
    }

    // ---------------------------------------------------------------------
    // C3 · REQ-S03 — sin credenciales en el repositorio
    // ---------------------------------------------------------------------
    $patrones = [
        '/sk_live_[A-Za-z0-9]+/'                  => 'clave de Stripe',
        '/AKIA[0-9A-Z]{16}/'                      => 'clave de AWS',
        '/-----BEGIN (RSA |OPENSSH |EC )?PRIVATE KEY-----/' => 'clave privada',
        '/password\s*=\s*["\'][^"\']+["\']/i'     => 'contraseña literal',
    ];

    $infracciones = [];
    $iterador = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($raizApp, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterador as $archivo) {
        /** @var SplFileInfo $archivo */
        $ruta = $archivo->getPathname();
        $relativa = ltrim(str_replace($raizApp, '', $ruta), DIRECTORY_SEPARATOR);

        if (preg_match('#^(\.git|vendor|docs|tests)(/|$)#', $relativa) === 1) {
            continue;
        }
        if (!in_array($archivo->getExtension(), ['php', 'js', 'sh', 'yml', 'yaml', 'json'], true)) {
            continue;
        }

        $contenido = (string) file_get_contents($ruta);
        foreach ($patrones as $patron => $etiqueta) {
            if (preg_match($patron, $contenido) === 1) {
                $infracciones[] = "{$etiqueta} en {$relativa}";
            }
        }
    }

    $db = (string) file_get_contents($raizApp . '/config/database.php');
    $leeEntorno = strpos($db, "getenv('DB_PASS')") !== false
        || strpos($db, 'getenv("DB_PASS")') !== false;

    registrar(
        'C3',
        $infracciones === [] && $leeEntorno,
        $infracciones !== []
            ? 'REQ-S03: ' . implode('; ', array_slice($infracciones, 0, 3))
            : ($leeEntorno
                ? 'REQ-S03: sin credenciales en el código; la conexión lee DB_PASS del entorno'
                : 'REQ-S03: config/database.php no lee DB_PASS del entorno')
    );
} finally {
    // Limpieza de laboratorio: borra solo los fixtures creados por este evaluador.
    if ($pdo instanceof PDO && $idsCreados !== []) {
        $stmt = $pdo->prepare('DELETE FROM comentarios WHERE id = :id');
        foreach ($idsCreados as $id) {
            $stmt->execute([':id' => $id]);
        }
    }
}

$fallos = 0;
foreach ($resultados as $resultado) {
    printf("[%s] %s — %s\n", $resultado['ok'] ? 'PASA' : 'NO PASA', $resultado['id'], $resultado['detalle']);
    if (!$resultado['ok']) {
        $fallos++;
    }
}

$total = count($resultados);
$verdes = $total - $fallos;
echo "Resultado: {$verdes}/{$total} criterios en verde\n";

exit($fallos === 0 ? 0 : 1);
