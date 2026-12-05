# App de Comentarios

[![CI y Seguridad](https://github.com/gargolax79/app-comentarios/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/gargolax79/app-comentarios/actions/workflows/ci.yml)

Aplicación web para comentar sobre un único artículo. Cualquier lector puede publicar un
comentario, responder a un comentario existente y reportar el contenido que considere
ofensivo. Un moderador retira los comentarios reportados mediante un borrado lógico: el
registro y sus reportes se conservan, pero el comentario y sus respuestas dejan de ser
visibles.

Es la v1 del proyecto: no hay autenticación, registro ni sesiones. El autor es un nombre
visible que se escribe en el formulario y el rol de moderador queda declarado en la
especificación, con su verificación diferida.

La fuente de verdad es la especificación versionada en
[`specs/001-publicar-comentarios/`](specs/001-publicar-comentarios/):

- [`requirements.md`](specs/001-publicar-comentarios/requirements.md) — el QUÉ (reglas de negocio y features).
- [`design.md`](specs/001-publicar-comentarios/design.md) — el CÓMO (decisiones técnicas).

## Funcionalidad (v1)

| Feature | Qué hace |
|---|---|
| `F-COM-001` | Crear un comentario con autor, contenido y fecha de creación. |
| `F-COM-002` | Listar comentarios del más nuevo al más viejo, con tope de 20 y aviso de los que quedan fuera. |
| `F-RES-001` | Responder a un comentario visible (un solo nivel de profundidad). |
| `F-RES-002` | Mostrar las respuestas de cada comentario de la más antigua a la más nueva, con tope de 10. |
| `F-MOD-001` | Reportar un comentario con un motivo escrito; máximo 5 reportes por comentario. |
| `F-MOD-002` | Borrar lógicamente un comentario reportado desde la página del moderador. |

Reglas transversales: el contenido tiene entre 3 y 500 caracteres, el autor entre 1 y 50,
no se aceptan aportes vacíos ni compuestos solo por espacios, y toda validación se ejecuta
en el backend antes de persistir (`RN-001` a `RN-011`, `D-01`).

## Stack

- **PHP 8.3** con PDO (`pdo_mysql`) y `declare(strict_types=1)`.
- **MySQL 8** (InnoDB, `utf8mb4`).
- **HTML, CSS y JavaScript sin frameworks**; el listado se arma en el servidor.
- **Sin Composer ni dependencias de aplicación**: los tests son evaluadores PHP propios.

## Estructura del repositorio

```text
.
├── index.php              # Listado y formularios del lector
├── moderacion.php         # Página del moderador (no enlazada desde index.php)
├── api/
│   ├── comentarios.php    # Alta y consulta de comentarios
│   ├── respuestas.php     # Alta y consulta de respuestas
│   ├── reportes.php       # Registro de reportes
│   ├── moderacion.php     # Borrado lógico y consulta para el moderador
│   ├── consulta.php       # Orden, filtro de borrados y topes del listado
│   └── validacion.php     # Validaciones de contenido y autor
├── config/database.php    # Conexión PDO por variables de entorno
├── css/estilos.css
├── js/app.js              # Envío de formularios y mensajes de error
├── sql/schema.sql         # Esquema de la base (solo DDL)
├── tests/                 # Evaluadores de los criterios de aceptación
├── scripts/               # Lint, cobertura del spec y runner de CI
├── specs/                 # requirements.md y design.md
└── .github/workflows/     # Pipeline de CI y seguridad
```

`docs/` contiene material de trabajo y está excluido por `.gitignore`: no forma parte del
repositorio publicado.

## Puesta en marcha

### Requisitos

- PHP 8.3 con las extensiones `pdo_mysql`, `curl` y `dom`.
- MySQL 8 en ejecución.
- Un servidor web con el `DocumentRoot` en la raíz del proyecto (Apache, Nginx o el
  servidor embebido de PHP).

### 1. Crear la base y aplicar el esquema

```bash
mysql -u USUARIO -p -e \
  "CREATE DATABASE app_comentarios CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u USUARIO -p app_comentarios < sql/schema.sql
```

### 2. Configurar las variables de entorno

La conexión se lee de `DB_HOST`, `DB_NAME`, `DB_USER` y `DB_PASS` (ver
`config/database.php`). No hay credenciales en el repositorio.

```bash
export DB_HOST=127.0.0.1
export DB_NAME=app_comentarios
export DB_USER=USUARIO
export DB_PASS=CONTRASENA
```

### 3. Servir la aplicación

```bash
php -S 127.0.0.1:8080 -t .
```

- Lector: <http://127.0.0.1:8080/index.php>
- Moderador: <http://127.0.0.1:8080/moderacion.php>

La página del moderador es independiente y no está enlazada desde el listado: el lector no
encuentra la acción de borrar (`F-MOD-002`).

En el entorno LAMP con Podman de este proyecto, la app se monta en
`/var/www/html/app-comentarios` dentro del contenedor `lamp_web_1` y se publica en
<http://127.0.0.1:8080/app-comentarios/>; la base se administra con `phpMyAdmin` en el
puerto 8081. Es una particularidad del entorno local, no un requisito de la aplicación.

## Base de datos

El esquema vive en [`sql/schema.sql`](sql/schema.sql) y define tres tablas:

| Tabla | Contenido |
|---|---|
| `comentarios` | Autor, contenido, fecha de creación y la marca `borrado`. |
| `respuestas` | Autor, contenido, fecha y `comentario_padre` (clave foránea). |
| `reportes` | `comentario_reportado`, motivo y fecha del reporte. |

- El borrado de moderación es **lógico**: `comentarios.borrado` pasa a `TRUE` y la
  moderación nunca ejecuta un `DELETE` (`D-04`, `RN-009`). Los evaluadores sí borran
  físicamente sus propios fixtures al terminar.
- El orden se calcula en cada consulta: comentarios del más nuevo al más viejo con
  desempate por `id` mayor; respuestas de la más antigua a la más nueva (`RN-007`, `D-03`).
- Un comentario admite como máximo 5 reportes (`RN-010`).

## Tests

Los evaluadores son scripts PHP que ejecutan los criterios de aceptación contra la
aplicación en marcha; no confían en el relato de quien implementó. Están en `tests/`:

| Evaluador | Cobertura |
|---|---|
| `evaluacion_f_res_001.php` | Respuestas: persistencia, anidado, validaciones, orden y tope de 10. |
| `evaluacion_f_mod_001.php` | Reportes: motivo, máximo de 5 y visibilidad. |
| `evaluacion_f_mod_002.php` | Moderación: borrado lógico, ocultamiento y confirmación. |
| `seguridad.php` | `REQ-S01` a `REQ-S03`: inyección, escape HTML y credenciales. |

Con la app servida y las variables `DB_*` configuradas, indicá dónde escucha la app y
corré el evaluador:

```bash
export APP_BASE_URL=http://127.0.0.1:8080
php tests/evaluacion_f_res_001.php
php tests/seguridad.php
```

Para correr todos igual que en CI, `scripts/tests-ci.sh` levanta `php -S` en el puerto
`APP_PORT` (8080 por defecto) y ejecuta cada evaluador:

```bash
./scripts/tests-ci.sh
```

> **Advertencia:** los evaluadores escriben fixtures y los borran físicamente al terminar.
> Para no tocar la base de trabajo, usá una base de prueba:
>
> ```bash
> mysql -u USUARIO -p -e \
>   "CREATE DATABASE app_comentarios_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
> mysql -u USUARIO -p app_comentarios_test < sql/schema.sql
> DB_NAME=app_comentarios_test ./scripts/tests-ci.sh
> ```

En el entorno con contenedores, el comando equivalente es:

```bash
podman exec lamp_web_1 php /var/www/html/app-comentarios/tests/seguridad.php
```

## Pipeline de CI

El workflow [`.github/workflows/ci.yml`](.github/workflows/ci.yml) corre en cada pull
request y push a `main`, y además una vez por semana (lunes 06:00 UTC).

| Job | Qué verifica |
|---|---|
| `quality` | `php -l` sobre todos los `.php` y que cada `REQ-xx` de la spec esté citado en `tests/` (gate SDD). |
| `tests` | Aplica `sql/schema.sql` en un MySQL 8 y corre todos los evaluadores con `php -S`. |
| `sast` | Análisis estático con **Semgrep** (`p/php`); CodeQL no soporta PHP. |
| `secrets` | Gitleaks sobre el historial de Git. |
| `dependencies` | `composer audit` si existe `composer.lock`; hoy la app no declara dependencias, así que no aplica. |
| `dependency-review` | Solo en pull requests; falla con vulnerabilidades de severidad alta. |
| `deploy-staging` | Simulación de despliegue tras un push a `main`, con `DEPLOY_ENABLED=true`. |
| `deploy-production` | Simulación de despliegue con aprobación obligatoria del environment `production`. |

La rama `main` está protegida por el ruleset `proteger-main`: exige pull request, una
aprobación, revisión de `CODEOWNERS` y los checks en verde; bloquea el push directo, el
force-push y el borrado de la rama.

## Seguridad

Los requisitos del anexo `REQ-S` de la especificación se verifican en
[`tests/seguridad.php`](tests/seguridad.php) y en el pipeline:

- **`REQ-S01`** — Todas las consultas usan PDO preparado; nunca se concatena texto del
  usuario en SQL.
- **`REQ-S02`** — Todo texto del usuario se escapa al mostrarse en HTML con `e()`
  (`htmlspecialchars`).
- **`REQ-S03`** — No hay claves, tokens ni contraseñas en el código; se leen de variables
  de entorno.

El repositorio no contiene credenciales. Gitleaks y Semgrep corren en cada cambio, y la
auditoría de dependencias queda preparada para el día en que se agregue Composer.

## Alcance y limitaciones

**Dentro de la v1:** comentarios, respuestas de un nivel, reportes y borrado lógico por
moderación sobre un único artículo implícito.

**Fuera del alcance:** autenticación e inicio de sesión; identificación real de autores;
edición o borrado por parte del autor; respuestas anidadas; «me gusta» y reacciones;
imágenes o archivos adjuntos; paginación con páginas o «ver más»; gestión de artículos;
notificaciones; internacionalización.

Pendientes declarados en la especificación: el formato exacto de fecha y la zona horaria
de referencia (`design.md §5`), y la forma de verificar quién ejerce el rol de moderador
(`RN-005`, `D-04`). Mientras esa verificación siga diferida, la moderación no se expone en
producción.

## Cómo contribuir

1. Crear una rama desde `main`.
2. Hacer el cambio citando el ID de la spec que lo origina (`RN-xx`, `F-xxx-00x`, `D-xx`).
3. Correr `./scripts/tests-ci.sh` en local.
4. Abrir un pull request; los checks y la revisión de `CODEOWNERS` deben quedar en verde.

## Contexto

Proyecto de actividad práctica de desarrollo guiado por especificación (SDD). Autor:
Gustavo Ocampo.
