<script setup>
import { onMounted, ref } from 'vue'
import { resumenAuditoria } from './formatoAuditoria.js'

const props = defineProps({ csrf: { type: String, required: true } })

const preguntas = ref([])
const cargando = ref(true)
const ocupado = ref(false)
const error = ref('')
const mensaje = ref('')

const dialogo = ref(null)
const dialogoEliminar = ref(null)
const editandoId = ref(null)
const preguntaTexto = ref('')
const respuestaTexto = ref('')
const visibleForm = ref(true)
const porEliminar = ref(null)

async function api(ruta, { method = 'GET', datos } = {}) {
  const headers = {}
  let body
  if (method !== 'GET') headers['X-Zenli-CSRF'] = props.csrf
  if (datos !== undefined) {
    headers['Content-Type'] = 'application/json'
    body = JSON.stringify(datos)
  }
  const respuesta = await fetch(ruta, { method, credentials: 'same-origin', headers, body })
  const cuerpo = await respuesta.json().catch(() => ({}))
  if (!respuesta.ok) throw new Error(cuerpo.error || 'No se pudo completar la operación.')
  return cuerpo
}

async function ejecutar(accion) {
  if (ocupado.value) return
  ocupado.value = true
  error.value = ''
  mensaje.value = ''
  try {
    await accion()
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    preguntas.value = (await api('/api/admin/preguntas-frecuentes')).preguntas
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    cargando.value = false
  }
}

function abrirNueva() {
  editandoId.value = null
  preguntaTexto.value = ''
  respuestaTexto.value = ''
  visibleForm.value = true
  error.value = ''
  mensaje.value = ''
  dialogo.value?.showModal()
}

function abrirEditar(item) {
  editandoId.value = item.id
  preguntaTexto.value = item.pregunta
  respuestaTexto.value = item.respuesta
  visibleForm.value = item.visible === true
  error.value = ''
  mensaje.value = ''
  dialogo.value?.showModal()
}

function cerrarDialogo() {
  if (ocupado.value) return
  dialogo.value?.close()
}

function guardar() {
  const esAlta = editandoId.value === null
  const ruta = esAlta ? '/api/admin/preguntas-frecuentes' : `/api/admin/preguntas-frecuentes/${editandoId.value}`
  return ejecutar(async () => {
    const resultado = await api(ruta, {
      method: esAlta ? 'POST' : 'PUT',
      datos: {
        pregunta: preguntaTexto.value,
        respuesta: respuestaTexto.value,
        visible: visibleForm.value,
      },
    })
    preguntas.value = resultado.preguntas
    dialogo.value?.close()
    mensaje.value = esAlta ? 'Pregunta frecuente agregada.' : 'Pregunta frecuente actualizada.'
  })
}

function cambiarVisibilidad(item) {
  return ejecutar(async () => {
    const resultado = await api(`/api/admin/preguntas-frecuentes/${item.id}/visibilidad`, {
      method: 'PATCH',
      datos: { visible: !item.visible },
    })
    preguntas.value = resultado.preguntas
    mensaje.value = item.visible ? 'Pregunta ocultada del sitio.' : 'Pregunta visible en el sitio.'
  })
}

function mover(id, direccion) {
  return ejecutar(async () => {
    const resultado = await api(`/api/admin/preguntas-frecuentes/${id}/orden`, {
      method: 'PATCH',
      datos: { direccion },
    })
    preguntas.value = resultado.preguntas
  })
}

function pedirEliminar(item) {
  porEliminar.value = item
  error.value = ''
  mensaje.value = ''
  dialogoEliminar.value?.showModal()
}

function confirmarEliminar() {
  if (!porEliminar.value) return
  const id = porEliminar.value.id
  return ejecutar(async () => {
    const resultado = await api(`/api/admin/preguntas-frecuentes/${id}`, { method: 'DELETE' })
    preguntas.value = resultado.preguntas
    dialogoEliminar.value?.close()
    porEliminar.value = null
    mensaje.value = 'Pregunta frecuente eliminada.'
  })
}

function extracto(texto) {
  const limpio = String(texto || '').replace(/\s+/g, ' ').trim()
  return limpio.length > 140 ? `${limpio.slice(0, 137)}…` : limpio
}

onMounted(cargar)
</script>

<template>
  <section class="panel" aria-labelledby="titulo-seccion-admin">
    <div class="cabecera">
      <div>
        <h2>Preguntas frecuentes del sitio</h2>
        <small>Se muestran en el sitio público cuando la sección está visible y hay al menos una pregunta publicada.</small>
      </div>
      <button type="button" :disabled="ocupado" @click="abrirNueva">+ Nueva pregunta</button>
    </div>

    <p v-if="error && !dialogo?.open && !dialogoEliminar?.open" class="error" role="alert">{{ error }}</p>
    <p v-if="mensaje" class="mensaje" role="status">{{ mensaje }}</p>
    <p v-if="cargando" role="status">Cargando preguntas…</p>
    <p v-else-if="!preguntas.length" class="vacio">Todavía no hay preguntas frecuentes cargadas. Mientras esté vacía, la sección no aparece en el sitio público.</p>

    <ul v-else class="lista-faq">
      <li v-for="(item, idx) in preguntas" :key="item.id" :class="{ oculta: !item.visible }">
        <div class="faq-info">
          <span class="orden">{{ idx + 1 }}</span>
          <div class="faq-detalle">
            <div class="faq-linea-titulo">
              <strong>{{ item.pregunta }}</strong>
              <span class="badge" :class="item.visible ? 'badge-visible' : 'badge-oculta'">
                {{ item.visible ? 'Visible' : 'Oculta' }}
              </span>
            </div>
            <small class="extracto">{{ extracto(item.respuesta) }}</small>
            <small v-if="resumenAuditoria(item.auditoria)" class="meta-auditoria">{{ resumenAuditoria(item.auditoria) }}</small>
          </div>
        </div>
        <div class="acciones">
          <button type="button" class="secundario icono" :disabled="ocupado || idx === 0" :aria-label="`Subir pregunta ${idx + 1}`" @click="mover(item.id, -1)">↑</button>
          <button type="button" class="secundario icono" :disabled="ocupado || idx === preguntas.length - 1" :aria-label="`Bajar pregunta ${idx + 1}`" @click="mover(item.id, 1)">↓</button>
          <button type="button" class="secundario" :disabled="ocupado" @click="cambiarVisibilidad(item)">{{ item.visible ? 'Ocultar' : 'Mostrar' }}</button>
          <button type="button" class="secundario" :disabled="ocupado" @click="abrirEditar(item)">Editar</button>
          <button type="button" class="peligro" :disabled="ocupado" @click="pedirEliminar(item)">Eliminar</button>
        </div>
      </li>
    </ul>

    <dialog ref="dialogo" class="modal-faq" aria-labelledby="titulo-modal-faq" @cancel="ocupado && $event.preventDefault()">
      <div class="modal-cabecera">
        <h2 id="titulo-modal-faq">{{ editandoId === null ? 'Nueva pregunta frecuente' : 'Editar pregunta frecuente' }}</h2>
        <button type="button" class="cerrar-modal" aria-label="Cerrar edición de pregunta" :disabled="ocupado" @click="cerrarDialogo">✕</button>
      </div>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <form class="formulario-faq" @submit.prevent="guardar">
        <label for="faq-pregunta">Pregunta</label>
        <input id="faq-pregunta" v-model="preguntaTexto" type="text" maxlength="240" minlength="4" placeholder="Ej.: ¿Cómo se reserva un turno?" :disabled="ocupado" required>
        <label for="faq-respuesta">Respuesta</label>
        <textarea id="faq-respuesta" v-model="respuestaTexto" rows="5" maxlength="2500" minlength="4" placeholder="Escribí una respuesta clara para tus clientes…" :disabled="ocupado" required></textarea>
        <label class="casilla">
          <input v-model="visibleForm" type="checkbox" :disabled="ocupado">
          <span>Visible en el sitio público</span>
        </label>
        <div class="acciones-formulario">
          <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cerrarDialogo">Cancelar</button>
          <button type="submit" class="boton-formulario boton-formulario--guardar" :disabled="ocupado">Guardar</button>
        </div>
      </form>
    </dialog>

    <dialog ref="dialogoEliminar" class="modal-faq modal-faq--chico" aria-labelledby="titulo-eliminar-faq" @cancel="ocupado && $event.preventDefault()">
      <div class="modal-cabecera">
        <h2 id="titulo-eliminar-faq">Eliminar pregunta frecuente</h2>
        <button type="button" class="cerrar-modal" aria-label="Cerrar confirmación" :disabled="ocupado" @click="dialogoEliminar.close()">✕</button>
      </div>
      <p v-if="porEliminar">¿Querés eliminar «<strong>{{ porEliminar.pregunta }}</strong>»?</p>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <div class="acciones-formulario">
        <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoEliminar.close()">Cancelar</button>
        <button type="button" class="peligro" :disabled="ocupado" @click="confirmarEliminar">Sí, eliminar</button>
      </div>
    </dialog>
  </section>
</template>

<style scoped>
.cabecera { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; }
h2 { font-family: Georgia, serif; margin: 0 0 .25rem; }
small { font-size: .8rem; color: #526255; }
.vacio { margin-top: 1rem; color: #526255; font-size: .92rem; }
.error, .mensaje { margin: .75rem 0 0; padding: .65rem .8rem; border-radius: .4rem; }
.error { background: #f9e3df; color: #75271f; }
.mensaje { background: #e4efdf; color: #194832; }
.lista-faq { list-style: none; margin: 1rem 0 0; padding: 0; }
.lista-faq li { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .75rem 0; border-bottom: 1px solid #e4dac3; }
.lista-faq li.oculta { opacity: .68; }
.faq-info { display: flex; align-items: flex-start; gap: .65rem; min-width: 0; }
.orden { width: 1.6rem; height: 1.6rem; display: flex; align-items: center; justify-content: center; background: #214d3a; color: #fffdfa; border-radius: 50%; font-size: .75rem; font-weight: 700; flex-shrink: 0; margin-top: .1rem; }
.faq-detalle { min-width: 0; display: grid; gap: .2rem; }
.faq-linea-titulo { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
.extracto { color: #36473b; overflow-wrap: anywhere; }
.meta-auditoria { font-size: .76rem; color: #526255; }
.badge { display: inline-block; font-size: .72rem; padding: .1rem .48rem; border-radius: .35rem; font-weight: 650; }
.badge-visible { background: #e4efdf; color: #194832; }
.badge-oculta { background: #faebd4; color: #6e4410; }
.acciones { display: flex; flex-wrap: wrap; gap: .35rem; flex-shrink: 0; justify-content: flex-end; }
button { width: fit-content; padding: .48rem .8rem; border: 1px solid #214d3a; border-radius: .4rem; background: #214d3a; color: #fffdfa; cursor: pointer; font: inherit; font-weight: 650; font-size: .86rem; }
button.secundario { background: #fff9ec; color: #214d3a; }
button.icono { padding: .35rem .52rem; }
button.peligro { background: #75271f; border-color: #75271f; color: #fffdfa; }
button:disabled { opacity: .54; cursor: default; }
button:focus-visible, input:focus-visible, textarea:focus-visible { outline: 2px solid #8f631e; outline-offset: 3px; }
dialog.modal-faq { width: min(38rem, calc(100% - 2rem)); max-height: min(90svh, 54rem); box-sizing: border-box; padding: clamp(1.2rem, 4vw, 1.85rem); border: 1px solid #e4dac3; border-radius: 1.1rem; background: #fffaf1; color: #15372a; box-shadow: 0 1.5rem 5rem #08271c55; }
dialog.modal-faq--chico { width: min(28rem, calc(100% - 2rem)); }
dialog.modal-faq::backdrop { background: #08271cb8; }
.modal-cabecera { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding-bottom: .85rem; border-bottom: 1px solid #e4dac3; }
button.cerrar-modal { border: 1px solid #e4dac3; border-radius: 50%; width: 2.3rem; height: 2.3rem; padding: 0; background: #fffdf7; color: #214d3a; }
.formulario-faq { display: grid; gap: .55rem; margin-top: 1rem; }
.formulario-faq label { font-weight: 650; font-size: .88rem; }
.formulario-faq input[type='text'], .formulario-faq textarea { box-sizing: border-box; width: 100%; padding: .6rem .7rem; border: 1px solid #aaab98; border-radius: .4rem; background: #fffdf7; color: #15372a; font: inherit; }
.formulario-faq textarea { resize: vertical; }
.casilla { display: flex; align-items: center; gap: .45rem; font-weight: 600; margin-top: .2rem; }
.acciones-formulario { display: flex; justify-content: flex-end; gap: .6rem; margin-top: 1rem; padding-top: .9rem; border-top: 1px solid #e4dac3; }

@media (max-width: 46rem) {
  .lista-faq li { flex-direction: column; align-items: flex-start; }
  .acciones { width: 100%; justify-content: flex-start; }
}
</style>
