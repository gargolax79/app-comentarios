# design.md — App de Comentarios

- **Alumno:** Gustavo Ocampo
- **Versión del documento:** 1.0
- **Estado:** Primera versión para revisión
- **requirements.md de referencia:** `docs/semana_3/requirements.md`

> Este documento describe el CÓMO se va a construir la App de Comentarios. Cada decisión
> técnica señala el ID del requisito que la origina. No contiene código, nombres de
> funciones ni sintaxis de ningún lenguaje.

---

## 1. Arquitectura general

Sistema cliente-servidor simple: una interfaz web consume una API que recibe las
acciones del lector, las valida contra las reglas de negocio y las persiste en una base
de datos relacional. La API es la única puerta de entrada al dato: no existe otra vía
de escritura. Sobre la misma base, un módulo de consulta devuelve los comentarios y
respuestas ya ordenados y filtrados según el estado de moderación. Todo el sistema
trabaja sobre un único artículo implícito: la app no administra artículos.

---

## 2. Decisiones técnicas (ADR)

### D-01 — Validación de contenido y autor en el backend, antes de persistir

- **Contexto:** RN-001, RN-002, RN-003 y RN-011 fijan límites invariantes sobre el
  contenido (3 a 500 caracteres, sin espacios solamente) y el autor (1 a 50 caracteres,
  obligatorio). F-COM-001 CA-2, CA-3 y CA-4 exigen que, ante un dato inválido, "no se
  guarda nada" y se muestre un mensaje específico. Hace falta decidir en qué capa del
  sistema se aplica esa exigencia.
- **Decisión:** toda validación de contenido y de autor se ejecuta en el backend, antes
  de cualquier escritura en base de datos, y es esa capa la que decide si el registro se
  persiste o se rechaza con su mensaje.
- **Alternativas consideradas:**
  - Validar solo en el frontend — se descartó porque cualquier cliente que hable
    directo con la API saltea la validación y guarda texto que viola RN-001.
  - Validar en frontend y backend sin una autoridad única — se descartó porque mantiene
    dos fuentes de verdad para la misma regla, que pueden divergir ante un cambio de
    límite (por ejemplo, si RN-001 pasa de 500 a 525 caracteres).
- **Justificación:** el backend es la única capa que todos los clientes atraviesan, por
  lo que es el lugar donde la regla se cumple sin importar quién invoque al sistema. El
  frontend puede replicar la validación para mejorar la experiencia, pero sin ser
  autoridad: el criterio verificable es el del requisito, no el del formulario.
- **Requisito relacionado:** F-COM-001 · CA-2 · CA-3 · CA-4; F-RES-001 · CA-2 · CA-3;
  RN-001, RN-002, RN-003, RN-011.

<!-- correctivo 1: mi borrador decía "validamos en el formulario antes de enviar". -->
<!-- La puesta en común mostró que eso no cubre F-COM-001 CA-2 ante un cliente directo -->
<!-- a la API. Se reescribió la decisión apuntando al backend como autoridad. -->
<!-- corregido por: Gustavo Ocampo — puesta en común Semana 4 -->

### D-02 — La creación de un comentario o de una respuesta es una operación atómica

- **Contexto:** F-COM-001 CA-1 y F-RES-001 CA-1 describen el resultado en binario:
  cuando el envío es válido "se guarda" con todos sus datos visibles; cuando no lo es,
  F-COM-001 CA-2 y CA-3 exigen que "no se guarda nada". No existe, en la spec, ningún
  estado intermedio de un comentario a medio guardar.
- **Decisión:** crear un comentario o una respuesta es una operación atómica: o se
  persisten todos los campos ya validados, o no se persiste ningún registro y se
  devuelve el mensaje de error correspondiente.
- **Alternativas consideradas:**
  - Guardar lo que se pueda y corregir después — se descartó porque dejaría registros
    sin autor o sin fecha, estados que ningún criterio contempla y que violarían RN-011.
  - Validar primero y escribir sin atomicidad — se descartó porque ante un fallo de
    escritura a mitad de la operación quedaría un registro incompleto, que es
    exactamente el estado parcial que D-02 busca evitar.
- **Justificación:** los criterios de aceptación solo reconocen dos resultados observables
  ("se guarda" o "no se guarda nada"). La atomicidad es la garantía técnica de que el
  sistema no puede mostrar un tercer estado que la spec no definió.
- **Requisito relacionado:** F-COM-001 · CA-1; F-RES-001 · CA-1; RN-011.

### D-03 — El orden del listado se calcula en cada consulta

- **Contexto:** RN-007 exige que los comentarios se listen del más nuevo al más viejo
  con desempate por identificador mayor, y las respuestas de la más antigua a la más
  nueva. F-COM-002 CA-1 y CA-4 exigen que el listado refleje siempre el estado vigente,
  incluido el tope de 20 y el aviso de cuántos quedan fuera.
- **Decisión:** el orden se calcula en cada consulta, a partir de la fecha de creación
  y del identificador, sin columna de orden precalculada y sin caché del listado.
- **Alternativas consideradas:**
  - Guardar una posición de orden precalculada — se descartó porque cada comentario
    nuevo debería reordenar a los existentes, y cualquier alta entre dos lecturas
    desalinearía la posición guardada respecto de RN-007.
  - Cachear el listado — se descartó porque invalidar el caché correctamente ante cada
    alta y ante cada borrado de moderación agrega complejidad que la v1 no necesita
    (ver también sección 4).
- **Justificación:** el criterio de orden de RN-007 es determinista y se resuelve en la
  propia consulta; además F-COM-002 CA-4 y F-RES-002 CA-3 exigen conocer en cada carga
  cuántos elementos reales existen, lo que un listado precalculado o cacheado obligaría
  a mantener en sincronía.
- **Requisito relacionado:** F-COM-002 · CA-1 · CA-4; RN-007.

### D-04 — Borrado de moderación: borrado lógico, con el rol declarado y la verificación diferida

- **Contexto:** F-MOD-002 CA-1 y CA-3 exigen que un comentario borrado deje de ser
  visible para cualquier lector, que sus respuestas tampoco se muestren y que no pueda
  abrirse por enlace directo. F-MOD-002 CA-4 exige que la lista de reportados siga
  mostrando contenido, autor, fecha y cantidad de reportes. RN-005 declara que solo un
  moderador puede borrar, pero RN-008 y el alcance de la v1 excluyen cualquier
  autenticación.
- **Decisión:** el borrado de moderación es un borrado lógico: el comentario deja de
  aparecer en todo listado, en su detalle y en el bloque de respuestas, sin eliminar su
  registro, de modo que la lista de reportados y sus datos permanecen consultables. El
  rol moderador queda declarado en la spec y la verificación de quién lo ejerce se
  difiere a una etapa posterior.
- **Alternativas consideradas:**
  - Borrado físico del registro — se descartó porque destruiría los reportes que
    F-MOD-002 CA-4 necesita para armar la lista de reportados, y haría imposible
    reconstruir qué pasó con el comentario.
  - Construir login de moderador en la v1 — se descartó porque RN-008 y la sección de
    alcance del requirements.md excluyen la autenticación de la v1; la regla RN-005
    queda declarada sin que eso amplíe el alcance.
- **Justificación:** el borrado lógico satisface todas las condiciones observables del
  borrado (ocultamiento total, incluidas las respuestas) sin entrar en conflicto con
  ningún otro requisito vigente, y conserva la información que otras features sí usan.
- **Requisito relacionado:** F-MOD-002 · CA-1 · CA-3 · CA-4; F-COM-002 · CA-3;
  F-RES-001 · CA-4; RN-005, RN-009.

<!-- correctivo 2: el borrador de D-04 decía "se borra el comentario de la base". -->
<!-- En la revisión con la checklist se marcó que eso entraba en conflicto con -->
<!-- F-MOD-002 CA-4 (la lista de reportados necesita los datos). Se cambió a borrado -->
<!-- lógico y se agregó la alternativa del login con su motivo de descarte. -->
<!-- corregido por: Gustavo Ocampo — puesta en común Semana 4 -->

---

## 3. Estructura de módulos

Componentes lógicos del proyecto, sin nombres de archivos ni de implementación:

- **Módulo de comentarios —** recibe un comentario nuevo, valida contenido y autor
  contra las reglas de negocio y lo persiste de forma atómica. Es el único punto de
  entrada para la creación de comentarios.
- **Módulo de respuestas —** recibe una respuesta, valida el vínculo con su comentario
  padre (que exista, que esté visible y que la respuesta no tenga respuestas propias)
  y la persiste de forma atómica.
- **Módulo de reportes y moderación —** registra reportes respetando el tope de cinco,
  consulta la lista de reportados con sus datos y aplica el borrado lógico sobre
  comentarios y sus respuestas.
- **Módulo de consulta y orden —** devuelve los comentarios y respuestas según el orden
  de RN-007, aplicando el filtro de borrados, el tope de 20 comentarios, el tope de 10
  respuestas y los avisos de elementos no mostrados.
- **Módulo de interfaz —** presenta los formularios, los listados y los mensajes de
  error definidos en los criterios de aceptación, incluidos los estados vacíos.

Cada módulo se corresponde con una o más zonas del requirements.md: comentarios
(F-COM-001), respuestas (F-RES-001, F-RES-002), reportes y moderación (F-MOD-001,
F-MOD-002), consulta (F-COM-002).

---

## 4. Fuera de alcance técnico

- **Caché del listado de comentarios** — se evaluó por rendimiento y se descartó
  porque invalidarlo correctamente ante cada alta y ante cada borrado de moderación
  agrega una fuente de inconsistencia que la v1, con un volumen bajo de comentarios, no
  justifica.
- **Autenticación y roles para comprobar el moderador** — se evaluó y se descartó
  porque el requirements.md la excluye de la v1 (RN-008 y alcance FUERA); la regla
  RN-005 queda declarada y su verificación se difiere, ver D-04.
- **Paginación real con páginas numeradas** — se evaluó y se descartó porque
  F-COM-002 CA-4 y F-RES-002 CA-3 piden un tope visible con aviso de cuántos elementos
  quedan fuera, no paginación; implementar páginas contradiría esos criterios.
- **Base de datos documental** — se evaluó y se descartó porque el modelo de la app es
  relacional por definición (comentarios con respuestas y reportes apuntando a un
  comentario exacto, ver sección 3 de entidades del requirements.md) y el orden de
  RN-007 se resuelve directo en la consulta.

---

## 5. Dudas técnicas pendientes

Preguntas que la spec no resuelve hoy. Se registran en lugar de decidirlas por default:

- ¿Cómo se comprueba que quien ejecuta el borrado es un moderador, sin inicio de
  sesión, respetando RN-005? (D-04 deja la decisión anclada, falta definir el mecanismo.)
- ¿El borrado lógico conserva o elimina físicamente las respuestas y los reportes del
  comentario borrado? D-04 solo fija la visibilidad; el destino de esos registros sigue
  sin definirse.
- ¿Cómo se representa el "artículo implícito" y cómo se llega a él desde la URL, si la
  app no gestiona artículos?
- Si dos comentarios se crean con exactamente la misma fecha y hora, ¿el desempate por
  identificador mayor de RN-007 sigue siendo suficiente, o hace falta una marca de
  orden adicional?
- ¿Cuál es el formato de fecha y hora visible en pantalla (24 h, con o sin segundos) y
  cuál es la zona horaria de referencia?
- ¿En qué idioma se muestran los mensajes de error definidos en los criterios de
  aceptación y deben poder traducirse?

---

## Relación con el material de la clase

- ADR y trazabilidad → lectura Semana 4, secciones 8-10.
- Fuera de alcance técnico con motivo → lectura Semana 4, secciones 3 y 12.
- Dudas técnicas pendientes como práctica honesta → lectura Semana 4, sección 19.
