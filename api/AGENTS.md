# api/AGENTS.md — Reglas de la capa API

Solo aplican a los archivos de `api/`.

- Usá consultas preparadas con PDO desde `config/database.php`; nunca concatenes valores del usuario en una sentencia SQL. (origen: D-01)
- Toda validación exigida por un criterio de aceptación se ejecuta acá, antes de tocar la base; el frontend nunca es la barrera. (origen: D-01)
- Los endpoints responden con los mensajes exactos de los criterios de aceptación; no inventes mensajes ni códigos de error nuevos. (origen: F-COM-001 · CA-2)
