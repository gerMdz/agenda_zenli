<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { avisarCambioCuenta, borrarDatosLocales, canalAgendaLocal, leerAltas } from './agendaSinConexion.js'
import { admiteClavesAcceso } from './clavesAcceso.js'
import ClavesAccesoAgenda from './ClavesAccesoAgenda.vue'
import LayoutAdministracion from './LayoutAdministracion.vue'
import TicketsPanel from './TicketsPanel.vue'

const usuario = ref(null)
const csrf = ref('')
const cargando = ref(true)
const ocupado = ref(false)
const error = ref('')
const clavesAccesoRef = ref(null)
const canalSesion = canalAgendaLocal()

async function api(ruta, method = 'GET', datos) {
  const headers = { Accept: 'application/json' }
  if (method !== 'GET') headers['X-Zenli-CSRF'] = csrf.value
  if (datos !== undefined) headers['Content-Type'] = 'application/json'

  const respuesta = await fetch(ruta, {
    method,
    headers,
    body: datos === undefined ? undefined : JSON.stringify(datos),
  })
  const contenido = respuesta.headers.get('content-type')?.includes('application/json')
    ? await respuesta.json()
    : null

  if (!respuesta.ok) {
    if (respuesta.status === 401 && ruta !== '/api/admin/sesion') {
      window.location.replace('/admin')
      throw new Error('Ingresá a tu cuenta.')
    }
    const errores = {
      401: 'Ingresá a tu cuenta.',
      403: 'No tenés permiso para esta acción o la sesión venció.',
      429: 'Demasiados intentos. Probá nuevamente en unos minutos.',
    }
    throw new Error(contenido?.error || errores[respuesta.status] || 'No se pudo completar la operación.')
  }

  return contenido
}

async function salir() {
  if (ocupado.value || !usuario.value) return
  ocupado.value = true
  error.value = ''
  try {
    const cuenta = usuario.value.id
    const altas = await leerAltas(cuenta).catch(() => [])
    if (altas.length && !window.confirm('Al cerrar sesión se borrarán los turnos pendientes de este dispositivo. ¿Cerrar sesión?')) return
    await borrarDatosLocales(cuenta).catch(() => {})
    await api('/api/admin/sesion', 'DELETE')
    await avisarCambioCuenta(null).catch(() => {})
    window.location.replace('/admin')
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

onMounted(async () => {
  document.title = 'Tickets y pedidos · Zenli'
  canalSesion?.addEventListener('message', (evento) => {
    if (evento.data?.tipo === 'copia-borrada') return
    if (usuario.value && usuario.value.id !== evento.data) {
      window.location.replace('/admin')
    }
  })

  try {
    const sesion = await api('/api/admin/sesion')
    if (!sesion?.usuario) {
      window.location.replace('/admin')
      return
    }
    usuario.value = sesion.usuario
    csrf.value = sesion.csrf || ''
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    cargando.value = false
  }
})

onBeforeUnmount(() => {
  canalSesion?.close()
})
</script>

<template>
  <div class="pagina-tickets fondo-administracion">
    <header class="cabecera-tickets-pagina">
      <a class="marca" href="/">Zenli</a>
      <a href="/" class="enlace-portada">Ver sitio ↗</a>
      <button v-if="usuario && admiteClavesAcceso" type="button" class="secundario" :disabled="ocupado" @click="clavesAccesoRef?.abrir()">Huella o PIN</button>
      <button v-if="usuario" type="button" class="secundario" :disabled="ocupado" @click="salir">Cerrar sesión</button>
    </header>
    <ClavesAccesoAgenda v-if="usuario && admiteClavesAcceso" ref="clavesAccesoRef" :api="api" />

    <LayoutAdministracion :usuario="usuario" area="tickets">
      <main class="contenido-tickets">
        <p v-if="cargando" class="estado-carga" role="status">Cargando…</p>
        <p v-else-if="error" class="error-pagina" role="alert">{{ error }}</p>
        <TicketsPanel v-else-if="usuario" :api="api" :usuario="usuario" />
      </main>
    </LayoutAdministracion>
  </div>
</template>

<style scoped>
.pagina-tickets { min-height: 100dvh; }
.cabecera-tickets-pagina {
  background: #08251b66;
  border-bottom: 1px solid #c49d544f;
  color: #fff7e6;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .55rem 1rem;
  padding: .9rem max(1rem, calc((100% - 70rem) / 2));
}
.cabecera-tickets-pagina a { color: inherit; text-underline-offset: .2em; }
.marca { color: #eac26f; font: 2rem Georgia, serif; text-decoration: none; margin-right: auto; }
.enlace-portada { font-size: .88rem; }
.cabecera-tickets-pagina button.secundario {
  width: fit-content;
  padding: .56rem .85rem;
  border: 1px solid #214d3a;
  border-radius: .4rem;
  background: #fff9ec;
  color: #214d3a;
  cursor: pointer;
  font: inherit;
  font-weight: 650;
  font-size: .89rem;
}
.cabecera-tickets-pagina button:disabled { opacity: .54; cursor: default; }
.contenido-tickets {
  padding-block: clamp(1rem, 3vw, 2rem) clamp(1.75rem, 4vw, 3rem);
  max-width: 64rem;
  margin-inline: auto;
}
.estado-carga { color: #fff3d8; text-shadow: 0 1px 4px #03130e; }
.error-pagina {
  padding: .75rem .95rem;
  border-radius: .55rem;
  background: #f9e3df;
  color: #75271f;
}
</style>
