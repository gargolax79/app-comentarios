# requirements.md — App de Comentarios

- **Nombre del proyecto:** App de Comentarios
- **Versión del documento:** 1.0
- **Estado:** Especificación cerrada para la v1
- **Ámbito:** Actividad práctica en aula — dominios Comentarios, Respuestas y Moderación (trabajo individual)
- **Autor:** Gustavo Ocampo
- **Fecha:** 29/09/2026

> **Nota:** este es el documento de especificación (el QUÉ). No contiene código, tablas,
> endpoints ni decisiones técnicas. Eso es `architect.md` (Semana 4).

---

## 1. Contexto y objetivos

App web para publicar comentarios de lectores sobre artículos. La usan cualquier persona que
abra la página, sin necesidad de registrarse: los lectores publican comentarios, responden a los
comentarios de otras personas y reportan los que consideran ofensivos. El medio, a través de un
moderador, retira del artículo el contenido que vulnera las normas de la publicación.

El objetivo de la v1 es validar el circuito completo de la conversación —leer, comentar,
responder, reportar y moderar— sobre un único artículo, con las validaciones de contenido
resueltas y sin ninguna autenticación.

---

## 2. Glosario

- **Comentario:** aporte publicado por un lector sobre el artículo. Es la unidad raíz de la
  conversación: es lo único que se puede responder, reportar o borrar.
- **Respuesta:** aporte publicado por un lector vinculado a un comentario. Una respuesta nunca
  tiene respuestas propias.
- **Autor:** persona que escribe un comentario o una respuesta. En la v1 el autor es solamente un
  nombre visible que la persona escribe en el formulario: no es una cuenta, no se valida su
  identidad y no se puede recuperar más tarde.
- **Lector:** cualquier persona que abre la app, registrada o no. En la v1 no hay registro ni
  inicio de sesión.
- **Moderador:** persona autorizada a borrar comentarios reportados. En la v1 el rol queda
  declarado en la especificación (RN-005) y la forma de comprobar quién lo ejerce se define en
  `architect.md`.
- **Reporte:** aviso que un lector deja sobre un comentario por considerarlo ofensivo.
- **Artículo:** publicación sobre la que se comenta. En la v1 existe un único artículo implícito
  y la app no gestiona artículos (ver alcance).
- **Comentario visible:** comentario que puede ver cualquier lector. Un comentario borrado por
  moderación deja de ser visible y tampoco es alcanzable por un enlace directo.

---

## 3. Entidades del dominio

### Comentario

- `id` — identificador único del comentario.
- `autor` — nombre visible, de 1 a 50 caracteres (no es un usuario del sistema).
- `contenido` — texto del comentario, de 3 a 500 caracteres.
- `fechaCreacion` — fecha y hora en que se creó.

### Respuesta

- `id` — identificador único de la respuesta.
- `comentarioPadre` — comentario al que responde.
- `autor` — nombre visible, de 1 a 50 caracteres.
- `contenido` — texto de la respuesta, de 3 a 500 caracteres.
- `fechaCreacion` — fecha y hora en que se creó.

### Reporte

- `id` — identificador único del reporte.
- `comentarioReportado` — comentario objeto del reporte.
- `motivo` — texto libre del lector, de 3 a 300 caracteres.
- `fechaReporte` — fecha y hora en que se registró el reporte.

### Relaciones

- Un Comentario puede tener **cero o más** Respuestas.
- Una Respuesta pertenece a **exactamente un** Comentario.
- Una Respuesta **no tiene** respuestas: no existe una relación Respuesta → Respuesta.
- Un Comentario puede tener **cero o más** Reportes.
- Un Reporte apunta a **exactamente un** Comentario.
- Un Reporte no tiene respuestas ni puede ser respondido.
- No se registran atributos derivados (cantidad de respuestas, cantidad de reportes) como parte
  de la entidad: se obtienen a partir de las relaciones.

---

## 4. Reglas de negocio (RN-xxx)

- **RN-001** El contenido de un comentario o de una respuesta nunca supera los 500 caracteres.
- **RN-002** El contenido de un comentario o de una respuesta tiene al menos 3 caracteres.
- **RN-003** Un comentario o una respuesta cuyo contenido esté vacío o sea únicamente espacios no
  se guarda: se trata como un aporte vacío.
- **RN-004** Las respuestas tienen un solo nivel de profundidad: no se puede responder a una
  respuesta.
- **RN-005** Solo un moderador puede borrar un comentario. Ningún lector puede borrar un
  comentario propio en la v1.
- **RN-006** El nombre del autor es exactamente el que la persona escribe en el formulario. No
  se deduce del navegador, del dispositivo ni de ninguna sesión anterior, y no se completa
  automáticamente.
- **RN-007** Los comentarios se listan del más nuevo al más viejo. Cuando dos comentarios tienen
  la misma fecha de creación, el de identificador mayor se muestra primero. Las respuestas de un
  comentario se listan de la más antigua a la más nueva.
- **RN-008** Cualquier lector puede leer, comentar, responder y reportar sin identificación
  previa. En la v1 no hay autenticación.
- **RN-009** Un comentario borrado por moderación deja de ser visible para cualquier lector y
  también dejan de mostrarse todas sus respuestas. No se pueden crear respuestas nuevas a un
  comentario borrado.
- **RN-010** Un comentario puede recibir como máximo 5 reportes. Los intentos de reportarlo que
  superen ese máximo no se registran.
- **RN-011** El nombre del autor tiene entre 1 y 50 caracteres y es obligatorio para publicar un
  comentario o una respuesta.

<!-- correctivo 1: en el borrador esta regla decía solo "máximo 500 caracteres". -->
<!-- Quedaba abierto qué pasaba con 3, 2, 1 y 0 caracteres, y si "     " contaba como válido. -->
<!-- Se partió en RN-001 (tope), RN-002 (piso) y RN-003 (solo espacios = vacío). -->

<!-- correctivo 2: el borrador de F-RES-001 no decía qué pasa cuando el comentario padre ya -->
<!-- fue borrado por moderación. Sin ese dato, el agente podía guardar respuestas huérfanas. -->
<!-- Ahora está en RN-009 y en el criterio CA-4 de F-RES-001. -->

<!-- correctivo 3: el borrador pedía "reportes" sin decir cuántos ni qué se le muestra al -->
<!-- lector ni al moderador. Un sistema de reporte sin tope ni estado visible es imposible de -->
<!-- verificar. Se agregó RN-010 y criterios observables en F-MOD-001 y F-MOD-002. -->

---

## 5. Features (F-xxx-000)

### F-COM-001: Crear un comentario

**Historia de usuario:** Como lector, quiero publicar un comentario sobre el artículo, para
expresar mi opinión y sumarme a la conversación.

**Criterios de aceptación:**

- **CA-1.** Dado que el formulario de comentarios está visible y el lector escribió un nombre de
  entre 1 y 50 caracteres, cuando envía un contenido de entre 3 y 500 caracteres, entonces el
  comentario se guarda y aparece primero en el listado, con su autor y su fecha de creación
  visibles.
- **CA-2.** Dado que el contenido tiene 501 caracteres o más, cuando el lector intenta enviarlo,
  entonces no se guarda nada y se muestra el mensaje "El comentario no puede superar los 500
  caracteres".
- **CA-3.** Dado que el contenido tiene menos de 3 caracteres, o está vacío, o solo contiene
  espacios, cuando el lector intenta enviarlo, entonces no se guarda nada y se informa que el
  comentario no puede estar vacío.
- **CA-4.** Dado que el lector no completó su nombre, cuando intenta enviar el comentario,
  entonces no se guarda nada y se informa que el nombre es obligatorio.
- **CA-5.** Dado que dos lectores envían comentarios y ambos quedan con la misma fecha y hora de
  creación, cuando se recarga el listado, entonces los dos aparecen y, entre ellos, aparece
  primero el de identificador mayor.
- **CA-6.** Dado que un comentario acaba de guardarse, cuando el lector vuelve al listado, entonces
  su comentario sigue en la primera posición con los datos que escribió.

**Fuera de alcance de esta feature:** edición y borrado de comentarios por parte de su autor;
adjuntar imágenes o archivos; formato enriquecido, negritas o emoticonos; guardar borradores;
recordar el nombre del autor entre envíos.

---

### F-COM-002: Listar comentarios

**Historia de usuario:** Como lector, quiero ver los comentarios del artículo, para conocer la
conversación antes de escribir la mía.

**Criterios de aceptación:**

- **CA-1.** Dado que existen comentarios visibles, cuando abro la página de comentarios, entonces
  se muestran todos, ordenados del más nuevo al más viejo.
- **CA-2.** Dado que no existe ningún comentario visible, cuando abro la página, entonces se
  muestra el mensaje "Aún no hay comentarios" y el formulario de publicación permanece visible.
- **CA-3.** Dado que un comentario fue borrado por moderación, cuando abro la página, entonces
  ese comentario no aparece en el listado y tampoco lo hacen sus respuestas.
- **CA-4.** Dado que existen más de 20 comentarios visibles, cuando abro la página, entonces se
  muestran los 20 más recientes y un aviso indica cuántos comentarios anteriores no se están
  mostrando.
- **CA-5.** Dado que un comentario tiene al menos un reporte, cuando lo veo en el listado, entonces
  se muestra, junto al comentario, el número de reportes que tiene.

**Fuera de alcance de esta feature:** paginación con páginas numeradas o botón "ver más";
buscar o filtrar comentarios por texto o por autor; ordenar por cantidad de reportes; destacar
algunos comentarios; mostrar los comentarios en dos columnas.

---

### F-RES-001: Responder a un comentario

**Historia de usuario:** Como lector, quiero responder a un comentario, para contestar de forma
puntual lo que dijo otra persona.

**Criterios de aceptación:**

- **CA-1.** Dado que un comentario está visible y el lector completó su nombre, cuando envía una
  respuesta de entre 3 y 500 caracteres, entonces la respuesta se guarda y se muestra debajo de
  su comentario padre, con su autor y su fecha de creación.
- **CA-2.** Dado que el contenido de la respuesta tiene 501 caracteres o más, cuando el lector
  intenta enviarla, entonces no se guarda nada y se muestra el mensaje "La respuesta no puede
  superar los 500 caracteres".
- **CA-3.** Dado que el contenido de la respuesta tiene menos de 3 caracteres, o está vacío, o
  solo contiene espacios, cuando el lector intenta enviarla, entonces no se guarda nada y se
  informa que la respuesta no puede estar vacía.
- **CA-4.** Dado que un comentario fue borrado por moderación, cuando el lector intenta
  responderlo, entonces la respuesta no se guarda y se informa que el comentario ya no está
  disponible.
- **CA-5.** Dado que el lector está viendo un comentario que ya tiene respuestas, cuando busca la
  forma de responder una de esas respuestas, entonces no encuentra ninguna acción para hacerlo.

**Fuera de alcance de esta feature:** respuestas anidadas; editar o borrar una respuesta propia;
mencionar a otro lector con un arroba; avisarle al autor del comentario que fue respondido;
subir imágenes dentro de la respuesta.

---

### F-RES-002: Ver las respuestas de un comentario

**Historia de usuario:** Como lector, quiero ver las respuestas de un comentario, para seguir la
conversación completa antes de decidir qué contestar.

**Criterios de aceptación:**

- **CA-1.** Dado que un comentario tiene respuestas, cuando lo abro, entonces sus respuestas se
  listan debajo de él, de la más antigua a la más nueva, cada una con su autor, su contenido y su
  fecha de creación.
- **CA-2.** Dado que un comentario no tiene respuestas, cuando lo abro, entonces se muestra el
  mensaje "Todavía no hay respuestas" debajo del comentario y se mantiene disponible la acción
  para responder.
- **CA-3.** Dado que un comentario tiene más de 10 respuestas, cuando lo abro, entonces se muestran
  las 10 más antiguas y un aviso indica cuántas respuestas anteriores a esas no se están
  mostrando.
- **CA-4.** Dado que un comentario tiene respuestas escritas por autores distintos que elegieron
  el mismo nombre, cuando abro el comentario, entonces cada respuesta muestra el nombre que su
  autor escribió y ninguna de las dos se muestra como si fueran la misma persona.

**Fuera de alcance de esta feature:** mostrar las respuestas en forma de árbol; ordenar las
respuestas por cantidad de reportes o por cantidad de "me gusta"; mostrar un contador de respuestas
en el listado de comentarios; paginar las respuestas con páginas numeradas.

---

### F-MOD-001: Reportar un comentario

**Historia de usuario:** Como lector, quiero reportar un comentario que considero ofensivo, para
que el medio pueda revisarlo y retirarlo si corresponde.

**Criterios de aceptación:**

- **CA-1.** Dado que un lector está viendo un comentario, cuando elige reportarlo e indica un
  motivo de entre 3 y 300 caracteres, entonces el reporte queda registrado y el comentario pasa
  a mostrarse con la cantidad de reportes que tiene.
- **CA-2.** Dado que el motivo tiene menos de 3 caracteres, o está vacío, o solo contiene espacios,
  cuando el lector intenta enviar el reporte, entonces no se registra ningún reporte y se informa
  que el motivo es obligatorio.
- **CA-3.** Dado que un comentario ya tiene 5 reportes, cuando un lector intenta reportarlo, entonces
  no se registra un reporte nuevo y se informa que el comentario ya alcanzó el máximo de reportes.
- **CA-4.** Dado que un lector abrió el formulario de reporte, pero finalmente no envía un motivo,
  cuando cierra o recarga la página, entonces no se registra ningún reporte sobre ese comentario.

**Fuera de alcance de esta feature:** identificar o registrar quién es el reportante; editar o
cancelar un reporte ya enviado; reportar una respuesta; elegir el motivo de una lista cerrada
(por ejemplo, "insulto" o "spam"); avisar al autor de que su comentario fue reportado.

---

### F-MOD-002: Borrar un comentario reportado

**Historia de usuario:** Como moderador, quiero borrar un comentario reportado, para retirar del
artículo el contenido que vulnera las normas de la publicación.

**Criterios de aceptación:**

- **CA-1.** Dado que existe un comentario con al menos un reporte, cuando el moderador lo borra,
  entonces deja de ser visible para cualquier lector y también dejan de mostrarse todas sus
  respuestas.
- **CA-2.** Dado que un lector que no es moderador está viendo la página de comentarios, cuando
  mira un comentario, entonces no encuentra ninguna acción para borrarlo.
- **CA-3.** Dado que un comentario fue borrado por moderación, cuando se recarga la página de
  comentarios, entonces no reaparece en el listado y tampoco es posible abrirlo por un enlace
  directo.
- **CA-4.** Dado que existen comentarios reportados, cuando el moderador abre la lista de
  comentarios reportados, entonces ve el contenido, el autor, la fecha de creación y la cantidad de
  reportes de cada uno, ordenados del reporte más reciente al más antiguo.
- **CA-5.** Dado que el moderador borra un comentario, cuando el sistema confirma la operación,
  entonces muestra un aviso de confirmación y ese comentario deja de figurar en la lista de
  comentarios reportados.

**Fuera de alcance de esta feature:** la forma de comprobar quién es moderador en la v1, dado que
no hay inicio de sesión: esa decisión técnica se resuelve en `architect.md` (Semana 4), y aquí
solo queda declarada la regla RN-005; restaurar un comentario borrado; registro histórico de las
acciones de moderación; más de un nivel de roles (administrador, editor); borrar una respuesta de
forma aislada; avisar al autor del comentario de que fue borrado.

---

## 6. Alcance del proyecto

### DENTRO del alcance (v1)

- Creación de comentarios con autor y fecha de creación (F-COM-001).
- Listado de comentarios del más nuevo al más viejo, con estado vacío y tope visible (F-COM-002).
- Respuestas de un solo nivel de profundidad (F-RES-001, F-RES-002).
- Validación de longitud de contenido entre 3 y 500 caracteres y rechazo de aportes vacíos
  (RN-001, RN-002, RN-003, RN-011).
- Reporte de comentarios con motivo escrito y visible (F-MOD-001).
- Borrado de comentarios reportados por un moderador, con ocultamiento del comentario y de sus
  respuestas (F-MOD-002).
- Un único artículo implícito: la app no gestiona artículos.

### FUERA del alcance (futuras versiones)

- Autenticación e inicio de sesión; identificación real de autores y de reportantes.
- Edición y borrado de comentarios o respuestas por parte de su propio autor.
- Moderación por niveles, historial de acciones y restauración de contenido borrado.
- Respuestas anidadas y árbol de conversaciones.
- Me gusta, reacciones, menciones y emojis extendidos.
- Paginación completa con páginas numeradas o botón "ver más".
- Gestión de artículos: crear, editar o listar publicaciones.
- Subir imágenes, adjuntar archivos o embeber contenido multimedia.
- Internacionalización y traducción de la interfaz.
- Notificaciones por correo o avisarle a un autor que su aporte fue respondido o borrado.

<!-- correctivo 4: el borrador del alcance decía "FUERA: paginación". Con ese texto, la IA -->
<!-- podía elegir cualquier comportamiento de paginación. Ahora se dice qué hace la v1 cuando -->
<!-- hay demasiados elementos: mostrar un tope y avisar cuántas quedan fuera (CA-4). -->

---

## 7. Pendientes para Semana 4 (architect.md)

Anotar acá, **sin resolverlas**, las preguntas que son de arquitectura y no de requisitos:

- Cómo se comprueba el rol de moderador sin inicio de sesión, respetando RN-005.
- Si el borrado de un comentario borra también sus respuestas y sus reportes, o si se conservan.
- Cómo se representa el "artículo implícito" y cómo se llega a él desde la URL.
- Cómo se implementa el tope de 20 comentarios y de 10 respuestas sin paginación real.
- Qué se hace con los nombres de autor duplicados, ya que en la v1 no hay identidad (RN-006).
- Formato de fecha y hora que se ve en pantalla (24 h, con o con segundos) y zona horaria de
  referencia.
- Idioma de los mensajes de error y si se traducen.

---

## Anexo — Requisitos de seguridad (REQ-S)

Identificadores verificables para restricciones de seguridad que ya están vigentes en la spec
y en la implementación (Semana 11). No agregan funcionalidad ni amplían el alcance: solo
permiten citarlos en tests y en los gates del pipeline.

| ID | Requisito | Origen | Verificación |
|---|---|---|---|
| REQ-S01 | Toda consulta a la base usa parámetros; ningún valor del usuario se concatena en SQL. | RN-001, RN-002, D-01; `api/AGENTS.md` | `tests/seguridad.php` · C1 + CodeQL |
| REQ-S02 | Todo texto del usuario se escapa al mostrarse en HTML. | Salida del listado (`index.php`) y de moderación (`moderacion.php`), ya implementada con `e()`; no amplía alcance | `tests/seguridad.php` · C2 + CodeQL |
| REQ-S03 | El repositorio no contiene credenciales; las claves se leen de variables de entorno. | `config/database.php`; AGENTS.md §Datos y MCP | `tests/seguridad.php` · C3 + Gitleaks |

Fuera de este anexo: un requisito de control de acceso del tipo "borrar un comentario ajeno
responde 403" no aplica a la v1, porque RN-008 excluye la autenticación y D-04 difiere la
verificación del rol moderador. Se resuelve en una etapa posterior, no en el pipeline.

## Anexo — Checklist SDD de 8 puntos (verificación de esta spec)

- [x] 1. Cada feature tiene un ID único (F-XXX-000).
- [x] 2. Cada feature tiene una historia de usuario completa (Como / quiero / para).
- [x] 3. Cada feature tiene criterios de aceptación en formato Given / When / Then, verificables y
      sin "debería".
- [x] 4. Las entidades del dominio están definidas (qué existe: Comentario, Respuesta, Reporte).
- [x] 5. Las reglas de negocio están explícitas (qué se puede: RN-001 a RN-011).
- [x] 6. Hay una sección de alcance y fuera de alcance.
- [x] 7. Un colega puede leer la spec y reproducir el comportamiento sin hacer ninguna pregunta.
- [x] 8. La spec no contiene una sola línea de código de implementación.
