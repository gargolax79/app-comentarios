---
name: consulta-listado
description: Implementa o revisa el listado de comentarios y respuestas de la App de Comentarios (orden, filtro de borrados y topes de 20/10 con aviso, sin paginación). Usar cuando la tarea toque api/consulta.php, el render del listado en index.php o los avisos de elementos ocultos. No usar para publicar, validar o moderar contenido.
---

# Consulta y listado

## Cuándo aplicar

- Se implementa o modifica el listado de comentarios o de respuestas.
- Se toca el orden, el filtro de borrados o los topes con su aviso.
- Se investiga una regresión del listado: orden incorrecto, elementos que faltan o avisos con números equivocados.

## Antes de empezar

Leer en la spec vigente: RN-007 y RN-009; F-COM-002 · CA-1, CA-3 y CA-4; F-RES-002 · CA-1, CA-2 y CA-3; D-03 y D-04. La spec es la fuente de verdad: este skill describe el procedimiento y no reemplaza esas reglas.

## Pasos

1. Ubicar la consulta en `api/consulta.php`. El orden y los topes se resuelven en SQL, no en el render.
2. Comentarios: ordenar por `fecha_creacion DESC, id DESC`, filtrar `borrado = FALSE` y aplicar `LIMIT 20`.
3. Respuestas: ordenar por `fecha_creacion ASC, id ASC`, aplicar `LIMIT 10` y no devolver las de un comentario borrado.
4. Calcular los ocultos con un `COUNT(*)` de la misma condición y restar lo mostrado: `max(0, total - mostrados)`.
5. Renderizar el aviso en `index.php` solo si el conteo es mayor que cero, con el texto que fija el criterio de aceptación.
6. No agregar paginación, botón "ver más" ni parámetros de página: el tope con aviso es la decisión de la v1 (D-03, alternativas descartadas).
7. Verificar con datos de prueba: 21 comentarios visibles, 11 respuestas en un comentario y un comentario borrado con respuestas. Comprobar el orden, el filtro y el número exacto de los avisos.

## Criterio de salida

- El listado respeta orden, filtro y topes; los avisos muestran el número exacto; no hay paginación.
- Cada decisión se puede señalar con un ID de la spec.
- Si aparece un caso sin criterio, queda anotado como duda; no se inventa.

## Cuándo NO aplicar

- Publicar, validar o moderar contenido: corresponde a `validacion-datos` o `moderacion-comentarios`.
- Cambios de estilo o de estructura HTML que no tocan orden, filtros, topes ni avisos.
- Consultas exploratorias a la base por MCP: corresponde a `acceso-datos-mcp`.
- Tareas de reportes o de conteo de reportes, aunque se rendericen dentro del listado.
