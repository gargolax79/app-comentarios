# AGENTS.md — App de Comentarios

## Propósito

App de Comentarios: sistema cliente-servidor simple donde lectores publican comentarios sobre un artículo, los responden, los reportan y un moderador retira el contenido que vulnera las normas. La v1 no tiene autenticación.

La fuente de verdad es la spec, no este archivo. Antes de proponer o modificar nada, leé `specs/001-publicar-comentarios/requirements.md` (el QUÉ) y `specs/001-publicar-comentarios/design.md` (el CÓMO). Si un punto no está en esos documentos, preguntá en vez de decidirlo.

## Reglas que no se negocian

- Toda validación de negocio (contenido, autor, motivo) se ejecuta en el backend antes de persistir; nunca confíes en el frontend como única barrera. (origen: RN-001, RN-002, RN-003, RN-011 + D-01)
- Creá cada comentario, respuesta y reporte como una operación atómica: o se guardan todos los campos validados o no se guarda nada. (origen: D-02 + F-COM-001 · CA-1/CA-2)
- Calculá el orden del listado en cada consulta: comentarios del más nuevo al más viejo con desempate por id mayor; respuestas de la más antigua a la más nueva. (origen: RN-007 + D-03)
- El borrado de moderación es lógico: el comentario y sus respuestas dejan de ser visibles, pero el registro y sus reportes se conservan. Nunca borres físicamente. (origen: RN-009 + D-04)
- Respetá los topes de la v1: máximo 20 comentarios y 10 respuestas visibles por pantalla, sin paginación. (origen: CA-4 · F-COM-002, CA-3 · F-RES-002)

## Convenciones

- Usá exactamente los nombres de campo de las entidades del requirements.md (id, autor, contenido, fechaCreacion, comentarioPadre…); no inventes sinónimos ni abreviaturas. (origen: requirements.md §3)
- Mantené separados los módulos de comentarios, respuestas, reportes/moderación y consulta/orden, con las responsabilidades del design.md. (origen: design.md §3)
- Escribí los mensajes de error textualmente como los definen los criterios de aceptación. (origen: CA-2 · F-COM-001, F-RES-001)

## Skills del proyecto

Los procedimientos que solo aplican a una tarea viven en `.opencode/skills/`; este archivo conserva el contexto que vale para toda sesión. La spec sigue siendo la fuente de verdad y cada skill la cita por ID.

| Skill | Se activa cuando | Estado |
|---|---|---|
| `consulta-listado` | Se toca el listado: orden, filtro de borrados, topes 20/10 y avisos | Implementado |
| `validacion-datos` | Se escribe código que crea, lee o actualiza comentarios, respuestas o reportes | Previsto |
| `moderacion-comentarios` | Se implementa o revisa el borrado lógico, los reportes o el tope de 5 | Previsto |
| `acceso-datos-mcp` | Se consulta el esquema o los datos por MCP | Previsto |

## Qué no hacer

- No agregues funcionalidad sin requisito: likes, edición o borrado por el autor, respuestas anidadas, imágenes, gestión de artículos y notificaciones están fuera de alcance de la v1. (origen: requirements.md §6)
- No implementes autenticación, sesiones ni roles: el autor es un nombre visible de texto libre y el rol moderador queda declarado, sin verificar. (origen: RN-005, RN-006, RN-008)

## Datos y MCP (Semana 7)

- El acceso del agente a MySQL es por el servidor MCP `mysql-app-comentarios` (transporte stdio, `mysql-mcp-server`), registrado en `opencode.json` en la raíz del proyecto, fuera de este repositorio y no versionado.
- La conexión usa el usuario `mcp_lector`, con `SELECT` únicamente sobre `app_comentarios.*`: sin INSERT, UPDATE, DELETE, DDL ni acceso a otras bases.
- Las credenciales viven en la configuración del Host (modo 600), nunca en este repositorio, en el chat ni en la documentación.
- El servidor MCP es de solo lectura: cualquier escritura sobre datos reales requiere aprobación humana y no se hace por esta vía.
- Alcance acotado a las tablas `comentarios`, `respuestas` y `reportes` de `app_comentarios`; nunca datos de producción ni de personas reales.
  (origen: `docs/semana_7/semana7_actividad.md` y `docs/semana_7/semana7_material_lectura_protocolo_MCP.md` §9)

## Memoria (Engram) — Semana 10

Protocolo de memoria del proyecto `app-comentarios` (Engram por MCP, origen: `docs/semana_10/`):

- **AL INICIAR** una sesión: buscar memorias del proyecto relacionadas con la tarea antes de proponer nada.
- **AL DECIDIR** algo de diseño: guardar tipo "decision" con qué, por qué y dónde.
- **AL RESOLVER** un bug: guardar tipo "bugfix" con causa raíz y cómo se detectó.
- **AL TERMINAR** una sesión: guardar un resumen (hecho, pendiente, próximos pasos).
- **NUNCA** guardar secretos, credenciales ni datos personales.
- Si una memoria contradice la spec, **gana la spec**: avisar y proponer corregir la memoria.
- Al verificar con la base, usar solo fixtures sintéticos marcados y limpiarlos; nunca datos reales.

La memoria es táctica y revisable; la spec es contractual y versionada. Si hay conflicto, la spec tiene la última palabra.

## Reglas de seguridad (Semana 11)

La verificación de estas reglas vive en `.github/workflows/ci.yml`, fuera del alcance del
agente. Las reglas orientan; el pipeline es el que verifica.

- Todas las consultas usan PDO preparado; nunca se concatena texto del usuario en SQL. (REQ-S01)
- Todo texto del usuario se escapa al mostrarse en HTML (`e()` con `htmlspecialchars`). (REQ-S02)
- Nunca se escriben claves, tokens ni contraseñas en el código; se leen de variables de
  entorno. (REQ-S03)
- No se agrega una dependencia nueva sin avisar antes, con nombre exacto y motivo, y sin
  verificar que exista y sea la esperada.
- No se registra en logs el texto completo que escribe el usuario.
- No se ejecutan comandos destructivos (DROP, DELETE sin WHERE, borrado de archivos) sin
  confirmación explícita.
- No se modifican `.github/workflows/` ni `scripts/` sin pedirlo; están protegidos por
  CODEOWNERS.
- Cada `REQ-Sxx` nuevo debe tener al menos un test que lo cite; el gate de cobertura lo exige.
- No se implementa autenticación (RN-008). La moderación no se expone en producción mientras
  la verificación del rol siga diferida (D-04).

## Cómo verificar

- Antes de dar una tarea por terminada, contrastá el resultado contra los criterios Given/When/Then aplicables del requirements.md; si un caso no tiene criterio, señalalo en lugar de asumir que está cubierto. (origen: requirements.md · Anexo — Checklist SDD de 8 puntos)
- Si una decisión no puede señalar un ID de la spec (RN-xx, F-xxx-00x, D-xx), no la tomes: anotala como pendiente. (origen: requirements.md §7, design.md §5)
