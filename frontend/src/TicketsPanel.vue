<script setup>
import { computed, onMounted, ref, watch } from 'vue'

const props = defineProps({
  api: { type: Function, required: true },
  usuario: { type: Object, required: true },
  modoDemo: { type: Boolean, default: false },
})

const ruta = '/api/admin/agenda/tickets'
const esAdmin = computed(() => Boolean(props.usuario?.admin))

const pestana = ref(props.usuario?.admin ? 'admin' : 'propios')
const filtroTecnico = ref('tecnicos')
const filtroEstado = ref('activos')

const tickets = ref([])
const githubConfigurado = ref(false)
const ocupado = ref(false)
const error = ref('')
const aviso = ref('')

const dialogoNuevo = ref(null)
const dialogoDetalle = ref(null)
const detalleActual = ref(null)
const errorModal = ref('')
const guardandoModal = ref(false)

const formNuevo = ref({
  destino: props.usuario?.admin ? 'admin_server' : 'admin',
  tipo: 'pedido',
  asunto: '',
  descripcion: '',
})
const textoRespuesta = ref('')
const estadoDetalle = ref('abierto')

const etiquetasTipo = {
  pedido: 'Pedido',
  reclamo: 'Reclamo',
  ticket: 'Ticket',
}
const etiquetasDestino = {
  admin: 'Administración',
  admin_server: 'Servidor (admin_server)',
  desarrollador: 'Desarrollo',
}
const etiquetasEstado = {
  abierto: 'Abierto',
  en_curso: 'En curso',
  resuelto: 'Resuelto',
  cerrado: 'Cerrado',
}

const fechaHora = new Intl.DateTimeFormat('es-AR', {
  dateStyle: 'short',
  timeStyle: 'short',
  hourCycle: 'h23',
  timeZone: 'America/Argentina/Mendoza',
})

function formatearFecha(valor) {
  if (!valor) return ''
  return fechaHora.format(new Date(valor))
}

const destinoConsulta = computed(() => {
  if (!esAdmin.value) return ''
  return pestana.value === 'admin' ? 'admin' : filtroTecnico.value
})

async function cargarListado() {
  if (props.modoDemo) {
    tickets.value = []
    return
  }
  ocupado.value = true
  error.value = ''
  try {
    const params = new URLSearchParams()
    if (destinoConsulta.value) params.set('destino', destinoConsulta.value)
    if (filtroEstado.value) params.set('estado', filtroEstado.value)
    const datos = await props.api(`${ruta}?${params.toString()}`)
    tickets.value = datos.tickets ?? []
    githubConfigurado.value = Boolean(datos.github_configurado)
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

watch([pestana, filtroTecnico, filtroEstado, () => props.modoDemo], () => {
  cargarListado()
})

onMounted(() => {
  cargarListado()
})

function abrirModalNuevo() {
  errorModal.value = ''
  aviso.value = ''
  formNuevo.value = {
    destino: esAdmin.value
      ? (filtroTecnico.value === 'desarrollador' ? 'desarrollador' : 'admin_server')
      : 'admin',
    tipo: 'pedido',
    asunto: '',
    descripcion: '',
  }
  dialogoNuevo.value?.showModal()
}

function cerrarModalNuevo() {
  dialogoNuevo.value?.close()
  errorModal.value = ''
}

async function crearTicket() {
  guardandoModal.value = true
  errorModal.value = ''
  try {
    const res = await props.api(ruta, 'POST', {
      destino: formNuevo.value.destino,
      tipo: formNuevo.value.tipo,
      asunto: formNuevo.value.asunto,
      descripcion: formNuevo.value.descripcion,
    })
    dialogoNuevo.value?.close()
    if (esAdmin.value) {
      pestana.value = 'tecnicos'
    }
    filtroEstado.value = 'activos'
    await cargarListado()

    const gh = res?.ticket?.github
    if (gh?.estado === 'publicado' && gh?.issue_numero) {
      aviso.value = `Ticket #${res.ticket.id} creado y publicado en GitHub como Issue #${gh.issue_numero}.`
    } else if (gh?.estado === 'error') {
      aviso.value = `Ticket #${res.ticket.id} guardado, pero falló el envío a GitHub. Podés reintentarlo desde el detalle.`
    } else {
      aviso.value = `Ticket #${res?.ticket?.id ?? ''} creado correctamente.`
    }
  } catch (fallo) {
    errorModal.value = fallo.message
  } finally {
    guardandoModal.value = false
  }
}

async function abrirDetalle(id) {
  error.value = ''
  errorModal.value = ''
  textoRespuesta.value = ''
  ocupado.value = true
  try {
    const res = await props.api(`${ruta}/${id}`)
    detalleActual.value = res
    estadoDetalle.value = res.ticket.estado
    githubConfigurado.value = Boolean(res.github_configurado)
    dialogoDetalle.value?.showModal()
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

function cerrarDetalle() {
  dialogoDetalle.value?.close()
  detalleActual.value = null
  errorModal.value = ''
}

async function enviarRespuesta() {
  if (!detalleActual.value?.ticket?.id) return
  guardandoModal.value = true
  errorModal.value = ''
  try {
    const res = await props.api(`${ruta}/${detalleActual.value.ticket.id}/respuestas`, 'POST', {
      texto: textoRespuesta.value,
    })
    detalleActual.value = res
    estadoDetalle.value = res.ticket.estado
    textoRespuesta.value = ''
    aviso.value = 'Respuesta agregada.'
    await cargarListado()
  } catch (fallo) {
    errorModal.value = fallo.message
  } finally {
    guardandoModal.value = false
  }
}

async function actualizarEstado() {
  if (!esAdmin.value || !detalleActual.value?.ticket?.id) return
  if (estadoDetalle.value === detalleActual.value.ticket.estado) return
  guardandoModal.value = true
  errorModal.value = ''
  try {
    const res = await props.api(`${ruta}/${detalleActual.value.ticket.id}/estado`, 'PATCH', {
      estado: estadoDetalle.value,
    })
    detalleActual.value = res
    aviso.value = `Estado actualizado a «${etiquetasEstado[res.ticket.estado] ?? res.ticket.estado}».`
    await cargarListado()
  } catch (fallo) {
    errorModal.value = fallo.message
    estadoDetalle.value = detalleActual.value.ticket.estado
  } finally {
    guardandoModal.value = false
  }
}

async function publicarEnGitHub(id) {
  if (!esAdmin.value) return
  guardandoModal.value = true
  error.value = ''
  errorModal.value = ''
  try {
    const res = await props.api(`${ruta}/${id}/github`, 'POST', {})
    if (detalleActual.value?.ticket?.id === id) {
      detalleActual.value = res
      estadoDetalle.value = res.ticket.estado
    }
    const numero = res?.ticket?.github?.issue_numero
    aviso.value = numero ? `Ticket #${id} publicado en GitHub como Issue #${numero}.` : 'Publicado en GitHub.'
    await cargarListado()
  } catch (fallo) {
    if (detalleActual.value?.ticket?.id === id) {
      errorModal.value = fallo.message
      try {
        detalleActual.value = await props.api(`${ruta}/${id}`)
      } catch {
        // Conserva el mensaje de error principal.
      }
    } else {
      error.value = fallo.message
    }
    await cargarListado()
  } finally {
    guardandoModal.value = false
  }
}
</script>

<template>
  <section class="tickets-panel" aria-labelledby="titulo-tickets">
    <header class="cabecera-tickets">
      <div>
        <h1 id="titulo-tickets">Tickets y pedidos</h1>
        <p class="bajada-tickets">
          <template v-if="esAdmin">
            Gestioná los pedidos del equipo y enviá reclamos o mejoras a servidor y desarrollo.
          </template>
          <template v-else>
            Enviá pedidos, reclamos o consultas a administración y seguí su estado.
          </template>
        </p>
      </div>
      <button
        type="button"
        class="boton-primario"
        :disabled="modoDemo"
        @click="abrirModalNuevo"
      >
        {{ esAdmin ? '+ Nuevo ticket técnico' : '+ Nuevo pedido o reclamo' }}
      </button>
    </header>

    <p v-if="modoDemo" class="aviso-suave" role="status">
      Estás en modo demo. Salí de la demo para crear o gestionar tickets reales.
    </p>

    <template v-else>
      <div v-if="esAdmin" class="pestanas-tickets" role="tablist" aria-label="Flujos de tickets">
        <button
          type="button"
          role="tab"
          :aria-selected="pestana === 'admin'"
          class="pestana"
          :class="{ activa: pestana === 'admin' }"
          @click="pestana = 'admin'"
        >
          Del equipo (a Administración)
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="pestana === 'tecnicos'"
          class="pestana"
          :class="{ activa: pestana === 'tecnicos' }"
          @click="pestana = 'tecnicos'"
        >
          Servidor y desarrollo
        </button>
      </div>

      <div class="barra-filtros">
        <div class="grupo-chips" role="group" aria-label="Filtrar por estado">
          <button type="button" class="chip" :class="{ activo: filtroEstado === 'activos' }" @click="filtroEstado = 'activos'">Activos</button>
          <button type="button" class="chip" :class="{ activo: filtroEstado === 'finalizados' }" @click="filtroEstado = 'finalizados'">Resueltos / cerrados</button>
          <button type="button" class="chip" :class="{ activo: filtroEstado === 'todos' }" @click="filtroEstado = 'todos'">Todos</button>
        </div>

        <div v-if="esAdmin && pestana === 'tecnicos'" class="grupo-chips" role="group" aria-label="Filtrar destino técnico">
          <button type="button" class="chip" :class="{ activo: filtroTecnico === 'tecnicos' }" @click="filtroTecnico = 'tecnicos'">Todos</button>
          <button type="button" class="chip" :class="{ activo: filtroTecnico === 'admin_server' }" @click="filtroTecnico = 'admin_server'">Servidor</button>
          <button type="button" class="chip" :class="{ activo: filtroTecnico === 'desarrollador' }" @click="filtroTecnico = 'desarrollador'">Desarrollo</button>
        </div>
      </div>

      <p v-if="esAdmin && pestana === 'tecnicos' && !githubConfigurado" class="nota-github">
        La publicación automática en GitHub Issues no está activa en este entorno (definí <code>ZENLI_GITHUB_REPO</code> y <code>ZENLI_GITHUB_TOKEN</code> en el servidor). Los tickets igual se guardan en Zenli.
      </p>

      <p v-if="error" class="alerta-error" role="alert">{{ error }}</p>
      <p v-if="aviso" class="alerta-ok" role="status">{{ aviso }}</p>

      <p v-if="ocupado && !tickets.length" class="estado-vacio">Cargando tickets…</p>
      <div v-else-if="!tickets.length" class="estado-vacio">
        <p>No hay tickets para mostrar con este filtro.</p>
      </div>

      <ul v-else class="lista-tickets">
        <li v-for="item in tickets" :key="item.id" class="tarjeta-ticket">
          <div class="tarjeta-ticket-cabecera">
            <div class="badges-ticket">
              <span class="badge badge-id">#{{ item.id }}</span>
              <span class="badge" :class="'badge-tipo--' + item.tipo">{{ etiquetasTipo[item.tipo] ?? item.tipo }}</span>
              <span class="badge" :class="'badge-estado--' + item.estado">{{ etiquetasEstado[item.estado] ?? item.estado }}</span>
              <span v-if="esAdmin" class="badge badge-destino">{{ etiquetasDestino[item.destino] ?? item.destino }}</span>
            </div>
            <span class="fecha-ticket">{{ formatearFecha(item.creado_en) }}</span>
          </div>

          <h2 class="asunto-ticket">{{ item.asunto }}</h2>
          <p class="resumen-ticket">{{ item.descripcion }}</p>

          <div class="pie-ticket">
            <div class="meta-ticket">
              <span>De: <strong>{{ item.creado_por }}</strong></span>
              <span>· {{ item.respuestas_cantidad }} {{ item.respuestas_cantidad === 1 ? 'respuesta' : 'respuestas' }}</span>
              <template v-if="esAdmin && item.github && item.destino !== 'admin'">
                <a
                  v-if="item.github.issue_url"
                  :href="item.github.issue_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="enlace-github"
                >
                  Issue #{{ item.github.issue_numero }} ↗
                </a>
                <span v-else-if="item.github.estado === 'error'" class="badge-gh-error" :title="item.github.ultimo_error || ''">
                  Error GitHub
                </span>
                <span v-else-if="item.github.estado === 'pendiente'" class="badge-gh-pendiente">
                  Sin publicar en GitHub
                </span>
              </template>
            </div>

            <div class="acciones-ticket">
              <button
                v-if="esAdmin && item.destino !== 'admin' && item.github && !item.github.issue_numero && githubConfigurado"
                type="button"
                class="boton-secundario"
                :disabled="guardandoModal"
                @click="publicarEnGitHub(item.id)"
              >
                {{ item.github.estado === 'error' ? 'Reintentar GitHub' : 'Publicar en GitHub' }}
              </button>
              <button type="button" class="boton-ver" @click="abrirDetalle(item.id)">
                Ver y responder
              </button>
            </div>
          </div>
        </li>
      </ul>
    </template>

    <!-- Modal: Nuevo ticket -->
    <dialog ref="dialogoNuevo" class="modal-ticket" aria-labelledby="titulo-modal-nuevo-ticket">
      <form class="form-modal-ticket" @submit.prevent="crearTicket">
        <div class="modal-cabecera">
          <h2 id="titulo-modal-nuevo-ticket">
            {{ esAdmin ? 'Nuevo ticket técnico' : 'Nuevo pedido o reclamo' }}
          </h2>
          <button type="button" class="boton-cerrar-x" aria-label="Cerrar" @click="cerrarModalNuevo">✕</button>
        </div>

        <label v-if="esAdmin" class="campo">
          <span>Destino</span>
          <select v-model="formNuevo.destino" :disabled="guardandoModal">
            <option value="admin_server">Servidor (admin_server)</option>
            <option value="desarrollador">Desarrollo (desarrollador)</option>
          </select>
        </label>
        <p v-else class="destino-fijo">
          Destino: <strong>Administración del centro</strong> (privado, solo visible para vos y administración).
        </p>

        <label class="campo">
          <span>Tipo</span>
          <select v-model="formNuevo.tipo" :disabled="guardandoModal">
            <option value="pedido">Pedido</option>
            <option value="reclamo">Reclamo</option>
            <option value="ticket">Ticket / consulta</option>
          </select>
        </label>

        <label class="campo">
          <span>Asunto</span>
          <input
            v-model="formNuevo.asunto"
            type="text"
            minlength="4"
            maxlength="140"
            required
            placeholder="Resumen corto en una línea"
            :disabled="guardandoModal"
          >
        </label>

        <label class="campo">
          <span>Descripción</span>
          <textarea
            v-model="formNuevo.descripcion"
            rows="5"
            minlength="4"
            maxlength="4000"
            required
            placeholder="Contá qué pasó o qué necesitás"
            :disabled="guardandoModal"
          />
        </label>

        <p v-if="esAdmin" class="aviso-privacidad">
          Evitá incluir teléfonos o datos personales de clientes en tickets técnicos.
          <template v-if="githubConfigurado">
            Al guardar, se creará automáticamente una issue en GitHub etiquetada como
            <strong>{{ formNuevo.destino === 'admin_server' ? 'servidor' : 'desarrollo' }}</strong>.
          </template>
        </p>

        <p v-if="errorModal" class="alerta-error" role="alert">{{ errorModal }}</p>

        <div class="botones-formulario">
          <button type="button" class="cancelar" :disabled="guardandoModal" @click="cerrarModalNuevo">Cancelar</button>
          <button type="submit" class="guardar" :disabled="guardandoModal">
            {{ guardandoModal ? 'Guardando…' : 'Crear ticket' }}
          </button>
        </div>
      </form>
    </dialog>

    <!-- Modal: Detalle, estado, GitHub y respuestas -->
    <dialog ref="dialogoDetalle" class="modal-ticket modal-ticket--detalle" aria-labelledby="titulo-modal-detalle-ticket">
      <div v-if="detalleActual" class="form-modal-ticket">
        <div class="modal-cabecera">
          <div>
            <div class="badges-ticket">
              <span class="badge badge-id">#{{ detalleActual.ticket.id }}</span>
              <span class="badge" :class="'badge-tipo--' + detalleActual.ticket.tipo">
                {{ etiquetasTipo[detalleActual.ticket.tipo] ?? detalleActual.ticket.tipo }}
              </span>
              <span class="badge" :class="'badge-estado--' + detalleActual.ticket.estado">
                {{ etiquetasEstado[detalleActual.ticket.estado] ?? detalleActual.ticket.estado }}
              </span>
            </div>
            <h2 id="titulo-modal-detalle-ticket">{{ detalleActual.ticket.asunto }}</h2>
          </div>
          <button type="button" class="boton-cerrar-x" aria-label="Cerrar" @click="cerrarDetalle">✕</button>
        </div>

        <p class="meta-detalle">
          Creado por <strong>{{ detalleActual.ticket.creado_por }}</strong> el {{ formatearFecha(detalleActual.ticket.creado_en) }}
          · Destino: <strong>{{ etiquetasDestino[detalleActual.ticket.destino] ?? detalleActual.ticket.destino }}</strong>
        </p>

        <div class="caja-descripcion">{{ detalleActual.ticket.descripcion }}</div>

        <div v-if="esAdmin" class="controles-admin-detalle">
          <label class="campo-inline">
            <span>Estado</span>
            <select v-model="estadoDetalle" :disabled="guardandoModal" @change="actualizarEstado">
              <option value="abierto">Abierto</option>
              <option value="en_curso">En curso</option>
              <option value="resuelto">Resuelto</option>
              <option value="cerrado">Cerrado</option>
            </select>
          </label>

          <div v-if="detalleActual.ticket.destino !== 'admin' && detalleActual.ticket.github" class="caja-github-detalle">
            <template v-if="detalleActual.ticket.github.issue_url">
              <span>GitHub:</span>
              <a
                :href="detalleActual.ticket.github.issue_url"
                target="_blank"
                rel="noopener noreferrer"
                class="enlace-github"
              >
                Ver Issue #{{ detalleActual.ticket.github.issue_numero }} ↗
              </a>
            </template>
            <template v-else>
              <span v-if="detalleActual.ticket.github.estado === 'error'" class="texto-error-gh">
                No se pudo publicar: {{ detalleActual.ticket.github.ultimo_error || 'error al conectar con GitHub' }}
              </span>
              <span v-else class="texto-suave-gh">Pendiente de publicación en GitHub.</span>
              <button
                v-if="githubConfigurado"
                type="button"
                class="boton-secundario"
                :disabled="guardandoModal"
                @click="publicarEnGitHub(detalleActual.ticket.id)"
              >
                {{ detalleActual.ticket.github.estado === 'error' ? 'Reintentar publicación' : 'Publicar en GitHub' }}
              </button>
            </template>
          </div>
        </div>

        <section class="hilo-respuestas" aria-label="Respuestas">
          <h3>Seguimiento ({{ detalleActual.respuestas.length }})</h3>
          <p v-if="!detalleActual.respuestas.length" class="sin-respuestas">Todavía no hay respuestas.</p>
          <ul v-else class="lista-respuestas">
            <li v-for="resp in detalleActual.respuestas" :key="resp.id" class="item-respuesta" :class="{ propia: resp.propia }">
              <div class="cabecera-respuesta">
                <strong>{{ resp.autor }}</strong>
                <span>{{ formatearFecha(resp.creado_en) }}</span>
              </div>
              <p>{{ resp.texto }}</p>
            </li>
          </ul>
        </section>

        <form
          v-if="esAdmin || detalleActual.ticket.estado !== 'cerrado'"
          class="form-respuesta"
          @submit.prevent="enviarRespuesta"
        >
          <label class="campo">
            <span>Agregar respuesta</span>
            <textarea
              v-model="textoRespuesta"
              rows="3"
              minlength="2"
              maxlength="2000"
              required
              placeholder="Escribí una actualización o respuesta…"
              :disabled="guardandoModal"
            />
          </label>
          <p v-if="errorModal" class="alerta-error" role="alert">{{ errorModal }}</p>
          <div class="botones-formulario">
            <button type="button" class="cancelar" :disabled="guardandoModal" @click="cerrarDetalle">Cerrar</button>
            <button type="submit" class="guardar" :disabled="guardandoModal">
              {{ guardandoModal ? 'Enviando…' : 'Responder' }}
            </button>
          </div>
        </form>
        <div v-else class="botones-formulario">
          <button type="button" class="cancelar" @click="cerrarDetalle">Cerrar</button>
        </div>
      </div>
    </dialog>
  </section>
</template>

<style scoped>
.tickets-panel {
  display: grid;
  gap: 1rem;
  padding: clamp(1rem, 2.6vw, 1.5rem);
  border: 1px solid #e4dac3;
  border-radius: 1rem;
  background: #fffaf1;
  color: #1c2e25;
  box-shadow: 0 10px 26px rgba(8, 37, 27, .14);
}
.cabecera-tickets {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: .85rem 1rem;
}
.cabecera-tickets h1 {
  margin: 0;
  font-size: clamp(1.45rem, 2.6vw, 1.9rem);
  color: #143c2a;
}
.bajada-tickets {
  margin: .25rem 0 0;
  color: #465a4f;
  font-size: .92rem;
}
.boton-primario {
  padding: .62rem 1rem;
  border: 0;
  border-radius: .55rem;
  background: #214d3a;
  color: #fffdfa;
  font: inherit;
  font-size: .9rem;
  font-weight: 700;
  cursor: pointer;
}
.boton-primario:hover:not(:disabled) { background: #183b2c; }
.boton-primario:disabled { opacity: .6; cursor: not-allowed; }

.pestanas-tickets {
  display: flex;
  flex-wrap: wrap;
  gap: .4rem;
  border-bottom: 1px solid #e4dac3;
  padding-bottom: .65rem;
}
.pestana {
  padding: .48rem .9rem;
  border: 1px solid #d5cab2;
  border-radius: .55rem;
  background: #f6efe0;
  color: #214d3a;
  font: inherit;
  font-size: .88rem;
  font-weight: 650;
  cursor: pointer;
}
.pestana.activa {
  border-color: #214d3a;
  background: #214d3a;
  color: #fffdfa;
}

.barra-filtros {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: .6rem;
}
.grupo-chips {
  display: flex;
  flex-wrap: wrap;
  gap: .3rem;
}
.chip {
  padding: .34rem .72rem;
  border: 1px solid #d5cab2;
  border-radius: 999px;
  background: #fffdfa;
  color: #274738;
  font: inherit;
  font-size: .82rem;
  font-weight: 600;
  cursor: pointer;
}
.chip.activo {
  border-color: #214d3a;
  background: #dceadf;
  color: #143c2a;
  font-weight: 700;
}

.nota-github, .aviso-suave {
  margin: 0;
  padding: .65rem .85rem;
  border-radius: .6rem;
  border: 1px solid #e0cf9f;
  background: #fbf3de;
  color: #5b4112;
  font-size: .85rem;
  line-height: 1.4;
}
.alerta-error {
  margin: 0;
  padding: .65rem .85rem;
  border-radius: .6rem;
  border: 1px solid #e4b5af;
  background: #fdf0ee;
  color: #8a2016;
  font-size: .88rem;
}
.alerta-ok {
  margin: 0;
  padding: .65rem .85rem;
  border-radius: .6rem;
  border: 1px solid #bad6c3;
  background: #eaf5ed;
  color: #17462f;
  font-size: .88rem;
}
.estado-vacio {
  padding: 1.5rem 1rem;
  text-align: center;
  color: #4f6358;
  border: 1px dashed #d5cab2;
  border-radius: .75rem;
  background: #fbf7ee;
}
.estado-vacio p { margin: 0; }

.lista-tickets {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: .75rem;
}
.tarjeta-ticket {
  display: grid;
  gap: .5rem;
  padding: .95rem 1rem;
  border: 1px solid #e1d6be;
  border-radius: .8rem;
  background: #fffdfa;
}
.tarjeta-ticket-cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: .4rem;
}
.badges-ticket {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .35rem;
}
.badge {
  display: inline-block;
  padding: .16rem .5rem;
  border-radius: 999px;
  font-size: .74rem;
  font-weight: 700;
  line-height: 1.3;
}
.badge-id { background: #ece5d5; color: #3d382b; }
.badge-tipo--pedido { background: #e3f0e7; color: #194732; }
.badge-tipo--reclamo { background: #fbe8e6; color: #8c2319; }
.badge-tipo--ticket { background: #eef1f6; color: #2b4260; }
.badge-estado--abierto { background: #f8e8c6; color: #6e4c10; }
.badge-estado--en_curso { background: #dfecf8; color: #1d4a75; }
.badge-estado--resuelto { background: #dff2e4; color: #175431; }
.badge-estado--cerrado { background: #e5e8e6; color: #445049; }
.badge-destino { background: #f3ede0; color: #54462c; }

.fecha-ticket { font-size: .8rem; color: #5c6d63; }
.asunto-ticket { margin: 0; font-size: 1.04rem; color: #143c2a; line-height: 1.3; }
.resumen-ticket {
  margin: 0;
  color: #36493f;
  font-size: .9rem;
  line-height: 1.45;
  white-space: pre-line;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.pie-ticket {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: .6rem;
  padding-top: .55rem;
  border-top: 1px solid #efe7d6;
}
.meta-ticket {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .45rem;
  font-size: .83rem;
  color: #4f6157;
}
.enlace-github {
  display: inline-block;
  padding: .15rem .5rem;
  border-radius: .38rem;
  background: #214d3a;
  color: #fffdfa;
  font-size: .78rem;
  font-weight: 700;
  text-decoration: none;
}
.enlace-github:hover { background: #153829; }
.badge-gh-error {
  padding: .15rem .45rem;
  border-radius: .35rem;
  background: #fbe8e6;
  color: #8c2319;
  font-size: .76rem;
  font-weight: 700;
}
.badge-gh-pendiente {
  padding: .15rem .45rem;
  border-radius: .35rem;
  background: #f5ebd1;
  color: #6f4d11;
  font-size: .76rem;
  font-weight: 650;
}

.acciones-ticket {
  display: flex;
  flex-wrap: wrap;
  gap: .4rem;
}
.boton-ver, .boton-secundario {
  padding: .42rem .75rem;
  border-radius: .45rem;
  font: inherit;
  font-size: .84rem;
  font-weight: 650;
  cursor: pointer;
}
.boton-ver {
  border: 1px solid #214d3a;
  background: #214d3a;
  color: #fffdfa;
}
.boton-ver:hover { background: #163a2b; }
.boton-secundario {
  border: 1px solid #8f6823;
  background: #fbf3de;
  color: #63440f;
}
.boton-secundario:hover:not(:disabled) { background: #f2e1b8; }

.modal-ticket {
  width: min(36rem, calc(100vw - 1.5rem));
  max-height: calc(100dvh - 2rem);
  padding: 0;
  border: 1px solid #d5cab2;
  border-radius: .95rem;
  background: #fffaf1;
  color: #1c2e25;
  box-shadow: 0 20px 50px rgba(8, 37, 27, .35);
}
.modal-ticket--detalle { width: min(42rem, calc(100vw - 1.5rem)); }
.modal-ticket::backdrop { background: rgba(9, 27, 20, .58); }

.form-modal-ticket {
  display: grid;
  gap: .85rem;
  padding: 1.15rem 1.2rem;
}
.modal-cabecera {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: .75rem;
}
.modal-cabecera h2 {
  margin: .2rem 0 0;
  font-size: 1.25rem;
  color: #143c2a;
}
.boton-cerrar-x {
  border: 1px solid #d5cab2;
  border-radius: .4rem;
  background: #fffdfa;
  color: #214d3a;
  width: 2rem;
  height: 2rem;
  font: inherit;
  font-weight: 700;
  cursor: pointer;
  flex-shrink: 0;
}
.campo {
  display: grid;
  gap: .3rem;
}
.campo span {
  font-size: .85rem;
  font-weight: 700;
  color: #214d3a;
}
.campo input, .campo select, .campo textarea, .campo-inline select {
  width: 100%;
  box-sizing: border-box;
  padding: .55rem .65rem;
  border: 1px solid #cbbda0;
  border-radius: .45rem;
  background: #ffffff;
  color: #1c2e25;
  font: inherit;
  font-size: .92rem;
}
.destino-fijo {
  margin: 0;
  padding: .55rem .75rem;
  border-radius: .5rem;
  background: #edf5ef;
  color: #1b4331;
  font-size: .86rem;
}
.aviso-privacidad {
  margin: 0;
  padding: .6rem .75rem;
  border-radius: .5rem;
  background: #f9f1dc;
  border: 1px solid #e1cb96;
  color: #5d4211;
  font-size: .83rem;
  line-height: 1.4;
}
.meta-detalle {
  margin: 0;
  font-size: .84rem;
  color: #4f6157;
}
.caja-descripcion {
  padding: .85rem .95rem;
  border-radius: .6rem;
  border: 1px solid #e2d7c0;
  background: #ffffff;
  white-space: pre-wrap;
  line-height: 1.5;
  font-size: .92rem;
}
.controles-admin-detalle {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: .75rem;
  padding: .75rem .85rem;
  border-radius: .65rem;
  background: #f5efe1;
  border: 1px solid #e0d5bd;
}
.campo-inline {
  display: inline-flex;
  align-items: center;
  gap: .5rem;
  font-size: .86rem;
  font-weight: 700;
  color: #214d3a;
}
.campo-inline select { width: auto; min-width: 9rem; }
.caja-github-detalle {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .5rem;
  font-size: .84rem;
}
.texto-error-gh { color: #8c2319; font-weight: 600; }
.texto-suave-gh { color: #5c5340; }

.hilo-respuestas { display: grid; gap: .5rem; }
.hilo-respuestas h3 { margin: 0; font-size: .98rem; color: #143c2a; }
.sin-respuestas { margin: 0; font-size: .86rem; color: #5d6e64; }
.lista-respuestas {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: .5rem;
}
.item-respuesta {
  padding: .65rem .8rem;
  border-radius: .6rem;
  border: 1px solid #e2d7c0;
  background: #ffffff;
}
.item-respuesta.propia {
  background: #eef6f0;
  border-color: #c5dccb;
}
.cabecera-respuesta {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: .4rem;
  font-size: .8rem;
  color: #4f6157;
  margin-bottom: .3rem;
}
.item-respuesta p {
  margin: 0;
  font-size: .9rem;
  line-height: 1.45;
  white-space: pre-wrap;
}
.form-respuesta { display: grid; gap: .65rem; }
.botones-formulario {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: .55rem;
  padding-top: .25rem;
}
.botones-formulario .cancelar,
.botones-formulario .guardar {
  padding: .56rem 1rem;
  border-radius: .5rem;
  font: inherit;
  font-size: .88rem;
  font-weight: 700;
  cursor: pointer;
}
.botones-formulario .cancelar {
  border: 1px solid #cbbda0;
  background: #f6efe0;
  color: #214d3a;
}
.botones-formulario .cancelar:hover:not(:disabled) { background: #ebe1cb; }
.botones-formulario .guardar {
  border: 1px solid #214d3a;
  background: #214d3a;
  color: #fffdfa;
}
.botones-formulario .guardar:hover:not(:disabled) { background: #163a2b; }
.botones-formulario button:disabled { opacity: .6; cursor: not-allowed; }
</style>
