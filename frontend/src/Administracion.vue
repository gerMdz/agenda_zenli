<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { avisarCambioCuenta, borrarDatosLocales, leerAltas } from './agendaSinConexion.js'
import { admiteClavesAcceso, usarClaveAcceso } from './clavesAcceso.js'
import LayoutAdministracion from './LayoutAdministracion.vue'
import EntradaHora from './EntradaHora.vue'
import PromocionesAdministracion from './PromocionesAdministracion.vue'
import AdministrarProfesionalesPortada from './AdministrarProfesionalesPortada.vue'
import AuditoriaAdministracion from './AuditoriaAdministracion.vue'
import ClavesAccesoAgenda from './ClavesAccesoAgenda.vue'
import SeccionesPortadaAdministracion from './SeccionesPortadaAdministracion.vue'
import PreguntasFrecuentesAdministracion from './PreguntasFrecuentesAdministracion.vue'
import { espacioDeSeccion, grupoDeSeccion, secciones, seccionesDeEspacio } from './navegacionAdministracion.js'
import { formatearFechaHora, resumenAuditoria } from './formatoAuditoria.js'

const SECCION_INICIO = { id: 'inicio', nombre: 'Panel de administración' }

function resolverEstadoUrl() {
  const ruta = window.location.pathname.replace(/\/$/, '')
  const hash = window.location.hash.slice(1)
  const encontrada = hash ? secciones.find(seccion => seccion.id === hash) : null

  if (ruta === '/admin/sitio' || ruta === '/admin/configuracion') {
    const espacioRuta = ruta === '/admin/sitio' ? 'sitio' : 'configuracion'
    if (encontrada) {
      const espacioReal = espacioDeSeccion(encontrada.id)
      if (espacioReal !== espacioRuta) {
        window.history.replaceState({}, '', `/admin/${espacioReal}${window.location.search}#${encontrada.id}`)
      }
      return { area: espacioReal, seccion: encontrada }
    }
    return { area: espacioRuta, seccion: seccionesDeEspacio(espacioRuta)[0] }
  }

  if (encontrada) {
    const espacioReal = espacioDeSeccion(encontrada.id)
    window.history.replaceState({}, '', `/admin/${espacioReal}${window.location.search}#${encontrada.id}`)
    return { area: espacioReal, seccion: encontrada }
  }

  return { area: 'inicio', seccion: SECCION_INICIO }
}

const estadoInicial = resolverEstadoUrl()
const areaActual = ref(estadoInicial.area)
const seccionActiva = ref(estadoInicial.seccion)
const grupoActivo = computed(() => (
  areaActual.value === 'inicio'
    ? { id: 'inicio', area: 'inicio', nombre: 'Panel de administración' }
    : grupoDeSeccion(seccionActiva.value.id)
))
const serviciosEnPortada = computed(() => seccionActiva.value.id === 'servicios-portada')
const enServicios = computed(() => seccionActiva.value.id === 'servicios' || serviciosEnPortada.value)
const contenidoPrincipal = ref(null)
const clavesAccesoAdmin = ref(null)
const apiClavesAcceso = (ruta, method = 'GET', datos) => api(ruta, { method, datos })
const abrirClavesAcceso = () => clavesAccesoAdmin.value?.abrir()

function actualizarTituloDocumento() {
  if (areaActual.value === 'sitio') document.title = 'Sitio web · Zenli'
  else if (areaActual.value === 'configuracion') document.title = 'Configuración · Zenli'
  else document.title = 'Administración · Zenli'
}

async function actualizarSeccion() {
  const estado = resolverEstadoUrl()
  areaActual.value = estado.area
  seccionActiva.value = estado.seccion
  actualizarTituloDocumento()
  if (seccionActiva.value.id !== 'portada') dialogoPortada.value?.close()
  if (seccionActiva.value.id !== 'espacios') {
    dialogoEspacio.value?.close()
    dialogoBloqueosEspacio.value?.close()
  }
  await nextTick()
  contenidoPrincipal.value?.focus({ preventScroll: true })
  window.scrollTo({ top: 0, behavior: 'instant' })
}

const usuario = ref(null)
const csrf = ref('')
const proveedoresOAuth = ref({ google: false, facebook: false })
const mensajesErrorOAuth = {
  cancelado: 'Cancelaste el ingreso externo. Podés volver a intentar o usar tu correo y contraseña.',
  no_autorizado: 'Esta cuenta externa no está autorizada para ingresar a Zenli. Pedí a administración que habilite Google o Facebook en tu cuenta.',
  demora: 'Demasiados intentos. Probá nuevamente en unos minutos.',
  no_configurado: 'El ingreso externo con ese proveedor no está configurado en el servidor.',
  error_proveedor: 'No se pudo validar el acceso con el proveedor externo. Intentá de nuevo en unos momentos.',
  invalido: 'La solicitud de ingreso venció o no es válida. Volvé a intentar.',
}
const cargando = ref(true)
const ocupado = ref(false)
const mensaje = ref('')
const error = ref('')
const email = ref('')
const clave = ref('')
const dialogoPortada = ref(null)
const portadaGuardada = ref(null)
const telefono = ref('')
const direccion = ref('')
const horarios = ref('')
const instagram = ref('')
const facebook = ref('')
const soloImagen = ref(false)
const visibilidad = ref({
  hero: true,
  metodo: true,
  servicios: true,
  promociones: true,
  equipo: true,
  nosotras: true,
  preguntas: true,
  ubicacion: true,
  horarios: true,
  consultas: true,
})
const portadaAuditoria = ref(null)
const usuarios = ref([])
const altaEmail = ref('')
const altaClave = ref('')
const altaProfesional = ref(false)
const altaPerfil = ref('')
const altaNombre = ref('')
const altaPermiteGoogle = ref(false)
const altaPermiteFacebook = ref(false)
const dialogoCuenta = ref(null)
const accionCuenta = ref('')
const ajustesAgenda = ref(null)
const modoPreparacion = ref('')
const minutosPreparacionPrevios = ref(0)
const minutosPreparacion = ref('')
const dialogoPreparacionGeneral = ref(null)
const editPreparacionPrevia = ref('')
const editPreparacionMinutos = ref('')
const preparacionIndividual = computed(() => ajustesAgenda.value?.preparacion?.modo === 'por_servicio')
function tiemposPreparacionServicio(id) {
  const prep = ajustesAgenda.value?.preparacion
  if (!prep || prep.modo === 'predeterminado') return { previos: 0, posteriores: 0 }
  const generalPrevio = Number(prep.minutos_previos ?? 0)
  const generalPosterior = Number(prep.minutos ?? 0)
  if (prep.modo === 'general') return { previos: generalPrevio, posteriores: generalPosterior }
  return {
    previos: prep.servicios_previos?.[id] != null ? Number(prep.servicios_previos[id]) : generalPrevio,
    posteriores: prep.servicios?.[id] != null ? Number(prep.servicios[id]) : generalPosterior,
  }
}
function resumenPreparacionServicio(id) {
  const { previos, posteriores } = tiemposPreparacionServicio(id)
  if (!previos && !posteriores) return 'Preparación: 0 min'
  const partes = []
  if (previos) partes.push(`${previos} min previos`)
  if (posteriores) partes.push(`${posteriores} min posteriores`)
  return `Preparación: ${partes.join(' · ')}`
}
const cuenta = ref({
  profesional: '', nombre: '', email: '', clave: '', admin: false, cuenta_existente: false,
  permite_google: false, permite_facebook: false,
})
const nombreProfesional = ref('')
const serviciosProfesional = ref([])
const profesionalEditado = ref(null)
const perfilesProfesionales = ref([])
function resumenServiciosProfesional(persona) {
  const ids = persona.servicios_ids ?? []
  if (!ids.length) return 'Todos los servicios'
  const nombres = ids
    .map(id => servicios.value.find(s => String(s.id) === String(id))?.nombre)
    .filter(Boolean)
  return nombres.length ? nombres.join(', ') : `${ids.length} ${ids.length === 1 ? 'servicio' : 'servicios'}`
}
function resumenIngresoExterno(item) {
  const habilitados = []
  if (item?.permite_google) habilitados.push('Google')
  if (item?.permite_facebook) habilitados.push('Facebook')
  return habilitados.join(' y ')
}
const dialogoProfesional = ref(null)
const accionProfesional = ref('')
const dialogoEspacio = ref(null)
const espacioEditado = ref(null)
const espacioNombre = ref('')
const espacioDetalle = ref('')
const dialogoBloqueosEspacio = ref(null)
const bloqueosEspacioActual = ref(null)
const nuevoBloqueoEspacio = ref({ fecha: '', todo_el_dia: false, hora_inicio: '09:00', hora_fin: '12:00', motivo: '' })
const profesionalHorario = ref('')
const horarioProfesional = ref(null)
const dialogoHorario = ref(null)
const horarioAnterior = ref(null)
const diaHorario = ref(null)
const diasSemana = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']
const fechaMendoza = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Argentina/Mendoza' })
const resumenSemanal = computed(() => diasSemana.map((dia, indice) => ({
  dia,
  franjas: (horarioProfesional.value?.franjas ?? []).filter(franja => franja.dia_semana === indice + 1),
})))
const perfilesSinCuenta = computed(() => (ajustesAgenda.value?.profesionales ?? []).filter(item => !Number(item.tiene_cuenta)))
const usuarioEditado = ref(null)
const editarEmail = ref('')
const editarActivo = ref(true)
const editarAdmin = ref(false)
const editarPermiteGoogle = ref(false)
const editarPermiteFacebook = ref(false)
const editarClave = ref('')
const clavesCuentaEditada = ref([])
const cargandoClavesCuenta = ref(false)
const mostrarClaveCuenta = ref(false)
const mostrarClaveProfesional = ref(false)
const claveCopiada = ref('')

// Servicios de portada
const servicios = ref([])
const servicioCreando = ref(false)
const nuevoNombre = ref('')
const servicioEditando = ref(null)
const editNombre = ref('')
const editTituloWeb = ref('')
const editSubtituloWeb = ref('')
const editDescCorta = ref('')
const editDetalle = ref('')
const editBeneficios = ref('')
const editIndicaciones = ref('')
const editDuracionWeb = ref('')
const editPrecioWeb = ref('')
const editMinimo = ref('')
const editProfesionales = ref('')
const editEspaciosIds = ref([])
const espaciosActivos = computed(() => (ajustesAgenda.value?.espacios ?? []).filter(item => item.activo !== false))
const espaciosActivosIds = computed(() => new Set(espaciosActivos.value.map(item => item.id)))
function tieneFichaWebAmpliada(servicio) {
  return Boolean(
    servicio?.titulo_web
    || servicio?.subtitulo_web
    || servicio?.detalle
    || servicio?.beneficios
    || servicio?.indicaciones
    || servicio?.duracion_web
    || servicio?.precio_web,
  )
}
function resumenEspaciosServicio(servicio) {
  const ids = servicio.espacios_ids ?? []
  const activos = espaciosActivos.value
  if (!ids.length) return activos.length > 1 ? 'Espacios: todos' : ''
  const mapa = new Map(activos.map(item => [item.id, item.nombre]))
  const nombres = ids.map(id => mapa.get(id)).filter(Boolean)
  if (!nombres.length) return 'Espacios: sin espacios activos habilitados'
  return `Espacios: ${nombres.join(', ')}`
}
const editArchivo = ref(null)
const editEliminarImagen = ref(false)
const servicioImagenTemporal = ref(null)
const dialogoServicio = ref(null)
const dialogoNuevoServicio = ref(null)
const entradaImagenEdicion = ref(null)
const editarMensaje = ref('')
const crearError = ref('')
const editarError = ref('')

async function api(ruta, { method = 'GET', datos } = {}) {
  const headers = { Accept: 'application/json' }
  if (method !== 'GET') headers['X-Zenli-CSRF'] = csrf.value
  if (datos && !(datos instanceof FormData)) headers['Content-Type'] = 'application/json'

  const respuesta = await fetch(ruta, {
    method,
    headers,
    body: datos instanceof FormData ? datos : JSON.stringify(datos),
  })
  const contenido = respuesta.headers.get('content-type')?.includes('application/json')
    ? await respuesta.json()
    : null

  if (!respuesta.ok) {
    if (respuesta.status === 401 && ruta !== '/api/admin/sesion') await cargarSesion()
    const errores = {
      401: 'Ingresá a tu cuenta.',
      403: 'La sesión del formulario venció. Recargá la página.',
      413: 'La imagen supera los 4 MB. Elegí una más pequeña o comprimila.',
      429: 'Demasiados intentos. Probá nuevamente en unos minutos.',
    }
    throw new Error(contenido?.error || errores[respuesta.status] || 'No se pudo completar la operación.')
  }

  return contenido
}

function aplicarSesion(sesion) {
  usuario.value = sesion.usuario
  csrf.value = sesion.csrf
  proveedoresOAuth.value = {
    google: Boolean(sesion.proveedores_oauth?.google),
    facebook: Boolean(sesion.proveedores_oauth?.facebook),
  }
  if (!sesion.usuario) {
    cerrarDialogoCuenta()
    cerrarDialogoHorario()
    usuarios.value = []
    usuarioEditado.value = null
    editarClave.value = ''
    altaClave.value = ''
    cuenta.value.clave = ''
    ajustesAgenda.value = null
    portadaAuditoria.value = null
    perfilesProfesionales.value = []
    horarioProfesional.value = null
    profesionalHorario.value = ''
  }
}

async function cargarSesion() {
  aplicarSesion(await api('/api/admin/sesion'))
}

async function cargarPanel({ desdeLogin = false } = {}) {
  if (usuario.value && !usuario.value.admin) {
    window.location.replace('/admin/agenda')
    return
  }
  if (desdeLogin && areaActual.value === 'inicio') {
    window.location.replace('/admin/agenda')
    return
  }
  const [portada, listado, svcs, ajustes, perfiles] = await Promise.all([
    api('/api/admin/portada'),
    api('/api/admin/usuarios'),
    api('/api/admin/servicios'),
    api('/api/admin/agenda/configuracion'),
    api('/api/admin/agenda/profesionales'),
  ])
  aplicarPortada(portada)
  usuarios.value = listado.usuarios
  servicios.value = svcs.servicios
  aplicarConfiguracionAgenda(ajustes)
  perfilesProfesionales.value = perfiles.profesionales
  const perfil = new URLSearchParams(window.location.search).get('profesional')
  if (seccionActiva.value.id === 'horarios-profesionales' && ajustes.profesionales.some(persona => persona.id === perfil)) {
    profesionalHorario.value = perfil
    aplicarHorario(await api(`/api/admin/agenda/profesionales/${perfil}/horarios`))
  }
}

function cargarCamposPortada(portada) {
  telefono.value = portada.telefono
  direccion.value = portada.direccion ?? ''
  horarios.value = portada.horarios ?? ''
  instagram.value = portada.instagram ?? ''
  facebook.value = portada.facebook ?? ''
}

function aplicarPortada(portada) {
  portadaGuardada.value = portada
  cargarCamposPortada(portada)
  soloImagen.value = portada.solo_imagen === true
  visibilidad.value = { ...visibilidad.value, ...portada.visibilidad }
  portadaAuditoria.value = portada.auditoria ?? null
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

onMounted(async () => {
  actualizarTituloDocumento()
  window.addEventListener('hashchange', actualizarSeccion)
  const parametros = new URLSearchParams(window.location.search)
  const codigoOAuth = parametros.get('oauth_error')
  const mensajeOAuth = codigoOAuth ? (mensajesErrorOAuth[codigoOAuth] || mensajesErrorOAuth.invalido) : ''
  if (codigoOAuth) {
    parametros.delete('oauth_error')
    const consulta = parametros.toString()
    window.history.replaceState({}, '', `${window.location.pathname}${consulta ? `?${consulta}` : ''}${window.location.hash}`)
  }
  await ejecutar(async () => {
    await cargarSesion()
    if (usuario.value) await cargarPanel()
  })
  if (!usuario.value && mensajeOAuth) {
    error.value = mensajeOAuth
  }
  cargando.value = false
})

async function completarIngreso(sesion) {
  aplicarSesion(sesion)
  if (usuario.value) {
    await avisarCambioCuenta(usuario.value.id).catch(() => {})
    await cargarPanel({ desdeLogin: true })
  }
}

function ingresarConClaveAcceso() {
  return ejecutar(async () => {
    clave.value = ''
    const ruta = '/api/admin/sesion/clave-acceso'
    const opciones = await api(ruta + '/opciones', { method: 'POST', datos: {} })
    const credencial = await usarClaveAcceso(opciones)
    await completarIngreso(await api(ruta, { method: 'POST', datos: credencial }))
  })
}

function ingresar() {
  return ejecutar(async () => {
    try {
      await completarIngreso(await api('/api/admin/sesion', { method: 'POST', datos: { email: email.value, clave: clave.value } }))
    } finally {
      clave.value = ''
    }
  })
}

function salir() {
  return ejecutar(async () => {
    const cuenta = usuario.value.id
    const altas = await leerAltas(cuenta).catch(() => [])
    if (altas.length && !window.confirm('Al cerrar sesión se borrarán los turnos pendientes de este dispositivo. ¿Cerrar sesión?')) return
    await borrarDatosLocales(cuenta).catch(() => {})
    aplicarSesion(await api('/api/admin/sesion', { method: 'DELETE' }))
    await avisarCambioCuenta(null).catch(() => {})
    email.value = ''
  })
}

function cambiarModoPortada() {
  return ejecutar(async () => {
    const modo = await api('/api/admin/portada/modo', {
      method: 'PATCH',
      datos: { solo_imagen: !soloImagen.value },
    })
    soloImagen.value = modo.solo_imagen === true
    if ('auditoria' in modo) portadaAuditoria.value = modo.auditoria
    mensaje.value = soloImagen.value
      ? 'Sitio bajado. La portada pública muestra solo la imagen.'
      : 'Sitio subido. La portada completa está visible.'
  })
}

function cambiarVisibilidadSeccion(seccion) {
  return ejecutar(async () => {
    const resultado = await api('/api/admin/portada/visibilidad', {
      method: 'PATCH', datos: { seccion, visible: !visibilidad.value[seccion] },
    })
    visibilidad.value = resultado.visibilidad
    if ('auditoria' in resultado) portadaAuditoria.value = resultado.auditoria
    mensaje.value = 'Visibilidad de la portada actualizada.'
  })
}

function editarPortada(campo = 'telefono') {
  if (!portadaGuardada.value) return
  cargarCamposPortada(portadaGuardada.value)
  error.value = ''
  mensaje.value = ''
  dialogoPortada.value.showModal()
  const campoId = typeof campo === 'string' && campo ? campo : 'telefono'
  nextTick(() => {
    dialogoPortada.value?.querySelector(`#${campoId}`)?.focus()
  })
}

function cerrarPortada() {
  error.value = ''
}

function guardarPortada(evento) {
  const datos = new FormData(evento.currentTarget)

  return ejecutar(async () => {
    const portada = await api('/api/admin/portada', { method: 'POST', datos })
    aplicarPortada(portada)
    dialogoPortada.value?.close()
    mensaje.value = 'Datos de contacto actualizados.'
  })
}

function aplicarConfiguracionAgenda(ajustes) {
  ajustesAgenda.value = ajustes
  modoPreparacion.value = ajustes.preparacion?.modo ?? 'predeterminado'
  minutosPreparacionPrevios.value = ajustes.preparacion?.minutos_previos ?? 0
  minutosPreparacion.value = ajustes.preparacion?.minutos ?? 0
}

async function recargarEquipo() {
  const [ajustes, listado, perfiles] = await Promise.all([
    api('/api/admin/agenda/configuracion'),
    api('/api/admin/usuarios'),
    api('/api/admin/agenda/profesionales'),
  ])
  ajustesAgenda.value = ajustes
  usuarios.value = listado.usuarios
  perfilesProfesionales.value = perfiles.profesionales
}

function crearUsuario() {
  return ejecutar(async () => {
    const datos = {
      email: altaEmail.value,
      clave: altaClave.value,
      permite_google: altaPermiteGoogle.value,
      permite_facebook: altaPermiteFacebook.value,
    }
    if (altaProfesional.value) {
      await api('/api/admin/agenda/cuentas-profesionales', {
        method: 'POST',
        datos: {
          ...datos, admin: true, profesional: altaPerfil.value === 'nueva' ? null : altaPerfil.value,
          nombre: altaNombre.value,
        },
      })
      await recargarEquipo()
    } else {
      usuarios.value = (await api('/api/admin/usuarios', { method: 'POST', datos })).usuarios
    }
    cerrarDialogoCuenta()
    mensaje.value = 'Cuenta administradora creada.'
  })
}

function crearProfesional() {
  return ejecutar(async () => {
    await api('/api/admin/agenda/profesionales', {
      method: 'POST',
      datos: { nombre: nombreProfesional.value, servicios_ids: serviciosProfesional.value },
    })
    nombreProfesional.value = ''
    serviciosProfesional.value = []
    await recargarEquipo()
    cerrarDialogoProfesional()
    mensaje.value = 'Profesional creada sin cuenta.'
  })
}

function guardarProfesional() {
  return ejecutar(async () => {
    await api(`/api/admin/agenda/profesionales/${profesionalEditado.value.id}`, {
      method: 'PUT',
      datos: { nombre: nombreProfesional.value, servicios_ids: serviciosProfesional.value },
    })
    await recargarEquipo()
    cerrarDialogoProfesional()
    mensaje.value = 'Datos de la profesional actualizados.'
  })
}

function cambiarEstadoProfesional(persona) {
  const activar = !persona.activa
  if (!activar && !window.confirm(`¿Dar de baja a ${persona.nombre}? Se conservará su historial y su cuenta de acceso no cambiará.`)) return
  return ejecutar(async () => {
    await api(`/api/admin/agenda/profesionales/${persona.id}/estado`, { method: 'PUT', datos: { activa: activar } })
    await recargarEquipo()
    mensaje.value = activar ? 'Profesional reactivada.' : 'Profesional dada de baja.'
  })
}

function horaDemora(fin) {
  return new Date(fin).toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit' })
}

function desbloquearCuenta(usuarioId, nombre) {
  if (!window.confirm(`¿Permitir que ${nombre} vuelva a intentar ingresar ahora?`)) return
  return ejecutar(async () => {
    await api(`/api/admin/usuarios/${usuarioId}/bloqueo`, { method: 'DELETE' })
    await recargarEquipo()
    mensaje.value = 'La cuenta puede volver a ingresar.'
  })
}

function crearCuentaProfesional() {
  return ejecutar(async () => {
    await api('/api/admin/agenda/cuentas-profesionales', {
      method: 'POST',
      datos: { ...cuenta.value, profesional: cuenta.value.profesional === 'nueva' ? null : cuenta.value.profesional },
    })
    const vinculo = cuenta.value.cuenta_existente
    cuenta.value = {
      profesional: '', nombre: '', email: '', clave: '', admin: false, cuenta_existente: false,
      permite_google: false, permite_facebook: false,
    }
    await recargarEquipo()
    cerrarDialogoProfesional()
    mensaje.value = vinculo ? 'Cuenta vinculada.' : 'Cuenta profesional creada.'
  })
}

async function abrirDialogoProfesional(accion, profesional = '') {
  error.value = ''
  mensaje.value = ''
  accionProfesional.value = accion
  if (accion === 'editar') {
    profesionalEditado.value = profesional
    nombreProfesional.value = profesional.nombre
    const validos = new Set(servicios.value.map(s => String(s.id)))
    serviciosProfesional.value = (profesional.servicios_ids ?? []).map(String).filter(id => validos.has(id))
  } else if (accion === 'perfil') {
    nombreProfesional.value = ''
    serviciosProfesional.value = []
  } else {
    cuenta.value.profesional = profesional
  }
  await nextTick()
  dialogoProfesional.value.showModal()
}

function cerrarDialogoProfesional() {
  if (dialogoProfesional.value?.open) dialogoProfesional.value.close()
  accionProfesional.value = ''
  profesionalEditado.value = null
  nombreProfesional.value = ''
  serviciosProfesional.value = []
  cuenta.value = {
    profesional: '', nombre: '', email: '', clave: '', admin: false, cuenta_existente: false,
    permite_google: false, permite_facebook: false,
  }
  mostrarClaveProfesional.value = false
  claveCopiada.value = ''
  error.value = ''
}

function abrirPreparacionGeneral() {
  aplicarConfiguracionAgenda(ajustesAgenda.value)
  error.value = ''
  mensaje.value = ''
  dialogoPreparacionGeneral.value.showModal()
}

function guardarPreparacionAgenda() {
  return ejecutar(async () => {
    const datos = {
      modo: modoPreparacion.value,
      minutos_previos: modoPreparacion.value === 'predeterminado' ? 0 : Number(minutosPreparacionPrevios.value || 0),
      minutos_posteriores: modoPreparacion.value === 'predeterminado' ? 0 : Number(minutosPreparacion.value || 0),
    }
    await api('/api/admin/agenda/preparacion', { method: 'PUT', datos })
    aplicarConfiguracionAgenda(await api('/api/admin/agenda/configuracion'))
    dialogoPreparacionGeneral.value.close()
    mensaje.value = 'Preparación guardada.'
  })
}

function aplicarHorario(contenido) {
  horarioProfesional.value = {
    ...contenido,
    excepciones: (contenido.excepciones ?? []).map(fila => ({
      ...fila,
      todo_el_dia: fila.tipo === 'bloqueo' && fila.hora_inicio === '00:00:00' && fila.hora_fin === '24:00:00',
      hora_inicio: fila.hora_inicio.replace(/^(\d{2}:\d{2}):00$/, '$1'),
      hora_fin: fila.hora_fin.replace(/^(\d{2}:\d{2}):00$/, '$1'),
    })),
    franjas: contenido.franjas.map(fila => ({
      ...fila,
      tipo: fila.vigente_desde === fila.vigente_hasta ? 'puntual' : 'semanal',
      dia_semana: Number(fila.dia_semana),
      hora_inicio: fila.hora_inicio.replace(/^(\d{2}:\d{2}):00$/, '$1'),
      hora_fin: fila.hora_fin.replace(/^(\d{2}:\d{2}):00$/, '$1'),
      vigente_hasta: fila.vigente_hasta ?? '',
    })),
  }
}

function cargarHorario() {
  horarioProfesional.value = null
  if (!profesionalHorario.value) return
  return ejecutar(async () => {
    aplicarHorario(await api(`/api/admin/agenda/profesionales/${profesionalHorario.value}/horarios`))
  })
}

async function abrirDialogoHorario(dia = null) {
  error.value = ''
  mensaje.value = ''
  diaHorario.value = dia
  horarioAnterior.value = JSON.parse(JSON.stringify(horarioProfesional.value))
  if (dia && !horarioProfesional.value.franjas.some(franja => franja.dia_semana === dia)) {
    agregarFranja('semanal')
  }
  await nextTick()
  dialogoHorario.value.showModal()
}

function cerrarDialogoHorario() {
  if (dialogoHorario.value?.open) dialogoHorario.value.close()
  if (horarioAnterior.value) horarioProfesional.value = horarioAnterior.value
  horarioAnterior.value = null
  diaHorario.value = null
  error.value = ''
}

function agregarFranja(tipo) {
  if (!diaHorario.value) horarioProfesional.value.por_franjas = true
  horarioProfesional.value.franjas.push({
    tipo,
    dia_semana: diaHorario.value ?? '',
    vigente_desde: tipo === 'semanal' ? fechaMendoza.format(new Date()) : '',
    vigente_hasta: '',
    hora_inicio: '',
    hora_fin: '',
  })
}

function agregarExcepcion(tipo) {
  horarioProfesional.value.excepciones.push({
    tipo, fecha: '', hora_inicio: '', hora_fin: '', todo_el_dia: false,
  })
}

function guardarHorario() {
  return ejecutar(async () => {
    aplicarHorario(await api(`/api/admin/agenda/profesionales/${profesionalHorario.value}/horarios`, {
      method: 'PUT', datos: horarioProfesional.value,
    }))
    horarioAnterior.value = null
    cerrarDialogoHorario()
    mensaje.value = 'Horarios guardados.'
  })
}

function editarEspacio(espacio = null) {
  error.value = ''
  mensaje.value = ''
  espacioEditado.value = espacio?.id ?? null
  espacioNombre.value = espacio?.nombre ?? ''
  espacioDetalle.value = espacio?.detalle ?? ''
  dialogoEspacio.value.showModal()
}

function guardarEspacio() {
  return ejecutar(async () => {
    const id = espacioEditado.value
    ajustesAgenda.value = await api(id ? `/api/admin/agenda/espacios/${id}` : '/api/admin/agenda/espacios', {
      method: id ? 'PUT' : 'POST',
      datos: { nombre: espacioNombre.value, detalle: espacioDetalle.value },
    })
    dialogoEspacio.value?.close()
    mensaje.value = id ? 'Espacio actualizado.' : 'Espacio creado.'
  })
}

function cambiarEstadoEspacio(espacio) {
  const activar = !espacio.activo
  if (!activar && !window.confirm(`¿Desactivar el espacio «${espacio.nombre}»? No se podrá elegir en nuevos turnos mientras esté inactivo.`)) return
  return ejecutar(async () => {
    ajustesAgenda.value = await api(`/api/admin/agenda/espacios/${espacio.id}/estado`, {
      method: 'PUT',
      datos: { activo: activar },
    })
    mensaje.value = activar ? 'Espacio reactivado.' : 'Espacio desactivado.'
  })
}

function abrirBloqueosEspacio(espacio) {
  return ejecutar(async () => {
    bloqueosEspacioActual.value = await api(`/api/admin/agenda/espacios/${espacio.id}/bloqueos`)
    nuevoBloqueoEspacio.value = {
      fecha: fechaMendoza.format(new Date()),
      todo_el_dia: false,
      hora_inicio: '09:00',
      hora_fin: '12:00',
      motivo: '',
    }
    await nextTick()
    dialogoBloqueosEspacio.value?.showModal()
  })
}

function agregarBloqueoEspacio() {
  const espacioId = bloqueosEspacioActual.value?.espacio?.id
  if (!espacioId) return
  return ejecutar(async () => {
    const { fecha, todo_el_dia, hora_inicio, hora_fin, motivo } = nuevoBloqueoEspacio.value
    bloqueosEspacioActual.value = await api(`/api/admin/agenda/espacios/${espacioId}/bloqueos`, {
      method: 'POST',
      datos: { fecha, todo_el_dia, hora_inicio, hora_fin, motivo },
    })
    nuevoBloqueoEspacio.value.motivo = ''
    ajustesAgenda.value = await api('/api/admin/agenda/configuracion')
    mensaje.value = 'Bloqueo de espacio guardado.'
  })
}

function eliminarBloqueoEspacio(bloqueo) {
  if (!window.confirm('¿Quitar este bloqueo del espacio?')) return
  return ejecutar(async () => {
    bloqueosEspacioActual.value = await api(`/api/admin/agenda/espacios/bloqueos/${bloqueo.id}`, {
      method: 'DELETE',
    })
    ajustesAgenda.value = await api('/api/admin/agenda/configuracion')
    mensaje.value = 'Bloqueo eliminado.'
  })
}

function generarClaveSegura(destino) {
  const grupos = [
    'ABCDEFGHJKLMNPQRSTUVWXYZ',
    'abcdefghijkmnopqrstuvwxyz',
    '23456789',
    '!@#$%&*',
  ]
  const todos = grupos.join('')
  const aleatorio = (max) => {
    const buf = new Uint32Array(1)
    crypto.getRandomValues(buf)
    return buf[0] % max
  }
  const chars = grupos.map(g => g[aleatorio(g.length)])
  while (chars.length < 16) chars.push(todos[aleatorio(todos.length)])
  for (let i = chars.length - 1; i > 0; i--) {
    const j = aleatorio(i + 1)
    ;[chars[i], chars[j]] = [chars[j], chars[i]]
  }
  const generada = chars.join('')
  if (destino === 'editar') {
    editarClave.value = generada
    mostrarClaveCuenta.value = true
  } else if (destino === 'alta') {
    altaClave.value = generada
    mostrarClaveCuenta.value = true
  } else if (destino === 'profesional') {
    cuenta.value.clave = generada
    mostrarClaveProfesional.value = true
  }
  claveCopiada.value = ''
}

async function copiarClave(valor, etiqueta) {
  if (!valor) return
  try {
    await navigator.clipboard.writeText(valor)
    claveCopiada.value = etiqueta
    setTimeout(() => {
      if (claveCopiada.value === etiqueta) claveCopiada.value = ''
    }, 2200)
  } catch {
    error.value = 'No se pudo copiar automáticamente; podés mostrarla y copiarla manualmente.'
  }
}

function formatearFechaClave(iso) {
  if (!iso) return 'Sin uso aún'
  return new Date(iso).toLocaleString('es-AR', {
    timeZone: 'America/Argentina/Mendoza',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  })
}

async function cargarClavesCuenta(id) {
  cargandoClavesCuenta.value = true
  clavesCuentaEditada.value = []
  try {
    const respuesta = await api(`/api/admin/usuarios/${id}/claves-acceso`)
    if (usuarioEditado.value?.id === id) {
      clavesCuentaEditada.value = respuesta.claves ?? []
    }
  } catch (e) {
    if (usuarioEditado.value?.id === id) error.value = e.message
  } finally {
    cargandoClavesCuenta.value = false
  }
}

function revocarClaveDeCuenta(claveId) {
  const destino = usuarioEditado.value
  if (!destino) return
  if (!window.confirm(`¿Revocar esta clave de acceso de ${destino.nombre || destino.email}? El dispositivo ya no podrá ingresar con ella.`)) return
  return ejecutar(async () => {
    const respuesta = await api(`/api/admin/usuarios/${destino.id}/claves-acceso/${claveId}`, { method: 'DELETE' })
    clavesCuentaEditada.value = respuesta.claves ?? []
    await recargarEquipo()
    mensaje.value = 'Clave de acceso revocada.'
  })
}

function revocarTodasClavesDeCuenta() {
  const destino = usuarioEditado.value
  if (!destino || !clavesCuentaEditada.value.length) return
  if (!window.confirm(`¿Revocar todas las claves de acceso (${clavesCuentaEditada.value.length}) de ${destino.nombre || destino.email}? Esta acción es útil si perdió o cambió el celular.`)) return
  return ejecutar(async () => {
    await api(`/api/admin/usuarios/${destino.id}/claves-acceso`, { method: 'DELETE' })
    clavesCuentaEditada.value = []
    await recargarEquipo()
    mensaje.value = 'Se revocaron todas las claves de acceso de la cuenta.'
  })
}

async function abrirDialogoCuenta(cuentaObj = null) {
  error.value = ''
  mensaje.value = ''
  mostrarClaveCuenta.value = false
  claveCopiada.value = ''
  clavesCuentaEditada.value = []
  accionCuenta.value = cuentaObj ? 'editar' : 'crear'
  usuarioEditado.value = cuentaObj
  editarEmail.value = cuentaObj?.email ?? ''
  editarActivo.value = cuentaObj?.activo ?? true
  editarAdmin.value = Boolean(cuentaObj?.admin)
  editarPermiteGoogle.value = Boolean(cuentaObj?.permite_google)
  editarPermiteFacebook.value = Boolean(cuentaObj?.permite_facebook)
  editarClave.value = ''
  await nextTick()
  dialogoCuenta.value.showModal()
  if (cuentaObj?.id) {
    cargarClavesCuenta(cuentaObj.id)
  }
}

function cerrarDialogoCuenta() {
  if (dialogoCuenta.value?.open) dialogoCuenta.value.close()
  accionCuenta.value = ''
  usuarioEditado.value = null
  editarEmail.value = ''
  editarAdmin.value = false
  editarPermiteGoogle.value = false
  editarPermiteFacebook.value = false
  editarClave.value = ''
  clavesCuentaEditada.value = []
  cargandoClavesCuenta.value = false
  mostrarClaveCuenta.value = false
  claveCopiada.value = ''
  altaEmail.value = ''
  altaClave.value = ''
  altaProfesional.value = false
  altaPerfil.value = ''
  altaNombre.value = ''
  altaPermiteGoogle.value = false
  altaPermiteFacebook.value = false
  error.value = ''
}

function guardarUsuario() {
  return ejecutar(async () => {
    const id = usuarioEditado.value.id
    const emailAnterior = (usuarioEditado.value.email ?? '').trim().toLowerCase()
    const emailNuevo = editarEmail.value.trim().toLowerCase()
    const renovarSesion = id === usuario.value.id && (editarClave.value !== '' || emailNuevo !== emailAnterior)
    const datos = {
      activo: editarActivo.value,
      clave: editarClave.value,
      email: editarEmail.value.trim(),
      permite_google: editarPermiteGoogle.value,
      permite_facebook: editarPermiteFacebook.value,
    }
    if (usuarioEditado.value.tiene_perfil && id !== usuario.value.id) {
      datos.admin = editarAdmin.value
    }
    const listado = await api(`/api/admin/usuarios/${id}`, {
      method: 'PATCH',
      datos,
    })
    usuarios.value = listado.usuarios
    perfilesProfesionales.value = (await api('/api/admin/agenda/profesionales')).profesionales
    cerrarDialogoCuenta()
    if (renovarSesion) await cargarSesion()
    mensaje.value = renovarSesion ? 'Tus credenciales cambiaron. Ingresá nuevamente.' : 'Cuenta actualizada.'
  })
}

// --- Servicios ---

async function iniciarCreacion() {
  servicioCreando.value = true
  nuevoNombre.value = ''
  crearError.value = ''
  error.value = ''
  mensaje.value = ''
  await nextTick()
  dialogoNuevoServicio.value.showModal()
  document.getElementById('nuevo-nombre')?.focus()
}

function cancelarCreacion() {
  if (dialogoNuevoServicio.value?.open) dialogoNuevoServicio.value.close()
  servicioCreando.value = false
  nuevoNombre.value = ''
  crearError.value = ''
}

async function crearServicio() {
  crearError.value = ''
  if (ocupado.value) return
  ocupado.value = true
  try {
    const datos = new FormData()
    datos.set('nombre', nuevoNombre.value)
    const resultado = await api('/api/admin/servicios', { method: 'POST', datos })
    servicios.value = resultado.servicios
    cancelarCreacion()
    mensaje.value = 'Servicio creado.'
  } catch (fallo) {
    crearError.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

async function iniciarEdicion(servicio) {
  servicioEditando.value = servicio
  editNombre.value = servicio.nombre ?? ''
  editTituloWeb.value = servicio.titulo_web ?? ''
  editSubtituloWeb.value = servicio.subtitulo_web ?? ''
  editDescCorta.value = servicio.descripcion_corta ?? ''
  editDetalle.value = servicio.detalle ?? ''
  editBeneficios.value = servicio.beneficios ?? ''
  editIndicaciones.value = servicio.indicaciones ?? ''
  editDuracionWeb.value = servicio.duracion_web ?? ''
  editPrecioWeb.value = servicio.precio_web ?? ''
  editMinimo.value = servicio.duracion_minima ?? ''
  editProfesionales.value = servicio.profesionales_requeridos ?? ''
  const activos = espaciosActivosIds.value
  editEspaciosIds.value = (servicio.espacios_ids ?? []).filter(id => activos.has(id))
  editPreparacionPrevia.value = ajustesAgenda.value?.preparacion?.servicios_previos?.[servicio.id] ?? ''
  editPreparacionMinutos.value = ajustesAgenda.value?.preparacion?.servicios?.[servicio.id] ?? ''
  editArchivo.value = null
  editEliminarImagen.value = false
  if (servicioImagenTemporal.value) URL.revokeObjectURL(servicioImagenTemporal.value)
  servicioImagenTemporal.value = null
  editarError.value = ''
  editarMensaje.value = ''
  error.value = ''
  mensaje.value = ''
  await nextTick()
  dialogoServicio.value.showModal()
  document.getElementById(serviciosEnPortada.value ? 'edit-titulo-web' : 'edit-nombre')?.focus()
}

function cancelarEdicion() {
  if (dialogoServicio.value?.open) dialogoServicio.value.close()
  servicioEditando.value = null
  editNombre.value = ''
  editTituloWeb.value = ''
  editSubtituloWeb.value = ''
  editDescCorta.value = ''
  editDetalle.value = ''
  editBeneficios.value = ''
  editIndicaciones.value = ''
  editDuracionWeb.value = ''
  editPrecioWeb.value = ''
  editEspaciosIds.value = []
  editArchivo.value = null
  editEliminarImagen.value = false
  if (servicioImagenTemporal.value) URL.revokeObjectURL(servicioImagenTemporal.value)
  servicioImagenTemporal.value = null
  editarError.value = ''
  editarMensaje.value = ''
}

function elegirImagenEdicion(evento) {
  const archivo = evento.target.files[0]
  if (!archivo) return
  if (archivo.size > 4 * 1024 * 1024) {
    editarError.value = 'La imagen supera los 4 MB.'
    evento.target.value = ''
    return
  }
  editarError.value = ''
  if (servicioImagenTemporal.value) URL.revokeObjectURL(servicioImagenTemporal.value)
  servicioImagenTemporal.value = URL.createObjectURL(archivo)
  editArchivo.value = archivo
  editEliminarImagen.value = false
}

async function guardarEdicion() {
  editarError.value = ''
  editarMensaje.value = ''
  if (ocupado.value) return
  ocupado.value = true
  try {
    const datos = new FormData()
    datos.set('titulo_web', editTituloWeb.value)
    datos.set('subtitulo_web', editSubtituloWeb.value)
    datos.set('descripcion_corta', editDescCorta.value)
    datos.set('detalle', editDetalle.value)
    datos.set('beneficios', editBeneficios.value)
    datos.set('indicaciones', editIndicaciones.value)
    datos.set('duracion_web', editDuracionWeb.value)
    datos.set('precio_web', editPrecioWeb.value)
    if (editArchivo.value) datos.set('imagen', editArchivo.value)
    if (editEliminarImagen.value) datos.set('eliminar_imagen', '1')
    const resultado = await api(`/api/admin/servicios/${servicioEditando.value.id}`, { method: 'POST', datos })
    servicios.value = resultado.servicios
    servicioEditando.value = resultado.servicios.find(servicio => servicio.id === servicioEditando.value.id)
    if (servicioEditando.value) {
      editTituloWeb.value = servicioEditando.value.titulo_web ?? ''
      editSubtituloWeb.value = servicioEditando.value.subtitulo_web ?? ''
      editDescCorta.value = servicioEditando.value.descripcion_corta ?? ''
      editDetalle.value = servicioEditando.value.detalle ?? ''
      editBeneficios.value = servicioEditando.value.beneficios ?? ''
      editIndicaciones.value = servicioEditando.value.indicaciones ?? ''
      editDuracionWeb.value = servicioEditando.value.duracion_web ?? ''
      editPrecioWeb.value = servicioEditando.value.precio_web ?? ''
    }
    editArchivo.value = null
    editEliminarImagen.value = false
    if (entradaImagenEdicion.value) entradaImagenEdicion.value.value = ''
    if (servicioImagenTemporal.value) URL.revokeObjectURL(servicioImagenTemporal.value)
    servicioImagenTemporal.value = null
    editarMensaje.value = 'Presentación web del servicio guardada.'
  } catch (fallo) {
    editarError.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

async function guardarConfiguracionServicio() {
  if (ocupado.value) return
  ocupado.value = true
  editarError.value = ''
  editarMensaje.value = ''
  try {
    const resultado = await api(`/api/admin/servicios/${servicioEditando.value.id}/configuracion`, {
      method: 'PATCH',
      datos: {
        nombre: editNombre.value,
        duracion_minima: editMinimo.value === '' ? null : Number(editMinimo.value),
        profesionales_requeridos: editProfesionales.value === '' ? null : Number(editProfesionales.value),
        espacios_ids: editEspaciosIds.value,
      },
    })
    servicios.value = resultado.servicios
    servicioEditando.value = resultado.servicios.find(servicio => servicio.id === servicioEditando.value.id)
    const activos = espaciosActivosIds.value
    editEspaciosIds.value = (servicioEditando.value?.espacios_ids ?? []).filter(id => activos.has(id))
    editarMensaje.value = 'Configuración de agenda guardada.'
  } catch (fallo) {
    editarError.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

async function guardarPreparacionServicio() {
  if (ocupado.value) return
  ocupado.value = true
  editarError.value = ''
  editarMensaje.value = ''
  try {
    await api('/api/admin/agenda/preparacion', {
      method: 'PUT',
      datos: {
        servicio: String(servicioEditando.value.id),
        minutos_previos: editPreparacionPrevia.value === '' ? null : Number(editPreparacionPrevia.value),
        minutos_posteriores: editPreparacionMinutos.value === '' ? null : Number(editPreparacionMinutos.value),
        activar_por_servicio: true,
      },
    })
    aplicarConfiguracionAgenda(await api('/api/admin/agenda/configuracion'))
    editarMensaje.value = 'Tiempos de preparación guardados.'
  } catch (fallo) {
    editarError.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

async function eliminarServicio(id) {
  if (!confirm('¿Eliminar este servicio? Esta acción no se puede deshacer.')) return
  return ejecutar(async () => {
    const resultado = await api(`/api/admin/servicios/${id}`, { method: 'DELETE' })
    servicios.value = resultado.servicios
    mensaje.value = 'Servicio eliminado.'
  })
}

async function cambiarVisibilidad(id, visible) {
  return ejecutar(async () => {
    const resultado = await api(`/api/admin/servicios/${id}/visible`, {
      method: 'PATCH',
      datos: { visible },
    })
    servicios.value = resultado.servicios
    mensaje.value = visible ? 'Servicio visible en la web.' : 'Servicio oculto en la web.'
  })
}

async function cambiarVigenciaServicio(servicio) {
  const siguiente = !servicio.vigente
  return ejecutar(async () => {
    const resultado = await api(`/api/admin/servicios/${servicio.id}/vigente`, {
      method: 'PATCH',
      datos: { vigente: siguiente },
    })
    servicios.value = resultado.servicios
    mensaje.value = siguiente
      ? 'Servicio marcado como vigente. Ya puede usarse en nuevos turnos.'
      : (servicio.visible
          ? 'Servicio marcado como no vigente y ocultado de la web.'
          : 'Servicio marcado como no vigente. No podrá aplicarse a nuevos turnos.')
  })
}

async function moverServicio(id, direccion) {
  await ejecutar(async () => {
    const resultado = await api(`/api/admin/servicios/${id}/orden`, { method: 'PATCH', datos: { direccion } })
    servicios.value = resultado.servicios
  })
}

function limpiarImagenTemporalServicio() {
  if (servicioImagenTemporal.value) URL.revokeObjectURL(servicioImagenTemporal.value)
  servicioImagenTemporal.value = null
}

onBeforeUnmount(() => {
  window.removeEventListener('hashchange', actualizarSeccion)
  limpiarImagenTemporalServicio()
})
</script>

<template>
  <div class="administracion fondo-administracion">
    <header>
      <a class="marca" href="/">Zenli</a>
      <a href="/" class="enlace-portada">Ver sitio ↗</a>
      <button v-if="usuario && admiteClavesAcceso" type="button" class="secundario" :disabled="ocupado" @click="abrirClavesAcceso">Huella o PIN</button>
      <button v-if="usuario" type="button" class="secundario" :disabled="ocupado" @click="salir">Cerrar sesión</button>
    </header>
    <ClavesAccesoAgenda v-if="usuario && admiteClavesAcceso" ref="clavesAccesoAdmin" :api="apiClavesAcceso" />

    <LayoutAdministracion :usuario="usuario?.admin ? usuario : null" :seccion="seccionActiva.id" :area="areaActual">
    <main ref="contenidoPrincipal" tabindex="-1">
      <p v-if="usuario?.admin && areaActual !== 'inicio'" class="etiqueta-area" :class="'etiqueta-area--' + grupoActivo.area">{{ grupoActivo.nombre }}</p>
      <h1 id="titulo-seccion-admin">{{ usuario?.admin ? seccionActiva.nombre : 'Administración de Zenli' }}</h1>
      <p v-if="usuario" class="cuenta-actual">{{ usuario.email }}</p>
      <p v-if="cargando" role="status">Cargando…</p>
      <p v-if="error && (!usuario?.admin || !enServicios) && !accionProfesional && !accionCuenta && !horarioAnterior" class="error" role="alert">{{ error }}</p>
      <p v-if="mensaje && (!usuario?.admin || !enServicios)" class="mensaje" role="status">{{ mensaje }}</p>

      <section v-if="!cargando && !usuario" class="panel inicio-sesion">
        <h2>Ingresá a tu cuenta</h2>
        <form @submit.prevent="ingresar">
          <label for="email">Correo</label>
          <input id="email" v-model="email" type="email" autocomplete="username" maxlength="180" required>
          <label for="clave">Contraseña</label>
          <input id="clave" v-model="clave" type="password" autocomplete="current-password" required>
          <button :disabled="ocupado || !csrf">Ingresar</button>
        </form>
        <template v-if="admiteClavesAcceso">
          <button type="button" class="secundario acceso-passkey" :disabled="ocupado || !csrf" @click="ingresarConClaveAcceso" title="Iniciá sesión usando la huella, rostro o PIN configurado en tu teléfono o equipo">Ingresar con datos de tu teléfono o equipo (huella, rostro o PIN)</button>
          <p class="ayuda-passkey"><small>Para usar este botón por primera vez en un dispositivo, ingresá con tu correo y contraseña y activalo desde <strong>Menú de cuenta → Huella o PIN del dispositivo</strong>.</small></p>
        </template>
        <div v-if="proveedoresOAuth.google || proveedoresOAuth.facebook" class="acceso-oauth">
          <div class="botones-oauth">
            <a v-if="proveedoresOAuth.google" class="boton-oauth boton-oauth--google" href="/api/admin/sesion/oauth/google">Continuar con Google</a>
            <a v-if="proveedoresOAuth.facebook" class="boton-oauth boton-oauth--facebook" href="/api/admin/sesion/oauth/facebook">Continuar con Facebook</a>
          </div>
          <p class="ayuda-passkey"><small>Disponible solo para cuentas autorizadas por administración.</small></p>
        </div>
      </section>

      <section v-if="usuario?.admin && areaActual === 'inicio'" class="tablero-inicio" aria-label="Áreas de administración">
        <article class="tarjeta-area tarjeta-area--agenda">
          <div class="tarjeta-area-cabecera">
            <span class="etiqueta-tarjeta etiqueta-tarjeta--agenda">Operación diaria</span>
          </div>
          <h2>Agenda</h2>
          <p>Turnos del día, semana y mes, fichas de clientes, recordatorios por WhatsApp y resumen operativo.</p>
          <div class="tarjeta-area-acciones">
            <a href="/admin/agenda" class="boton-area boton-area--agenda">Abrir agenda →</a>
            <div class="atajos-area">
              <a href="/admin/agenda#clientes">Clientes</a>
              <a href="/admin/agenda#resumen">Resumen operativo</a>
              <a href="/admin/agenda#tickets">Tickets</a>
              <a v-if="usuario.profesional_id" href="/admin/agenda#mis-horarios">Mis horarios</a>
            </div>
          </div>
        </article>

        <article class="tarjeta-area tarjeta-area--sitio">
          <div class="tarjeta-area-cabecera">
            <span class="etiqueta-tarjeta etiqueta-tarjeta--sitio">Sitio público</span>
            <span v-if="portadaGuardada" class="estado-tarjeta" :class="{ 'estado-tarjeta--pausa': soloImagen }">
              {{ soloImagen ? 'Solo imagen' : 'Sitio visible' }}
            </span>
          </div>
          <h2>Sitio web</h2>
          <p>Portada y secciones, textos, fotos, servicios y promociones en la web, equipo y preguntas frecuentes.</p>
          <div class="tarjeta-area-acciones">
            <a href="/admin/sitio" class="boton-area boton-area--sitio">Administrar sitio →</a>
            <div class="atajos-area">
              <a href="/admin/sitio#servicios-portada">Servicios en el sitio</a>
              <a href="/admin/sitio#promociones">Promociones</a>
              <a href="/">Ver sitio ↗</a>
            </div>
          </div>
        </article>

        <article class="tarjeta-area tarjeta-area--config">
          <div class="tarjeta-area-cabecera">
            <span class="etiqueta-tarjeta etiqueta-tarjeta--config">Centro y accesos</span>
            <span v-if="servicios.length || perfilesProfesionales.length" class="estado-tarjeta">
              {{ servicios.length }} {{ servicios.length === 1 ? 'servicio' : 'servicios' }} · {{ perfilesProfesionales.length }} {{ perfilesProfesionales.length === 1 ? 'prof.' : 'profs.' }}
            </span>
          </div>
          <h2>Configuración y seguridad</h2>
          <p>Servicios, profesionales, espacios, horarios habituales, preparación, cuentas internas y auditoría.</p>
          <div class="tarjeta-area-acciones">
            <a href="/admin/configuracion" class="boton-area boton-area--config">Abrir configuración →</a>
            <div class="atajos-area">
              <a href="/admin/configuracion#horarios-profesionales">Horarios</a>
              <a href="/admin/configuracion#profesionales">Profesionales</a>
              <a href="/admin/configuracion#auditoria">Auditoría</a>
            </div>
          </div>
        </article>
      </section>

      <div v-if="usuario?.admin && areaActual !== 'inicio'" class="paneles">
        <PromocionesAdministracion v-if="seccionActiva.id === 'promociones'" :csrf="csrf" />
        <div v-if="seccionActiva.id === 'equipo-portada'" class="panel"><AdministrarProfesionalesPortada :csrf="csrf" @nombre-actualizado="ejecutar(recargarEquipo)" /></div>
        <PreguntasFrecuentesAdministracion v-if="seccionActiva.id === 'preguntas-frecuentes'" :csrf="csrf" />
        <AuditoriaAdministracion v-if="seccionActiva.id === 'auditoria'" :csrf="csrf" />
        <section v-show="seccionActiva.id === 'portada'" class="panel" aria-labelledby="titulo-seccion-admin">
          <p v-if="resumenAuditoria(portadaAuditoria, true)" class="meta-auditoria">{{ resumenAuditoria(portadaAuditoria, true) }}</p>
          <p id="estado-portada">{{ soloImagen ? 'Estado público: solo imagen' : 'Estado público: portada completa' }}</p>
          <button type="button" class="secundario" aria-describedby="estado-portada ayuda-modo" :disabled="ocupado" @click="cambiarModoPortada">
            {{ soloImagen ? 'Subir sitio' : 'Bajar sitio' }}
          </button>
          <div><small id="ayuda-modo">Al bajar el sitio, se muestra la tarjeta de Zenli.</small></div>

          <SeccionesPortadaAdministracion
            :portada="portadaGuardada"
            :visibilidad="visibilidad"
            :ocupado-externo="ocupado"
            :csrf="csrf"
            @actualizada="aplicarPortada"
            @cambiar-visibilidad="cambiarVisibilidadSeccion"
            @editar-contacto="editarPortada"
          />

          <dialog ref="dialogoPortada" class="modal-servicio" aria-labelledby="titulo-dialogo-portada"
            @close="cerrarPortada" @cancel="ocupado && $event.preventDefault()">
            <div class="modal-cabecera">
              <h2 id="titulo-dialogo-portada">Editar datos de contacto</h2>
              <button type="button" class="cerrar-modal" aria-label="Cerrar edición de datos de contacto" :disabled="ocupado" @click="dialogoPortada.close()">✕</button>
            </div>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <form @submit.prevent="guardarPortada">
              <label for="telefono">Teléfono de WhatsApp</label>
              <input id="telefono" v-model="telefono" name="telefono" type="tel" autocomplete="tel" placeholder="+54…" :disabled="ocupado" required>
              <label for="direccion">Dirección (opcional)</label>
              <input id="direccion" v-model="direccion" name="direccion" type="text" maxlength="255" :disabled="ocupado">
              <label for="horarios">Horarios generales del centro (opcional)</label>
              <textarea id="horarios" v-model="horarios" name="horarios" rows="3" maxlength="2000" aria-describedby="ayuda-horarios" :disabled="ocupado"></textarea>
              <small id="ayuda-horarios">Son informativos y no configuran la disponibilidad de las profesionales. Dejá vacío para ocultar el dato.</small>
              <label for="instagram">Instagram (opcional)</label>
              <input id="instagram" v-model.trim="instagram" name="instagram" type="url" placeholder="https://www.instagram.com/…" maxlength="2048" aria-describedby="ayuda-redes" :disabled="ocupado">
              <label for="facebook">Facebook (opcional)</label>
              <input id="facebook" v-model.trim="facebook" name="facebook" type="url" placeholder="https://www.facebook.com/…" maxlength="2048" aria-describedby="ayuda-redes" :disabled="ocupado">
              <small id="ayuda-redes">Pegá el enlace completo del perfil. Dejá el campo vacío para ocultarlo.</small>
              <div class="acciones-formulario">
                <button type="button" :disabled="ocupado" @click="dialogoPortada.close()" class="boton-formulario boton-formulario--cancelar">Cancelar</button>
                <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar contacto</button>
              </div>
            </form>
          </dialog>
        </section>

        <section v-show="seccionActiva.id === 'cuentas'" class="panel" aria-labelledby="titulo-seccion-admin">
          <div class="panel-header cabecera-profesionales">
            <div><h2>Cuentas administradoras</h2><small>Gestioná los accesos de administración.</small></div>
            <button type="button" :disabled="ocupado" @click="abrirDialogoCuenta()">+ Nueva cuenta</button>
          </div>
          <ul class="lista">
            <li v-for="cuentaItem in usuarios" :key="cuentaItem.id">
              <div><strong>{{ cuentaItem.email }}</strong><small>{{ cuentaItem.activo ? 'Activa' : 'Desactivada' }}<template v-if="cuentaItem.profesional"> · {{ cuentaItem.profesional }}</template><template v-if="resumenIngresoExterno(cuentaItem)"> · Ingreso con {{ resumenIngresoExterno(cuentaItem) }}</template><template v-if="cuentaItem.claves_acceso > 0"> · {{ cuentaItem.claves_acceso }} {{ cuentaItem.claves_acceso === 1 ? 'clave de acceso' : 'claves de acceso' }}</template><template v-if="cuentaItem.demora_hasta"> · Ingreso demorado hasta las {{ horaDemora(cuentaItem.demora_hasta) }}</template></small><small v-if="resumenAuditoria(cuentaItem.auditoria, true)" class="meta-auditoria">{{ resumenAuditoria(cuentaItem.auditoria, true) }}</small></div>
              <div class="acciones">
                <button v-if="cuentaItem.demora_hasta" type="button" class="secundario" :disabled="ocupado" @click="desbloquearCuenta(cuentaItem.id, cuentaItem.email)">Desbloquear</button>
                <button type="button" class="secundario" :disabled="ocupado" @click="abrirDialogoCuenta({ ...cuentaItem, admin: true, tiene_perfil: Boolean(cuentaItem.profesional), nombre: cuentaItem.profesional || null })">Editar</button>
              </div>
            </li>
          </ul>
          <p v-if="!usuarios.length" class="vacío">Todavía no hay cuentas cargadas.</p>
        </section>

        <!-- Fuera de las secciones: se abre desde «Cuentas» y desde «Profesionales». -->
        <dialog ref="dialogoCuenta" class="modal-servicio" aria-labelledby="titulo-dialogo-cuenta" @close="cerrarDialogoCuenta" @cancel="ocupado && $event.preventDefault()">
          <div class="modal-cabecera">
            <div><span class="modal-etiqueta">ADMINISTRACIÓN DE ZENLI</span><h2 id="titulo-dialogo-cuenta">{{ accionCuenta === 'editar' ? 'Editar cuenta' : 'Nueva cuenta' }}</h2><p>{{ accionCuenta === 'editar' ? (usuarioEditado?.nombre ? `${usuarioEditado.nombre} · ${usuarioEditado.email}` : usuarioEditado?.email) : 'Creá una cuenta de acceso para administración.' }}</p></div>
            <button type="button" class="cerrar-modal" aria-label="Cerrar" :disabled="ocupado" @click="cerrarDialogoCuenta">✕</button>
          </div>
          <div class="modal-avisos"><p v-if="error" class="error" role="alert">{{ error }}</p></div>
        <template v-if="accionCuenta === 'editar' && usuarioEditado">
          <form :key="usuarioEditado.id" class="formulario-cuenta" @submit.prevent="guardarUsuario">
            <label for="editar-email">Correo de acceso</label>
            <input id="editar-email" v-model.trim="editarEmail" type="email" autocomplete="off" maxlength="180" :disabled="ocupado" required>
            <label v-if="usuarioEditado.id !== usuario.id" class="casilla"><input v-model="editarActivo" type="checkbox" :disabled="ocupado"> Cuenta activa</label>
            <label v-if="usuarioEditado.tiene_perfil && usuarioEditado.id !== usuario.id" class="casilla"><input v-model="editarAdmin" type="checkbox" :disabled="ocupado"> Tiene permisos de administración</label>
            <small v-else-if="!usuarioEditado.tiene_perfil">Cuenta exclusiva de administración (sin perfil profesional vinculado).</small>
            <fieldset class="fieldset-espacios">
              <legend>Ingreso externo (opcional)</legend>
              <label class="casilla">
                <input v-model="editarPermiteGoogle" type="checkbox" :disabled="ocupado">
                <span>Permitir ingreso con Google<template v-if="usuarioEditado.google_vinculado"> (vinculada)</template></span>
              </label>
              <label class="casilla">
                <input v-model="editarPermiteFacebook" type="checkbox" :disabled="ocupado">
                <span>Permitir ingreso con Facebook<template v-if="usuarioEditado.facebook_vinculado"> (vinculada)</template></span>
              </label>
              <small>La persona podrá ingresar con el proveedor habilitado usando el mismo correo. Si desmarcás una opción o cambiás el correo, la vinculación previa se revoca.</small>
            </fieldset>
            <label for="editar-clave">Restablecer / nueva contraseña (opcional)</label>
            <input id="editar-clave" v-model="editarClave" :type="mostrarClaveCuenta ? 'text' : 'password'" autocomplete="new-password" minlength="12" maxlength="128" :disabled="ocupado">
            <div class="herramientas-clave">
              <button type="button" class="secundario" :disabled="ocupado" @click="mostrarClaveCuenta = !mostrarClaveCuenta">{{ mostrarClaveCuenta ? 'Ocultar' : 'Mostrar' }}</button>
              <button type="button" class="secundario" :disabled="ocupado" @click="generarClaveSegura('editar')">Generar clave segura</button>
              <button v-if="editarClave" type="button" class="secundario" :disabled="ocupado" @click="copiarClave(editarClave, 'editar')">{{ claveCopiada === 'editar' ? '✓ Copiada' : 'Copiar' }}</button>
            </div>
            <small>Dejá vacío para conservar la contraseña actual. Al cambiar correo, permisos, estado o contraseña se cierran automáticamente sus sesiones abiertas.</small>
            <div class="acciones">
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar cuenta</button>
            </div>
          </form>

          <div class="bloque-passkeys">
            <div class="cabecera-passkeys">
              <div>
                <h3>Claves de acceso (Passkeys)</h3>
                <small>Dispositivos con huella o desbloqueo del teléfono asociados a esta cuenta.</small>
              </div>
              <button v-if="clavesCuentaEditada.length > 0" type="button" class="secundario peligro-suave" :disabled="ocupado" @click="revocarTodasClavesDeCuenta">Revocar todas</button>
            </div>
            <p v-if="cargandoClavesCuenta" class="ayuda-passkeys">Consultando claves de acceso…</p>
            <p v-else-if="!clavesCuentaEditada.length" class="ayuda-passkeys">Esta cuenta no tiene claves de acceso registradas.</p>
            <ul v-else class="lista-passkeys">
              <li v-for="(claveAcceso, idx) in clavesCuentaEditada" :key="claveAcceso.id">
                <div>
                  <strong>Dispositivo #{{ idx + 1 }}</strong>
                  <small>Alta: {{ formatearFechaClave(claveAcceso.creada_en) }} · Último uso: {{ formatearFechaClave(claveAcceso.ultimo_uso) }}</small>
                </div>
                <button type="button" class="secundario" :disabled="ocupado" @click="revocarClaveDeCuenta(claveAcceso.id)">Revocar</button>
              </li>
            </ul>
          </div>
        </template>

        <form v-else-if="accionCuenta === 'crear'" class="formulario-cuenta" @submit.prevent="crearUsuario">
          <label for="alta-email">Correo</label>
          <input id="alta-email" v-model="altaEmail" type="email" autocomplete="off" maxlength="180" required>
          <label for="alta-clave">Contraseña inicial</label>
          <input id="alta-clave" v-model="altaClave" :type="mostrarClaveCuenta ? 'text' : 'password'" autocomplete="new-password" minlength="12" maxlength="128" aria-describedby="ayuda-clave" required>
          <div class="herramientas-clave">
            <button type="button" class="secundario" :disabled="ocupado" @click="mostrarClaveCuenta = !mostrarClaveCuenta">{{ mostrarClaveCuenta ? 'Ocultar' : 'Mostrar' }}</button>
            <button type="button" class="secundario" :disabled="ocupado" @click="generarClaveSegura('alta')">Generar clave segura</button>
            <button v-if="altaClave" type="button" class="secundario" :disabled="ocupado" @click="copiarClave(altaClave, 'alta')">{{ claveCopiada === 'alta' ? '✓ Copiada' : 'Copiar' }}</button>
          </div>
          <small id="ayuda-clave">Usá al menos 12 caracteres.</small>
          <fieldset class="fieldset-espacios">
            <legend>Ingreso externo (opcional)</legend>
            <label class="casilla"><input v-model="altaPermiteGoogle" type="checkbox" :disabled="ocupado"> Permitir ingreso con Google</label>
            <label class="casilla"><input v-model="altaPermiteFacebook" type="checkbox" :disabled="ocupado"> Permitir ingreso con Facebook</label>
            <small>Solo se aceptarán cuentas de Google o Facebook con este mismo correo.</small>
          </fieldset>
          <label class="casilla"><input v-model="altaProfesional" type="checkbox"> También es profesional</label>
          <template v-if="altaProfesional">
            <label>Perfil profesional
              <select v-model="altaPerfil" required>
                <option disabled value="">Elegí una opción</option>
                <option value="nueva">Crear nueva profesional</option>
                <option v-for="persona in perfilesSinCuenta" :key="persona.id" :value="persona.id">{{ persona.nombre }}</option>
              </select>
            </label>
            <label v-if="altaPerfil === 'nueva'">Nombre <input v-model.trim="altaNombre" maxlength="120" required></label>
          </template>
          <button type="submit" :disabled="ocupado || (altaProfesional && !ajustesAgenda)" class="boton-formulario boton-formulario--guardar">Crear cuenta</button>
        </form>
          <div class="modal-pie"><button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cerrarDialogoCuenta">Cancelar</button></div>
        </dialog>

        <section v-show="seccionActiva.id === 'configuracion-agenda'" id="configuracion-agenda" class="panel">
          <h2>Primeros pasos</h2>
          <ol class="pasos">
            <li><a href="#espacios">Configurá los espacios</a> donde se atiende.</li>
            <li><a href="#profesionales">Vinculá las cuentas de las profesionales</a> y <a href="#horarios-profesionales">cargá sus horarios</a>.</li>
            <li><a href="#servicios">Cargá los servicios</a> y <a href="#preparacion">definí su preparación</a>.</li>
            <li><a href="/admin/agenda">Abrí la agenda</a> y cargá el primer turno.</li>
          </ol>
        </section>

        <template v-if="ajustesAgenda">
          <section v-show="seccionActiva.id === 'espacios'" class="panel" aria-labelledby="titulo-seccion-admin">
            <div class="panel-header">
              <h2>Espacios de atención</h2>
              <button type="button" :disabled="ocupado" @click="editarEspacio()">+ Nuevo espacio</button>
            </div>
            <ul class="lista">
              <li v-for="espacio in ajustesAgenda.espacios" :key="espacio.id" :class="{ 'espacio-inactivo': !espacio.activo }">
                <div>
                  <strong>{{ espacio.nombre }}<span v-if="!espacio.activo" class="badge sin-imagen">Inactivo</span><span v-else-if="espacio.bloqueos_activos > 0" class="badge badge-aviso">{{ espacio.bloqueos_activos }} {{ espacio.bloqueos_activos === 1 ? 'bloqueo activo' : 'bloqueos activos' }}</span></strong>
                  <small v-if="espacio.detalle">{{ espacio.detalle }}</small>
                  <small v-if="resumenAuditoria(espacio.auditoria)" class="meta-auditoria">{{ resumenAuditoria(espacio.auditoria) }}</small>
                </div>
                <div class="acciones">
                  <button type="button" class="secundario" :disabled="ocupado" @click="abrirBloqueosEspacio(espacio)">Bloqueos</button>
                  <button type="button" class="secundario" :disabled="ocupado" @click="editarEspacio(espacio)">Editar</button>
                  <button type="button" class="secundario" :disabled="ocupado" @click="cambiarEstadoEspacio(espacio)">{{ espacio.activo ? 'Desactivar' : 'Reactivar' }}</button>
                </div>
              </li>
            </ul>
            <dialog ref="dialogoEspacio" class="modal-servicio" aria-labelledby="titulo-dialogo-espacio"
              @close="error = ''" @cancel="ocupado && $event.preventDefault()">
              <div class="modal-cabecera">
                <h2 id="titulo-dialogo-espacio">{{ espacioEditado ? 'Editar espacio' : 'Nuevo espacio' }}</h2>
                <button type="button" class="cerrar-modal" aria-label="Cerrar formulario de espacio" :disabled="ocupado" @click="dialogoEspacio.close()">✕</button>
              </div>
              <p v-if="error" class="error" role="alert">{{ error }}</p>
              <form @submit.prevent="guardarEspacio">
                <label>Nombre <input v-model.trim="espacioNombre" maxlength="120" autofocus :disabled="ocupado" required></label>
                <label>Detalle (opcional) <textarea v-model.trim="espacioDetalle" maxlength="1000" rows="3" :disabled="ocupado"></textarea></label>
                <div class="acciones-formulario">
                  <button type="button" :disabled="ocupado" @click="dialogoEspacio.close()" class="boton-formulario boton-formulario--cancelar">Cancelar</button>
                  <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">{{ espacioEditado ? 'Guardar cambios' : 'Crear espacio' }}</button>
                </div>
              </form>
            </dialog>

            <dialog ref="dialogoBloqueosEspacio" class="modal-servicio" aria-labelledby="titulo-bloqueos-espacio"
              @close="bloqueosEspacioActual = null; error = ''" @cancel="ocupado && $event.preventDefault()">
              <template v-if="bloqueosEspacioActual">
                <div class="modal-cabecera">
                  <div>
                    <span class="modal-etiqueta">MANTENIMIENTO DE ESPACIO</span>
                    <h2 id="titulo-bloqueos-espacio">Bloqueos · {{ bloqueosEspacioActual.espacio.nombre }}</h2>
                    <p>Bloqueá horarios o días completos para impedir nuevos turnos en este espacio.</p>
                  </div>
                  <button type="button" class="cerrar-modal" aria-label="Cerrar bloqueos del espacio" :disabled="ocupado" @click="dialogoBloqueosEspacio.close()">✕</button>
                </div>
                <div class="modal-avisos" aria-live="polite">
                  <p v-if="error" class="error" role="alert">{{ error }}</p>
                  <p v-if="mensaje" class="mensaje" role="status">{{ mensaje }}</p>
                </div>
                <form v-if="bloqueosEspacioActual.espacio.activo" class="formulario-servicio configuracion-modal" @submit.prevent="agregarBloqueoEspacio">
                  <h3>Agregar bloqueo</h3>
                  <label>Fecha <input v-model="nuevoBloqueoEspacio.fecha" type="date" :disabled="ocupado" required></label>
                  <label class="casilla"><input v-model="nuevoBloqueoEspacio.todo_el_dia" type="checkbox" :disabled="ocupado"> Todo el día</label>
                  <div v-if="!nuevoBloqueoEspacio.todo_el_dia" class="acciones">
                    <label>Desde (24 h) <EntradaHora v-model="nuevoBloqueoEspacio.hora_inicio" required /></label>
                    <label>Hasta (24 h) <EntradaHora v-model="nuevoBloqueoEspacio.hora_fin" permitir-medianoche required /></label>
                  </div>
                  <label>Motivo (opcional) <input v-model.trim="nuevoBloqueoEspacio.motivo" type="text" maxlength="200" placeholder="Ej.: Pintura, mantenimiento, aire acondicionado" :disabled="ocupado"></label>
                  <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Agregar bloqueo</button>
                </form>
                <p v-else class="vacío">Este espacio está inactivo. Reactivalo para cargar nuevos bloqueos.</p>

                <div class="bloque-passkeys">
                  <div class="cabecera-passkeys">
                    <div>
                      <h3>Bloqueos registrados</h3>
                      <small v-if="bloqueosEspacioActual.bloqueos.length">Se muestran los últimos {{ bloqueosEspacioActual.bloqueos.length }} bloqueos.</small>
                    </div>
                  </div>
                  <ul v-if="bloqueosEspacioActual.bloqueos.length" class="lista-passkeys">
                    <li v-for="bloqueo in bloqueosEspacioActual.bloqueos" :key="bloqueo.id" :class="{ 'bloqueo-pasado': bloqueo.pasado }">
                      <div>
                        <strong>{{ bloqueo.fecha.split('-').reverse().join('/') }} · {{ bloqueo.todo_el_dia ? 'Todo el día' : `${bloqueo.hora_inicio}–${bloqueo.hora_fin}` }}<span v-if="bloqueo.pasado" class="badge">Pasado</span></strong>
                        <small v-if="bloqueo.motivo">{{ bloqueo.motivo }}</small>
                        <small v-if="bloqueo.creado_por || bloqueo.creado_en" class="meta-auditoria">
                          Cargado<template v-if="bloqueo.creado_por"> por {{ bloqueo.creado_por }}</template><template v-if="bloqueo.creado_en"> el {{ formatearFechaHora(bloqueo.creado_en) }}</template>
                        </small>
                      </div>
                      <button type="button" class="secundario peligro-suave" :disabled="ocupado" @click="eliminarBloqueoEspacio(bloqueo)">Quitar</button>
                    </li>
                  </ul>
                  <p v-else class="vacío">No hay bloqueos registrados para este espacio.</p>
                </div>
                <div class="modal-pie">
                  <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoBloqueosEspacio.close()">Cerrar</button>
                </div>
              </template>
            </dialog>
          </section>

          <section v-show="seccionActiva.id === 'profesionales'" class="panel">
            <div class="panel-header cabecera-profesionales">
              <div><h2>Profesionales</h2><small>Gestioná el equipo y sus cuentas de acceso.</small></div>
              <div class="acciones">
                <button type="button" class="secundario" :disabled="ocupado" @click="abrirDialogoProfesional('cuenta')">Crear o vincular cuenta</button>
                <button type="button" :disabled="ocupado" @click="abrirDialogoProfesional('perfil')">+ Nueva profesional</button>
              </div>
            </div>
            <ul class="lista">
              <li v-for="persona in perfilesProfesionales" :key="persona.id">
                <div>
                  <strong>{{ persona.nombre }}</strong>
                  <small>{{ persona.activa ? (persona.admin ? 'Profesional y administradora' : persona.tiene_cuenta ? 'Profesional' : 'Sin cuenta') : 'Dada de baja' }}<template v-if="persona.tiene_cuenta && persona.email"> · {{ persona.email }}</template><template v-if="persona.tiene_cuenta && !persona.cuenta_activa"> · Cuenta desactivada</template><template v-if="persona.tiene_cuenta && resumenIngresoExterno(persona)"> · Ingreso con {{ resumenIngresoExterno(persona) }}</template><template v-if="persona.claves_acceso > 0"> · {{ persona.claves_acceso }} {{ persona.claves_acceso === 1 ? 'clave de acceso' : 'claves de acceso' }}</template><template v-if="persona.demora_hasta"> · Ingreso demorado hasta las {{ horaDemora(persona.demora_hasta) }}</template></small>
                  <small v-if="servicios.length">Servicios: {{ resumenServiciosProfesional(persona) }}</small>
                  <small v-if="resumenAuditoria(persona.auditoria, true)" class="meta-auditoria">{{ resumenAuditoria(persona.auditoria, true) }}</small>
                </div>
                <div class="acciones">
                  <button v-if="persona.demora_hasta" type="button" class="secundario" :disabled="ocupado" @click="desbloquearCuenta(persona.usuario_id, persona.nombre)">Desbloquear</button>
                  <button v-if="persona.activa && !persona.tiene_cuenta" type="button" class="secundario" :disabled="ocupado" @click="abrirDialogoProfesional('cuenta', persona.id)">Vincular cuenta</button>
                  <button v-if="persona.tiene_cuenta" type="button" class="secundario" :disabled="ocupado" @click="abrirDialogoCuenta({ id: persona.usuario_id, email: persona.email, activo: persona.cuenta_activa, admin: persona.admin, permite_google: persona.permite_google, permite_facebook: persona.permite_facebook, google_vinculado: persona.google_vinculado, facebook_vinculado: persona.facebook_vinculado, tiene_perfil: true, nombre: persona.nombre })">Cuenta</button>
                  <button type="button" class="secundario" :disabled="ocupado" @click="abrirDialogoProfesional('editar', persona)">Editar</button>
                  <button type="button" class="secundario" :disabled="ocupado" @click="cambiarEstadoProfesional(persona)">{{ persona.activa ? 'Dar de baja' : 'Reactivar' }}</button>
                </div>
              </li>
            </ul>
            <p v-if="!perfilesProfesionales.length" class="vacío">Todavía no hay profesionales cargadas.</p>
            <dialog ref="dialogoProfesional" class="modal-servicio" aria-labelledby="titulo-dialogo-profesional" @close="cerrarDialogoProfesional" @cancel="ocupado && $event.preventDefault()">
              <div class="modal-cabecera">
                <div><span class="modal-etiqueta">EQUIPO DE ZENLI</span><h2 id="titulo-dialogo-profesional">{{ accionProfesional === 'perfil' ? 'Nueva profesional' : accionProfesional === 'editar' ? 'Editar profesional' : 'Crear o vincular cuenta' }}</h2><p>{{ accionProfesional === 'perfil' ? 'Agregá una profesional sin crear una cuenta de acceso.' : accionProfesional === 'editar' ? 'Editá el nombre y los servicios que atiende esta profesional.' : 'Asigná una cuenta a una profesional del equipo.' }}</p></div>
                <button type="button" class="cerrar-modal" aria-label="Cerrar" :disabled="ocupado" @click="cerrarDialogoProfesional">✕</button>
              </div>
              <div class="modal-avisos"><p v-if="error" class="error" role="alert">{{ error }}</p></div>
            <form v-if="accionProfesional === 'perfil'" class="configuracion-modal" @submit.prevent="crearProfesional">
              <label>Nombre <input v-model.trim="nombreProfesional" maxlength="120" required></label>
              <fieldset v-if="servicios.length" class="fieldset-espacios">
                <legend>Servicios habilitados</legend>
                <label v-for="item in servicios" :key="item.id" class="casilla">
                  <input v-model="serviciosProfesional" type="checkbox" :value="String(item.id)" :disabled="ocupado">
                  <span>{{ item.nombre }}<template v-if="item.vigente === false"> (no vigente)</template></span>
                </label>
                <small>Si no marcás ninguno, la profesional podrá atender todos los servicios. Si marcás uno o más, solo podrá ser asignada a esos servicios.</small>
              </fieldset>
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Crear profesional</button>
            </form>
            <form v-else-if="accionProfesional === 'editar'" class="configuracion-modal" @submit.prevent="guardarProfesional">
              <label>Nombre <input v-model.trim="nombreProfesional" maxlength="120" required></label>
              <fieldset v-if="servicios.length" class="fieldset-espacios">
                <legend>Servicios habilitados</legend>
                <label v-for="item in servicios" :key="item.id" class="casilla">
                  <input v-model="serviciosProfesional" type="checkbox" :value="String(item.id)" :disabled="ocupado">
                  <span>{{ item.nombre }}<template v-if="item.vigente === false"> (no vigente)</template></span>
                </label>
                <small>Si no marcás ninguno, la profesional podrá atender todos los servicios. Si marcás uno o más, solo podrá ser asignada a esos servicios.</small>
              </fieldset>
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar cambios</button>
            </form>
            <form v-else-if="accionProfesional === 'cuenta'" @submit.prevent="crearCuentaProfesional">
              <label>Profesional
                <select v-model="cuenta.profesional" required>
                  <option disabled value="">Elegí una opción</option>
                  <option value="nueva">Crear nueva profesional</option>
                  <option v-for="persona in ajustesAgenda.profesionales.filter(item => !Number(item.tiene_cuenta))" :key="persona.id" :value="persona.id">{{ persona.nombre }}</option>
                </select>
              </label>
              <label v-if="cuenta.profesional === 'nueva'">Nombre <input v-model.trim="cuenta.nombre" maxlength="120" required></label>
              <label class="casilla"><input v-model="cuenta.cuenta_existente" type="checkbox"> Vincular una cuenta administradora existente</label>
              <label>Correo <input v-model="cuenta.email" type="email" maxlength="180" autocomplete="off" required></label>
              <template v-if="!cuenta.cuenta_existente">
                <label>Contraseña inicial <input v-model="cuenta.clave" :type="mostrarClaveProfesional ? 'text' : 'password'" minlength="12" maxlength="128" autocomplete="new-password" required></label>
                <div class="herramientas-clave">
                  <button type="button" class="secundario" :disabled="ocupado" @click="mostrarClaveProfesional = !mostrarClaveProfesional">{{ mostrarClaveProfesional ? 'Ocultar' : 'Mostrar' }}</button>
                  <button type="button" class="secundario" :disabled="ocupado" @click="generarClaveSegura('profesional')">Generar clave segura</button>
                  <button v-if="cuenta.clave" type="button" class="secundario" :disabled="ocupado" @click="copiarClave(cuenta.clave, 'profesional')">{{ claveCopiada === 'profesional' ? '✓ Copiada' : 'Copiar' }}</button>
                </div>
                <label class="casilla"><input v-model="cuenta.admin" type="checkbox"> También es administradora</label>
                <fieldset class="fieldset-espacios">
                  <legend>Ingreso externo (opcional)</legend>
                  <label class="casilla"><input v-model="cuenta.permite_google" type="checkbox" :disabled="ocupado"> Permitir ingreso con Google</label>
                  <label class="casilla"><input v-model="cuenta.permite_facebook" type="checkbox" :disabled="ocupado"> Permitir ingreso con Facebook</label>
                  <small>Solo se aceptarán cuentas de Google o Facebook con este mismo correo.</small>
                </fieldset>
              </template>
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">{{ cuenta.cuenta_existente ? 'Vincular cuenta' : 'Crear cuenta profesional' }}</button>
            </form>
              <div class="modal-pie"><button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cerrarDialogoProfesional">Cancelar</button></div>
            </dialog>
          </section>

          <section v-show="seccionActiva.id === 'horarios-profesionales'" id="horarios-profesionales" class="panel" aria-labelledby="titulo-horarios-profesionales">
            <h2 id="titulo-horarios-profesionales">Horarios de profesionales</h2>
            <label>Profesional
              <select v-model="profesionalHorario" :disabled="ocupado" @change="cargarHorario">
                <option value="">Elegí una profesional</option>
                <option v-for="persona in ajustesAgenda.profesionales" :key="persona.id" :value="persona.id">{{ persona.nombre }}</option>
              </select>
            </label>
            <div v-if="horarioProfesional" class="acciones">
              <button type="button" :disabled="ocupado" @click="abrirDialogoHorario()">Editar horarios</button>
            </div>
            <div v-if="horarioProfesional" class="resumen-horarios">
              <p>{{ horarioProfesional.por_franjas ? 'Turnos limitados a las franjas cargadas.' : 'Modo manual: las franjas cargadas no limitan los turnos.' }}</p>
              <p v-if="resumenAuditoria(horarioProfesional.auditoria)" class="meta-auditoria">Horarios: {{ resumenAuditoria(horarioProfesional.auditoria) }}</p>
              <h3>Franjas cargadas</h3>
              <ul class="lista resumen-semanal">
                <li v-for="(dia, indiceDia) in resumenSemanal" :key="dia.dia" class="dia-semanal">
                  <div>
                    <strong>{{ dia.dia }}</strong>
                    <small v-if="!dia.franjas.length">Sin franjas cargadas</small>
                    <small v-for="(franja, indice) in dia.franjas" :key="indice">
                      {{ franja.hora_inicio }}–{{ franja.hora_fin }} ·
                      <template v-if="franja.tipo === 'puntual'">Fecha puntual: {{ franja.vigente_desde }}</template>
                      <template v-else>Desde {{ franja.vigente_desde }}{{ franja.vigente_hasta ? ` hasta ${franja.vigente_hasta}` : ' · Sin fecha de fin' }}</template>
                    </small>
                  </div>
                  <button type="button" class="secundario" :disabled="ocupado" :aria-label="`Editar horarios de ${dia.dia}`" @click="abrirDialogoHorario(indiceDia + 1)">Editar</button>
                </li>
              </ul>
              <h3>Excepciones por fecha</h3>
              <p v-if="!horarioProfesional.excepciones.length">Sin excepciones cargadas.</p>
              <ul v-else class="lista resumen-semanal">
                <li v-for="(excepcion, indice) in horarioProfesional.excepciones" :key="indice">
                  <div><strong>{{ excepcion.tipo === 'especial' ? 'Horario especial' : 'Horario no disponible' }} · {{ excepcion.fecha }}</strong>
                    <small>{{ excepcion.todo_el_dia ? 'Todo el día' : `${excepcion.hora_inicio}–${excepcion.hora_fin}` }}</small>
                    <small v-if="excepcion.creado_por || excepcion.creado_en" class="meta-auditoria">Cargado<template v-if="excepcion.creado_por"> por {{ excepcion.creado_por }}</template><template v-if="excepcion.creado_en"> el {{ formatearFechaHora(excepcion.creado_en) }}</template></small>
                  </div>
                </li>
              </ul>
              <small>El horario especial reemplaza las franjas de esa fecha.</small>
            </div>
            <dialog ref="dialogoHorario" class="modal-servicio" aria-labelledby="titulo-dialogo-horario" @close="cerrarDialogoHorario" @cancel="ocupado && $event.preventDefault()">
              <div class="modal-cabecera">
                <div><span class="modal-etiqueta">AGENDA DE ZENLI</span><h2 id="titulo-dialogo-horario">{{ diaHorario ? `Horarios del ${diasSemana[diaHorario - 1]}` : 'Editar horarios' }}</h2><p>{{ ajustesAgenda.profesionales.find(persona => persona.id === profesionalHorario)?.nombre }}</p></div>
                <button type="button" class="cerrar-modal" aria-label="Cerrar edición de horarios" :disabled="ocupado" @click="cerrarDialogoHorario">✕</button>
              </div>
              <div class="modal-avisos"><p v-if="error" class="error" role="alert">{{ error }}</p></div>
            <form v-if="horarioProfesional" @submit.prevent="guardarHorario">
              <label v-if="!diaHorario" class="casilla"><input v-model="horarioProfesional.por_franjas" type="checkbox" :disabled="ocupado"> Limitar turnos a las franjas cargadas</label>
              <small v-if="horarioProfesional.por_franjas && !horarioProfesional.franjas.length">Sin franjas, la profesional queda sin disponibilidad. Agregá una fecha cuando confirme que viene.</small>
              <small v-else-if="!horarioProfesional.por_franjas">Modo manual: los horarios se acuerdan al cargar cada turno. Se mantienen los controles de ocupación.</small>
              <div class="acciones">
                <button v-if="!diaHorario" type="button" class="secundario" :disabled="ocupado" @click="agregarFranja('semanal')">+ Franja semanal</button>
                <button v-if="!diaHorario" type="button" class="secundario" :disabled="ocupado" @click="agregarFranja('puntual')">+ Fecha puntual</button>
              </div>
              <template v-for="(franja, indice) in horarioProfesional.franjas" :key="indice">
              <fieldset v-if="!diaHorario || franja.dia_semana === diaHorario" :disabled="ocupado">
                <legend>{{ franja.tipo === 'semanal' ? 'Franja semanal' : 'Fecha puntual' }}</legend>
                <label v-if="franja.tipo === 'semanal' && !diaHorario">Día
                  <select v-model.number="franja.dia_semana" required>
                    <option disabled value="">Elegí un día</option>
                    <option v-for="(dia, indiceDia) in diasSemana" :key="dia" :value="indiceDia + 1">{{ dia }}</option>
                  </select>
                </label>
                <label>{{ franja.tipo === 'semanal' ? 'Vigente desde' : 'Fecha' }}
                  <input v-model="franja.vigente_desde" type="date" required>
                </label>
                <label v-if="franja.tipo === 'semanal'">Vigente hasta (opcional)
                  <input v-model="franja.vigente_hasta" type="date" :min="franja.vigente_desde">
                </label>
                <div class="acciones">
                  <label>Desde (24 h) <EntradaHora v-model="franja.hora_inicio" segundos required /></label>
                  <label>Hasta (24 h) <EntradaHora v-model="franja.hora_fin" segundos permitir-medianoche required /></label>
                </div>
                <button type="button" class="secundario" @click="horarioProfesional.franjas.splice(indice, 1)">Quitar franja</button>
              </fieldset>
              </template>
              <button v-if="diaHorario" type="button" class="secundario" :disabled="ocupado" @click="agregarFranja('semanal')">+ Agregar otra franja</button>
              <template v-if="!diaHorario">
              <h3>Excepciones por fecha</h3>
              <small>El horario especial reemplaza las franjas de ese día. Un horario no disponible impide asignar a esta profesional durante ese período, incluso en modo manual; no bloquea el espacio.</small>
              <div class="acciones">
                <button type="button" class="secundario" :disabled="ocupado" @click="agregarExcepcion('especial')">+ Horario especial</button>
                <button type="button" class="secundario" :disabled="ocupado" @click="agregarExcepcion('bloqueo')">+ Horario no disponible</button>
              </div>
              <fieldset v-for="(excepcion, indice) in horarioProfesional.excepciones" :key="indice" :disabled="ocupado">
                <legend>{{ excepcion.tipo === 'especial' ? 'Horario especial' : 'Horario no disponible' }}</legend>
                <label>Fecha <input v-model="excepcion.fecha" type="date" required></label>
                <label v-if="excepcion.tipo === 'bloqueo'" class="casilla"><input v-model="excepcion.todo_el_dia" type="checkbox"> Todo el día</label>
                <div v-if="!excepcion.todo_el_dia" class="acciones">
                  <label>Desde (24 h) <EntradaHora v-model="excepcion.hora_inicio" segundos required /></label>
                  <label>Hasta (24 h) <EntradaHora v-model="excepcion.hora_fin" segundos permitir-medianoche required /></label>
                </div>
                <button type="button" class="secundario" @click="horarioProfesional.excepciones.splice(indice, 1)">Quitar excepción</button>
              </fieldset>
              </template>
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar horarios</button>
            </form>
              <div class="modal-pie"><button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cerrarDialogoHorario">Cancelar</button></div>
            </dialog>
          </section>

          <section v-show="seccionActiva.id === 'preparacion'" class="panel" aria-labelledby="titulo-seccion-admin">
            <p v-if="resumenAuditoria(ajustesAgenda.preparacion_auditoria, true)" class="meta-auditoria">{{ resumenAuditoria(ajustesAgenda.preparacion_auditoria, true) }}</p>
            <div class="panel-header">
              <p class="ayuda-preparacion">Tiempo reservado del espacio antes (recepción y preparación de sala) y después (limpieza y recambio) de cada turno.</p>
              <button type="button" class="secundario" :disabled="ocupado" @click="abrirPreparacionGeneral">Editar preparación</button>
            </div>
            <p v-if="preparacionIndividual">
              Individual por servicio · Respaldo general: {{ ajustesAgenda.preparacion?.minutos_previos ?? 0 }} min previos · {{ ajustesAgenda.preparacion?.minutos ?? 0 }} min posteriores.
            </p>
            <p v-else>
              Todos los servicios · {{ ajustesAgenda.preparacion?.minutos_previos ?? 0 }} min previos · {{ ajustesAgenda.preparacion?.minutos ?? 0 }} min posteriores.
            </p>
            <p>Los tiempos individuales de cada servicio se pueden editar en cualquier momento desde <a href="#servicios">Servicios</a>.</p>

            <dialog ref="dialogoPreparacionGeneral" class="modal-servicio" aria-labelledby="titulo-preparacion-general" @cancel="ocupado && $event.preventDefault()">
              <div class="modal-cabecera">
                <h2 id="titulo-preparacion-general">Editar preparación</h2>
                <button type="button" class="cerrar-modal" aria-label="Cerrar preparación" :disabled="ocupado" @click="dialogoPreparacionGeneral.close()">✕</button>
              </div>
              <p v-if="error" class="error" role="alert">{{ error }}</p>
              <form @submit.prevent="guardarPreparacionAgenda">
                <fieldset :disabled="ocupado">
                  <legend>Tiempos de preparación del espacio</legend>
                  <label class="casilla"><input v-model="modoPreparacion" type="radio" value="predeterminado" required> Sin preparación (0 min previos · 0 min posteriores)</label>
                  <label class="casilla"><input v-model="modoPreparacion" type="radio" value="general" required> Todos iguales</label>
                  <label class="casilla"><input v-model="modoPreparacion" type="radio" value="por_servicio" required> Individual por servicio</label>
                </fieldset>
                <template v-if="modoPreparacion !== 'predeterminado'">
                  <label class="fila-preparacion">
                    <span>{{ modoPreparacion === 'general' ? 'Tiempo previo (antes del turno)' : 'Previo general (servicios sin ajuste propio)' }}</span>
                    <span class="minutos-preparacion"><input v-model.number="minutosPreparacionPrevios" type="number" min="0" max="1440" :disabled="ocupado" required> <span>min</span></span>
                  </label>
                  <label class="fila-preparacion">
                    <span>{{ modoPreparacion === 'general' ? 'Tiempo posterior (después del turno)' : 'Posterior general (servicios sin ajuste propio)' }}</span>
                    <span class="minutos-preparacion"><input v-model.number="minutosPreparacion" type="number" min="0" max="1440" :disabled="ocupado" required> <span>min</span></span>
                  </label>
                </template>
                <div class="acciones-formulario">
                  <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoPreparacionGeneral.close()">Cancelar</button>
                  <button type="submit" class="boton-formulario boton-formulario--guardar" :disabled="ocupado || !modoPreparacion">Guardar preparación</button>
                </div>
              </form>
            </dialog>
          </section>
        </template>

        <!-- Catálogo operativo y presentación de los mismos servicios -->
        <section v-show="enServicios" class="panel" aria-labelledby="titulo-servicios">
          <div class="avisos-servicios">
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <p v-if="mensaje" class="mensaje" role="status">{{ mensaje }}</p>
          </div>
          <div class="panel-header">
            <h2 id="titulo-servicios">{{ serviciosEnPortada ? 'Presentación de servicios' : 'Catálogo de agenda' }}</h2>
            <button v-if="!serviciosEnPortada && !servicioCreando" type="button" class="secundario" :disabled="ocupado" @click="iniciarCreacion">+ Nuevo servicio</button>
          </div>

          <ul class="lista-servicios">
            <li v-for="(servicio, index) in servicios" :key="servicio.id" :class="{ oculto: (serviciosEnPortada && !servicio.visible) || !servicio.vigente }">
              <div class="servicio-info">
                <span v-if="serviciosEnPortada" class="servicio-orden">{{ index + 1 }}</span>
                <div class="servicio-detalle">
                  <template v-if="serviciosEnPortada">
                    <strong>{{ servicio.titulo_web || servicio.nombre }}</strong>
                    <small v-if="servicio.titulo_web && servicio.titulo_web !== servicio.nombre">En agenda: {{ servicio.nombre }}</small>
                    <small v-if="servicio.subtitulo_web">{{ servicio.subtitulo_web }}</small>
                    <small>{{ servicio.descripcion_corta || 'Falta la descripción para publicar' }}</small>
                    <div class="badges-servicio">
                      <span v-if="!servicio.vigente" class="badge sin-imagen">No vigente</span>
                      <span v-else-if="!servicio.visible" class="badge badge-aviso">Oculto en web</span>
                      <span v-else class="badge">Visible en web</span>
                      <span v-if="servicio.imagen_version" class="badge">con imagen</span>
                      <span v-else class="badge sin-imagen">sin imagen</span>
                      <span v-if="tieneFichaWebAmpliada(servicio)" class="badge">ficha ampliada</span>
                    </div>
                  </template>
                  <template v-else>
                    <strong>{{ servicio.nombre }}</strong>
                    <div class="badges-servicio">
                      <span class="badge" :class="{ 'sin-imagen': !servicio.vigente }">{{ servicio.vigente ? 'Vigente' : 'No vigente' }}</span>
                      <span class="badge" :class="{ 'badge-aviso': !servicio.visible }">{{ servicio.visible ? 'Visible en web' : 'Oculto en web' }}</span>
                    </div>
                    <small v-if="servicio.duracion_minima == null || servicio.profesionales_requeridos == null">Configuración de agenda incompleta · {{ resumenPreparacionServicio(servicio.id) }}</small>
                    <small v-else>Mínimo {{ servicio.duracion_minima }} min · Profesionales: {{ servicio.profesionales_requeridos }} · {{ resumenPreparacionServicio(servicio.id) }}</small>
                    <small v-if="resumenEspaciosServicio(servicio)">{{ resumenEspaciosServicio(servicio) }}</small>
                  </template>
                  <small v-if="resumenAuditoria(servicio.auditoria)" class="meta-auditoria">{{ resumenAuditoria(servicio.auditoria) }}</small>
                </div>
              </div>
              <div class="servicio-acciones">
                <template v-if="serviciosEnPortada">
                <button type="button" class="secundario icono" :disabled="ocupado || index === 0" title="Mover arriba" @click="moverServicio(servicio.id, -1)">↑</button>
                <button type="button" class="secundario icono" :disabled="ocupado || index === servicios.length - 1" title="Mover abajo" @click="moverServicio(servicio.id, 1)">↓</button>
                <button
                  type="button"
                  class="secundario"
                  :disabled="ocupado || (!servicio.visible && !servicio.vigente)"
                  :title="!servicio.visible && !servicio.vigente ? 'Marcá el servicio como vigente desde Servicios para publicarlo en la web' : undefined"
                  @click="cambiarVisibilidad(servicio.id, !servicio.visible)"
                >
                  {{ servicio.visible ? 'Ocultar' : 'Mostrar' }}
                </button>
                </template>
                <template v-else>
                <button type="button" class="secundario" :disabled="ocupado" @click="cambiarVigenciaServicio(servicio)">
                  {{ servicio.vigente ? 'Marcar no vigente' : 'Marcar vigente' }}
                </button>
                </template>
                <button type="button" class="secundario" :disabled="ocupado" @click="iniciarEdicion(servicio)">Editar</button>
                <button type="button" v-if="!serviciosEnPortada" class="peligro" :disabled="ocupado" @click="eliminarServicio(servicio.id)">Eliminar</button>
              </div>
            </li>
          </ul>
          <p v-if="servicios.length === 0" class="vacío">No hay servicios. Creá el primero.</p>

          <!-- Formulario crear -->
          <dialog ref="dialogoNuevoServicio" class="modal-servicio" aria-labelledby="titulo-nuevo-servicio" @close="cancelarCreacion" @cancel="ocupado && $event.preventDefault()">
            <div v-if="servicioCreando" class="modal-cabecera">
              <h2 id="titulo-nuevo-servicio">Nuevo servicio</h2>
              <button type="button" class="cerrar-modal" aria-label="Cerrar alta" :disabled="ocupado" @click="cancelarCreacion">✕</button>
            </div>
          <form v-if="servicioCreando" class="formulario-servicio" @submit.prevent="crearServicio">
            <p v-if="crearError" class="error inline" role="alert">{{ crearError }}</p>
            <label for="nuevo-nombre">Nombre</label>
            <input id="nuevo-nombre" v-model="nuevoNombre" type="text" maxlength="100" placeholder="Ej: Descontracturante" :disabled="ocupado" required>
            <p>Podés completar la presentación desde Sitio web cuando quieras publicarlo.</p>
            <div class="acciones">
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Crear servicio</button>
              <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cancelarCreacion">Cancelar</button>
            </div>
          </form>
          </dialog>

          <dialog ref="dialogoServicio" class="modal-servicio" aria-labelledby="titulo-editar-servicio" @close="cancelarEdicion" @cancel="ocupado && $event.preventDefault()">
            <template v-if="servicioEditando">
            <div class="modal-cabecera">
              <div><span class="modal-etiqueta">SERVICIOS DE ZENLI</span><h2 id="titulo-editar-servicio">{{ serviciosEnPortada ? 'Editar presentación web' : 'Editar servicio' }}</h2><p>En agenda: {{ servicioEditando.nombre }}</p><small v-if="resumenAuditoria(servicioEditando.auditoria)" class="meta-auditoria">{{ resumenAuditoria(servicioEditando.auditoria) }}</small></div>
              <button type="button" class="cerrar-modal" aria-label="Cerrar edición" :disabled="ocupado" @click="cancelarEdicion">✕</button>
            </div>
            <div class="modal-avisos" aria-live="polite">
              <p v-if="editarError" class="error inline" role="alert">{{ editarError }}</p>
              <p v-if="editarMensaje" class="mensaje" role="status">{{ editarMensaje }}</p>
            </div>
          <form v-if="serviciosEnPortada" class="formulario-servicio" :key="servicioEditando.id" @submit.prevent="guardarEdicion">
            <h3>Presentación en la tarjeta del sitio</h3>
            <small>Estos textos se muestran únicamente en la web pública. El nombre y los tiempos internos de la agenda siguen independientes en <strong>Servicios</strong>.</small>
            <label for="edit-titulo-web">Título en la web <small>(opcional)</small></label>
            <input id="edit-titulo-web" v-model="editTituloWeb" type="text" maxlength="120" :placeholder="servicioEditando.nombre" :disabled="ocupado">
            <small>Si lo dejás vacío, en la web se muestra el nombre de la agenda («{{ servicioEditando.nombre }}»).</small>
            <label for="edit-subtitulo-web">Subtítulo o enfoque breve <small>(opcional)</small></label>
            <input id="edit-subtitulo-web" v-model="editSubtituloWeb" type="text" maxlength="160" placeholder="Ej: Presión suave · Técnicas orientales" :disabled="ocupado">
            <label for="edit-desc">Resumen de tarjeta</label>
            <input id="edit-desc" v-model="editDescCorta" type="text" maxlength="255" :disabled="ocupado" required>

            <h3>Ficha ampliada («Ver detalle»)</h3>
            <label for="edit-detalle">¿De qué se trata? <small>(opcional)</small></label>
            <textarea id="edit-detalle" v-model="editDetalle" rows="4" maxlength="5000" placeholder="Explicá en profundidad la técnica, el ritmo y la experiencia del tratamiento." :disabled="ocupado"></textarea>
            <label for="edit-beneficios">Beneficios y qué incluye <small>(opcional)</small></label>
            <textarea id="edit-beneficios" v-model="editBeneficios" rows="4" maxlength="3000" placeholder="Un ítem por línea para mostrarlo como lista en el sitio." :disabled="ocupado"></textarea>
            <small>Escribí un beneficio por línea para mostrarlo con viñetas en la ventana de detalle.</small>
            <label for="edit-indicaciones">Aclaraciones y recomendaciones <small>(opcional)</small></label>
            <textarea id="edit-indicaciones" v-model="editIndicaciones" rows="3" maxlength="3000" placeholder="Ej: para quién está recomendado, intensidad o sugerencias previas." :disabled="ocupado"></textarea>

            <h3>Datos informativos para la web <small>(opcionales)</small></h3>
            <label for="edit-duracion-web">Duración informada en la web <small>(opcional)</small></label>
            <input id="edit-duracion-web" v-model="editDuracionWeb" type="text" maxlength="80" placeholder="Ej: 50 min · 80 min" :disabled="ocupado">
            <small>Texto libre para visitantes; no modifica ni expone el tiempo mínimo configurado en la agenda.</small>
            <label for="edit-precio-web">Referencia de valor en la web <small>(opcional)</small></label>
            <input id="edit-precio-web" v-model="editPrecioWeb" type="text" maxlength="80" placeholder="Dejalo vacío si preferís no mostrar valores" :disabled="ocupado">

            <h3>Imagen</h3>
            <label for="edit-imagen">Imagen del servicio</label>
            <div v-if="servicioEditando.imagen_version" class="imagen-actual">
              <img :src="`/api/servicios/${servicioEditando.id}/imagen/${servicioEditando.imagen_version}`" alt="Imagen actual">
            </div>
            <div v-if="servicioImagenTemporal" class="vista-previa-servicio">
              <img :src="servicioImagenTemporal" alt="Vista previa nueva">
            </div>
            <input id="edit-imagen" ref="entradaImagenEdicion" type="file" accept="image/jpeg,image/png,image/webp" :disabled="ocupado" @change="elegirImagenEdicion">
            <label v-if="servicioEditando.imagen_version" class="casilla">
              <input v-model="editEliminarImagen" type="checkbox" :disabled="ocupado"> Eliminar imagen actual
            </label>
            <small>Subí una nueva imagen para reemplazar la actual o marcá para eliminarla. JPG, PNG o WebP, hasta 4 MB.</small>
            <div class="acciones">
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar presentación web</button>
            </div>
          </form>
          <form v-else class="formulario-servicio configuracion-modal" @submit.prevent="guardarConfiguracionServicio">
            <h3>Configuración de agenda</h3>
            <label>Nombre <input id="edit-nombre" v-model="editNombre" type="text" maxlength="100" :disabled="ocupado" required></label>
            <label>Tiempo mínimo (minutos) <input v-model.number="editMinimo" type="number" min="1" :disabled="ocupado"></label>
            <label>Cantidad mínima de profesionales <input v-model.number="editProfesionales" type="number" min="1" :disabled="ocupado"></label>
            <fieldset v-if="espaciosActivos.length" class="fieldset-espacios">
              <legend>Espacios habilitados</legend>
              <label v-for="espacio in espaciosActivos" :key="espacio.id" class="casilla">
                <input v-model="editEspaciosIds" type="checkbox" :value="espacio.id" :disabled="ocupado">
                <span>{{ espacio.nombre }}<small v-if="espacio.detalle"> · {{ espacio.detalle }}</small></span>
              </label>
              <small>Si no marcás ninguno, el servicio podrá agendarse en cualquier espacio activo. Si marcás uno o más, solo se habilitará en esos espacios.</small>
            </fieldset>
            <small>Sin estos datos el servicio no puede agendarse. La duración mínima es informativa; se pueden elegir las cuatro duraciones.</small>
            <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar configuración de agenda</button>
          </form>
          <form v-if="!serviciosEnPortada" class="formulario-servicio configuracion-modal" @submit.prevent="guardarPreparacionServicio">
            <h3>Tiempos previos y posteriores del espacio</h3>
            <label>Tiempo previo (minutos)
              <input v-model.number="editPreparacionPrevia" type="number" min="0" max="1440" placeholder="Heredar general" :disabled="ocupado">
            </label>
            <label>Tiempo posterior (minutos)
              <input v-model.number="editPreparacionMinutos" type="number" min="0" max="1440" placeholder="Heredar general" :disabled="ocupado">
            </label>
            <small v-if="preparacionIndividual">
              Si algún campo queda vacío, usa el respaldo general ({{ ajustesAgenda?.preparacion?.minutos_previos ?? 0 }} min previos · {{ ajustesAgenda?.preparacion?.minutos ?? 0 }} min posteriores).
            </small>
            <small v-else>
              Actualmente todos los servicios usan la regla general ({{ ajustesAgenda?.preparacion?.minutos_previos ?? 0 }} min previos · {{ ajustesAgenda?.preparacion?.minutos ?? 0 }} min posteriores). Al guardar aquí se activará el modo individual por servicio.
            </small>
            <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar tiempos de preparación</button>
          </form>
          <div class="modal-pie"><button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cancelarEdicion">Cancelar</button></div>
            </template>
          </dialog>
        </section>
      </div>
    </main>
    </LayoutAdministracion>
  </div>
</template>

<style scoped>
header { background: #08251b66; border-bottom: 1px solid #c49d544f; color: #fff7e6; display: flex; flex-wrap: wrap; align-items: center; gap: .55rem 1rem; padding: .9rem max(1rem, calc((100% - 70rem) / 2)); }
header a { color: inherit; text-underline-offset: .2em; }
.marca { color: #eac26f; font: 2rem Georgia, serif; text-decoration: none; margin-right: auto; }
header .acceso-agenda { padding: .45rem .75rem; border-radius: .4rem; background: #eac26f; color: #08271c; font-size: .88rem; font-weight: 750; text-decoration: none; }
header .acceso-agenda:hover { background: #f3d28b; }
.enlace-portada { font-size: .88rem; }
.ayuda-passkey { margin: .55rem 0 0; color: #526255; line-height: 1.4; }
main { padding-block: clamp(1.25rem, 4vw, 2.6rem); }
main:focus { outline: none; }
.pasos { padding-left: 1.2rem; }
.pasos li { margin-block: .5rem; }
.pasos a { color: #214d3a; text-underline-offset: .2em; }
h1, h2 { font-family: Georgia, serif; }
h1 { margin: 0 0 1.25rem; font-size: clamp(2rem, 5vw, 3rem); }
h2, h3 { margin: 0 0 .4rem; }
h3 { font-size: 1rem; overflow-wrap: anywhere; }
main > :is(h1, [role=status]:not(.mensaje), .cuenta-actual) { color: #fff3d8; text-shadow: 0 1px 4px #03130e; }
.etiqueta-area { display: inline-flex; align-items: center; margin: 0 0 .45rem; padding: .22rem .65rem; border-radius: 999px; font-size: .72rem; font-weight: 800; letter-spacing: .09em; text-transform: uppercase; border: 1px solid transparent; }
.etiqueta-area--agenda { background: #143c2a; border-color: #3f7a5d; color: #e2f5e7; }
.etiqueta-area--configuracion { background: #263b32; border-color: #5d7c6e; color: #e4efe8; }
.etiqueta-area--sitio { background: #4a350d; border-color: #d8b25c; color: #ffefc7; }
.etiqueta-area--acceso { background: #26352e; border-color: #6b8075; color: #e7eee9; }
.cuenta-actual { margin-top: -.85rem; overflow-wrap: anywhere; }
.tablero-inicio { display: grid; grid-template-columns: repeat(auto-fit, minmax(17.5rem, 1fr)); gap: 1.15rem; margin-top: 1.2rem; }
.tarjeta-area { display: flex; flex-direction: column; gap: .65rem; padding: 1.35rem 1.45rem; background: #fffaf1; border: 1px solid #e4dac3; border-top: 4px solid #214d3a; border-radius: .95rem; box-shadow: 0 8px 22px rgba(8, 37, 27, .14); color: #15372a; }
.tarjeta-area--sitio { background: #fcf6e8; border-color: #e3cea0; border-top-color: #a87a2a; }
.tarjeta-area--config { background: #faf7f0; border-color: #dad3c2; border-top-color: #364b41; }
.tarjeta-area-cabecera { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
.etiqueta-tarjeta { font-size: .7rem; font-weight: 800; letter-spacing: .09em; text-transform: uppercase; padding: .16rem .55rem; border-radius: 999px; }
.etiqueta-tarjeta--agenda { background: #dceadf; color: #143c2a; }
.etiqueta-tarjeta--sitio { background: #f3e4be; color: #6e4a10; }
.etiqueta-tarjeta--config { background: #e3eae5; color: #2b4036; }
.estado-tarjeta { font-size: .75rem; font-weight: 650; color: #475a4f; }
.estado-tarjeta--pausa { color: #7c4c10; }
.tarjeta-area h2 { margin: .1rem 0 0; font-size: 1.38rem; color: #143325; }
.tarjeta-area p { margin: 0; font-size: .92rem; line-height: 1.48; color: #44564b; }
.tarjeta-area-acciones { margin-top: auto; padding-top: .65rem; display: grid; gap: .7rem; }
.boton-area { display: inline-flex; align-items: center; justify-content: center; width: fit-content; padding: .58rem 1rem; border-radius: .48rem; font-weight: 700; font-size: .9rem; text-decoration: none; color: #fffdfa; background: #214d3a; transition: filter .15s ease; }
.boton-area:hover { filter: brightness(1.08); }
.boton-area--sitio { background: #8c631c; }
.boton-area--config { background: #364b41; }
.atajos-area { display: flex; flex-wrap: wrap; gap: .45rem .85rem; padding-top: .55rem; border-top: 1px solid #e6dcc8; font-size: .83rem; }
.atajos-area a { color: #214d3a; font-weight: 600; text-decoration: none; }
.atajos-area a:hover { text-decoration: underline; text-underline-offset: .18em; }
.tarjeta-area--sitio .atajos-area a { color: #6e4a10; }
.tarjeta-area--config .atajos-area a { color: #2b4036; }
fieldset { min-width: 0; border: 1px solid #e4dac3; border-radius: .4rem; }
.paneles { max-width: 58rem; }
.panel { background: #fffaf1; padding: clamp(1rem, 3vw, 1.6rem); border: 1px solid #e4dac3; border-radius: .9rem; }
.inicio-sesion { max-width: 28rem; }
form { display: grid; gap: .55rem; margin-top: 1rem; }
label { font-weight: 650; font-size: .88rem; }
.ayuda-preparacion { margin: 0 0 .4rem; color: #526255; }
.fila-preparacion { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .5rem .7rem; border-bottom: 1px solid #e4dac3; }
.fila-preparacion > span:first-child { min-width: 0; overflow-wrap: anywhere; }
.minutos-preparacion { display: flex; align-items: center; gap: .4rem; flex-shrink: 0; color: #526255; }
.minutos-preparacion input:not([type='checkbox'], [type='radio']) { box-sizing: border-box; width: 5.5rem; }
input, button { font: inherit; }
input:not([type='checkbox'], [type='radio']), select, textarea { min-width: 0; width: 100%; padding: .62rem .7rem; border: 1px solid #aaab98; border-radius: .4rem; background: #fffdf7; color: #15372a; }
input + label { margin-top: .45rem; }
button { width: fit-content; padding: .56rem .85rem; border: 1px solid #214d3a; border-radius: .4rem; background: #214d3a; color: #fffdfa; cursor: pointer; font-weight: 650; font-size: .89rem; }
form > button, .acciones { margin-top: .5rem; }
button.secundario { background: #fff9ec; color: #214d3a; }
button:disabled { opacity: .54; cursor: default; }
button:focus-visible, input:focus-visible, a:focus-visible { outline: 2px solid #8f631e; outline-offset: 3px; }
.acciones { display: flex; flex-wrap: wrap; gap: .5rem; }
small { font-size: .79rem; color: #526255; }
.meta-auditoria { font-size: .78rem; color: #526255; margin-top: .15rem; }
.lista { margin: .75rem 0 0; padding: 0; list-style: none; }
.lista li { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .6rem 0; border-bottom: 1px solid #e4dac3; font-size: .88rem; }
.lista li div { min-width: 0; overflow-wrap: anywhere; }
.lista small { display: block; }
.resumen-horarios { margin-top: 1rem; }
.resumen-horarios h3 { margin-top: 1rem; }
.resumen-semanal li { display: block; }
.resumen-semanal li.dia-semanal { display: flex; }
.casilla { display: flex; align-items: center; gap: .4rem; }
.formulario-cuenta { margin-top: 1.25rem; }
.error, .mensaje { border-radius: .4rem; padding: .65rem .8rem; }
.error { background: #f9e3df; color: #75271f; }
.error.inline { margin: 0 0 .5rem; }
.mensaje { background: #e4efdf; color: #194832; }

.acceso-passkey { margin-top: .75rem; }
.acceso-oauth { margin-top: .85rem; padding-top: .85rem; border-top: 1px solid #e4dac3; }
.botones-oauth { display: flex; flex-wrap: wrap; gap: .55rem; }
.boton-oauth { display: inline-flex; align-items: center; justify-content: center; padding: .56rem .9rem; border: 1px solid #214d3a; border-radius: .4rem; background: #fff9ec; color: #214d3a; text-decoration: none; font-weight: 650; font-size: .89rem; }
.boton-oauth:hover { background: #f4ead2; }
.boton-oauth--facebook { border-color: #2f5b8f; color: #244a75; }
.panel-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.lista-servicios { margin: .75rem 0 0; padding: 0; list-style: none; }
.lista-servicios li { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .6rem 0; border-bottom: 1px solid #e4dac3; font-size: .88rem; }
.lista-servicios li.oculto { opacity: .5; }
.servicio-info { display: flex; align-items: center; gap: .6rem; min-width: 0; }
.servicio-orden { width: 1.6rem; height: 1.6rem; display: flex; align-items: center; justify-content: center; background: #214d3a; color: #fffdfa; border-radius: 50%; font-size: .75rem; font-weight: 700; flex-shrink: 0; }
.servicio-detalle { min-width: 0; }
.servicio-detalle strong { display: block; }
.servicio-detalle small { display: block; color: #526255; }
.servicio-acciones { display: flex; align-items: center; gap: .35rem; flex-shrink: 0; flex-wrap: wrap; justify-content: flex-end; }
.servicio-acciones button.icono { padding: .3rem .45rem; font-size: .9rem; }
.servicio-acciones button.peligro { background: #75271f; border-color: #75271f; }
.badges-servicio { display: flex; flex-wrap: wrap; gap: .3rem; margin: .25rem 0 .2rem; }
.badges-servicio .badge { margin-left: 0; }
.badge { display: inline-block; font-size: .7rem; padding: .1rem .4rem; border-radius: .3rem; background: #e4efdf; color: #194832; margin-left: .3rem; }
.badge.sin-imagen { background: #f9e3df; color: #75271f; }
.badge.badge-aviso { background: #faebd4; color: #6e4410; }
.espacio-inactivo, .bloqueo-pasado { opacity: .65; }
.formulario-servicio { margin-top: 1.25rem; }
.formulario-servicio h3:not(:first-child) { margin-top: .85rem; padding-top: .85rem; border-top: 1px solid #e4dac3; }
.formulario-servicio textarea { min-width: 0; width: 100%; padding: .62rem .7rem; border: 1px solid #aaab98; border-radius: .4rem; background: #fffdf7; color: #15372a; font: inherit; resize: vertical; }
.avisos-servicios { display: contents; }
.avisos-servicios p { position: sticky; top: .5rem; z-index: 1; margin: 0 0 .75rem; box-shadow: 0 .25rem 1rem #15372a1a; }
.modal-servicio { width: min(42rem, calc(100% - 2rem)); max-height: min(90svh, 60rem); padding: clamp(1.2rem, 4vw, 2rem); border: 1px solid #e4dac3; border-radius: 1.1rem; background: #fffaf1; color: #15372a; box-shadow: 0 1.5rem 5rem #08271c55; }
.modal-servicio:not([open]) { display: none; }
.modal-servicio::backdrop { background: #08271cb8; }
.modal-cabecera { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #e4dac3; }
.modal-cabecera h2 { font-size: clamp(1.6rem, 4vw, 2.1rem); margin: .25rem 0; }
.modal-cabecera p { margin: 0; color: #526255; overflow-wrap: anywhere; }
.modal-etiqueta { color: #8f631e; font-size: .7rem; font-weight: 750; letter-spacing: .12em; }
button.cerrar-modal { flex-shrink: 0; border: 1px solid #e4dac3; border-radius: 50%; width: 2.5rem; height: 2.5rem; padding: 0; background: #fffdf7; color: #214d3a; }
.modal-avisos { display: contents; }
.modal-avisos p { position: sticky; top: 0; z-index: 1; margin: .6rem 0; box-shadow: 0 .25rem 1rem #15372a1a; }
.modal-servicio .formulario-servicio { margin-top: 1.4rem; }
.configuracion-modal { padding-top: 1.4rem; border-top: 1px solid #e4dac3; }
.configuracion-modal label { display: grid; gap: .45rem; }
.configuracion-modal label.casilla { display: flex; align-items: flex-start; gap: .5rem; font-weight: 500; cursor: pointer; }
.configuracion-modal label.casilla input[type='checkbox'] { margin-top: .18rem; flex-shrink: 0; }
.fieldset-espacios { display: grid; gap: .45rem; padding: .75rem .9rem; margin: .2rem 0; background: #fffdf7; }
.fieldset-espacios legend { font-weight: 650; font-size: .88rem; padding: 0 .35rem; }
.modal-pie { display: flex; justify-content: flex-end; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid #e4dac3; }
.vista-previa-servicio, .imagen-actual { margin: .5rem 0; }
.vista-previa-servicio img, .imagen-actual img { max-width: min(100%, 20rem); height: auto; border-radius: .5rem; border: 1px solid #e4dac3; }
.vacío { color: #526255; font-style: italic; margin: 1rem 0 0; }
.herramientas-clave { display: flex; flex-wrap: wrap; gap: .45rem; }
.herramientas-clave button { padding: .35rem .65rem; font-size: .84rem; }
.bloque-passkeys { margin-top: 1.4rem; padding-top: 1.2rem; border-top: 1px solid #e4dac3; display: grid; gap: .75rem; }
.cabecera-passkeys { display: flex; justify-content: space-between; align-items: flex-start; gap: .75rem; flex-wrap: wrap; }
.cabecera-passkeys h3 { margin: 0 0 .15rem; font-size: 1.05rem; }
.cabecera-passkeys small, .ayuda-passkeys { margin: 0; color: #526255; font-size: .86rem; }
.lista-passkeys { list-style: none; padding: 0; margin: 0; display: grid; gap: .55rem; }
.lista-passkeys li { display: flex; justify-content: space-between; align-items: center; gap: .75rem; padding: .6rem .75rem; border: 1px solid #e4dac3; border-radius: .55rem; background: #fffdf7; flex-wrap: wrap; }
.lista-passkeys li strong { display: block; font-size: .92rem; }
.lista-passkeys li small { color: #526255; font-size: .8rem; }
button.peligro-suave { color: #8c2318; border-color: #d7a6a1; background: #fdf1ef; }

@media (max-width: 46rem) {
  .cabecera-profesionales { align-items: flex-start; flex-direction: column; }
  header { flex-wrap: wrap; gap: .55rem; }
  header .acceso-agenda { padding-inline: .55rem; }
  header button { padding-inline: .45rem; }
  .lista-servicios li { flex-direction: column; align-items: flex-start; }
  .servicio-acciones { width: 100%; justify-content: flex-start; }
}
</style>
