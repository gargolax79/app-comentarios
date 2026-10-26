<?php
// api/validacion.php — App de Comentarios
// Reglas de validación compartidas por los módulos de escritura.
//
// Origen: D-01 (toda validación de negocio se ejecuta en el backend antes de persistir)
// y la regla de api/AGENTS.md: "Los endpoints responden con los mensajes exactos de los
// criterios de aceptación; no inventes mensajes ni códigos de error nuevos".
//
// Los mensajes cuyo texto está entrecomillado en los criterios de aceptación se copian
// textualmente. Los que los criterios parafrasean se redactan con un patrón consistente
// y quedan anotados como PENDIENTES en el registro de la Semana 6: no hay ID de spec
// que fije su redacción exacta (AGENTS.md: "Si una decisión no puede señalar un ID de la
// spec, no la tomes: anotála como pendiente").

// F-COM-001 CA-4 (literal) y F-RES-001 CA-1: el nombre del autor es obligatorio.
const MENSAJE_AUTOR_OBLIGATORIO = 'El nombre es obligatorio';

// RN-011: el nombre tiene entre 1 y 50 caracteres. Texto INFERIDO: el criterio solo
// cubre el nombre ausente. PENDIENTE de confirmación.
const MENSAJE_AUTOR_LARGO = 'El nombre no puede superar los 50 caracteres';

// F-COM-001 CA-2 (literal entrecomillado).
const MENSAJE_COMENTARIO_LARGO = 'El comentario no puede superar los 500 caracteres';

// F-COM-001 CA-3: "se informa que el comentario no puede estar vacío". Texto INFERIDO.
// PENDIENTE de confirmación.
const MENSAJE_COMENTARIO_VACIO = 'El comentario no puede estar vacío';

// F-RES-001 CA-2 (literal entrecomillado).
const MENSAJE_RESPUESTA_LARGO = 'La respuesta no puede superar los 500 caracteres';

// F-RES-001 CA-3: "se informa que la respuesta no puede estar vacía". Texto INFERIDO.
// PENDIENTE de confirmación.
const MENSAJE_RESPUESTA_VACIA = 'La respuesta no puede estar vacía';

// F-RES-001 CA-4: "se informa que el comentario ya no está disponible". Texto INFERIDO.
// PENDIENTE de confirmación.
const MENSAJE_COMENTARIO_NO_DISPONIBLE = 'El comentario ya no está disponible';

/**
 * Valida el nombre visible del autor (RN-011, RN-006).
 * Devuelve el mensaje de error o null si el dato es válido.
 */
function validarAutor(mixed $autor): ?string
{
    if (!is_string($autor) || trim($autor) === '') {
        return MENSAJE_AUTOR_OBLIGATORIO;
    }
    if (mb_strlen($autor) > 50) {
        return MENSAJE_AUTOR_LARGO;
    }
    return null;
}

/**
 * Valida el contenido de un comentario (RN-001, RN-002, RN-003).
 */
function validarComentario(mixed $contenido): ?string
{
    if (!is_string($contenido)) {
        return MENSAJE_COMENTARIO_VACIO;
    }
    if (mb_strlen($contenido) > 500) {
        return MENSAJE_COMENTARIO_LARGO;
    }
    if (mb_strlen($contenido) < 3 || trim($contenido) === '') {
        return MENSAJE_COMENTARIO_VACIO;
    }
    return null;
}

/**
 * Valida el contenido de una respuesta (RN-001, RN-002, RN-003).
 */
function validarRespuesta(mixed $contenido): ?string
{
    if (!is_string($contenido)) {
        return MENSAJE_RESPUESTA_VACIA;
    }
    if (mb_strlen($contenido) > 500) {
        return MENSAJE_RESPUESTA_LARGO;
    }
    if (mb_strlen($contenido) < 3 || trim($contenido) === '') {
        return MENSAJE_RESPUESTA_VACIA;
    }
    return null;
}
