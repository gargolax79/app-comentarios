// app.js — App de Comentarios
// Módulo de interfaz (design.md §3), parte de cliente.
//
// Los formularios se envían a la API y el mensaje de error se muestra tal como lo
// devuelve el backend: la validación es responsabilidad de la API (D-01) y los mensajes
// son los de los criterios de aceptación (api/AGENTS.md). El cliente no reescribe ni
// reinterpreta el mensaje: solo lo muestra.

document.querySelectorAll('form[data-form]').forEach((formulario) => {
    formulario.addEventListener('submit', async (evento) => {
        evento.preventDefault();

        const aviso = formulario.querySelector('[data-error]');
        aviso.textContent = '';

        const datos = {};
        new FormData(formulario).forEach((valor, clave) => {
            datos[clave] = valor;
        });

        let respuesta;
        try {
            respuesta = await fetch(formulario.dataset.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(datos),
            });
        } catch (error) {
            aviso.textContent = 'No se pudo conectar con el servidor';
            return;
        }

        const cuerpo = await respuesta.json().catch(() => ({}));

        if (!respuesta.ok) {
            aviso.textContent = cuerpo.error || 'No se pudo guardar el aporte';
            return;
        }

        window.location.reload();
    });
});
