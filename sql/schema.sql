-- schema.sql — App de Comentarios
-- Esquema de base de datos derivado de specs/001-publicar-comentarios/requirements.md
-- (sección 3. Entidades del dominio) y de las decisiones del design.md.
-- Solo DDL: sin datos de prueba, sin procedimientos, sin lógica de negocio.

-- ---------------------------------------------------------------------------
-- Comentario — unidad raíz de la conversación (requirements.md §3).
-- borrado: borrado lógico de moderación (design.md D-04, RN-005 / RN-009).
-- El comentario borrado conserva su registro y sus reportes, pero no es visible.
-- ---------------------------------------------------------------------------
CREATE TABLE comentarios (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    autor         VARCHAR(50)  NOT NULL,  -- RN-011: nombre visible, 1 a 50 caracteres
    contenido     VARCHAR(500) NOT NULL,  -- RN-001: máximo 500 caracteres
    fecha_creacion DATETIME    NOT NULL,  -- RN-007: base del orden del listado
    borrado       BOOLEAN      NOT NULL DEFAULT FALSE, -- design.md D-04
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Respuesta — aporte vinculado a exactamente un comentario (requirements.md §3).
-- No tiene flag de borrado propio: su visibilidad depende de su comentario padre
-- (RN-009). Nunca tiene respuestas propias (RN-004: un solo nivel).
-- ---------------------------------------------------------------------------
CREATE TABLE respuestas (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    comentario_id  INT UNSIGNED NOT NULL,
    autor          VARCHAR(50)  NOT NULL,  -- RN-011
    contenido      VARCHAR(500) NOT NULL,  -- RN-001
    fecha_creacion DATETIME     NOT NULL,  -- RN-007: respuestas de la más antigua a la más nueva
    PRIMARY KEY (id),
    CONSTRAINT fk_respuestas_comentario
        FOREIGN KEY (comentario_id) REFERENCES comentarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Reporte — aviso de un lector sobre un comentario (requirements.md §3).
-- El máximo de 5 reportes por comentario (RN-010) lo valida el backend
-- (design.md D-01): el esquema no lo restringe por sí mismo.
-- ---------------------------------------------------------------------------
CREATE TABLE reportes (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    comentario_id    INT UNSIGNED NOT NULL,
    motivo           VARCHAR(300) NOT NULL,  -- requirements.md: motivo de 3 a 300 caracteres
    fecha_reporte    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_reportes_comentario
        FOREIGN KEY (comentario_id) REFERENCES comentarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
