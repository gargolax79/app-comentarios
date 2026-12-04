# Evaluador `evaluacion_f_res_001.php`

Instrumento de evaluación de la Semana 6 (patrón Stop Hook): no confía en el relato del agente, ejecuta los criterios contra la aplicación en marcha y devuelve un resultado por chequeo.

## Criterio que evalúa

- **F-RES-001 · CA-1** (principal): al responder a un comentario visible, la respuesta se guarda asociada al padre y se muestra anidada debajo, con autor y fecha.
- **F-RES-002 · CA-1** (complementario): las respuestas se listan debajo del comentario, de la más antigua a la más nueva, con autor, contenido y fecha.

Descomposición en 8 chequeos binarios (cada uno atado a un ID de la spec):

| # | Chequeo | Origen |
|---|---------|--------|
| C1 | respuesta persistida y asociada al comentario padre | F-RES-001 CA-1, D-02 |
| C2 | anidada debajo del padre, con autor y fecha | F-RES-001 CA-1, F-RES-002 CA-1 |
| C3 | validación de autor y contenido con el mensaje exacto, sin persistir | F-RES-001 CA-2/3/4, RN-001/002/003/011, D-01 |
| C4 | responder a un comentario borrado se rechaza sin persistir | F-RES-001 CA-4, RN-009, D-04 |
| C5 | no hay acción para responder una respuesta (UI + modelo + API) | F-RES-001 CA-5, RN-004 |
| C6 | orden de la más antigua a la más nueva (API y HTML) | RN-007, F-RES-002 CA-1, D-03 |
| C7 | tope de 10 respuestas visibles y aviso de cuántas quedan fuera | F-RES-002 CA-3 |
| C8 | `php -l` limpio y consultas preparadas (la inyección no destruye nada) | AGENTS.md |

## Requisitos

- La app servida (por defecto, en el contenedor `lamp_web_1`, con `DocumentRoot` en `/var/www/html` y la app en `/var/www/html/app-comentarios`).
- PHP con `pdo_mysql`, `curl` y `dom`, y `shell_exec` habilitado (lo usa C8).
- Base `app_comentarios` con el esquema de `sql/schema.sql` y las variables `DB_*` accesibles al proceso web.

## Cómo se corre

```bash
podman exec lamp_web_1 php /var/www/html/app-comentarios/tests/evaluacion_f_res_001.php
```

La base URL se deriva de `DOCUMENT_ROOT` y de la ubicación del script; se puede forzar con `APP_BASE_URL` (por defecto `http://127.0.0.1` + la ruta de la app).

## Salida y código de salida

Una línea `[PASA]` o `[NO PASA]` por chequeo y un resumen `Resultado: N/8 criterios en verde`. Código de salida `0` si pasan los 8 y `1` si falla alguno (sirve como Stop Hook en un script).

## Datos que crea y limpia

Crea fixtures con una marca única (`EVAL-FRES-001-XXXXXX`): comentarios, respuestas, un comentario borrado lógicamente, 11 respuestas para el tope y un comentario con intento de inyección. Al final los **borra físicamente** por id: es limpieza de laboratorio, no el borrado lógico de la moderación (D-04), que nunca borra.

**Advertencia:** escribe en la base configurada. Para no tocar la base de trabajo, crear `app_comentarios_test`, aplicarle el esquema y correr el evaluador con `DB_NAME=app_comentarios_test`.

## Límites conocidos y pendientes

1. **Ids independientes:** `comentarios` y `respuestas` tienen secuencias `AUTO_INCREMENT` propias, así que un id de respuesta puede coincidir con el de un comentario. C5 necesita un id que exista como respuesta pero no como comentario; si no lo encuentra, crea respuestas auxiliares hasta obtenerlo.
2. **Aviso de topes:** se valida que el aviso diga cuántas quedan fuera, con la redacción literal de F-RES-002 CA-3, aunque las que quedan fuera son las más nuevas (la spec se contradice entre "las 10 más antiguas" y "respuestas anteriores a esas").
3. **Fecha:** el orden y la presencia de la fecha se validan, pero no la zona horaria; se muestra la hora del servidor.
4. **No cubre** concurrencia, doble envío ni accesibilidad.
5. **C7 depende de que el comentario del tope tenga 11 respuestas:** lo crea el propio test, no la base.

## Defectos del instrumento ya corregidos (para no repetirlos)

1. `$BASE` fuera del alcance de las funciones → `global $BASE;`.
2. URL base sin el subdirectorio de la app → derivada de `__DIR__` + `DOCUMENT_ROOT`.
3. C5 asumía que los ids de ambas tablas eran disjuntos → se reescribió con tres comprobaciones (DOM, FK en `information_schema` y un id que no es comentario).

Regla que queda de esto: antes de abrir un ciclo, correr el evaluador como **control negativo** contra una versión sin la feature (debe fallar) y como **control positivo** contra la app implementada (debe pasar).

## Reproducibilidad

Correrlo dos veces seguidas: la segunda corrida debe dar el mismo resultado y la base debe quedar sin fixtures. La versión actual da 8/8 y deja 0 comentarios y 0 respuestas de prueba.

## Evaluador `seguridad.php` (Semana 11)

Verifica los requisitos de seguridad del anexo `REQ-S` de `requirements.md`:

| Chequeo | Requisito | Qué comprueba |
|---|---|---|
| C1 | REQ-S01 | Una carga de inyección SQL (`' OR '1'='1`) se guarda como texto literal y el esquema sigue intacto |
| C2 | REQ-S02 | Un comentario con `<script>` se muestra escapado en el HTML, no como etiqueta |
| C3 | REQ-S03 | No hay credenciales en el código y `config/database.php` lee `DB_PASS` del entorno |

Cómo se corre (igual que los demás evaluadores, con la app servida y la base configurada):

```bash
podman exec lamp_web_1 php /var/www/html/app-comentarios/tests/seguridad.php
```

En CI lo ejecuta `scripts/tests-ci.sh`, que levanta `php -S` y corre todos los evaluadores
contra `app_comentarios_test`.

Crea dos comentarios con una marca única (`EVAL-SEG-*`) y los borra físicamente al final:
es limpieza de laboratorio, no el borrado lógico de la moderación (D-04).

