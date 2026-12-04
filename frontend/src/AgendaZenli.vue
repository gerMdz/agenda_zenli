<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import LayoutAdministracion from './LayoutAdministracion.vue'
import ClientesAgenda from './ClientesAgenda.vue'
import ResumenOperativoAgenda from './ResumenOperativoAgenda.vue'
import FichaClienteDialog from './FichaClienteDialog.vue'
import ClavesAccesoAgenda from './ClavesAccesoAgenda.vue'
import { admiteClavesAcceso } from './clavesAcceso.js'
import CalendarioHoras from './CalendarioHoras.vue'
import EntradaHora from './EntradaHora.vue'
import HorariosPersonales from './HorariosPersonales.vue'
import {
  avisarCambioCuenta, borrarAlta, borrarCopia, borrarCopiaDeCuenta, borrarDatosLocales, canalAgendaLocal,
  guardarAlta, guardarCopia, leerAltas, leerCopia,
} from './agendaSinConexion.js'
import { agendaInstalada, solicitarInstalacionAgenda } from './instalacionAgenda.js'
import { armarMensajeRecordatorio, enlaceWhatsApp, PLANTILLA_RECORDATORIO_DEFECTO } from './formatoWhatsApp.js'
import lotoUrl from './image/loto.svg?no-inline'
import { generarDatosDemo, buscarTurnosDemo, generarFichaDemo } from './demoAgenda.js'

const modoDemo = ref(false)
const datosRealesRespaldo = ref(null)

function activarDemo() {
  if (menuPerfil.value?.open) menuPerfil.value.open = false
  modoDemo.value = true
  if (datos.value && !datosRealesRespaldo.value) {
    datosRealesRespaldo.value = datos.value
  }
  const url = new URL(window.location.href)
  url.searchParams.set('demo', '1')
  window.history.replaceState({}, '', url.toString())
  cargarDiaDemo()
  cargarHorarioEnVista()
  aviso.value = 'Modo demo activado con datos de muestra.'
}

function desactivarDemo() {
  modoDemo.value = false
  const url = new URL(window.location.href)
  url.searchParams.delete('demo')
  window.history.replaceState({}, '', url.toString())
  if (datosRealesRespaldo.value) {
    datos.value = datosRealesRespaldo.value
    datosRealesRespaldo.value = null
    cargarHorarioEnVista()
  } else {
    void ejecutar(cargarDia)
  }
  aviso.value = 'Saliste del modo demo. Estás en la agenda real.'
}

function cargarDiaDemo() {
  datos.value = generarDatosDemo(fecha.value, usuario.value)
  if (datos.value.espacios.length === 1) espacio.value = datos.value.espacios[0].id
  if (datos.value.servicios.length === 1) servicio.value = datos.value.servicios[0].id
  if (!usuario.value?.admin && !editando.value) equipo.value = [usuario.value?.profesional_id]
}

const seccionAgenda = ref('agenda')
const fichaId = ref(null)
const esSeccionPersonal = computed(() => ['mis-horarios', 'horarios-no-disponibles'].includes(seccionAgenda.value))

function actualizarSeccion() {
  if (sinConexion.value) {
    fichaId.value = null
    seccionAgenda.value = 'agenda'
    return
  }
  const seccion = window.location.hash.slice(1)
  if (seccion !== 'clientes') fichaId.value = null
  if (seccion === 'mensajes' || seccion === 'clientes' || seccion === 'resumen' || (usuario.value?.profesional_id && ['mis-horarios', 'horarios-no-disponibles'].includes(seccion))) {
    seccionAgenda.value = seccion
    return
  }
  seccionAgenda.value = 'agenda'
}

onBeforeUnmount(() => {
  window.removeEventListener('hashchange', actualizarSeccion)
  document.removeEventListener('pointerdown', cerrarMenuFuera)
  window.removeEventListener('online', reconectar)
  window.removeEventListener('offline', desconectar)
  window.removeEventListener('focus', alVolver)
  clearTimeout(vencimientoCopia)
  canalSesion?.close()
})

const zona = 'America/Argentina/Mendoza'
const fecha = ref(new Intl.DateTimeFormat('sv-SE', { timeZone: zona }).format(new Date()))
const calendario = new Intl.DateTimeFormat('sv-SE', { timeZone: zona })
const reloj = new Intl.DateTimeFormat('es-AR', { timeZone: zona, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
const datos = ref(null)
const sinConexion = ref(false)
const copia = ref(null)
const altas = ref([])
const altaEnRevision = ref(null)
const estadoCopia = ref('')
const dialogoBorrarCopia = ref(null)
const confirmandoBorrado = ref(false)
let generacionCopia = 0
let vencimientoCopia
let reconexionSolicitada = false
const canalSesion = canalAgendaLocal()
const vista = ref('semana')
const profesionalSeleccionada = ref('')
const menuPerfil = ref(null)
const clavesAccesoAgenda = ref(null)

function gestionarClavesAcceso() {
  cerrarMenuPerfil(true)
  clavesAccesoAgenda.value?.abrir()
}
const horarioHabitual = ref(null)
const dialogoInstalacion = ref(null)
const instalandoAgenda = ref(false)

async function descargarAgenda() {
  instalandoAgenda.value = true
  try {
    if (!await solicitarInstalacionAgenda() && !agendaInstalada.value) dialogoInstalacion.value?.showModal()
  } finally {
    instalandoAgenda.value = false
  }
}

const dialogoBusqueda = ref(null)
const buscandoTurnos = ref(false)
const nombreBuscado = ref('')
const resultadosTurnos = ref(null)
const dialogoAsistencia = ref(null)
const turnoAsistencia = ref(null)
const asistenciaNueva = ref('')
const estadosAsistencia = { programado: 'Programado', atendido: 'Atendido', ausente: 'Ausente' }

function abrirBusqueda() {
  error.value = ''
  buscandoTurnos.value = true
  dialogoBusqueda.value.showModal()
}

function cerrarBusqueda() {
  buscandoTurnos.value = false
  nombreBuscado.value = ''
  resultadosTurnos.value = null
  error.value = ''
}

function buscarTurnos() {
  if (modoDemo.value) {
    resultadosTurnos.value = buscarTurnosDemo(datos.value?.turnos || [], nombreBuscado.value)
    return
  }
  return ejecutar(async () => {
    resultadosTurnos.value = null
    resultadosTurnos.value = await api('/api/admin/agenda/turnos/buscar', 'POST', { nombre: nombreBuscado.value })
  })
}

function mostrarFicha(id) {
  dialogoBusqueda.value?.close()
  fichaId.value = id
  window.location.hash = 'clientes'
}

function abrirResultado(turno) {
  return ejecutar(async () => {
    dialogoBusqueda.value?.close()
    if (seccionAgenda.value !== 'agenda') {
      window.location.hash = 'turnos'
      actualizarSeccion()
    }
    profesionalSeleccionada.value = ''
    vista.value = 'dia'
    fecha.value = calendario.format(new Date(turno.inicio))
    await Promise.all([cargarDia(), cargarHorarioEnVista()])
    if (datos.value?.turnos.some(item => item.id === turno.id)) await verEnAgenda(fecha.value, turno.id)
    else aviso.value = 'El turno ya no está disponible en esa fecha.'
  })
}

async function abrirAsistencia(turno) {
  error.value = ''
  turnoAsistencia.value = turno
  asistenciaNueva.value = turno.asistencia
  await nextTick()
  dialogoAsistencia.value.showModal()
}

function guardarAsistencia() {
  if (modoDemo.value) {
    const turno = turnoAsistencia.value
    if (turno && datos.value?.turnos) {
      const idx = datos.value.turnos.findIndex(t => t.id === turno.id)
      if (idx !== -1) {
        datos.value.turnos[idx] = { ...datos.value.turnos[idx], asistencia: asistenciaNueva.value }
      }
    }
    dialogoAsistencia.value.close()
    aviso.value = 'Asistencia actualizada (modo demo).'
    return
  }
  return ejecutar(async () => {
    const turno = turnoAsistencia.value
    await api(`/api/admin/agenda/turnos/${turno.id}/asistencia`, 'PUT', {
      asistencia: asistenciaNueva.value, revision: Number(turno.revision),
    })
    dialogoAsistencia.value.close()
    await cargarDia()
    await prepararCopia()
    aviso.value = 'Asistencia actualizada.'
  })
}

const dialogoDisponibilidad = ref(null)
const disponibilidadAbierta = ref(false)
const fechaDisponibilidad = ref('')
const profesionalDisponibilidad = ref('')
const servicioDisponibilidad = ref('')
const disponibilidad = ref(null)
const dialogo = ref(null)
const modalAbierto = ref(false)
const dialogoBloqueo = ref(null)
const modoBloqueo = ref(false)
const dialogoMensaje = ref(null)
const mensajeAbierto = ref(false)
const dialogoPreparacion = ref(null)
const preparacionEditada = ref(null)
const fechaInicioPrep = ref('')
const horaInicioPrep = ref('')
const fechaFinPrep = ref('')
const horaFinPrep = ref('')
const bloqueoNuevo = ref({ profesional: '', fecha: '', todo_el_dia: false, hora_inicio: '', hora_fin: '' })
const dialogoHojaDia = ref(null)
const hojaDiaAbierta = ref(false)
const dialogoRecordatorio = ref(null)
const turnoRecordatorio = ref(null)
const textoRecordatorio = ref('')
const confirmarNoContactar = ref(false)
const editandoPlantilla = ref(false)
const plantillaBorrador = ref('')
const guardandoPlantilla = ref(false)
const errorRecordatorio = ref('')
const avisoRecordatorio = ref('')
const dialogoHistorialRapido = ref(null)
const historialRapido = ref(null)
const cargandoHistorialRapido = ref(false)
const errorHistorialRapido = ref('')
const clienteHistorialNombre = ref('')
const fechaHoraHistorial = new Intl.DateTimeFormat('es-AR', {
  dateStyle: 'short', timeStyle: 'short', hourCycle: 'h23', timeZone: zona,
})
const diaRecordatorio = new Intl.DateTimeFormat('es-AR', {
  weekday: 'long', day: 'numeric', month: 'long', timeZone: zona,
})
const plantillaRecordatorio = computed(() => datos.value?.plantilla_recordatorio || PLANTILLA_RECORDATORIO_DEFECTO)

function abrirHojaDelDia() {
  hojaDiaAbierta.value = true
  nextTick(() => dialogoHojaDia.value?.showModal())
}

function imprimirHojaDelDia() {
  window.print()
}

function mensajeRecordatorioTurno(turno, plantillaBase = plantillaRecordatorio.value) {
  if (!turno) return ''
  const instante = new Date(turno.inicio)
  return armarMensajeRecordatorio(plantillaBase, {
    cliente: turno.cliente ?? '',
    servicio: turno.servicio ?? '',
    dia: diaRecordatorio.format(instante),
    hora: reloj.format(instante),
    profesional: turno.profesionales ?? '',
    promocion: turno.promocion_nombre ?? '',
  })
}

function abrirRecordatorio(turno) {
  if (!turno?.cliente_telefono || !enlaceWhatsApp(turno.cliente_telefono)) return
  turnoRecordatorio.value = turno
  textoRecordatorio.value = mensajeRecordatorioTurno(turno)
  confirmarNoContactar.value = false
  editandoPlantilla.value = false
  plantillaBorrador.value = plantillaRecordatorio.value
  errorRecordatorio.value = ''
  avisoRecordatorio.value = ''
  nextTick(() => dialogoRecordatorio.value?.showModal())
}

function cerrarRecordatorio() {
  turnoRecordatorio.value = null
  textoRecordatorio.value = ''
  confirmarNoContactar.value = false
  editandoPlantilla.value = false
  errorRecordatorio.value = ''
  avisoRecordatorio.value = ''
}

function restaurarTextoRecordatorio() {
  if (!turnoRecordatorio.value) return
  textoRecordatorio.value = mensajeRecordatorioTurno(turnoRecordatorio.value)
  avisoRecordatorio.value = ''
}

function enviarRecordatorioWhatsApp() {
  const turno = turnoRecordatorio.value
  if (!turno) return
  if (turno.cliente_no_contactar && !confirmarNoContactar.value) return
  const mensaje = textoRecordatorio.value.trim()
  const url = enlaceWhatsApp(turno.cliente_telefono, mensaje)
  dialogoRecordatorio.value?.close()
  if (url) window.open(url, '_blank', 'noopener,noreferrer')
}

async function guardarPlantillaCentro() {
  errorRecordatorio.value = ''
  avisoRecordatorio.value = ''
  const textoNuevo = plantillaBorrador.value
  if (modoDemo.value) {
    const final = textoNuevo.trim() || PLANTILLA_RECORDATORIO_DEFECTO
    if (datos.value) datos.value.plantilla_recordatorio = final
    plantillaBorrador.value = final
    if (turnoRecordatorio.value) {
      textoRecordatorio.value = mensajeRecordatorioTurno(turnoRecordatorio.value, final)
    }
    editandoPlantilla.value = false
    avisoRecordatorio.value = 'Plantilla actualizada (modo demo).'
    return
  }
  guardandoPlantilla.value = true
  try {
    const res = await api('/api/admin/agenda/recordatorio', 'PUT', { texto: textoNuevo })
    const final = res.plantilla_recordatorio || PLANTILLA_RECORDATORIO_DEFECTO
    if (datos.value) datos.value.plantilla_recordatorio = final
    plantillaBorrador.value = final
    if (turnoRecordatorio.value) {
      textoRecordatorio.value = mensajeRecordatorioTurno(turnoRecordatorio.value, final)
    }
    editandoPlantilla.value = false
    avisoRecordatorio.value = 'Plantilla del centro guardada y aplicada al mensaje.'
  } catch (fallo) {
    errorRecordatorio.value = fallo.message
  } finally {
    guardandoPlantilla.value = false
  }
}

async function abrirHistorialRapido(turno) {
  if (!turno?.cliente_id) return
  clienteHistorialNombre.value = turno.cliente || ''
  historialRapido.value = null
  errorHistorialRapido.value = ''
  cargandoHistorialRapido.value = true
  await nextTick()
  dialogoHistorialRapido.value?.showModal()
  if (modoDemo.value) {
    historialRapido.value = generarFichaDemo(datos.value?.turnos, turno.cliente_id)
    cargandoHistorialRapido.value = false
    return
  }
  try {
    historialRapido.value = await api('/api/admin/agenda/clientes/' + turno.cliente_id)
  } catch (fallo) {
    errorHistorialRapido.value = fallo.message
  } finally {
    cargandoHistorialRapido.value = false
  }
}

function cerrarHistorialRapido() {
  historialRapido.value = null
  errorHistorialRapido.value = ''
  cargandoHistorialRapido.value = false
  clienteHistorialNombre.value = ''
}

function abrirFichaDesdeHistorial(id) {
  dialogoHistorialRapido.value?.close()
  mostrarFicha(id)
}

function verTurnoDesdeHistorial(turno) {
  dialogoHistorialRapido.value?.close()
  abrirResultado(turno)
}
const nombreDia = new Intl.DateTimeFormat('es-AR', { weekday: 'short', timeZone: 'UTC' })
const tituloMes = new Intl.DateTimeFormat('es-AR', { month: 'long', year: 'numeric', timeZone: 'UTC' })
const etiquetaDia = new Intl.DateTimeFormat('es-AR', { day: 'numeric', month: 'short', timeZone: 'UTC' })
const vistas = [{ id: 'dia', nombre: 'Día' }, { id: 'semana', nombre: 'Semana' }, { id: 'mes', nombre: 'Mes' }]

function diaUtc(texto) {
  return new Date(`${texto}T00:00:00Z`)
}

function sumarDias(dia, cantidad) {
  return new Date(dia.getTime() + cantidad * 86_400_000)
}

function claveDia(dia) {
  return dia.toISOString().slice(0, 10)
}

const periodo = computed(() => {
  const dia = diaUtc(fecha.value)
  if (vista.value === 'mes') {
    const inicio = new Date(dia)
    inicio.setUTCDate(1)
    const siguiente = new Date(inicio)
    siguiente.setUTCMonth(siguiente.getUTCMonth() + 1)
    return { inicio, fin: sumarDias(siguiente, -1) }
  }
  if (vista.value === 'semana') {
    const inicio = sumarDias(dia, -((dia.getUTCDay() + 6) % 7))
    return { inicio, fin: sumarDias(inicio, 6) }
  }
  return { inicio: dia, fin: dia }
})

const encabezadoPeriodo = computed(() => {
  const { inicio, fin } = periodo.value
  if (vista.value === 'mes') return tituloMes.format(inicio)
  if (vista.value === 'dia') return etiquetaDia.format(inicio)
  return `${etiquetaDia.format(inicio)} – ${etiquetaDia.format(fin)}`
})

const perfilEnVista = computed(() => usuario.value?.admin
  ? profesionalSeleccionada.value : (usuario.value?.profesional_id ?? ''))
const profesionalEnVista = computed(() =>
  datos.value?.profesionales.find(persona => persona.id === perfilEnVista.value),
)
const tituloAgenda = computed(() => {
  if (!usuario.value?.admin || (perfilEnVista.value && perfilEnVista.value === usuario.value.profesional_id)) return 'Mi agenda'
  return profesionalEnVista.value ? `Agenda de ${profesionalEnVista.value.nombre}` : 'Agenda general'
})

async function cargarHorarioEnVista() {
  const perfil = perfilEnVista.value
  horarioHabitual.value = null
  if (modoDemo.value) {
    if (perfil) {
      horarioHabitual.value = {
        franjas: [1, 2, 3, 4, 5].map(dia_semana => ({
          dia_semana, hora_inicio: '09:00:00', hora_fin: '20:00:00', vigente_desde: '2026-01-01', vigente_hasta: '2026-12-31',
        })).concat([{ dia_semana: 6, hora_inicio: '09:00:00', hora_fin: '14:00:00', vigente_desde: '2026-01-01', vigente_hasta: '2026-12-31' }]),
        excepciones: [],
      }
    }
    return
  }
  if (sinConexion.value) {
    if (perfil === usuario.value?.profesional_id) horarioHabitual.value = copia.value?.horario ?? null
    return
  }
  if (!perfil) return
  try {
    const consulta = usuario.value.admin ? '?profesional=' + encodeURIComponent(perfil) : ''
    const contenido = await api('/api/admin/agenda/turnos/horario-habitual' + consulta)
    if (perfilEnVista.value === perfil) horarioHabitual.value = contenido.horario ?? null
  } catch {
    // La grilla sigue disponible cuando no se puede cargar el horario habitual.
  }
}

function cerrarMenuPerfil(devolverFoco = false) {
  if (!menuPerfil.value?.open) return
  menuPerfil.value.open = false
  if (devolverFoco) menuPerfil.value.querySelector('summary')?.focus()
}

function cerrarMenuFuera(evento) {
  if (!menuPerfil.value?.contains(evento.target)) cerrarMenuPerfil()
}

function elegirVistaAgenda(id) {
  profesionalSeleccionada.value = id
  cerrarMenuPerfil(true)
  cargarHorarioEnVista()
}

function esPropio(turno) {
  return turno.equipo.includes(usuario.value?.profesional_id)
}

const turnosVisibles = computed(() => {
  const bloqueos = (datos.value?.bloqueos ?? []).map(bloqueo => ({
    ...bloqueo,
    id: `bloqueo-${bloqueo.id}`,
    equipo: [bloqueo.profesional_id],
    bloqueado: true,
  }))
  const bloqueosEspacios = (datos.value?.bloqueos_espacios ?? []).map(bloqueo => ({
    ...bloqueo,
    id: `bloqueo-espacio-${bloqueo.id}`,
    bloqueoEspacioId: bloqueo.id,
    equipo: [],
    bloqueado: true,
    esBloqueoEspacio: true,
  }))
  const preparaciones = (datos.value?.preparaciones ?? []).map(item => {
    const tipoPrep = item.tipo === 'previa' ? 'previa' : 'posterior'
    return {
      ...item,
      id: `preparacion-${item.id}`,
      preparacionId: item.id,
      tipoPreparacion: tipoPrep,
      esPreparacion: true,
      equipo: datos.value?.turnos.find(turno => turno.id === item.turno_id)?.equipo ?? [],
      servicio: tipoPrep === 'previa' ? 'Preparación previa del espacio' : 'Preparación posterior del espacio',
    }
  })
  return [...(datos.value?.turnos ?? []), ...bloqueos, ...bloqueosEspacios, ...preparaciones]
    .filter(turno => !perfilEnVista.value || turno.esBloqueoEspacio || turno.equipo.includes(perfilEnVista.value))
    .filter(turno => !sinConexion.value || (calendario.format(new Date(turno.inicio)) <= claveDia(periodo.value.fin)
      && calendario.format(new Date(new Date(turno.fin).getTime() - 1)) >= claveDia(periodo.value.inicio)))
    .sort((a, b) => new Date(a.inicio) - new Date(b.inicio))
})

function horarioVisible(turno) {
  if (turno.todo_el_dia) return 'Todo el día'
  const fin = reloj.format(new Date(turno.fin))
  return `${reloj.format(new Date(turno.inicio))}–${turno.bloqueado && fin === '00:00' ? '24:00' : fin}`
}

function enlaceWhatsAppTurno(turno) {
  if (!turno?.cliente_telefono) return null
  return enlaceWhatsApp(turno.cliente_telefono, mensajeRecordatorioTurno(turno))
}

function turnosEnDia(dia) {
  return turnosVisibles.value.filter(turno =>
    calendario.format(new Date(turno.inicio)) <= dia &&
    calendario.format(new Date(new Date(turno.fin).getTime() - 1)) >= dia,
  )
}

const diasSemana = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']

function vigente(franja, fecha) {
  return franja.vigente_desde <= fecha && (!franja.vigente_hasta || franja.vigente_hasta >= fecha)
}

const franjasHabituales = computed(() => {
  const hoy = calendario.format(new Date())
  return (horarioHabitual.value?.franjas ?? []).filter(franja =>
    vigente(franja, hoy) && franja.vigente_desde !== franja.vigente_hasta,
  )
})

function minutosDeFranja(hora) {
  const [h, m, segundos = 0] = hora.split(':').map(Number)
  return h * 60 + m + segundos / 60
}

function franjasAtencion(clave, semana, turnos) {
  if (!perfilEnVista.value) return null
  if (turnos.some(turno => turno.bloqueado && !turno.esBloqueoEspacio && turno.todo_el_dia)) return []
  const horario = horarioHabitual.value
  if (!horario) return null

  const especiales = horario.excepciones.filter(item => item.tipo === 'especial' && item.fecha === clave)
  const vigentes = horario.franjas.filter(franja => vigente(franja, clave))
  const franjas = especiales.length ? especiales : vigentes.filter(franja => Number(franja.dia_semana) === semana)
  const tieneHorarioSemanal = vigentes.some(franja => franja.vigente_desde !== franja.vigente_hasta)
  if (!especiales.length && !horario.por_franjas && ((!tieneHorarioSemanal && !franjas.length) || turnos.some(turno => !turno.bloqueado))) {
    return null
  }
  return franjas.map(franja => ({ inicio: minutosDeFranja(franja.hora_inicio), fin: minutosDeFranja(franja.hora_fin) }))
}

const feriados = computed(() => new Set(datos.value?.feriados ?? []))
const feriadoSeleccionado = computed(() => feriados.value.has(fecha.value))

const dias = computed(() => {
  const { inicio, fin } = periodo.value
  const resultado = []
  for (let dia = inicio; dia <= fin; dia = sumarDias(dia, 1)) {
    const clave = claveDia(dia)
    const turnos = turnosEnDia(clave)
    const bloqueos = turnos.filter(turno => turno.bloqueado).length
    const preparaciones = turnos.filter(turno => turno.esPreparacion).length
    const feriado = feriados.value.has(clave)
    resultado.push({
      clave, numero: dia.getUTCDate(), nombre: nombreDia.format(dia), turnos, bloqueos, feriado,
      franjasAtencion: feriado ? [] : franjasAtencion(clave, dia.getUTCDay() || 7, turnos),
      citas: turnos.length - bloqueos - preparaciones, propios: turnos.filter(turno => !turno.bloqueado && !turno.esPreparacion && esPropio(turno)).length,
    })
  }
  return resultado
})
const turnosDia = computed(() => turnosEnDia(fecha.value))

const filtroJornada = ref('todos')

const conteoFiltros = computed(() => {
  const citas = turnosDia.value.filter(t => !t.bloqueado && !t.esPreparacion)
  return {
    todos: citas.length,
    por_atender: citas.filter(t => !t.asistencia || t.asistencia === 'programado').length,
    atendidos: citas.filter(t => t.asistencia === 'atendido').length,
    sena_pendiente: citas.filter(t => !t.sena_pagada).length,
    con_promocion: citas.filter(t => Boolean(t.promocion_nombre)).length,
  }
})

const turnosDiaVisibles = computed(() => {
  const todos = turnosDia.value
  if (filtroJornada.value === 'todos') return todos
  if (filtroJornada.value === 'por_atender') {
    return todos.filter(t => t.bloqueado || t.esPreparacion || !t.asistencia || t.asistencia === 'programado')
  }
  if (filtroJornada.value === 'atendidos') {
    return todos.filter(t => !t.bloqueado && !t.esPreparacion && t.asistencia === 'atendido')
  }
  if (filtroJornada.value === 'sena_pendiente') {
    return todos.filter(t => !t.bloqueado && !t.esPreparacion && !t.sena_pagada)
  }
  if (filtroJornada.value === 'con_promocion') {
    return todos.filter(t => !t.bloqueado && !t.esPreparacion && Boolean(t.promocion_nombre))
  }
  return todos
})

const estadoCabina = computed(() => {
  if (!turnosDia.value?.length) return null
  const ahora = Date.now()
  for (const turno of turnosDia.value) {
    if (turno.bloqueado || turno.esPreparacion) continue
    const tInicio = new Date(turno.inicio).getTime()
    const tFin = new Date(turno.fin).getTime()
    if (ahora >= tInicio && ahora < tFin) {
      const restantesMin = Math.max(1, Math.round((tFin - ahora) / 60000))
      return {
        tipo: 'en_curso',
        texto: `En sesión: ${turno.cliente} · ${turno.servicio}`,
        horario: `${reloj.format(new Date(turno.inicio))} a ${reloj.format(new Date(turno.fin))}`,
        detalle: `Quedan aprox. ${restantesMin} min`,
        turno,
      }
    }
  }
  const futuros = turnosDia.value
    .filter(t => !t.bloqueado && !t.esPreparacion && new Date(t.inicio).getTime() > ahora)
    .sort((a, b) => new Date(a.inicio).getTime() - new Date(b.inicio).getTime())
  if (futuros.length > 0) {
    const proximo = futuros[0]
    const minHastaInicio = Math.round((new Date(proximo.inicio).getTime() - ahora) / 60000)
    if (minHastaInicio <= 120) {
      return {
        tipo: 'proximo',
        texto: `Próximo turno: ${proximo.cliente} · ${proximo.servicio}`,
        horario: `${reloj.format(new Date(proximo.inicio))} hs`,
        detalle: minHastaInicio <= 1 ? 'Comienza en instantes' : `en ${minHastaInicio} min`,
        turno: proximo,
      }
    }
  }
  return null
})

const turnosValidosHoja = computed(() => turnosDia.value.filter(t => !t.bloqueado && !t.esPreparacion))
const senasPagadasHoja = computed(() => turnosValidosHoja.value.filter(t => t.sena_pagada).length)
const nombreProfesionalEnVista = computed(() => {
  if (!perfilEnVista.value) return 'Todas las profesionales'
  return datos.value?.profesionales.find(p => p.id === perfilEnVista.value)?.nombre ?? 'Mi agenda'
})
const fechaFormateadaHoja = computed(() => {
  const dt = diaUtc(fecha.value)
  const semana = new Intl.DateTimeFormat('es-AR', { weekday: 'long', timeZone: 'UTC' }).format(dt)
  const dia = new Intl.DateTimeFormat('es-AR', { day: 'numeric', timeZone: 'UTC' }).format(dt)
  const mesAno = new Intl.DateTimeFormat('es-AR', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(dt)
  return {
    semana: semana.charAt(0).toUpperCase() + semana.slice(1),
    dia,
    mesAno: mesAno.charAt(0).toUpperCase() + mesAno.slice(1),
  }
})

function alternarFeriado() {
  const dia = fecha.value
  const activo = !feriadoSeleccionado.value
  if (modoDemo.value) {
    if (activo) {
      if (!datos.value.feriados.includes(dia)) datos.value.feriados.push(dia)
    } else {
      datos.value.feriados = datos.value.feriados.filter(f => f !== dia)
    }
    aviso.value = activo ? 'Feriado marcado para todo el centro (modo demo).' : 'Feriado quitado del calendario (modo demo).'
    return
  }
  return ejecutar(async () => {
    await api(`/api/admin/agenda/feriados/${dia}`, 'PUT', { activo })
    await cargarDia()
    aviso.value = activo ? 'Feriado marcado para todo el centro.' : 'Feriado quitado del calendario.'
  })
}
const resumen = computed(() => {
  const items = turnosVisibles.value
  return [
    { nombre: 'Turnos', total: items.filter(item => !item.bloqueado && !item.esPreparacion).length },
    { nombre: 'Horarios no disponibles', total: items.filter(item => item.bloqueado).length },
    { nombre: 'Preparaciones', total: items.filter(item => item.esPreparacion).length },
  ]
})
const identidad = computed(() =>
  datos.value?.profesionales.find(persona => persona.id === usuario.value?.profesional_id)?.nombre
    ?? usuario.value?.email ?? '',
)

async function verEnAgenda(dia, id) {
  fecha.value = dia
  await nextTick()
  const fila = document.getElementById('agenda-fila-' + id)
  fila?.focus({ preventScroll: true })
  fila?.scrollIntoView({ block: 'nearest' })
}

const offsetMes = computed(() => (periodo.value.inicio.getUTCDay() + 6) % 7)

function cambiarFecha(nuevaFecha) {
  if (!nuevaFecha) return
  fecha.value = nuevaFecha
  return ejecutar(cargarDia)
}

function cambiarVista(nuevaVista) {
  if (nuevaVista === vista.value) return
  vista.value = nuevaVista
  return ejecutar(cargarDia)
}

function navegar(direccion) {
  if (vista.value === 'mes') {
    const inicio = new Date(periodo.value.inicio)
    inicio.setUTCMonth(inicio.getUTCMonth() + direccion)
    return cambiarFecha(claveDia(inicio))
  }
  return cambiarFecha(claveDia(sumarDias(diaUtc(fecha.value), direccion * (vista.value === 'semana' ? 7 : 1))))
}
const csrf = ref('')
const usuario = ref(null)
const editando = ref(null)
const fechaTurno = ref('')
const bandeja = ref({ contactos: [], mensajes: [] })
const destinatario = ref('')
const texto = ref('')
const ocupado = ref(false)
const error = ref('')
const aviso = ref('')
const cliente = ref('')
const clienteVinculado = ref(null)
const fichasCoincidentes = ref(null)
const nuevaFichaTurno = ref(null)

function buscarFichaParaTurno() {
  if (modoDemo.value) {
    const term = cliente.value.trim().toLowerCase()
    const fichas = [
      { id: 'demo-c-1', nombre: 'Camila Morales', telefono: '+5492615112233' },
      { id: 'demo-c-2', nombre: 'Valentina Castro', telefono: '+5492615779911' },
      { id: 'demo-c-3', nombre: 'Martín Benítez', telefono: '+5492616224455' },
      { id: 'demo-c-4', nombre: 'Sofía Rossi', telefono: '+5492614338899' },
      { id: 'demo-c-5', nombre: 'Lucas Gómez', telefono: '+5492617441122' },
    ]
    fichasCoincidentes.value = term ? fichas.filter(f => f.nombre.toLowerCase().includes(term)) : []
    return
  }
  return ejecutar(async () => {
    fichasCoincidentes.value = await api('/api/admin/agenda/clientes/buscar', 'POST', { nombre: cliente.value })
  })
}

function seleccionarFichaParaTurno(ficha) {
  clienteVinculado.value = ficha.id
  cliente.value = ficha.nombre
  fichasCoincidentes.value = null
}

const servicio = ref('')
const promocionModo = ref('')
const promocionPersonalizada = ref('')
const hora = ref('')
const duracion = ref('')
const senaPagada = ref(false)
const senaImporte = ref('')
function importeVisible(centavos) {
  if (centavos == null) return ''
  const valor = String(centavos).padStart(3, '0')
  return `${valor.slice(0, -2)}.${valor.slice(-2)}`
}
function importeEnCentavos(valor) {
  if (!valor.trim()) return null
  const partes = valor.trim().replace(',', '.').match(/^(\d+)(?:\.(\d{1,2}))?$/)
  if (!partes) throw new Error('Ingresá un importe válido con hasta dos decimales.')
  const centavos = (partes[1] + (partes[2] ?? '').padEnd(2, '0')).replace(/^0+(?=\d)/, '')
  if (centavos.length > 18) throw new Error('El importe de la seña es demasiado grande.')
  return centavos
}
const espacio = ref('')
const equipo = ref([])
const espacioElegido = computed(() => datos.value?.espacios.find(item => item.id === espacio.value))
const varias = ref(false)
const preparacionPrevia = computed(() => {
  const ajustes = datos.value?.preparacion
  if (!ajustes || ajustes.modo === 'predeterminado') return 0
  if (ajustes.modo === 'general') return Number(ajustes.minutos_previos ?? 0)
  return Number(ajustes.servicios_previos?.[servicio.value] ?? ajustes.minutos_previos ?? 0)
})
const preparacionPosterior = computed(() => {
  const ajustes = datos.value?.preparacion
  if (!ajustes || ajustes.modo === 'predeterminado') return 0
  if (ajustes.modo === 'general') return Number(ajustes.minutos ?? 0)
  return Number(ajustes.servicios?.[servicio.value] ?? ajustes.minutos ?? 0)
})
const servicioElegido = computed(() => datos.value?.servicios.find(item => item.id === servicio.value))
const perfilUsuarioActual = computed(() => {
  const id = usuario.value?.profesional_id
  if (!id) return null
  return datos.value?.profesionales.find(persona => persona.id === id) ?? null
})
const serviciosParaTurno = computed(() => {
  const todos = datos.value?.servicios ?? []
  const actualEditado = editando.value?.servicio_id ?? altaEnRevision.value?.turno?.servicio
  const vigentes = todos.filter(item => item.vigente !== false || (actualEditado && item.id === actualEditado))
  if (usuario.value?.admin) return vigentes
  const permitidos = perfilUsuarioActual.value?.servicios_ids ?? []
  if (!permitidos.length) return vigentes
  return vigentes.filter(item => permitidos.includes(item.id) || (actualEditado && item.id === actualEditado))
})
const promocionesParaTurno = computed(() => {
  const todas = datos.value?.promociones ?? []
  const actualId = editando.value?.promocion_id != null
    ? String(editando.value.promocion_id)
    : (altaEnRevision.value?.turno?.promocion_id != null ? String(altaEnRevision.value.turno.promocion_id) : null)
  const filtradas = todas.filter(item => item.vigente !== false || (actualId !== null && String(item.id) === actualId))
  if (actualId !== null && !filtradas.some(item => String(item.id) === actualId) && editando.value?.promocion_nombre) {
    return [
      { id: actualId, nombre: editando.value.promocion_nombre, visible: false, vigente: false },
      ...filtradas,
    ]
  }
  return filtradas
})
function construirPromocionPayload() {
  if (!promocionModo.value) {
    return { promocion_id: null, promocion_nombre: null }
  }
  if (promocionModo.value === '__otra__') {
    const detalle = promocionPersonalizada.value.trim()
    if (!detalle) throw new Error('Ingresá el detalle de la promoción del momento.')
    return { promocion_id: null, promocion_nombre: detalle }
  }
  const encontrada = promocionesParaTurno.value.find(item => String(item.id) === promocionModo.value)
  return {
    promocion_id: promocionModo.value,
    promocion_nombre: encontrada?.nombre ?? null,
  }
}
const profesionalesCompatibles = computed(() => {
  const todas = datos.value?.profesionales ?? []
  if (!servicio.value) return todas
  return todas.filter(persona => !persona.servicios_ids?.length || persona.servicios_ids.includes(servicio.value))
})
const espaciosCompatibles = computed(() => {
  const todos = datos.value?.espacios ?? []
  const permitidos = servicioElegido.value?.espacios_ids
  if (!permitidos?.length) return todos
  return todos.filter(item => permitidos.includes(item.id))
})
const serviciosCompatiblesDisponibilidad = computed(() => {
  const todos = (datos.value?.servicios ?? []).filter(item => item.vigente !== false)
  const profId = usuario.value?.admin ? profesionalDisponibilidad.value : usuario.value?.profesional_id
  if (!profId) return todos
  const perfil = datos.value?.profesionales.find(persona => persona.id === profId)
  const permitidos = perfil?.servicios_ids ?? []
  if (!permitidos.length) return todos
  return todos.filter(item => permitidos.includes(item.id))
})
watch([servicio, espaciosCompatibles], () => {
  const disponibles = espaciosCompatibles.value
  if (!disponibles.length) {
    espacio.value = ''
    return
  }
  if (!disponibles.some(item => item.id === espacio.value)) {
    espacio.value = disponibles[0].id
  }
})
watch([servicio, profesionalesCompatibles], () => {
  const validos = new Set(profesionalesCompatibles.value.map(persona => persona.id))
  const filtrado = equipo.value.filter(id => validos.has(id))
  if (filtrado.length !== equipo.value.length) {
    equipo.value = filtrado
  }
})
watch([profesionalDisponibilidad, serviciosCompatiblesDisponibilidad], () => {
  if (!servicioDisponibilidad.value) return
  if (!serviciosCompatiblesDisponibilidad.value.some(item => item.id === servicioDisponibilidad.value)) {
    servicioDisponibilidad.value = ''
    disponibilidad.value = null
  }
})
function servicioCompleto(item) {
  const ajustes = datos.value?.preparacion
  return item.duracion_minima != null && item.profesionales_requeridos != null && ajustes != null
}

async function api(ruta, method = 'GET', cuerpo) {
  if (sinConexion.value) throw new Error('Esta acción requiere conexión.')
  let respuesta
  try {
    respuesta = await fetch(ruta, {
      method,
      cache: 'no-store',
      headers: method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-Zenli-CSRF': csrf.value },
      body: cuerpo === undefined ? undefined : JSON.stringify(cuerpo),
    })
  } catch {
    throw Object.assign(new Error('No se pudo conectar con la agenda.'), { red: true })
  }
  if (respuesta.status === 401) {
    await borrarCopia().catch(() => {})
    window.location.replace('/admin')
  }
  const contenido = await respuesta.json().catch(() => null)
  if (!respuesta.ok || !contenido) {
    throw Object.assign(new Error(contenido?.error || 'No se pudo completar la operación.'), { estado: respuesta.status })
  }
  return contenido
}

function rutaAgenda(desde, hasta) {
  return `/api/admin/agenda?fecha=${desde}&hasta=${hasta}`
}

const periodoSinCopia = computed(() => sinConexion.value && copia.value
  && (claveDia(periodo.value.inicio) < copia.value.desde || claveDia(periodo.value.fin) > copia.value.hasta))
const rangoCopia = computed(() => copia.value
  ? `${copia.value.desde} al ${copia.value.hasta}`
  : '')

const ocupacionesDelDia = computed(() => {
  const muestra = copia.value
  const dia = fecha.value
  if (!muestra?.agenda.ocupaciones_espacios || dia < muestra.desde || dia > muestra.hasta) return null
  const espacios = new Map(muestra.agenda.espacios.map(espacio => [espacio.id, { ...espacio, tramos: [] }]))
  for (const tramo of muestra.agenda.ocupaciones_espacios) {
    const inicio = new Date(tramo.inicio)
    const fin = new Date(tramo.fin)
    const primerDia = calendario.format(inicio)
    const ultimoDia = calendario.format(new Date(fin.getTime() - 1))
    if (primerDia > dia || ultimoDia < dia) continue
    const desde = primerDia === dia ? reloj.format(inicio) : '00:00'
    const hasta = calendario.format(fin) === dia ? reloj.format(fin) : '24:00'
    espacios.get(tramo.espacio_id)?.tramos.push(`${desde}–${hasta}`)
  }
  return [...espacios.values()].filter(espacio => espacio.tramos.length)
})

// Comparamos horas de calendario de Mendoza. El campo del formulario es una hora local.
function instanteLocal(instante) {
  return Date.parse(`${calendario.format(instante)}T${reloj.format(instante)}Z`)
    + instante.getUTCSeconds() * 1000 + instante.getUTCMilliseconds()
}

const conflictoEspacioSinConexion = computed(() => {
  if (!sinConexion.value || !espacio.value || !fechaTurno.value || !hora.value) return false
  const inicio = Date.parse(`${fechaTurno.value}T${hora.value}Z`)
  const minutos = Number(duracion.value)
  if (!Number.isFinite(inicio) || !(minutos > 0)) return false
  const inicioEspacio = inicio - (Number(preparacionPrevia.value) || 0) * 60_000
  const finEspacio = inicio + (minutos + (Number(preparacionPosterior.value) || 0)) * 60_000
  return copia.value?.agenda.ocupaciones_espacios?.some(tramo =>
    tramo.espacio_id === espacio.value && instanteLocal(new Date(tramo.inicio)) < finEspacio
      && instanteLocal(new Date(tramo.fin)) > inicioEspacio,
  ) ?? false
})

function confirmarBorradoCopia() {
  error.value = ''
  confirmandoBorrado.value = true
  dialogoBorrarCopia.value.showModal()
}

function quitarCopiaVisible() {
  ++generacionCopia
  copia.value = null
  if (sinConexion.value) {
    dialogo.value?.close()
    datos.value = null
    horarioHabitual.value = null
  }
  estadoCopia.value = 'Se borró la copia de la agenda. Los turnos pendientes siguen guardados.'
}

function borrarCacheAgenda() {
  return ejecutar(async () => {
    const cuenta = usuario.value.id
    await borrarCopiaDeCuenta(cuenta)
    quitarCopiaVisible()
    canalSesion?.postMessage({ tipo: 'copia-borrada', cuenta })
    dialogoBorrarCopia.value.close()
  })
}

async function prepararCopia() {
  const cuenta = usuario.value
  const generacion = generacionCopia
  const hoy = diaUtc(calendario.format(new Date()))
  const lunes = sumarDias(hoy, -((hoy.getUTCDay() + 6) % 7))
  const desde = claveDia(lunes)
  const hasta = claveDia(sumarDias(lunes, 30))
  try {
    const agenda = await api(rutaAgenda(desde, hasta) + '&ocupacion_espacios=1')
    const horario = cuenta.profesional_id
      ? (await api('/api/admin/agenda/turnos/horario-habitual')).horario
      : null
    agenda.turnos = agenda.turnos.map(({ sena_importe_centavos, sena_pagada, cliente_id, ...turno }) => ({
      ...turno,
      cliente: turno.cliente.trim().split(/\s+/).map(nombre => nombre[0] + '.').join(' '),
      editable: false,
    }))
    agenda.preparaciones = agenda.preparaciones.map(item => ({ ...item, editable: false }))
    if (usuario.value !== cuenta || sinConexion.value || generacion !== generacionCopia) return
    const instante = Date.now()
    const muestra = { usuario: { id: cuenta.id, admin: cuenta.admin, profesional_id: cuenta.profesional_id },
      agenda, horario, desde, hasta, instante, vence: instante + 60 * 60 * 1000 }
    await guardarCopia(muestra)
    if (usuario.value !== cuenta || sinConexion.value || generacion !== generacionCopia) return
    copia.value = muestra
    estadoCopia.value = ''
  } catch (fallo) {
    if (fallo.red) await mostrarCopia()
    else estadoCopia.value = 'No se pudo actualizar la copia para usar sin conexión.'
  }
}

async function mostrarCopia() {
  sinConexion.value = true
  clavesAccesoAgenda.value?.cerrar()
  nuevaFichaTurno.value?.cerrar()
  clienteVinculado.value = null
  fichasCoincidentes.value = null
  if (editando.value) {
    dialogo.value?.close()
    limpiarTurno()
  }
  for (const modal of [dialogoDisponibilidad, dialogoBloqueo, dialogoMensaje, dialogoPreparacion, dialogoBusqueda, dialogoAsistencia, dialogoHojaDia, dialogoRecordatorio, dialogoHistorialRapido]) modal.value?.close()
  clearTimeout(vencimientoCopia)
  datos.value = null
  const muestra = await leerCopia().catch(() => null)
  if (!muestra || muestra.vence <= Date.now() || (usuario.value && muestra.usuario.id !== usuario.value.id)) {
    if (muestra?.vence <= Date.now()) await borrarCopia().catch(() => {})
    copia.value = null
    usuario.value = null
    altas.value = []
    estadoCopia.value = 'Conectate e iniciá sesión para descargar una copia de la agenda.'
    return
  }
  copia.value = muestra
  usuario.value = muestra.usuario
  altas.value = await leerAltas(muestra.usuario.id).catch(() => [])
  actualizarSeccion()
  estadoCopia.value = ''
  await cargarDia()
  await cargarHorarioEnVista()
  vencimientoCopia = setTimeout(mostrarCopia, muestra.vence - Date.now())
}

async function sincronizarAltas() {
  altas.value = await leerAltas(usuario.value.id).catch(() => [])
  let sincronizadas = 0
  for (const alta of altas.value) {
    if (alta.error) continue
    try {
      await api('/api/admin/agenda/turnos', 'POST', { ...alta.turno, operacion: alta.id })
    } catch (fallo) {
      if (fallo.red) throw fallo
      if (![400, 403, 409, 422].includes(fallo.estado)) throw fallo
      await guardarAlta({ ...alta, error: fallo.message })
      continue
    }
    await borrarAlta(alta.id)
    sincronizadas++
  }
  altas.value = await leerAltas(usuario.value.id).catch(() => [])
  if (sincronizadas) aviso.value = sincronizadas === 1 ? 'Se sincronizó un turno.' : `Se sincronizaron ${sincronizadas} turnos.`
}

async function cargarEnLinea() {
  sinConexion.value = false
  clearTimeout(vencimientoCopia)
  try {
    const sesion = await api('/api/admin/sesion')
    if (!sesion.usuario) {
      await borrarCopia().catch(() => {})
      window.location.replace('/admin')
      return
    }
    const anterior = await leerCopia().catch(() => null)
    if (anterior && (anterior.usuario.id !== sesion.usuario.id || anterior.usuario.admin !== sesion.usuario.admin
        || anterior.usuario.profesional_id !== sesion.usuario.profesional_id)) {
      await borrarCopia()
      copia.value = null
      datos.value = null
    }
    usuario.value = sesion.usuario
    csrf.value = sesion.csrf
    actualizarSeccion()
    await sincronizarAltas()
    await Promise.all([cargarDia(), cargarHorarioEnVista(), api('/api/admin/agenda/mensajes').then(contenido => { bandeja.value = contenido })])
    await prepararCopia()
    const params = new URLSearchParams(window.location.search)
    if (params.get('demo') === '1' || window.location.hash === '#demo') {
      activarDemo()
    }
  } catch (fallo) {
    if (!fallo.red) throw fallo
    await mostrarCopia()
  }
}

function reconectar() {
  if (ocupado.value) {
    reconexionSolicitada = true
    return
  }
  return ejecutar(cargarEnLinea)
}

function desconectar() {
  if (!ocupado.value) return ejecutar(mostrarCopia)
}

function alVolver() {
  if (navigator.onLine && (sinConexion.value || altas.value.some(alta => !alta.error))) return reconectar()
  if (sinConexion.value && copia.value?.vence <= Date.now()) return desconectar()
}

async function descartarAlta(alta) {
  if (!window.confirm('¿Descartar este turno pendiente del dispositivo?')) return
  await ejecutar(async () => {
    await borrarAlta(alta.id)
    altas.value = await leerAltas(usuario.value.id)
  })
}

function revisarAlta(alta) {
  const item = alta.turno
  limpiarTurno()
  altaEnRevision.value = alta
  const [dia, horario] = item.inicio.split('T')
  fechaTurno.value = dia
  hora.value = horario
  cliente.value = item.cliente
  servicio.value = item.servicio
  duracion.value = item.duracion
  espacio.value = item.espacio
  equipo.value = [...item.profesionales]
  varias.value = equipo.value.length > 1
  senaPagada.value = item.sena_pagada
  senaImporte.value = importeVisible(item.sena_importe_centavos)
  if (item.promocion_id != null && String(item.promocion_id) !== '') {
    promocionModo.value = String(item.promocion_id)
    promocionPersonalizada.value = ''
  } else if (item.promocion_nombre) {
    promocionModo.value = '__otra__'
    promocionPersonalizada.value = item.promocion_nombre
  } else {
    promocionModo.value = ''
    promocionPersonalizada.value = ''
  }
  abrirModal()
}

async function ejecutar(accion) {
  if (ocupado.value) return
  ocupado.value = true
  error.value = ''
  aviso.value = ''
  try {
    await accion()
  } catch (fallo) {
    if (fallo.red) await mostrarCopia()
    else error.value = fallo.message
  } finally {
    ocupado.value = false
    if (reconexionSolicitada) {
      reconexionSolicitada = false
      if (navigator.onLine) void reconectar()
    } else if (!navigator.onLine && !sinConexion.value) void desconectar()
  }
}

async function cargarDia() {
  if (modoDemo.value) {
    cargarDiaDemo()
    return
  }
  const { inicio, fin } = periodo.value
  if (sinConexion.value) {
    datos.value = copia.value?.agenda ?? null
  } else {
    datos.value = await api(rutaAgenda(claveDia(inicio), claveDia(fin)))
  }
  if (!datos.value) return
  if (datos.value.espacios.length === 1) espacio.value = datos.value.espacios[0].id
  if (serviciosParaTurno.value.length === 1) servicio.value = serviciosParaTurno.value[0].id
  else if (!editando.value && servicio.value && !serviciosParaTurno.value.some(item => item.id === servicio.value)) servicio.value = ''
  if (!usuario.value.admin && !editando.value) equipo.value = [usuario.value.profesional_id]
}

function cambiarEquipo() {
  equipo.value = equipo.value.slice(0, 1)
}

function abrirModal() {
  dialogo.value.showModal()
  modalAbierto.value = true
}

function abrirDisponibilidad() {
  fechaDisponibilidad.value = fecha.value
  profesionalDisponibilidad.value = perfilEnVista.value || usuario.value.profesional_id || ''
  servicioDisponibilidad.value = ''
  disponibilidad.value = null
  error.value = ''
  dialogoDisponibilidad.value.showModal()
  disponibilidadAbierta.value = true
  if (profesionalDisponibilidad.value) consultarDisponibilidad()
}

function consultarDisponibilidad() {
  disponibilidad.value = null
  if (modoDemo.value) {
    const profId = usuario.value?.admin ? profesionalDisponibilidad.value : usuario.value?.profesional_id
    const perfil = datos.value?.profesionales.find(persona => persona.id === profId)
    const serv = datos.value?.servicios.find(item => item.id === servicioDisponibilidad.value)
    const habilitada = !serv || !perfil?.servicios_ids?.length || perfil.servicios_ids.includes(serv.id)
    const permitidos = serv?.espacios_ids ?? []
    const espaciosDemo = habilitada
      ? (datos.value?.espacios ?? []).filter(item => !permitidos.length || permitidos.includes(item.id))
      : []
    const huecos = [
      { inicio: `${fechaDisponibilidad.value}T12:00:00-03:00`, fin: `${fechaDisponibilidad.value}T13:00:00-03:00` },
      { inicio: `${fechaDisponibilidad.value}T16:30:00-03:00`, fin: `${fechaDisponibilidad.value}T17:00:00-03:00` },
    ]
    disponibilidad.value = {
      hay_franjas: true,
      jornada_manual: false,
      habilitada_para_servicio: habilitada,
      espacios: espaciosDemo.map(item => ({ id: item.id, nombre: item.nombre, huecos })),
    }
    return
  }
  return ejecutar(async () => {
    const filtros = new URLSearchParams({ fecha: fechaDisponibilidad.value })
    if (usuario.value.admin) filtros.set('profesional', profesionalDisponibilidad.value)
    if (servicioDisponibilidad.value) filtros.set('servicio', servicioDisponibilidad.value)
    disponibilidad.value = await api(`/api/admin/agenda/turnos/disponibilidad?${filtros}`)
  })
}

function horaHueco(fin) {
  const instante = new Date(fin)
  return calendario.format(instante) > fechaDisponibilidad.value ? '24:00' : reloj.format(instante)
}

function sumarMinutosHora(horaTexto, minutos) {
  const match = (horaTexto || '').match(/^(\d{2}):(\d{2})/)
  if (!match) return ''
  const total = Number(match[1]) * 60 + Number(match[2]) + minutos
  if (total >= 24 * 60) return '24:00'
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`
}

function abrirNuevoBloqueo(opciones = {}) {
  const inicio = typeof opciones?.hora_inicio === 'string' ? opciones.hora_inicio : ''
  const fin = typeof opciones?.hora_fin === 'string'
    ? opciones.hora_fin
    : (inicio ? sumarMinutosHora(inicio, 60) : '')
  bloqueoNuevo.value = {
    profesional: perfilEnVista.value || usuario.value.profesional_id || (datos.value.profesionales.length === 1 ? datos.value.profesionales[0].id : ''),
    fecha: typeof opciones?.fecha === 'string' && opciones.fecha ? opciones.fecha : fecha.value,
    todo_el_dia: false,
    hora_inicio: inicio,
    hora_fin: fin,
  }
  error.value = ''
  dialogoBloqueo.value.showModal()
  modoBloqueo.value = true
}

function guardarBloqueo() {
  if (modoDemo.value) {
    const { profesional, ...bloqueo } = bloqueoNuevo.value
    const profObj = datos.value?.profesionales.find(p => p.id === profesional)
    const inicioInstante = bloqueo.todo_el_dia ? `${bloqueo.fecha}T00:00:00-03:00` : `${bloqueo.fecha}T${bloqueo.hora_inicio}:00-03:00`
    const diaSiguiente = claveDia(sumarDias(diaUtc(bloqueo.fecha), 1))
    const finInstante = bloqueo.todo_el_dia || bloqueo.hora_fin.startsWith('24:')
      ? `${diaSiguiente}T00:00:00-03:00`
      : `${bloqueo.fecha}T${bloqueo.hora_fin}:00-03:00`
    if (!datos.value.bloqueos) datos.value.bloqueos = []
    datos.value.bloqueos.push({
      id: `demo-bloqueo-${Date.now()}`,
      profesional_id: profesional,
      profesionales: profObj?.nombre || 'Profesional',
      inicio: inicioInstante,
      fin: finInstante,
      todo_el_dia: bloqueo.todo_el_dia,
    })
    fecha.value = bloqueo.fecha
    dialogoBloqueo.value.close()
    aviso.value = 'Horario no disponible guardado (modo demo).'
    return
  }
  return ejecutar(async () => {
    const { profesional, ...bloqueo } = bloqueoNuevo.value
    await api(`/api/admin/agenda/profesionales/${profesional}/bloqueos`, 'POST', bloqueo)
    fecha.value = bloqueo.fecha
    dialogoBloqueo.value.close()
    await cargarDia()
    aviso.value = 'Horario no disponible guardado.'
  })
}

function abrirNuevoTurno(opciones = {}) {
  limpiarTurno()
  fechaTurno.value = typeof opciones?.fecha === 'string' && opciones.fecha ? opciones.fecha : fecha.value
  if (typeof opciones?.hora === 'string' && opciones.hora) hora.value = opciones.hora
  abrirModal()
}

function abrirDesdeFranja(dia, horaInicio) {
  fecha.value = dia
  abrirNuevoTurno({ fecha: dia, hora: horaInicio })
}

function cambiarABloqueoDesdeTurno() {
  const dia = fechaTurno.value || fecha.value
  const horaInicio = hora.value
  dialogo.value?.close()
  abrirNuevoBloqueo({ fecha: dia, hora_inicio: horaInicio })
}

function cambiarATurnoDesdeBloqueo() {
  const dia = bloqueoNuevo.value.fecha || fecha.value
  const horaInicio = bloqueoNuevo.value.todo_el_dia ? '' : bloqueoNuevo.value.hora_inicio
  dialogoBloqueo.value?.close()
  abrirNuevoTurno({ fecha: dia, hora: horaInicio })
}

function editarTurno(turno) {
  editando.value = turno
  const inicio = new Date(turno.inicio)
  fechaTurno.value = calendario.format(inicio)
  hora.value = reloj.format(inicio)
  cliente.value = turno.cliente
  clienteVinculado.value = turno.cliente_id ?? null
  fichasCoincidentes.value = null
  servicio.value = turno.servicio_id ?? ''
  duracion.value = Number(turno.duracion)
  senaPagada.value = turno.sena_pagada
  senaImporte.value = importeVisible(turno.sena_importe_centavos)
  if (turno.promocion_id != null && String(turno.promocion_id) !== '') {
    promocionModo.value = String(turno.promocion_id)
    promocionPersonalizada.value = ''
  } else if (turno.promocion_nombre) {
    promocionModo.value = '__otra__'
    promocionPersonalizada.value = turno.promocion_nombre
  } else {
    promocionModo.value = ''
    promocionPersonalizada.value = ''
  }
  espacio.value = turno.espacio_id
  equipo.value = [...turno.equipo]
  varias.value = equipo.value.length > 1
  abrirModal()
}

function limpiarTurno() {
  editando.value = null
  altaEnRevision.value = null
  cliente.value = ''
  clienteVinculado.value = null
  fichasCoincidentes.value = null
  promocionModo.value = ''
  promocionPersonalizada.value = ''
  hora.value = ''
  duracion.value = 60
  senaPagada.value = false
  senaImporte.value = ''
  varias.value = false
  if (servicio.value && !serviciosParaTurno.value.some(item => item.id === servicio.value)) {
    servicio.value = serviciosParaTurno.value.length === 1 ? serviciosParaTurno.value[0].id : ''
  }
  const perfil = perfilEnVista.value || usuario.value?.profesional_id || (profesionalesCompatibles.value.length === 1 ? profesionalesCompatibles.value[0].id : '')
  equipo.value = perfil && profesionalesCompatibles.value.some(persona => persona.id === perfil) ? [perfil] : []
  espacio.value = espaciosCompatibles.value[0]?.id ?? ''
}

function guardarTurno() {
  if (modoDemo.value) {
    let promoDemo
    try {
      promoDemo = construirPromocionPayload()
    } catch (fallo) {
      error.value = fallo.message
      return
    }
    const anterior = editando.value
    const id = anterior?.id || `demo-nuevo-${Date.now()}`
    const servObj = datos.value?.servicios.find(s => s.id === servicio.value)
    const espObj = datos.value?.espacios.find(e => e.id === espacio.value)
    const profNombres = equipo.value.map(pId => datos.value?.profesionales.find(p => p.id === pId)?.nombre || '').filter(Boolean).join(', ')
    const duracionMin = Number(duracion.value) || 60
    const inicioInstante = `${fechaTurno.value}T${hora.value}:00-03:00`
    const finInstante = new Date(new Date(inicioInstante).getTime() + duracionMin * 60000).toISOString()

    const turnoGuardado = {
      id,
      cliente: cliente.value.trim() || 'Cliente Demo',
      cliente_id: clienteVinculado.value || `demo-c-${id}`,
      cliente_telefono: '+5492615000000',
      cliente_no_contactar: false,
      cliente_observacion: 'Turno cargado durante sesión de demostración.',
      cliente_ultima_visita: 'Primera visita registrada',
      servicio: servObj?.nombre || 'Servicio',
      servicio_id: servicio.value,
      promocion_id: promoDemo.promocion_id,
      promocion_nombre: promoDemo.promocion_nombre,
      espacio: espObj?.nombre || 'Sala principal',
      espacio_id: espacio.value,
      equipo: [...equipo.value],
      profesionales: profNombres,
      profesionales_requeridos: equipo.value.length,
      inicio: inicioInstante,
      fin: finInstante,
      duracion: duracionMin,
      asistencia: anterior?.asistencia || 'programado',
      sena_pagada: senaPagada.value,
      sena_importe_centavos: importeEnCentavos(senaImporte.value),
      editable: true,
      revision: (anterior?.revision || 1) + 1,
    }

    if (anterior) {
      const idx = datos.value.turnos.findIndex(t => t.id === anterior.id)
      if (idx !== -1) datos.value.turnos[idx] = turnoGuardado
    } else {
      datos.value.turnos.push(turnoGuardado)
      const inicioMs = new Date(inicioInstante).getTime()
      const finMs = new Date(finInstante).getTime()
      if (preparacionPrevia.value > 0) {
        datos.value.preparaciones.push({
          id: `demo-prep-prev-${Date.now()}`,
          tipo: 'previa',
          turno_id: id,
          espacio_id: espacio.value,
          espacio: espObj?.nombre || 'Sala principal',
          inicio: new Date(inicioMs - preparacionPrevia.value * 60000).toISOString(),
          fin: new Date(inicioMs).toISOString(),
          revision: 1,
          editable: true,
        })
      }
      if (preparacionPosterior.value > 0) {
        datos.value.preparaciones.push({
          id: `demo-prep-post-${Date.now()}`,
          tipo: 'posterior',
          turno_id: id,
          espacio_id: espacio.value,
          espacio: espObj?.nombre || 'Sala principal',
          inicio: new Date(finMs).toISOString(),
          fin: new Date(finMs + preparacionPosterior.value * 60000).toISOString(),
          revision: 1,
          editable: true,
        })
      }
    }

    fecha.value = fechaTurno.value
    dialogo.value.close()
    limpiarTurno()
    aviso.value = anterior ? 'Turno demo actualizado.' : 'Turno demo guardado en memoria.'
    return
  }
  return ejecutar(async () => {
    const anterior = editando.value
    const promoPayload = construirPromocionPayload()
    const turno = {
      cliente: cliente.value.trim(),
      ...(!sinConexion.value && (clienteVinculado.value || anterior?.cliente_id) ? { cliente_id: clienteVinculado.value } : {}),
      servicio: servicio.value,
      espacio: espacio.value,
      profesionales: [...equipo.value],
      inicio: `${fechaTurno.value}T${hora.value}`,
      duracion: duracion.value,
      sena_pagada: senaPagada.value,
      sena_importe_centavos: importeEnCentavos(senaImporte.value),
      promocion_id: promoPayload.promocion_id,
      promocion_nombre: promoPayload.promocion_id ? null : promoPayload.promocion_nombre,
    }
    const revisada = altaEnRevision.value
    const dia = fechaTurno.value
    const pendiente = sinConexion.value
    if (anterior) {
      await api(`/api/admin/agenda/turnos/${anterior.id}`, 'PUT', { ...turno, revision: Number(anterior.revision) })
    } else if (pendiente || revisada) {
      if (pendiente && (!copia.value || copia.value.vence <= Date.now())) {
        throw new Error('La copia venció. Volvé a conectarte antes de cargar turnos.')
      }
      if (!turno.cliente) throw new Error('Ingresá un nombre para el turno.')
      if (turno.inicio <= `${calendario.format(new Date())}T${reloj.format(new Date())}`) throw new Error('Elegí un horario futuro.')
      const { sena_pagada, sena_importe_centavos, ...borrador } = turno
      await guardarAlta({
        id: revisada?.id ?? crypto.randomUUID(), cuenta: usuario.value.id,
        creada: revisada?.creada ?? Date.now(), turno: borrador,
      })
      altas.value = await leerAltas(usuario.value.id)
      if (!pendiente) await sincronizarAltas()
    } else {
      await api('/api/admin/agenda/turnos', 'POST', turno)
    }
    fecha.value = dia
    dialogo.value.close()
    limpiarTurno()
    if (pendiente) {
      aviso.value = 'Turno pendiente de sincronizar.'
      return
    }
    await cargarDia()
    await prepararCopia()
    if (!revisada) aviso.value = anterior ? 'Turno actualizado.' : 'Turno guardado.'

  })
}

function cancelarTurno(turno) {
  if (!window.confirm('¿Cancelar este turno y liberar sus horarios?')) return
  if (modoDemo.value) {
    if (datos.value?.turnos) {
      datos.value.turnos = datos.value.turnos.filter(t => t.id !== turno.id)
    }
    if (datos.value?.preparaciones) {
      datos.value.preparaciones = datos.value.preparaciones.filter(p => p.turno_id !== turno.id)
    }
    if (editando.value?.id === turno.id) limpiarTurno()
    aviso.value = 'Turno demo cancelado (en memoria).'
    return
  }
  return ejecutar(async () => {
    await api(`/api/admin/agenda/turnos/${turno.id}`, 'DELETE', { revision: Number(turno.revision) })
    if (editando.value?.id === turno.id) limpiarTurno()
    await cargarDia()
    await prepararCopia()
    aviso.value = 'Turno cancelado. Se liberaron sus horarios.'
  })
}

function editarPreparacion(item) {
  error.value = ''
  preparacionEditada.value = item
  const desde = new Date(item.inicio)
  const hasta = new Date(item.fin)
  fechaInicioPrep.value = calendario.format(desde)
  horaInicioPrep.value = reloj.format(desde)
  fechaFinPrep.value = calendario.format(hasta)
  horaFinPrep.value = reloj.format(hasta)
  dialogoPreparacion.value.showModal()
}

function guardarPreparacion() {
  const inicio = `${fechaInicioPrep.value}T${horaInicioPrep.value}`
  const fin = `${fechaFinPrep.value}T${horaFinPrep.value}`
  if (modoDemo.value) {
    const item = preparacionEditada.value
    if (item && datos.value?.preparaciones) {
      const p = datos.value.preparaciones.find(x => x.id === item.preparacionId)
      if (p) {
        p.inicio = `${inicio}:00-03:00`
        p.fin = `${fin}:00-03:00`
      }
    }
    dialogoPreparacion.value.close()
    aviso.value = 'Preparación actualizada (modo demo).'
    return
  }
  return ejecutar(async () => {
    const item = preparacionEditada.value
    await api(`/api/admin/agenda/preparaciones/${item.preparacionId}`, 'PUT', {
      inicio, fin, revision: Number(item.revision),
    })
    dialogoPreparacion.value.close()
    await cargarDia()
    aviso.value = 'Preparación actualizada.'
  })
}

function eliminarPreparacion(item) {
  if (!window.confirm('¿Eliminar esta preparación del espacio?')) return
  if (modoDemo.value) {
    if (datos.value?.preparaciones) {
      datos.value.preparaciones = datos.value.preparaciones.filter(x => x.id !== item.preparacionId)
    }
    aviso.value = 'Preparación eliminada (modo demo).'
    return
  }
  return ejecutar(async () => {
    await api(`/api/admin/agenda/preparaciones/${item.preparacionId}`, 'DELETE', { revision: Number(item.revision) })
    await cargarDia()
    aviso.value = 'Preparación eliminada.'
  })
}

function quitarBloqueoEspacio(turno) {
  if (!window.confirm(`¿Quitar este bloqueo de ${turno.espacio}?`)) return
  if (modoDemo.value) {
    if (datos.value?.bloqueos_espacios) {
      datos.value.bloqueos_espacios = datos.value.bloqueos_espacios.filter(b => b.id !== turno.bloqueoEspacioId)
    }
    aviso.value = 'Bloqueo de espacio eliminado (modo demo).'
    return
  }
  return ejecutar(async () => {
    await api(`/api/admin/agenda/espacios/bloqueos/${turno.bloqueoEspacioId}`, 'DELETE')
    await cargarDia()
    aviso.value = 'Bloqueo de espacio eliminado.'
  })
}

function enviarMensaje() {
  return ejecutar(async () => {
    bandeja.value = await api('/api/admin/agenda/mensajes', 'POST', { destinatario: destinatario.value, texto: texto.value })
    texto.value = ''
    dialogoMensaje.value.close()
    aviso.value = 'Mensaje enviado.'
  })
}

function abrirMensaje() {
  error.value = ''
  aviso.value = ''
  mensajeAbierto.value = true
  dialogoMensaje.value.showModal()
}

function cerrarMensaje() {
  mensajeAbierto.value = false
  destinatario.value = ''
  texto.value = ''
  error.value = ''
}

function salir() {
  return ejecutar(async () => {
    if (altas.value.length && !window.confirm('Al cerrar sesión se borrarán los turnos pendientes de este dispositivo. ¿Cerrar sesión?')) return
    await borrarDatosLocales(usuario.value.id).catch(() => {})
    await api('/api/admin/sesion', 'DELETE')
    await avisarCambioCuenta(null).catch(() => {})
    window.location.replace('/admin')
  })
}

onMounted(() => {
  document.title = 'Agenda · Zenli'
  window.addEventListener('hashchange', actualizarSeccion)
  document.addEventListener('pointerdown', cerrarMenuFuera)
  window.addEventListener('online', reconectar)
  window.addEventListener('offline', desconectar)
  window.addEventListener('focus', alVolver)
  canalSesion?.addEventListener('message', evento => {
    if (evento.data?.tipo === 'copia-borrada') {
      if (usuario.value?.id === evento.data.cuenta) quitarCopiaVisible()
      return
    }
    if (!usuario.value || usuario.value.id === evento.data) return
    usuario.value = null
    copia.value = null
    datos.value = null
    altas.value = []
    if (navigator.onLine) window.location.replace('/admin')
    else estadoCopia.value = 'La sesión cambió. Conectate e iniciá sesión para ver la agenda.'
  })
  return navigator.onLine ? reconectar() : desconectar()
})

</script>

<template>
  <div class="agenda fondo-administracion">
    <header class="cabecera-zenli">
      <a href="/" class="marca-zenli" aria-label="Zenli, portada">
        <span class="loto" aria-hidden="true"><i></i></span>
        <strong>Zenli</strong>
        <small>Centro de masajes</small>
      </a>
      <details v-if="usuario" ref="menuPerfil" class="cuenta-zenli" @keydown.esc="cerrarMenuPerfil(true)">
        <summary aria-label="Opciones de perfil">
          <span class="avatar" aria-hidden="true">{{ identidad.charAt(0).toUpperCase() }}</span>
          <span class="identidad">
            <strong>{{ identidad }}</strong>
            <small>{{ usuario.admin ? 'Administración' : 'Profesional' }}</small>
            <span class="flecha-perfil" aria-hidden="true"></span>
          </span>
        </summary>
        <div class="opciones-perfil">
          <div v-if="usuario.admin && datos" class="vistas-perfil" role="group" aria-label="Vista de agenda">
            <button type="button" :aria-pressed="!profesionalSeleccionada" :disabled="ocupado" @click="elegirVistaAgenda('')">Agenda general</button>
            <button v-for="persona in datos.profesionales" :key="persona.id" type="button"
              :aria-pressed="profesionalSeleccionada === persona.id" :disabled="ocupado" @click="elegirVistaAgenda(persona.id)">
              {{ persona.id === usuario.profesional_id ? `Mi agenda · ${persona.nombre}` : persona.nombre }}
            </button>
          </div>
          <button v-if="!modoDemo" type="button" :disabled="ocupado" @click="activarDemo">✨ Ver demo interactiva</button>
          <button v-else type="button" @click="desactivarDemo">✕ Salir del modo demo</button>
          <button v-if="copia" type="button" :disabled="ocupado" @click="confirmarBorradoCopia">Borrar caché de agenda</button>
          <button v-else-if="!sinConexion" type="button" :disabled="ocupado" @click="ejecutar(prepararCopia)">Descargar copia de la agenda</button>
          <button v-if="admiteClavesAcceso && !sinConexion" type="button" :disabled="ocupado" @click="gestionarClavesAcceso">Huella o PIN del dispositivo</button>
          <button type="button" :disabled="ocupado || sinConexion" @click="salir">Cerrar sesión</button>
        </div>
      </details>
    </header>
    <ClavesAccesoAgenda v-if="usuario && !sinConexion && admiteClavesAcceso" ref="clavesAccesoAgenda" :api="api" />
    <LayoutAdministracion :usuario="usuario" :seccion="seccionAgenda" :solo-agenda="sinConexion">
    <main id="turnos">
      <aside v-if="modoDemo" class="banner-modo-demo" role="region" aria-label="Modo demo activo">
        <div class="caja-banner-demo">
          <span class="icono-banner-demo" aria-hidden="true">✨</span>
          <div class="texto-banner-demo">
            <strong>MODO DEMO INTERACTIVO</strong>
            <small>Estás interactuando con datos de muestra en memoria. Probá turnos, WhatsApp con "no contactar" y la hoja del día sin tocar reservas reales.</small>
          </div>
        </div>
        <button type="button" class="boton-salir-demo" @click="desactivarDemo">Salir de la demo ✕</button>
      </aside>
      <section v-if="sinConexion" class="panel" aria-label="Conexión">
        <strong>Sin conexión</strong>
        <p v-if="copia">Última actualización: {{ calendario.format(copia.instante) }} · {{ reloj.format(copia.instante) }} · Período descargado: {{ rangoCopia }}.</p>
        <p v-if="estadoCopia">{{ estadoCopia }}</p>
        <div class="acciones">
          <button type="button" :disabled="ocupado" @click="reconectar">Intentar conectar</button>
          <button v-if="copia" type="button" class="secundario" :disabled="ocupado" @click="confirmarBorradoCopia">Borrar caché de agenda</button>
        </div>
      </section>
      <p v-else-if="estadoCopia" role="status">{{ estadoCopia }}</p>
      <dialog ref="dialogoBorrarCopia" aria-labelledby="titulo-borrar-copia"
        @close="confirmandoBorrado = false" @cancel="ocupado && $event.preventDefault()">
        <h2 id="titulo-borrar-copia">Borrar caché de agenda</h2>
        <p>Se borra solo la copia descargada de esta agenda en este dispositivo. Los turnos pendientes de sincronizar, los archivos de la app y las demás cachés se conservan.</p>
        <p v-if="sinConexion">Para volver a consultar la agenda, vas a necesitar conexión.</p>
        <p v-if="error && confirmandoBorrado" role="alert">{{ error }}</p>
        <div class="acciones-formulario">
          <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" autofocus @click="dialogoBorrarCopia.close()">Cancelar</button>
          <button type="button" class="boton-formulario boton-formulario--guardar" :disabled="ocupado" @click="borrarCacheAgenda">Borrar copia</button>
        </div>
      </dialog>
      <section v-if="seccionAgenda === 'agenda' && altas.length" class="panel" aria-labelledby="titulo-altas-locales">
        <h2 id="titulo-altas-locales">Turnos guardados en este dispositivo</h2>
        <p>El espacio y las profesionales se comprueban al sincronizar.</p>
        <button v-if="!sinConexion && altas.some(alta => !alta.error)" type="button" :disabled="ocupado" @click="reconectar">Sincronizar ahora</button>
        <ul class="turnos">
          <li v-for="alta in altas" :key="alta.id">
            <div class="detalle-turno">
              <strong>{{ alta.turno.cliente }} · {{ alta.turno.inicio.replace('T', ' · ') }}</strong>
              <small v-if="alta.error" class="marca-bloqueo">{{ alta.error }}</small>
              <small v-else>Pendiente de sincronizar</small>
            </div>
            <div class="acciones">
              <button v-if="alta.error" type="button" :disabled="ocupado" @click="revisarAlta(alta)">Revisar turno</button>
              <button type="button" class="secundario" :disabled="ocupado" @click="descartarAlta(alta)">Descartar</button>
            </div>
          </li>
        </ul>
      </section>
      <ClientesAgenda v-if="seccionAgenda === 'clientes' && !sinConexion && usuario" :api="api" :ficha-id="fichaId"
        @seleccionar="fichaId = $event" @ver-turno="abrirResultado" />
      <ResumenOperativoAgenda v-if="seccionAgenda === 'resumen' && !sinConexion && usuario" :api="api" :usuario="usuario"
        :modo-demo="modoDemo" :datos-demo="datos" />
      <HorariosPersonales v-if="esSeccionPersonal" :seccion="seccionAgenda" :consultar="api" />
      <h1 v-if="seccionAgenda === 'mensajes'">Mensajes privados</h1>
      <p v-if="error && !modalAbierto && !modoBloqueo && !mensajeAbierto && !preparacionEditada && !disponibilidadAbierta && !buscandoTurnos && !turnoAsistencia && !confirmandoBorrado" role="alert">{{ error }}</p>
      <p v-if="aviso" role="status">{{ aviso }}</p>
      <p v-if="!datos && ocupado" role="status">Cargando agenda…</p>

      <template v-if="datos">
        <div v-show="seccionAgenda === 'agenda'" class="tablero">
        <section class="panel acciones-rapidas" aria-label="Acciones de agenda">
            <button type="button" class="nuevo-turno" :disabled="ocupado" @click="abrirNuevoTurno"><span aria-hidden="true">＋</span> Nuevo turno</button>
            <button v-if="!sinConexion" type="button" class="secundario" :disabled="ocupado" @click="abrirBusqueda">Buscar turnos</button>
            <button type="button" class="secundario boton-hoja-dia-rapida" :disabled="ocupado" @click="abrirHojaDelDia">📋 Hoja del día</button>
            <button v-if="!modoDemo" type="button" class="secundario boton-demo-rapida" :disabled="ocupado" @click="activarDemo">✨ Ver demo</button>
            <button v-else type="button" class="boton-salir-demo-rapida" @click="desactivarDemo">✕ Salir de demo</button>
            <button v-if="usuario.admin && !sinConexion" type="button" class="secundario" :disabled="ocupado || !datos.profesionales.length" @click="abrirNuevoBloqueo">Agregar horario no disponible</button>
            <button v-if="!sinConexion" type="button" class="secundario" :disabled="ocupado || !datos.profesionales.length" @click="abrirDisponibilidad">
              {{ !usuario.admin || (perfilEnVista && perfilEnVista === usuario.profesional_id) ? 'Ver mi disponibilidad' : 'Ver disponibilidad' }}
            </button>
            <button v-if="!agendaInstalada && !sinConexion" type="button" class="secundario" :disabled="instalandoAgenda" @click="descargarAgenda">Descargar app</button>
            <a v-if="usuario.admin && !sinConexion" :href="perfilEnVista ? `/admin?profesional=${perfilEnVista}#horarios-profesionales` : '/admin#horarios-profesionales'" class="enlace-accion">Editar horarios <span aria-hidden="true">↗</span></a>
        </section>
        <section class="panel panel-calendario" aria-labelledby="titulo-agenda">
          <div class="barra cabecera-calendario">
            <div>
              <div class="fila-titulo-conmutador">
                <h1 id="titulo-agenda">{{ tituloAgenda }}</h1>
                <nav v-if="usuario.admin && datos.profesionales.length" class="conmutador-rapido-agenda" aria-label="Cambiar vista de agenda">
                  <button type="button" class="chip-vista" :class="{ activo: !profesionalSeleccionada }" :disabled="ocupado" @click="elegirVistaAgenda('')" title="Ver agenda general con todos los turnos">
                    General
                  </button>
                  <button v-for="persona in datos.profesionales" :key="persona.id" type="button"
                    class="chip-vista" :class="{ activo: profesionalSeleccionada === persona.id }" :disabled="ocupado"
                    @click="elegirVistaAgenda(persona.id)" :title="`Ver solo la agenda de ${persona.nombre}`">
                    {{ persona.id === usuario.profesional_id ? 'Mi agenda' : persona.nombre.split(' ')[0] }}
                  </button>
                </nav>
              </div>
              <p>{{ encabezadoPeriodo }}</p>
            </div>
            <div class="selector-vista" aria-label="Vista de calendario">
              <button v-for="opcion in vistas" :key="opcion.id" type="button" :aria-pressed="vista === opcion.id"
                :disabled="ocupado" @click="cambiarVista(opcion.id)">{{ opcion.nombre }}</button>
            </div>
          </div>
          <div class="barra controles-calendario">
            <div class="acciones">
              <button type="button" class="secundario" aria-label="Período anterior" :disabled="ocupado" @click="navegar(-1)">‹</button>
              <button type="button" class="secundario" :disabled="ocupado" @click="cambiarFecha(calendario.format(new Date()))">Hoy</button>
              <button type="button" class="secundario" aria-label="Período siguiente" :disabled="ocupado" @click="navegar(1)">›</button>
            </div>
            <label>Ir a fecha <input :value="fecha" type="date" :disabled="ocupado" @change="cambiarFecha($event.target.value)"></label>
          </div>
          <section v-if="sinConexion" class="ocupacion-copiada" aria-labelledby="titulo-ocupacion-copiada">
            <h2 id="titulo-ocupacion-copiada">Espacios ocupados · {{ etiquetaDia.format(diaUtc(fecha)) }}</h2>
            <p>Según la última copia. La disponibilidad se vuelve a comprobar al sincronizar.</p>
            <p v-if="!ocupacionesDelDia">La copia no incluye ocupaciones para esta fecha.</p>
            <p v-else-if="!ocupacionesDelDia.length">La copia no registra espacios ocupados para este día.</p>
            <ul v-else class="huecos">
              <li v-for="espacio in ocupacionesDelDia" :key="espacio.id"><strong>{{ espacio.nombre }}</strong> · {{ espacio.tramos.join(', ') }}</li>
            </ul>
          </section>
          <p v-if="periodoSinCopia">La copia no cubre todo este período. Elegí una fecha descargada y usá la vista Día.</p>
          <template v-else>
          <CalendarioHoras v-if="vista !== 'mes'" :dias="dias" :fecha="fecha" :zona="zona" :ocupado="ocupado"
            @seleccionar="fecha = $event" @ver-turno="verEnAgenda" @crear-en-franja="abrirDesdeFranja" />
          <div v-else class="calendario">
            <div v-for="nombre in ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom']" :key="nombre" class="dia-semana">{{ nombre }}</div>
            <span v-for="n in offsetMes" :key="`vacio-${n}`" aria-hidden="true"></span>
            <button v-for="dia in dias" :key="dia.clave" type="button" class="celda"
              :class="{ propia: dia.propios }" :aria-pressed="fecha === dia.clave" :disabled="ocupado" @click="fecha = dia.clave">
              <strong>{{ dia.numero }}</strong>
              <small v-if="dia.franjasAtencion?.length === 0" class="mes-sin-atencion"><img class="icono-loto" :src="lotoUrl" alt=""> {{ dia.feriado ? 'Feriado · Sin atención' : 'Sin atención' }}</small>
              <small v-if="dia.citas">{{ dia.citas }} {{ dia.citas === 1 ? 'turno' : 'turnos' }}</small>
              <small v-if="dia.bloqueos" class="marca-bloqueo">{{ dia.bloqueos }} {{ dia.bloqueos === 1 ? 'horario no disponible' : 'horarios no disponibles' }}</small>
              <small v-if="dia.propios" class="mio">{{ dia.propios }} {{ dia.propios === 1 ? 'propio' : 'propios' }}</small>
            </button>
          </div>
          <ul class="leyenda" aria-label="Referencias del calendario">
            <li><i class="muestra-turno"></i> Turno</li>
            <li><i class="muestra-equipo"></i> Equipo incompleto</li>
            <li><i class="muestra-bloqueo"></i> Horario no disponible</li>
            <li><i class="muestra-bloqueo-espacio"></i> Espacio bloqueado</li>
            <li><i class="muestra-preparacion-previa"></i> Prep. previa</li>
            <li><i class="muestra-preparacion"></i> Prep. posterior</li>
            <li v-if="dias.some(dia => dia.franjasAtencion !== null)"><i class="muestra-sin-atencion"></i> Sin atención</li>
          </ul>
          <div class="barra cabecera-detalle-dia">
            <h2 class="detalle-dia">Turnos del {{ etiquetaDia.format(diaUtc(fecha)) }}</h2>
            <button type="button" class="secundario boton-hoja-dia" :disabled="ocupado" @click="abrirHojaDelDia">📋 Ver hoja del día</button>
          </div>
          <p v-if="feriadoSeleccionado">Feriado · Sin atención habitual</p>
          <button v-if="usuario.admin && !sinConexion" type="button" class="secundario" :disabled="ocupado" @click="alternarFeriado">
            {{ feriadoSeleccionado ? 'Quitar feriado de este día' : 'Marcar este día como feriado' }}
          </button>

          <!-- Indicador de sesión actual o próxima (Status de cabina) -->
          <div v-if="estadoCabina" class="banner-estado-cabina" :class="`banner-estado-cabina--${estadoCabina.tipo}`">
            <span class="icono-cabina" aria-hidden="true">{{ estadoCabina.tipo === 'en_curso' ? '🌿' : '⏳' }}</span>
            <div class="info-cabina">
              <strong>{{ estadoCabina.texto }}</strong>
              <small>{{ estadoCabina.horario }} · <span class="destacado-tiempo">{{ estadoCabina.detalle }}</span></small>
            </div>
          </div>

          <!-- Filtros rápidos de jornada -->
          <div v-if="turnosDia.length" class="barra-filtros-jornada" role="group" aria-label="Filtrar turnos del día">
            <button type="button" class="chip-filtro" :class="{ activo: filtroJornada === 'todos' }" @click="filtroJornada = 'todos'">
              Todos <span class="conteo-chip">{{ conteoFiltros.todos }}</span>
            </button>
            <button v-if="conteoFiltros.por_atender" type="button" class="chip-filtro" :class="{ activo: filtroJornada === 'por_atender' }" @click="filtroJornada = 'por_atender'">
              Por atender <span class="conteo-chip">{{ conteoFiltros.por_atender }}</span>
            </button>
            <button v-if="conteoFiltros.atendidos" type="button" class="chip-filtro" :class="{ activo: filtroJornada === 'atendidos' }" @click="filtroJornada = 'atendidos'">
              Atendidos <span class="conteo-chip">{{ conteoFiltros.atendidos }}</span>
            </button>
            <button v-if="conteoFiltros.sena_pendiente" type="button" class="chip-filtro chip-filtro--alerta" :class="{ activo: filtroJornada === 'sena_pendiente' }" @click="filtroJornada = 'sena_pendiente'">
              Seña pendiente <span class="conteo-chip">{{ conteoFiltros.sena_pendiente }}</span>
            </button>
            <button v-if="conteoFiltros.con_promocion" type="button" class="chip-filtro chip-filtro--promo" :class="{ activo: filtroJornada === 'con_promocion' }" @click="filtroJornada = 'con_promocion'">
              🏷️ Con promoción <span class="conteo-chip">{{ conteoFiltros.con_promocion }}</span>
            </button>
          </div>

          <p v-if="!turnosDia.length">No hay turnos ni horarios no disponibles para este día.</p>
          <p v-else-if="!turnosDiaVisibles.length" class="aviso-filtro-vacio">
            No hay turnos para el filtro seleccionado.
            <button type="button" class="secundario boton-quitar-filtro" @click="filtroJornada = 'todos'">Ver todos ({{ conteoFiltros.todos }})</button>
          </p>
          <ul v-else class="turnos">
            <li v-for="turno in turnosDiaVisibles" :key="turno.id" :id="`agenda-fila-${turno.id}`" tabindex="-1" :class="{ propio: !turno.bloqueado && esPropio(turno), bloqueado: turno.bloqueado, 'bloqueo-espacio': turno.esBloqueoEspacio }">
              <strong>{{ horarioVisible(turno) }}</strong>
              <div class="detalle-turno">
                <span v-if="turno.esBloqueoEspacio" class="marca-bloqueo">Espacio bloqueado · {{ turno.espacio }}</span>
                <span v-else-if="turno.bloqueado" class="marca-bloqueo">Profesional no disponible</span>
                <span v-else-if="turno.esPreparacion">{{ turno.tipoPreparacion === 'previa' ? 'Preparación previa del espacio' : 'Preparación posterior del espacio' }}</span>
                <span v-else>
                  {{ turno.servicio }} · {{ turno.cliente }}
                  <span v-if="turno.promocion_nombre" class="badge-promocion" :title="`Promoción aplicada: ${turno.promocion_nombre}`">🏷️ {{ turno.promocion_nombre }}</span>
                  <span v-if="turno.cliente_no_contactar" class="badge-no-contactar" title="El cliente solicitó no ser contactado">🚫 No contactar</span>
                  <small v-if="esPropio(turno)" class="mio">Mi turno</small>
                </span>

                <!-- Alerta de cabina / Ficha técnica rápida -->
                <div v-if="turno.cliente_observacion" class="alerta-cabina" title="Observación o indicación de sesión para esta persona">
                  <span class="icono-alerta-cabina" aria-hidden="true">📋</span>
                  <span><strong>Nota:</strong> {{ turno.cliente_observacion }}</span>
                </div>
                <!-- Última sesión previa -->
                <small v-if="turno.cliente_ultima_visita" class="visita-previa">
                  🕒 Última visita: {{ turno.cliente_ultima_visita }}
                </small>

                <small v-if="turno.asistencia" class="asistencia" :class="turno.asistencia">{{ estadosAsistencia[turno.asistencia] }}</small>
                <button v-if="!sinConexion && turno.cliente_id" type="button" class="secundario boton-historial-rapido" :disabled="ocupado" @click="abrirHistorialRapido(turno)">Historial</button>
                <button v-if="!sinConexion && turno.cliente_id" type="button" class="secundario" :disabled="ocupado" @click="mostrarFicha(turno.cliente_id)">Ver ficha</button>
                <button v-if="!sinConexion && turno.cliente_telefono && enlaceWhatsApp(turno.cliente_telefono)"
                        type="button"
                        class="boton-wa-turno"
                        :class="{ 'boton-wa-turno--precaucion': turno.cliente_no_contactar }"
                        :title="turno.cliente_no_contactar ? 'Precaución: El cliente solicitó NO ser contactado' : 'Preparar y enviar recordatorio por WhatsApp'"
                        :disabled="ocupado"
                        @click="abrirRecordatorio(turno)">
                  <span class="icono-wa" aria-hidden="true">💬</span> Recordar
                  <span v-if="turno.cliente_no_contactar" class="alerta-wa-no-contactar" aria-hidden="true">⚠</span>
                </button>
                <!-- Para habilitar llamadas directas en el futuro, descomentar la siguiente línea:
                <a v-if="!sinConexion && turno.cliente_telefono" :href="'tel:' + turno.cliente_telefono" class="boton-telefono-turno" title="Llamar al cliente">Llamar</a>
                -->
                <small v-if="turno.esBloqueoEspacio">{{ turno.motivo || 'Espacio fuera de servicio' }}</small>
                <small v-else-if="turno.esPreparacion">{{ turno.espacio }}</small>
                <small v-else><template v-if="!turno.bloqueado && datos.espacios.length > 1">{{ turno.espacio }} · </template>{{ turno.profesionales }}</small>
                <small v-if="!turno.bloqueado && turno.equipo_incompleto" class="marca-bloqueo">⚠ Faltan profesionales por asignar</small>
                <small v-if="!sinConexion && !turno.bloqueado && !turno.esPreparacion">Seña: {{ turno.sena_pagada ? 'pagada' : 'no pagada' }}<template v-if="turno.sena_importe_centavos != null"> · $ {{ importeVisible(turno.sena_importe_centavos) }}</template></small>
              </div>
              <button v-if="turno.esBloqueoEspacio && usuario.admin && !sinConexion" type="button" class="secundario" :disabled="ocupado" @click="quitarBloqueoEspacio(turno)">Quitar bloqueo</button>
              <a v-else-if="turno.bloqueado && !turno.esBloqueoEspacio && usuario.admin && !sinConexion" class="enlace-accion" :href="`/admin?profesional=${turno.profesional_id}#horarios-profesionales`">Editar horario no disponible</a>
              <div v-else-if="turno.esPreparacion && turno.editable" class="acciones">
                <button type="button" :disabled="ocupado" @click="editarPreparacion(turno)">Editar</button>
                <button type="button" class="secundario" :disabled="ocupado" @click="eliminarPreparacion(turno)">Eliminar</button>
              </div>
              <div v-else-if="turno.editable" class="acciones">
                <button v-if="!sinConexion" type="button" class="secundario" :disabled="ocupado" @click="abrirAsistencia(turno)">Asistencia</button>
                <button type="button" :disabled="ocupado" @click="editarTurno(turno)">Editar</button>
                <button type="button" class="secundario" :disabled="ocupado" @click="cancelarTurno(turno)">Cancelar turno</button>
              </div>
              <small v-else-if="!sinConexion && !turno.bloqueado && !turno.esPreparacion">Turno compartido · lo administra el equipo de administración</small>
            </li>
          </ul>
          </template>
        </section>

        <aside class="columna-resumen" aria-label="Resumen de agenda">
          <section class="panel solicitudes solicitudes--compacto" aria-labelledby="titulo-solicitudes">
            <div class="cabecera-solicitudes-compacta">
              <h2 id="titulo-solicitudes">Solicitudes</h2>
              <span class="badge-solicitudes-cero">0 pendientes</span>
            </div>
            <p class="texto-solicitudes-vacio">Las reservas se gestionan desde la agenda interna.</p>
          </section>
          <section v-if="!periodoSinCopia" class="panel" aria-labelledby="titulo-resumen">
            <h2 id="titulo-resumen">Resumen del período</h2>
            <dl class="resumen">
              <div v-for="item in resumen" :key="item.nombre"><dt>{{ item.nombre }}</dt><dd>{{ item.total }}</dd></div>
            </dl>
          </section>
          <section v-if="horarioHabitual?.por_franjas" class="panel" aria-labelledby="titulo-horario">
            <h2 id="titulo-horario">{{ perfilEnVista === usuario.profesional_id ? 'Mi horario habitual' : 'Horario habitual' }}</h2>
            <dl v-if="franjasHabituales.length" class="resumen">
              <div v-for="(franja, indice) in franjasHabituales" :key="indice">
                <dt>{{ diasSemana[franja.dia_semana - 1] }}</dt><dd>{{ franja.hora_inicio.slice(0, 5) }}–{{ franja.hora_fin.slice(0, 5) }}</dd>
              </div>
            </dl>
            <p v-else>Sin franjas semanales vigentes.</p>
          </section>
        </aside>
        </div>

        <dialog ref="dialogoBusqueda" aria-labelledby="titulo-busqueda-turnos"
          @close="cerrarBusqueda" @cancel="ocupado && $event.preventDefault()">
          <div class="barra">
            <h2 id="titulo-busqueda-turnos">Buscar turnos</h2>
            <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoBusqueda.close()">Cerrar</button>
          </div>
          <p v-if="error && buscandoTurnos" role="alert">{{ error }}</p>
          <form @submit.prevent="buscarTurnos">
            <label>Nombre del cliente <input v-model="nombreBuscado" type="search" required minlength="2" maxlength="150" autocomplete="off" autofocus :disabled="ocupado"></label>
            <button type="submit" :disabled="ocupado">Buscar</button>
          </form>
          <div v-if="resultadosTurnos" aria-live="polite">
            <p v-if="!resultadosTurnos.turnos.length">No se encontraron turnos.</p>
            <ul v-else class="turnos resultados-turnos">
              <li v-for="turno in resultadosTurnos.turnos" :key="turno.id">
                <div>
                  <strong>{{ turno.cliente }}</strong>
                  <span v-if="turno.promocion_nombre" class="badge-promocion">🏷️ {{ turno.promocion_nombre }}</span>
                  <span v-if="turno.cliente_no_contactar" class="badge-no-contactar" title="El cliente solicitó no ser contactado">🚫 No contactar</span>
                  <p>{{ calendario.format(new Date(turno.inicio)) }} · {{ horarioVisible(turno) }} · {{ turno.servicio }}</p>

                  <!-- Alerta de cabina / Ficha técnica rápida -->
                  <div v-if="turno.cliente_observacion" class="alerta-cabina" title="Observación o indicación de sesión para esta persona">
                    <span class="icono-alerta-cabina" aria-hidden="true">📋</span>
                    <span><strong>Nota:</strong> {{ turno.cliente_observacion }}</span>
                  </div>
                  <!-- Última sesión previa -->
                  <small v-if="turno.cliente_ultima_visita" class="visita-previa">
                    🕒 Última visita: {{ turno.cliente_ultima_visita }}
                  </small>

                  <small class="asistencia" :class="turno.asistencia">{{ estadosAsistencia[turno.asistencia] }}</small>
                </div>
                <div class="acciones">
                  <button v-if="turno.cliente_telefono && enlaceWhatsApp(turno.cliente_telefono)"
                          type="button"
                          class="boton-wa-turno"
                          :class="{ 'boton-wa-turno--precaucion': turno.cliente_no_contactar }"
                          :title="turno.cliente_no_contactar ? 'Precaución: El cliente solicitó NO ser contactado' : 'Preparar y enviar recordatorio por WhatsApp'"
                          :disabled="ocupado"
                          @click="abrirRecordatorio(turno)">
                    <span class="icono-wa" aria-hidden="true">💬</span> Recordar
                    <span v-if="turno.cliente_no_contactar" class="alerta-wa-no-contactar" aria-hidden="true">⚠</span>
                  </button>
                  <!-- Para habilitar llamadas directas en el futuro, descomentar la siguiente línea:
                  <a v-if="turno.cliente_telefono" :href="'tel:' + turno.cliente_telefono" class="boton-telefono-turno" title="Llamar al cliente">Llamar</a>
                  -->
                  <button v-if="turno.cliente_id" type="button" class="secundario" :disabled="ocupado" @click="abrirHistorialRapido(turno)">Historial</button>
                  <button v-if="turno.cliente_id" type="button" class="secundario" :disabled="ocupado" @click="mostrarFicha(turno.cliente_id)">Ver ficha</button>
                  <button type="button" class="secundario" :disabled="ocupado" @click="abrirResultado(turno)">Ver turno</button>
                </div>
              </li>
            </ul>
            <p v-if="resultadosTurnos.hay_mas">Se muestran los 50 turnos más recientes. Ingresá un nombre más completo para acotar la búsqueda.</p>
          </div>
        </dialog>

        <dialog ref="dialogoAsistencia" aria-labelledby="titulo-asistencia"
          @close="turnoAsistencia = null" @cancel="ocupado && $event.preventDefault()">
          <div class="barra">
            <h2 id="titulo-asistencia">Registrar asistencia</h2>
          </div>
          <template v-if="turnoAsistencia">
            <div class="tarjeta-turno-asistencia">
              <p>
                <strong>{{ turnoAsistencia.cliente }}</strong> · {{ horarioVisible(turnoAsistencia) }} · {{ turnoAsistencia.servicio }}
                <span v-if="turnoAsistencia.promocion_nombre" class="badge-promocion">🏷️ {{ turnoAsistencia.promocion_nombre }}</span>
              </p>
              <div v-if="turnoAsistencia.sena_importe_centavos != null || turnoAsistencia.sena_pagada" class="caja-asistencia-sena">
                <span>💰 Seña: <strong>{{ turnoAsistencia.sena_pagada ? 'Abonada' : 'Pendiente' }}</strong><template v-if="turnoAsistencia.sena_importe_centavos"> ($ {{ importeVisible(turnoAsistencia.sena_importe_centavos) }})</template></span>
              </div>
              <div v-if="turnoAsistencia.cliente_observacion" class="alerta-cabina">
                <span class="icono-alerta-cabina" aria-hidden="true">📋</span>
                <span><strong>Nota de cabina:</strong> {{ turnoAsistencia.cliente_observacion }}</span>
              </div>
            </div>
            <p v-if="error" role="alert">{{ error }}</p>
            <form @submit.prevent="guardarAsistencia">
              <label>Estado
                <select v-model="asistenciaNueva" autofocus :disabled="ocupado">
                  <option v-for="(etiqueta, valor) in estadosAsistencia" :key="valor" :value="valor">{{ etiqueta }}</option>
                </select>
              </label>
              <div class="acciones-formulario">
                <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoAsistencia.close()">Cancelar</button>
                <button type="submit" class="boton-formulario boton-formulario--guardar" :disabled="ocupado || asistenciaNueva === turnoAsistencia.asistencia">Guardar asistencia</button>
              </div>
            </form>
          </template>
        </dialog>

        <dialog ref="dialogoInstalacion" aria-labelledby="titulo-descargar-agenda">
          <div class="barra">
            <h2 id="titulo-descargar-agenda">Descargar Agenda Zenli</h2>
            <button type="button" class="secundario" @click="dialogoInstalacion.close()">Cerrar</button>
          </div>
          <p><strong>Android.</strong> En Chrome, abrí el menú <strong>⋮</strong>, tocá <strong>Instalar aplicación</strong> o <strong>Agregar a la pantalla principal</strong> y seguí los pasos.</p>
          <p><strong>iPhone.</strong> En Safari, tocá <strong>Compartir → Agregar a inicio</strong>. Si aparece <strong>Abrir como app web</strong>, activalo y tocá <strong>Agregar</strong>.</p>
          <p><strong>Computadora.</strong> Buscá la opción <strong>Instalar Agenda Zenli</strong> en la barra de direcciones o en el menú de Chrome.</p>
        </dialog>

        <dialog ref="dialogoDisponibilidad" aria-labelledby="titulo-disponibilidad"
          @close="disponibilidadAbierta = false" @cancel="ocupado && $event.preventDefault()">
          <div class="barra">
            <h2 id="titulo-disponibilidad">Disponibilidad</h2>
            <button type="button" class="secundario" :disabled="ocupado" @click="dialogoDisponibilidad.close()">Cerrar</button>
          </div>
          <p v-if="error && disponibilidadAbierta" role="alert">{{ error }}</p>
          <p>Consultá los horarios libres de una profesional en cada sala para la fecha elegida.</p>
          <form @submit.prevent="consultarDisponibilidad">
            <label v-if="usuario.admin">Profesional
              <select v-model="profesionalDisponibilidad" :disabled="ocupado" required @change="disponibilidad = null">
                <option disabled value="">Elegí una profesional</option>
                <option v-for="persona in datos.profesionales" :key="persona.id" :value="persona.id">{{ persona.nombre }}</option>
              </select>
            </label>
            <label v-if="serviciosCompatiblesDisponibilidad.length">Servicio <small>(opcional)</small>
              <select v-model="servicioDisponibilidad" :disabled="ocupado" @change="disponibilidad = null">
                <option value="">Todos los espacios</option>
                <option v-for="item in serviciosCompatiblesDisponibilidad" :key="item.id" :value="item.id">{{ item.nombre }}</option>
              </select>
            </label>
            <label>Fecha <input v-model="fechaDisponibilidad" type="date" :disabled="ocupado" required @change="disponibilidad = null"></label>
            <button :disabled="ocupado">Consultar</button>
          </form>
          <p v-if="ocupado" role="status">Buscando horarios libres…</p>
          <div v-if="disponibilidad" class="resultado-disponibilidad" aria-live="polite">
            <p v-if="disponibilidad.jornada_manual">Modo manual: se muestran los huecos de todo el día. Confirmá el horario de atención con la profesional.</p>
            <p v-if="disponibilidad.habilitada_para_servicio === false">La profesional seleccionada no está habilitada para este servicio.</p>
            <p v-else-if="!disponibilidad.hay_franjas">La profesional no tiene horario de atención configurado para esta fecha.</p>
            <p v-else-if="!disponibilidad.espacios.length">{{ servicioDisponibilidad ? 'No hay espacios activos habilitados para este servicio.' : 'No hay espacios activos.' }}</p>
            <p v-else-if="!disponibilidad.espacios.some(espacio => espacio.huecos.length)">No quedan horarios libres para ese día.</p>
            <template v-else>
              <section v-for="espacio in disponibilidad.espacios" :key="espacio.id">
                <h3 v-if="disponibilidad.espacios.length > 1">{{ espacio.nombre }}</h3>
                <p v-if="!espacio.huecos.length">Sin horarios libres.</p>
                <ul v-else class="huecos">
                  <li v-for="hueco in espacio.huecos" :key="hueco.inicio">
                    {{ reloj.format(new Date(hueco.inicio)) }}–{{ horaHueco(hueco.fin) }}
                  </li>
                </ul>
              </section>
            </template>
          </div>
        </dialog>

        <dialog ref="dialogoPreparacion" aria-labelledby="titulo-preparacion" @close="preparacionEditada = null" @cancel="ocupado && $event.preventDefault()">
          <div class="barra">
            <h2 id="titulo-preparacion">{{ preparacionEditada?.tipoPreparacion === 'previa' ? 'Editar preparación previa del espacio' : 'Editar preparación posterior del espacio' }}</h2>
            <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoPreparacion.close()">Cerrar</button>
          </div>
          <p v-if="error && preparacionEditada" role="alert">{{ error }}</p>
          <form @submit.prevent="guardarPreparacion">
            <div class="fila-fecha-hora-prep">
              <label>Fecha inicio <input v-model="fechaInicioPrep" type="date" required></label>
              <label>Hora inicio (24 h) <EntradaHora v-model="horaInicioPrep" required /></label>
            </div>
            <div class="fila-fecha-hora-prep">
              <label>Fecha fin <input v-model="fechaFinPrep" type="date" required></label>
              <label>Hora fin (24 h) <EntradaHora v-model="horaFinPrep" required /></label>
            </div>
            <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar cambios</button>
          </form>
        </dialog>

        <dialog ref="dialogoBloqueo" aria-labelledby="titulo-bloqueo" @close="modoBloqueo = false" @cancel="ocupado && $event.preventDefault()">
          <div class="barra">
            <h2 id="titulo-bloqueo">Horario no disponible de una profesional</h2>
            <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoBloqueo.close()">Cerrar</button>
          </div>
          <div v-if="usuario.admin && !sinConexion" class="conmutador-tipo-modal" role="tablist" aria-label="Tipo de registro">
            <button type="button" role="tab" :aria-selected="false" :disabled="ocupado" @click="cambiarATurnoDesdeBloqueo">Nuevo turno</button>
            <button type="button" role="tab" :aria-selected="true" class="activo" disabled>Horario no disponible</button>
          </div>
          <p v-if="error && modoBloqueo" role="alert">{{ error }}</p>
          <p>Este horario solo afecta a la profesional elegida; no reserva ni bloquea el espacio.</p>
          <form @submit.prevent="guardarBloqueo">
            <label>Profesional
              <select v-model="bloqueoNuevo.profesional" required>
                <option disabled value="">Elegí una profesional</option>
                <option v-for="persona in datos.profesionales" :key="persona.id" :value="persona.id">{{ persona.nombre }}</option>
              </select>
            </label>
            <label>Fecha <input v-model="bloqueoNuevo.fecha" type="date" required></label>
            <label class="opcion"><input v-model="bloqueoNuevo.todo_el_dia" type="checkbox"> Todo el día</label>
            <div v-if="!bloqueoNuevo.todo_el_dia" class="acciones">
              <label>Desde (24 h) <EntradaHora v-model="bloqueoNuevo.hora_inicio" required /></label>
              <label>Hasta (24 h) <EntradaHora v-model="bloqueoNuevo.hora_fin" permitir-medianoche required /></label>
            </div>
            <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Guardar horario no disponible</button>
          </form>
        </dialog>

        <dialog ref="dialogo" aria-labelledby="titulo-turno" @close="modalAbierto = false" @cancel="ocupado && $event.preventDefault()">
          <div class="barra">
            <h2 id="titulo-turno">{{ editando ? 'Editar turno' : 'Nuevo turno' }}</h2>
            <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogo.close()">Cerrar</button>
          </div>
          <div v-if="!editando && usuario.admin && !sinConexion && datos.profesionales.length" class="conmutador-tipo-modal" role="tablist" aria-label="Tipo de registro">
            <button type="button" role="tab" :aria-selected="true" class="activo" disabled>Nuevo turno</button>
            <button type="button" role="tab" :aria-selected="false" :disabled="ocupado" @click="cambiarABloqueoDesdeTurno">Horario no disponible</button>
          </div>
          <p v-if="error && modalAbierto" role="alert">{{ error }}</p>
            <p v-if="!datos.servicios.length">Creá un servicio en <a href="/admin">Administración</a> para cargar turnos.</p>
            <p v-else-if="!datos.espacios.length">Hace falta al menos un espacio activo.</p>
            <form v-else @submit.prevent="guardarTurno">
              <p v-if="sinConexion">El turno se guardará pendiente en este dispositivo. Se confirmará cuando el servidor compruebe la disponibilidad.</p>
              <label>Servicio
                <select v-model="servicio" required>
                  <option disabled value="">Elegí un servicio</option>
                  <option v-for="item in serviciosParaTurno" :key="item.id" :value="item.id">{{ item.nombre }}{{ item.vigente === false ? ' · no vigente' : '' }}{{ servicioCompleto(item) ? '' : ' · configuración incompleta' }}</option>
                </select>
              </label>
              <p v-if="!serviciosParaTurno.length" class="aviso-ocupacion" role="alert">
                {{ usuario.admin ? 'No hay servicios vigentes disponibles. Marcá alguno como vigente en Administración.' : 'No tenés servicios vigentes habilitados asignados en tu perfil.' }}
              </p>
              <p v-if="servicio">
                <template v-if="preparacionPrevia > 0 || preparacionPosterior > 0">
                  Preparación del espacio:
                  <template v-if="preparacionPrevia > 0">{{ preparacionPrevia }} min antes</template>
                  <template v-if="preparacionPrevia > 0 && preparacionPosterior > 0"> · </template>
                  <template v-if="preparacionPosterior > 0">{{ preparacionPosterior }} min después</template>
                  del turno.
                </template>
                <template v-else>Sin preparación adicional configurada para este servicio.</template>
              </p>
              <p v-if="servicioElegido && !servicioCompleto(servicioElegido)">Falta configurar {{ [servicioElegido.duracion_minima == null ? 'la duración informativa' : '', servicioElegido.profesionales_requeridos == null ? 'la cantidad de profesionales' : '', !datos.preparacion ? 'la preparación general' : ''].filter(Boolean).join(', ') }}. Podés guardar el turno igualmente.</p>
              <label>Fecha del turno <input v-model="fechaTurno" type="date" required></label>
              <label>Nombre del cliente <input v-model="cliente" maxlength="150" required :readonly="!!clienteVinculado" @input="fichasCoincidentes = null"></label>
              <div v-if="!sinConexion">
                <template v-if="clienteVinculado">
                  <p>Ficha vinculada al turno.</p>
                  <button type="button" class="secundario" :disabled="ocupado" @click="clienteVinculado = null">Quitar vínculo</button>
                </template>
                <template v-else>
                  <button type="button" class="secundario" :disabled="ocupado || cliente.trim().length < 2" @click="buscarFichaParaTurno">Buscar ficha</button>
                  <button v-if="!editando" type="button" class="secundario" :disabled="ocupado" @click="nuevaFichaTurno.abrir({ nombre: cliente.trim() })">Crear ficha</button>
                  <template v-if="fichasCoincidentes">
                    <ul v-if="fichasCoincidentes.clientes.length" class="turnos">
                      <li v-for="ficha in fichasCoincidentes.clientes" :key="ficha.id">
                        <div><strong>{{ ficha.nombre }}</strong><small v-if="ficha.telefono || ficha.email"> · {{ ficha.telefono || ficha.email }}</small></div>
                        <button type="button" class="secundario" :disabled="ocupado" @click="seleccionarFichaParaTurno(ficha)">Vincular ficha</button>
                      </li>
                    </ul>
                    <p v-else>No se encontraron fichas con ese nombre.</p>
                    <p v-if="fichasCoincidentes.hay_mas">Ingresá un nombre más completo.</p>
                  </template>
                </template>
              </div>
              <label v-if="!sinConexion && !altaEnRevision" class="opcion"><input v-model="senaPagada" type="checkbox"> Seña pagada</label>
              <label v-if="!sinConexion && !altaEnRevision">Importe de la seña (opcional) <input v-model.trim="senaImporte" type="text" inputmode="decimal" placeholder="0,00"></label>
              <label>Promoción <small>(opcional)</small>
                <select v-model="promocionModo" :disabled="ocupado">
                  <option value="">Sin promoción</option>
                  <option v-for="promo in promocionesParaTurno" :key="promo.id" :value="String(promo.id)">
                    {{ promo.nombre }}{{ promo.vigente === false ? ' · no vigente' : (!promo.visible ? ' · solo agenda' : '') }}
                  </option>
                  <option value="__otra__">Otra / promoción del momento…</option>
                </select>
              </label>
              <label v-if="promocionModo === '__otra__'">Detalle de la promoción del momento
                <input v-model.trim="promocionPersonalizada" type="text" maxlength="100" placeholder="Ej: Descuento especial en gabinete" :disabled="ocupado" required>
              </label>
              <div class="barra">
                <label>Hora (24 horas) <EntradaHora v-model="hora" required /></label>
                <label>Duración (min)
                  <input v-model.number="duracion" type="number" :min="editando && Number(editando.duracion) < 20 ? Number(editando.duracion) : 20" max="1440" step="1" list="duraciones-AgendaZenli" required>
                </label>
                <datalist id="duraciones-AgendaZenli">
                  <option v-for="minutos in [20, 30, 45, 60, 90]" :key="minutos" :value="minutos"></option>
                </datalist>
              </div>
              <p v-if="servicioElegido && !espaciosCompatibles.length" class="aviso-ocupacion" role="alert">
                Este servicio no tiene espacios activos habilitados. Revisá su configuración en Administración.
              </p>
              <template v-else-if="datos.espacios.length > 1">
                <label>Espacio
                  <select v-model="espacio" required>
                    <option disabled value="">Elegí un espacio</option>
                    <option v-for="item in espaciosCompatibles" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                  </select>
                </label>
                <small v-if="servicioElegido?.espacios_ids?.length">Solo espacios habilitados para este servicio.</small>
                <small v-if="espacioElegido?.detalle">{{ espacioElegido.detalle }}</small>
              </template>
              <p v-if="servicioElegido && usuario.admin && !profesionalesCompatibles.length" class="aviso-ocupacion" role="status">
                Ninguna profesional activa está habilitada para este servicio. Podés guardarlo sin asignar o habilitarla en Administración.
              </p>
              <template v-else>
                <label v-if="usuario.admin && (varias || profesionalesCompatibles.length > 1)" class="opcion"><input v-model="varias" type="checkbox" @change="cambiarEquipo"> Participa más de una profesional</label>
                <fieldset v-if="varias">
                  <legend>Profesionales</legend>
                  <label v-for="persona in profesionalesCompatibles" :key="persona.id" class="opcion">
                    <input v-model="equipo" type="checkbox" :value="persona.id"> {{ persona.nombre }}
                  </label>
                </fieldset>
                <label v-else-if="usuario.admin">Profesional
                  <select :value="equipo[0] ?? ''" @change="equipo = $event.target.value ? [$event.target.value] : []">
                    <option value="">Sin asignar</option>
                    <option v-for="persona in profesionalesCompatibles" :key="persona.id" :value="persona.id">{{ persona.nombre }}</option>
                  </select>
                </label>
                <small v-if="servicioElegido && usuario.admin && profesionalesCompatibles.length < datos.profesionales.length">Solo profesionales habilitadas para este servicio.</small>
              </template>
              <p v-if="servicioElegido && equipo.length < Number(servicioElegido.profesionales_requeridos)">Faltan profesionales: el turno quedará señalado en la agenda.</p>
              <p v-if="conflictoEspacioSinConexion" class="aviso-ocupacion" role="status">
                <strong>{{ espacioElegido?.nombre ?? 'El espacio seleccionado' }} ya figuraba ocupado</strong> en la última copia para el turno o su preparación. Podés elegir otro horario o guardar el turno pendiente. El servidor volverá a comprobar la disponibilidad al sincronizar.
              </p>
              <button type="submit" :disabled="ocupado || !fechaTurno || !servicioElegido || !espacio || !espaciosCompatibles.length" class="boton-formulario boton-formulario--guardar">{{ editando ? 'Guardar cambios' : (sinConexion ? 'Guardar pendiente' : 'Cargar turno') }}</button>
            </form>
        </dialog>

        <FichaClienteDialog ref="nuevaFichaTurno" :api="api" @guardada="seleccionarFichaParaTurno($event.cliente)" />

        <section v-show="seccionAgenda === 'mensajes' && !sinConexion" id="mensajes" class="panel" aria-labelledby="titulo-mensajes">
            <div class="barra">
              <h2 id="titulo-mensajes">Bandeja de mensajes</h2>
              <div class="acciones">
                <button type="button" class="secundario" :disabled="ocupado" @click="ejecutar(async () => { bandeja = await api('/api/admin/agenda/mensajes') })">Actualizar</button>
                <button type="button" :disabled="ocupado || !bandeja.contactos.length" @click="abrirMensaje">+ Nuevo mensaje</button>
              </div>
            </div>
            <p v-if="!bandeja.contactos.length">No hay contactos disponibles para enviar mensajes.</p>
            <dialog ref="dialogoMensaje" aria-labelledby="titulo-nuevo-mensaje" @close="cerrarMensaje" @cancel="ocupado && $event.preventDefault()">
              <div class="barra"><h2 id="titulo-nuevo-mensaje">Nuevo mensaje</h2><button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="dialogoMensaje.close()">Cerrar</button></div>
              <p v-if="error && mensajeAbierto" role="alert">{{ error }}</p>
            <form @submit.prevent="enviarMensaje">
              <label>Para
                <select v-model="destinatario" required>
                  <option disabled value="">Elegí un contacto</option>
                  <option v-for="contacto in bandeja.contactos" :key="contacto.id" :value="contacto.id">{{ contacto.nombre }}</option>
                </select>
              </label>
              <label>Mensaje <textarea v-model="texto" maxlength="2000" rows="3" required></textarea></label>
              <button type="submit" :disabled="ocupado" class="boton-formulario boton-formulario--guardar">Enviar mensaje</button>
            </form>
            </dialog>
            <p v-if="!bandeja.mensajes.length">Todavía no hay mensajes.</p>
            <ul v-else class="mensajes">
              <li v-for="mensaje in bandeja.mensajes" :key="mensaje.id">
                <strong>{{ Number(mensaje.enviado) ? 'Para' : 'De' }} {{ mensaje.contacto }}</strong>
                <p>{{ mensaje.texto }}</p>
              </li>
            </ul>
        </section>

        <dialog ref="dialogoHojaDia" class="modal-hoja-dia" aria-labelledby="titulo-hoja-dia" @close="hojaDiaAbierta = false" @cancel="ocupado && $event.preventDefault()">
          <div class="barra-acciones-hoja no-imprimir">
            <div class="titulo-modal">
              <h2 id="titulo-hoja-dia">Hoja del día · Agenda Zenli</h2>
              <small>Planilla diaria para trabajo en gabinete y control de jornada</small>
            </div>
            <div class="acciones">
              <button type="button" class="boton-imprimir-hoja" @click="imprimirHojaDelDia">
                🖨️ Imprimir / Guardar PDF
              </button>
              <button type="button" class="boton-formulario boton-formulario--cancelar" @click="dialogoHojaDia.close()">
                Cerrar
              </button>
            </div>
          </div>

          <article class="hoja-papel-agenda">
            <header class="encabezado-hoja">
              <div class="logo-y-marca">
                <img class="icono-loto-hoja" :src="lotoUrl" alt="Zenli">
                <div>
                  <h1 class="marca-zenli-hoja">ZENLI MASOTERAPIA</h1>
                  <p class="sede-zenli-hoja">Sede Mendoza · Planilla de Jornada</p>
                </div>
              </div>
              <div class="caja-fecha-hoja">
                <span class="fecha-dia-semana">{{ fechaFormateadaHoja.semana }}</span>
                <span class="fecha-dia-numero">{{ fechaFormateadaHoja.dia }}</span>
                <span class="fecha-mes-ano">{{ fechaFormateadaHoja.mesAno }}</span>
              </div>
            </header>

            <div class="franja-meta-hoja">
              <div class="meta-item">
                <span class="meta-etiqueta">Profesional:</span>
                <strong class="meta-valor">{{ nombreProfesionalEnVista }}</strong>
              </div>
              <div class="meta-item">
                <span class="meta-etiqueta">Turnos programados:</span>
                <strong class="meta-valor">{{ turnosValidosHoja.length }}</strong>
              </div>
              <div class="meta-item">
                <span class="meta-etiqueta">Señas abonadas:</span>
                <strong class="meta-valor">{{ senasPagadasHoja }} de {{ turnosValidosHoja.length }}</strong>
              </div>
              <div v-if="feriadoSeleccionado" class="meta-item meta-feriado">
                <span class="meta-etiqueta">Atención:</span>
                <strong class="meta-valor">Feriado declarado</strong>
              </div>
            </div>

            <div class="contenedor-tabla-hoja">
              <table class="tabla-hoja-agenda">
                <thead>
                  <tr>
                    <th class="col-hora">Horario</th>
                    <th class="col-cliente">Cliente</th>
                    <th class="col-telefono">Teléfono</th>
                    <th class="col-servicio">Tratamiento / Servicio</th>
                    <th class="col-espacio">Espacio</th>
                    <th class="col-profesional">Profesional</th>
                    <th class="col-sena">Seña</th>
                    <th class="col-asistencia">Asistencia</th>
                    <th class="col-notas">Observaciones de sesión</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!turnosDia.length">
                    <td colspan="9" class="sin-turnos-hoja">No hay turnos registrados para esta fecha.</td>
                  </tr>
                  <tr v-for="item in turnosDia" :key="item.id" :class="{ 'fila-bloqueo': item.bloqueado, 'fila-preparacion': item.esPreparacion }">
                    <td class="col-hora celda-hora">
                      <strong>{{ horarioVisible(item) }}</strong>
                    </td>
                    <template v-if="item.bloqueado">
                      <td colspan="8" class="celda-bloqueo-texto">
                        ⛔ Horario no disponible · {{ item.profesionales }}
                      </td>
                    </template>
                    <template v-else-if="item.esPreparacion">
                      <td colspan="8" class="celda-preparacion-texto">
                        🧴 {{ item.tipoPreparacion === 'previa' ? 'Preparación previa' : 'Preparación posterior' }} de espacio: {{ item.espacio }}
                      </td>
                    </template>
                    <template v-else>
                      <td class="col-cliente">
                        <strong>{{ item.cliente }}</strong>
                        <div v-if="item.cliente_no_contactar" class="aviso-hoja-no-contactar">🚫 NO CONTACTAR</div>
                      </td>
                      <td class="col-telefono">
                        {{ item.cliente_telefono || '—' }}
                      </td>
                      <td class="col-servicio">
                        {{ item.servicio }}
                        <small class="minutos-duracion">({{ item.duracion }} min)</small>
                        <div v-if="item.promocion_nombre" class="promo-hoja">🏷️ {{ item.promocion_nombre }}</div>
                      </td>
                      <td class="col-espacio">
                        {{ item.espacio }}
                      </td>
                      <td class="col-profesional">
                        {{ item.profesionales }}
                      </td>
                      <td class="col-sena">
                        <span v-if="item.sena_pagada" class="sena-si">
                          ✓ Pagada<template v-if="item.sena_importe_centavos"> ${{ importeVisible(item.sena_importe_centavos) }}</template>
                        </span>
                        <span v-else class="sena-no">
                          [ ] Pendiente<template v-if="item.sena_importe_centavos"> ${{ importeVisible(item.sena_importe_centavos) }}</template>
                        </span>
                      </td>
                      <td class="col-asistencia">
                        <span v-if="item.asistencia" class="asistencia-impresa">{{ estadosAsistencia[item.asistencia] }}</span>
                        <span v-else class="casilleros-asistencia">[ ] Asistió &nbsp; [ ] Ausente</span>
                      </td>
                      <td class="col-notas celda-renglones">
                        <div class="linea-punteada"></div>
                        <div class="linea-punteada"></div>
                      </td>
                    </template>
                  </tr>
                </tbody>
              </table>
            </div>

            <footer class="pie-hoja-agenda">
              <div class="bloque-anotaciones">
                <h3>Anotaciones de la jornada (zonas de dolor, preferencias, productos sugeridos):</h3>
                <div class="renglon-cuaderno"></div>
                <div class="renglon-cuaderno"></div>
                <div class="renglon-cuaderno"></div>
              </div>
              <div class="bloque-cierre">
                <div class="checks-cierre">
                  <span>[ ] Planilla y caja controladas</span>
                  <span>[ ] Gabinetes e insumos listos</span>
                </div>
                <div class="firma-responsable">
                  <span>Generado por: <strong>{{ identidad }}</strong></span>
                </div>
              </div>
            </footer>
          </article>
        </dialog>

        <dialog ref="dialogoRecordatorio" class="modal-recordatorio" aria-labelledby="titulo-recordatorio-wa"
          @close="cerrarRecordatorio" @cancel="guardandoPlantilla && $event.preventDefault()">
          <template v-if="turnoRecordatorio">
            <div class="barra">
              <h2 id="titulo-recordatorio-wa">Recordar turno por WhatsApp</h2>
              <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="guardandoPlantilla" @click="dialogoRecordatorio.close()">Cerrar</button>
            </div>
            <p class="resumen-turno-recordatorio">
              <strong>{{ turnoRecordatorio.cliente }}</strong>
              <span>· {{ turnoRecordatorio.cliente_telefono }}</span>
              <span>· {{ turnoRecordatorio.servicio }} ({{ horarioVisible(turnoRecordatorio) }})</span>
            </p>
            <div v-if="turnoRecordatorio.cliente_no_contactar" class="alerta-recordatorio-no-contactar" role="alert">
              <p><strong>🚫 Atención: este cliente solicitó NO ser contactado.</strong></p>
              <p>Para evitar enviar recordatorios por error, confirmá explícitamente si realmente necesitás escribirle.</p>
              <label class="opcion-confirmar-no-contactar">
                <input v-model="confirmarNoContactar" type="checkbox">
                <span>Confirmo que necesito abrir WhatsApp para este cliente de todos modos.</span>
              </label>
            </div>
            <p v-if="errorRecordatorio" role="alert">{{ errorRecordatorio }}</p>
            <p v-if="avisoRecordatorio" class="aviso-recordatorio-ok" role="status">{{ avisoRecordatorio }}</p>
            <form class="form-recordatorio" @submit.prevent="enviarRecordatorioWhatsApp">
              <label>
                Mensaje precargado (podés editarlo libremente antes de abrir WhatsApp)
                <textarea v-model="textoRecordatorio" rows="4" maxlength="1200" required :disabled="guardandoPlantilla"></textarea>
              </label>
              <div class="acciones-recordatorio">
                <button type="button" class="secundario" :disabled="guardandoPlantilla" @click="restaurarTextoRecordatorio">Restaurar texto</button>
                <div class="acciones">
                  <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="guardandoPlantilla" @click="dialogoRecordatorio.close()">Cancelar</button>
                  <button type="submit" class="boton-wa-enviar" :disabled="guardandoPlantilla || !textoRecordatorio.trim() || (turnoRecordatorio.cliente_no_contactar && !confirmarNoContactar)">
                    💬 Abrir WhatsApp
                  </button>
                </div>
              </div>
            </form>
            <div v-if="usuario.admin" class="bloque-plantilla-centro">
              <button type="button" class="secundario boton-toggle-plantilla" :disabled="guardandoPlantilla" @click="editandoPlantilla = !editandoPlantilla">
                {{ editandoPlantilla ? 'Ocultar plantilla predeterminada' : '✏️ Editar texto predeterminado del centro' }}
              </button>
              <form v-if="editandoPlantilla" class="form-plantilla-centro" @submit.prevent="guardarPlantillaCentro">
                <label>
                  Plantilla predeterminada para todos los recordatorios
                  <textarea v-model="plantillaBorrador" rows="3" maxlength="600" :disabled="guardandoPlantilla"></textarea>
                </label>
                <small class="variables-plantilla">
                  Variables disponibles: <code>{cliente}</code>, <code>{servicio}</code>, <code>{dia}</code>, <code>{hora}</code>, <code>{profesional}</code>, <code>{promocion}</code>. Dejá vacío para restaurar el texto inicial.
                </small>
                <div class="acciones">
                  <button type="submit" class="boton-formulario boton-formulario--guardar" :disabled="guardandoPlantilla">Guardar plantilla</button>
                  <button type="button" class="secundario" :disabled="guardandoPlantilla" @click="plantillaBorrador = PLANTILLA_RECORDATORIO_DEFECTO">Usar texto inicial</button>
                </div>
              </form>
            </div>
          </template>
        </dialog>

        <dialog ref="dialogoHistorialRapido" class="modal-historial-rapido" aria-labelledby="titulo-historial-rapido"
          @close="cerrarHistorialRapido">
          <div class="barra">
            <h2 id="titulo-historial-rapido">
              Historial rápido · {{ historialRapido?.cliente?.nombre || clienteHistorialNombre }}
              <span v-if="historialRapido?.cliente?.no_contactar" class="badge-no-contactar">🚫 No contactar</span>
            </h2>
            <button type="button" class="boton-formulario boton-formulario--cancelar" @click="dialogoHistorialRapido.close()">Cerrar</button>
          </div>
          <p v-if="cargandoHistorialRapido" role="status">Cargando historial…</p>
          <p v-else-if="errorHistorialRapido" role="alert">{{ errorHistorialRapido }}</p>
          <template v-else-if="historialRapido">
            <p v-if="historialRapido.cliente.telefono || historialRapido.cliente.email" class="contacto-rapido">
              <span v-if="historialRapido.cliente.telefono">📞 {{ historialRapido.cliente.telefono }}</span>
              <span v-if="historialRapido.cliente.email">✉️ {{ historialRapido.cliente.email }}</span>
            </p>
            <div v-if="historialRapido.resumen" class="resumen-rapido-pildoras">
              <span class="pildora-rapida"><strong>{{ historialRapido.resumen.total }}</strong> {{ historialRapido.resumen.total === 1 ? 'turno' : 'turnos' }}</span>
              <span v-if="historialRapido.resumen.atendidos" class="pildora-rapida pildora-rapida--atendido"><strong>{{ historialRapido.resumen.atendidos }}</strong> {{ historialRapido.resumen.atendidos === 1 ? 'atendido' : 'atendidos' }}</span>
              <span v-if="historialRapido.resumen.programados" class="pildora-rapida"><strong>{{ historialRapido.resumen.programados }}</strong> {{ historialRapido.resumen.programados === 1 ? 'programado' : 'programados' }}</span>
              <span v-if="historialRapido.resumen.ausentes" class="pildora-rapida pildora-rapida--ausente"><strong>{{ historialRapido.resumen.ausentes }}</strong> {{ historialRapido.resumen.ausentes === 1 ? 'ausente' : 'ausentes' }}</span>
              <span v-if="historialRapido.resumen.cancelados" class="pildora-rapida"><strong>{{ historialRapido.resumen.cancelados }}</strong> {{ historialRapido.resumen.cancelados === 1 ? 'cancelado' : 'cancelados' }}</span>
            </div>

            <section class="bloque-historial-rapido">
              <h3>Últimas observaciones</h3>
              <p v-if="!historialRapido.observaciones.length" class="texto-suave-modal">Sin observaciones cargadas.</p>
              <ul v-else class="lista-notas-rapidas">
                <li v-for="nota in historialRapido.observaciones.slice(0, 3)" :key="nota.id">
                  <small>{{ fechaHoraHistorial.format(new Date(nota.creado_en)) }}</small>
                  <p>{{ nota.texto }}</p>
                </li>
              </ul>
              <small v-if="historialRapido.observaciones.length > 3">Hay {{ historialRapido.observaciones.length - 3 }} observaciones más en la ficha completa.</small>
            </section>

            <section class="bloque-historial-rapido">
              <h3>Últimos turnos</h3>
              <p v-if="!historialRapido.turnos.length" class="texto-suave-modal">Sin turnos vinculados.</p>
              <ul v-else class="lista-turnos-rapidos">
                <li v-for="item in historialRapido.turnos.slice(0, 6)" :key="item.id">
                  <div>
                    <strong>{{ item.servicio }}</strong>
                    <span v-if="item.promocion_nombre" class="badge-promocion">🏷️ {{ item.promocion_nombre }}</span>
                    <small>
                      {{ fechaHoraHistorial.format(new Date(item.inicio)) }} · {{ item.cancelado_en ? 'Cancelado' : (estadosAsistencia[item.asistencia] ?? item.asistencia) }}
                      <template v-if="item.profesionales"> · {{ item.profesionales }}</template>
                    </small>
                    <small v-if="!item.cancelado_en && (item.sena_pagada || item.sena_importe_centavos != null)">
                      Seña: {{ item.sena_pagada ? 'pagada' : 'pendiente' }}<template v-if="item.sena_importe_centavos != null"> · $ {{ importeVisible(item.sena_importe_centavos) }}</template>
                    </small>
                  </div>
                  <button v-if="!item.cancelado_en && !modoDemo" type="button" class="secundario" @click="verTurnoDesdeHistorial(item)">Ver turno</button>
                </li>
              </ul>
            </section>

            <div class="acciones-historial-rapido">
              <button v-if="!modoDemo" type="button" class="secundario" @click="abrirFichaDesdeHistorial(historialRapido.cliente.id)">Abrir ficha completa →</button>
              <button type="button" class="boton-formulario boton-formulario--cancelar" @click="dialogoHistorialRapido.close()">Cerrar</button>
            </div>
          </template>
        </dialog>
      </template>
    </main>
    </LayoutAdministracion>
  </div>
</template>

<style scoped>
.agenda main > :is(h1, [role=status]) { color: #fff3d8; text-shadow: 0 1px 4px #03130e; }
.cabecera-zenli { position: relative; display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 1rem; padding: .9rem max(1rem, (100% - 94rem) / 2); background: #08251b66; border-bottom: 1px solid #c49d544f; color: #fff3d8; }
.marca-zenli { grid-column: 2; color: #efcf88; text-align: center; text-decoration: none; display: grid; justify-items: center; }
.marca-zenli strong { font: 400 clamp(2.7rem, 5vw, 4rem)/.95 Georgia, serif; }
.marca-zenli small { margin-top: .35rem; text-transform: uppercase; letter-spacing: .17em; font-size: .58rem; }
.loto { position: relative; width: 2.5rem; height: 1rem; display: block; }
.loto::before, .loto::after, .loto i { content: ''; width: .78rem; height: .78rem; border: 1px solid currentColor; border-radius: 85% 0 85% 0; position: absolute; left: 50%; bottom: .1rem; }
.loto i { transform: translateX(-50%) rotate(-45deg); bottom: .25rem; }
.loto::before { transform: translateX(-105%) rotate(-78deg); }
.loto::after { transform: translateX(4%) rotate(-12deg); }
.cuenta-zenli { position: relative; justify-self: end; min-width: 0; z-index: 5; }
.cuenta-zenli summary { display: flex; align-items: center; gap: .65rem; padding: .55rem .8rem; border: 1px solid #d8bc7855; border-radius: .7rem; background: #0b2b20; cursor: pointer; list-style: none; }
.cuenta-zenli summary::-webkit-details-marker { display: none; }
.avatar { border-radius: 50%; background: #dfb969; color: #15372a; min-width: 1.8rem; height: 1.8rem; display: grid; place-items: center; font-weight: 750; }
.identidad { min-width: 0; display: grid; font-size: .82rem; overflow-wrap: anywhere; }
.identidad small { color: #e8d8b2; }
.flecha-perfil { width: .42rem; height: .42rem; border: solid #e8d8b2; border-width: 0 2px 2px 0; transform: rotate(45deg); margin: .13rem auto .18rem; }
.cuenta-zenli[open] .flecha-perfil { transform: translateY(.15rem) rotate(225deg); }
.opciones-perfil { position: absolute; top: calc(100% + .4rem); right: 0; width: min(16rem, calc(100vw - 2rem)); max-height: 65dvh; overflow-y: auto; padding: .35rem; background: #fffaf1; border: 1px solid #ded9cc; border-radius: .65rem; box-shadow: 0 .6rem 1.7rem #102c2240; }
.opciones-perfil button { display: block; width: 100%; text-align: left; padding: .55rem .65rem; color: #214d3a; background: transparent; border: 0; font-size: .85rem; overflow-wrap: anywhere; cursor: pointer; }
.opciones-perfil button:hover, .opciones-perfil [aria-pressed=true] { background: #e5eee4; }
.opciones-perfil [aria-pressed=true] { font-weight: 750; }
.vistas-perfil { padding-bottom: .25rem; margin-bottom: .22rem; border-bottom: 1px solid #ded9cc; }
.cuenta-zenli :is(summary, button):focus-visible { outline: 2px solid #b48b3d; outline-offset: 2px; }
.agenda :deep(.estructura) { width: min(100% - 2rem, 98rem); }
.agenda :deep(nav[aria-label="Menú de administración"]) { background: #103629; border-color: #264d3d; }
.agenda :deep(nav[aria-label="Menú de administración"] a) { color: #fbefcf; }
.agenda :deep(nav[aria-label="Menú de administración"] a:hover) { background: #23513c; }
.agenda :deep(nav[aria-label="Menú de administración"] [aria-current]) { background: #294f3c; box-shadow: inset 3px 0 #dfb969; }
.agenda :deep(nav[aria-label="Menú de administración"] p) { color: #e0bd77; }
.tablero { display: grid; grid-template-columns: minmax(0, 1fr) minmax(10rem, 13rem); grid-template-areas: "calendario acciones" "calendario resumen"; grid-template-rows: auto 1fr; gap: .9rem; align-items: start; }
.panel-calendario { grid-area: calendario; min-width: 0; }
.columna-resumen { grid-area: resumen; }
.cabecera-calendario h1 { margin: 0 0 .15rem; font-size: clamp(1.8rem, 3vw, 2.55rem); }
.cabecera-calendario p { margin: 0; color: #56645a; }
.selector-vista { display: flex; gap: .12rem; border: 1px solid #ded9cc; padding: .16rem; border-radius: 2rem; background: #f3eee3; }
.selector-vista button { border: 0; border-radius: 2rem; background: transparent; color: #244437; padding: .4rem .65rem; }
.selector-vista button[aria-pressed=true] { background: #174334; color: #fff9e7; }
.panel.acciones-rapidas { grid-area: acciones; display: grid; gap: .5rem; margin-bottom: 0; }
.acciones-rapidas > :is(button, a) { width: 100%; text-align: center; font-size: .85rem; }
.acciones-rapidas .nuevo-turno { background: linear-gradient(#ebc77c,#d7a546); border-color: #b4832d; color: #2f2415; font-weight: 750; }
.nuevo-turno span { margin-right: .15rem; }
.solicitudes p { margin: 0; color: #56645a; font-size: .86rem; }
.resumen { margin: 0; }
.resumen div { display: flex; justify-content: space-between; gap: .3rem; border-top: 1px solid #e4dac3; padding-block: .45rem; font-size: .85rem; }
.resumen dd { margin: 0; font-weight: 750; }
.leyenda { display: flex; gap: .5rem 1rem; flex-wrap: wrap; padding: 0; list-style: none; font-size: .76rem; }
.leyenda li { display: inline-flex; align-items: center; gap: .32rem; }
.leyenda i { width: .9rem; height: .65rem; border-radius: .2rem; }
.muestra-turno { background: #a9cfae; }.muestra-equipo { background: #e7cb89; }.muestra-bloqueo { background: #deb4b6; }.muestra-bloqueo-espacio { background: #deb688; }.muestra-preparacion-previa { background: #b7cce0; }.muestra-preparacion { background: #ccbbd6; }
.muestra-sin-atencion { background: repeating-linear-gradient(135deg, #f0eee7 0 3px, #d7d4ca 3px 4px); border: 1px solid #cfcbbf; }
.aviso-ocupacion { margin: 0; padding: .65rem; border: 1px solid #dbb976; border-radius: .4rem; background: #fcf0d4; color: #573b17; }
.ocupacion-copiada { background: #f5efe3; border: 1px solid #e4dac3; border-radius: .55rem; padding: .65rem .85rem; margin-block: .75rem; }
.ocupacion-copiada h2, .ocupacion-copiada p { margin: .3rem 0; }
.mes-sin-atencion { color: #59655e; }
.icono-loto { width: 1rem; height: 1rem; vertical-align: middle; }
.turnos li:focus { outline: 2px solid #916119; outline-offset: 1px; }
@media (max-width: 75rem) {
  .tablero { grid-template-columns: minmax(0, 1fr); grid-template-areas: "acciones" "calendario" "resumen"; grid-template-rows: auto; }
  .columna-resumen { display: flex; gap: .55rem; flex-wrap: wrap; align-items: start; }
  .columna-resumen .panel { margin-bottom: 0; }
  .panel.acciones-rapidas { display: flex; flex-wrap: wrap; }
  .acciones-rapidas > :is(button, a) { width: auto; }
  .columna-resumen section { flex: 1; }
  .resumen { display: flex; gap: .45rem .9rem; flex-wrap: wrap; }
}
@media (max-width: 42rem) {
  .cabecera-zenli { grid-template-columns: auto 1fr; }
  .marca-zenli { grid-column: 1; }
  .avatar { display: none; }
  .cuenta-zenli summary { padding-inline: .55rem; }
}
main { padding-block: clamp(1.25rem, 4vw, 2.6rem); }
h1, h2 { font-family: Georgia, serif; }
h1 { margin-top: 0; }
h2, p { margin-block: 0 .6rem; }
.panel { padding: 1rem; background: #fffaf1; border: 1px solid #e4dac3; border-radius: .9rem; margin-bottom: 1rem; }
.barra { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; }
form, label { display: grid; gap: .35rem; }
form { gap: .8rem; }
.opcion { display: flex; gap: .5rem; align-items: center; margin-block: .3rem; }
fieldset { border: 1px solid #e4dac3; border-radius: .4rem; min-width: 0; }
input, select, textarea, button { font: inherit; }
input:not([type=checkbox], [type=radio]), select, textarea { min-width: 0; padding: .5rem; border: 1px solid #a4ad9f; border-radius: .35rem; background: #fffdf7; }
button { width: fit-content; padding: .6rem .8rem; border: 1px solid #214d3a; border-radius: .4rem; background: #214d3a; color: white; }
button:disabled { opacity: .55; }
.turnos { list-style: none; padding: 0; margin: 0; }
.turnos li { display: grid; grid-template-columns: minmax(5rem, 7rem) minmax(0, 1fr) auto; align-items: start; overflow-wrap: anywhere; gap: .6rem; padding-block: .65rem; border-top: 1px solid #e4dac3; }
.asistencia { display: inline-block; width: fit-content; border-radius: .35rem; padding: .12rem .4rem; background: #eee8db; color: #3e493e; font-weight: 700; }
.asistencia.atendido { background: #dceadf; color: #143c2a; }
.asistencia.ausente { background: #f9e3df; color: #75271f; }
.resultados-turnos p { margin: .25rem 0; }
.detalle-turno { display: flex; flex-wrap: wrap; align-items: baseline; gap: .35rem 1rem; }
.enlace-accion { display: inline-block; padding: .6rem .8rem; border: 1px solid #214d3a; border-radius: .4rem; background: #fffaf1; color: #214d3a; text-decoration: none; }
.enlace-accion:hover { background: #e5eee4; }
.secundario { background: #fffaf1; color: #214d3a; }
.acciones { display: flex; flex-wrap: wrap; gap: .4rem; }
.mensajes { list-style: none; padding: 0; }
.mensajes li { padding-top: .5rem; border-top: 1px solid #e4dac3; }
.mensajes p { white-space: pre-wrap; overflow-wrap: anywhere; }
[role=alert] { background: #f9e3df; padding: .65rem; }
[role=status] { padding: .45rem; }
.cabecera-calendario, .controles-calendario { margin-bottom: .8rem; }
.calendario { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .3rem; margin-block: .8rem 1rem; }
.celda { display: grid; align-content: start; gap: .25rem; width: 100%; min-height: 4rem; padding: .4rem; text-align: left; color: #15372a; border-color: #ddd4bd; background: #fffdf7; overflow-wrap: anywhere; }
.celda[aria-pressed=true] { outline: 2px solid #214d3a; outline-offset: -2px; }
.celda.propia, .turnos li.propio { background: #e5f2e6; }
.turnos li.propio { border-left: 4px solid #286644; padding-left: .5rem; }
.dia-semana { text-align: center; font-size: .8rem; font-weight: 700; }
.mio { display: inline-block; width: fit-content; border-radius: .25rem; padding: .1rem .25rem; background: #d2ead7; color: #134627; font-weight: 700; }
.turnos li.bloqueado { background: #f4e8d6; border-left: 4px solid #95642d; padding-left: .5rem; }
.turnos li.bloqueo-espacio { background: #f9ecdc; border-left-color: #a35a1d; }
.marca-bloqueo { color: #61411b; font-weight: 700; }
.detalle-dia { margin-top: 1rem; }
.cabecera-detalle-dia { margin-top: 1rem; margin-bottom: .4rem; }
.boton-hoja-dia { font-size: .85rem; padding: .35rem .65rem; }
.boton-hoja-dia-rapida { background: #fffaf1; color: #174334; font-weight: 600; }
.boton-wa-turno {
  display: inline-flex;
  align-items: center;
  gap: .3rem;
  padding: .2rem .55rem;
  background: #25d366;
  color: #072a15;
  font-size: .8rem;
  font-weight: 600;
  border-radius: .35rem;
  text-decoration: none;
  border: 1px solid #1ebe5d;
  line-height: 1.2;
}
.boton-wa-turno:hover { background: #20ba59; color: #000; }
.boton-wa-turno--precaucion { background: #fce8e6; border-color: #f1b3ad; color: #8a2a20; }
.boton-wa-turno--precaucion:hover { background: #f8d5d1; color: #641911; }
.alerta-wa-no-contactar { font-weight: 800; margin-left: .15rem; }
.badge-no-contactar { display: inline-block; padding: .15rem .45rem; background: #fae2dc; color: #8e1c13; font-size: .75rem; font-weight: 700; border-radius: .3rem; margin-left: .45rem; vertical-align: middle; }
.modal-confirmar-wa { width: min(calc(100% - 1.5rem), 32rem); padding: 1.5rem; border: 2px solid #e27a6e; border-radius: .85rem; background: #fffbf9; color: #211210; box-shadow: 0 1rem 3rem rgba(80, 20, 10, .25); }
.caja-confirmar-wa { display: flex; flex-direction: column; gap: .9rem; text-align: center; }
.icono-alerta-wa { font-size: 2.5rem; line-height: 1; }
.caja-confirmar-wa h3 { margin: 0; font-size: 1.25rem; color: #8a2016; }
.advertencia-wa { margin: 0; font-size: .95rem; line-height: 1.4; color: #3b1915; }
.detalle-advertencia-wa { margin: 0; font-size: .85rem; line-height: 1.35; color: #69433e; background: #fdedea; padding: .65rem .85rem; border-radius: .4rem; border-left: 3px solid #d45b4e; text-align: left; }
.acciones-modal-wa { display: flex; flex-direction: column; gap: .6rem; margin-top: .5rem; }
.boton-forzar-wa { background: transparent; border: 1px solid #d45b4e; color: #8a2016; padding: .5rem .8rem; font-size: .85rem; border-radius: .45rem; cursor: pointer; transition: background .15s; }
.boton-forzar-wa:hover { background: #fbe6e3; }
.fila-titulo-conmutador {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.conmutador-rapido-agenda {
  display: inline-flex;
  gap: .25rem;
  background: #f0e9dc;
  border: 1px solid #dcd2be;
  padding: .2rem;
  border-radius: 2rem;
}
.chip-vista {
  border: 0;
  border-radius: 1.5rem;
  background: transparent;
  color: #264a39;
  padding: .3rem .75rem;
  font-size: .8rem;
  font-weight: 600;
  cursor: pointer;
  transition: all .15s ease;
}
.chip-vista:hover {
  background: #e4dac5;
  color: #123023;
}
.chip-vista.activo {
  background: #174334;
  color: #fff9e7;
  font-weight: 750;
  box-shadow: 0 1px 3px rgba(0,0,0,.15);
}

.banner-estado-cabina {
  display: flex;
  align-items: center;
  gap: .75rem;
  padding: .65rem 1rem;
  border-radius: .65rem;
  margin-block: .6rem .8rem;
}
.banner-estado-cabina--en_curso {
  background: #edf7ef;
  border: 1px solid #a3d9af;
  color: #0e3d24;
}
.banner-estado-cabina--proximo {
  background: #fdf6ea;
  border: 1px solid #ebcf9b;
  color: #4b3211;
}
.icono-cabina { font-size: 1.4rem; line-height: 1; flex-shrink: 0; }
.info-cabina { display: flex; flex-direction: column; gap: .1rem; }
.info-cabina strong { font-size: .92rem; }
.info-cabina small { font-size: .8rem; opacity: .9; }
.destacado-tiempo { font-weight: 700; text-decoration: underline; }

.barra-filtros-jornada {
  display: flex;
  flex-wrap: wrap;
  gap: .35rem;
  margin-block: .4rem .8rem;
}
.chip-filtro {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  border: 1px solid #ded6c5;
  border-radius: 2rem;
  background: #fffdf9;
  color: #214d3a;
  padding: .25rem .65rem;
  font-size: .78rem;
  font-weight: 600;
  cursor: pointer;
  transition: all .15s;
}
.chip-filtro:hover { background: #f4ecdf; }
.chip-filtro.activo {
  background: #174334;
  border-color: #174334;
  color: #fff9e7;
}
.chip-filtro--alerta {
  color: #8c2a1e;
  border-color: #f1c5be;
}
.chip-filtro--alerta.activo {
  background: #9b281d;
  border-color: #9b281d;
  color: white;
}
.conteo-chip {
  display: inline-block;
  padding: .05rem .35rem;
  border-radius: 1rem;
  background: rgba(0,0,0,.08);
  font-size: .72rem;
}
.chip-filtro.activo .conteo-chip {
  background: rgba(255,255,255,.25);
}
.aviso-filtro-vacio {
  display: flex;
  align-items: center;
  gap: .6rem;
  padding: .6rem .8rem;
  background: #fbf5ea;
  border: 1px solid #ecd8b8;
  border-radius: .45rem;
  color: #5d421a;
  font-size: .85rem;
}
.boton-quitar-filtro {
  font-size: .8rem;
  padding: .25rem .5rem;
}

.alerta-cabina {
  display: inline-flex;
  align-items: flex-start;
  gap: .4rem;
  padding: .3rem .6rem;
  background: #fff3e0;
  border-left: 3px solid #f57c00;
  border-radius: .3rem;
  color: #5d3600;
  font-size: .82rem;
  margin-block: .2rem;
  line-height: 1.35;
}
.icono-alerta-cabina { font-size: .95rem; line-height: 1; flex-shrink: 0; }
.visita-previa {
  display: block;
  color: #446654;
  font-size: .78rem;
  font-style: italic;
  margin-top: .1rem;
}
.caja-asistencia-sena {
  display: inline-block;
  background: #eef7f0;
  border: 1px solid #bce1c5;
  border-radius: .35rem;
  padding: .35rem .6rem;
  font-size: .85rem;
  color: #15452b;
  margin-block: .35rem;
}
.solicitudes--compacto .cabecera-solicitudes-compacta {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: .25rem;
}
.solicitudes--compacto h2 { margin: 0; font-size: 1.05rem; }
.badge-solicitudes-cero {
  font-size: .75rem;
  font-weight: 700;
  color: #63756a;
  background: #e9e3d7;
  padding: .15rem .45rem;
  border-radius: .3rem;
}
.texto-solicitudes-vacio { font-size: .8rem; color: #6d7b73; margin: 0; }

.boton-telefono-turno { color: #214d3a; font-weight: 600; text-decoration: none; }
dialog { max-height: 88dvh; width: min(calc(100% - 1.5rem), 38rem); padding: 1.2rem; border: 1px solid #e4dac3; border-radius: .8rem; background: #fffaf1; color: #15372a; }
dialog::backdrop { background: #071b13a8; }
.resultado-disponibilidad { margin-top: 1rem; }
.resultado-disponibilidad h3 { font-size: .95rem; margin: .65rem 0 .3rem; }
.huecos { display: flex; flex-wrap: wrap; gap: .45rem; list-style: none; padding: 0; margin: .45rem 0; }
.huecos li { padding: .4rem .65rem; border-radius: .3rem; background: #e5f2e6; color: #15372a; font-variant-numeric: tabular-nums; }
dialog form { margin-top: .7rem; }

/* Estilo Hoja de Agenda física / Printable daily agenda */
.modal-hoja-dia {
  width: min(calc(100% - 2rem), 66rem) !important;
  max-height: 94dvh;
  padding: 1.2rem;
  background: #fdfaf3;
  color: #1a2a22;
  border: 1px solid #d4c7b0;
  border-radius: .8rem;
  box-shadow: 0 1rem 3rem rgba(11, 43, 32, .25);
  overflow-y: auto;
}
.barra-acciones-hoja {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: .8rem;
  padding-bottom: .8rem;
  margin-bottom: 1rem;
  border-bottom: 2px solid #e2d7c3;
}
.barra-acciones-hoja h2 { margin: 0; font-size: 1.25rem; }
.barra-acciones-hoja small { color: #625d52; }
.boton-imprimir-hoja {
  background: #174334;
  color: #fff9e7;
  font-weight: 600;
  cursor: pointer;
  border: 1px solid #0f2e23;
  padding: .5rem .9rem;
  border-radius: .4rem;
}
.boton-imprimir-hoja:hover { background: #215a46; }

.hoja-papel-agenda {
  background: #fffdf9;
  border: 1px solid #e0d6c3;
  border-radius: .4rem;
  padding: clamp(.85rem, 3vw, 1.4rem);
  font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  box-shadow: 0 2px 8px rgba(0,0,0,.03);
}
.encabezado-hoja {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: .75rem;
  border-bottom: 3px double #d8bc78;
  padding-bottom: .8rem;
  margin-bottom: .9rem;
}
.logo-y-marca {
  display: flex;
  align-items: center;
  gap: .8rem;
}
.icono-loto-hoja {
  width: 2.4rem;
  height: 2.4rem;
}
.marca-zenli-hoja {
  margin: 0;
  font-family: Georgia, serif;
  font-size: 1.45rem;
  color: #0b2b20;
  letter-spacing: .08em;
}
.sede-zenli-hoja {
  margin: 0;
  font-size: .82rem;
  color: #796644;
  text-transform: uppercase;
  letter-spacing: .1em;
}
.caja-fecha-hoja {
  text-align: right;
  background: #fbf5e8;
  border: 1px solid #dfcfad;
  border-radius: .5rem;
  padding: .4rem .9rem;
  display: grid;
  justify-items: end;
}
.fecha-dia-semana {
  font-size: .85rem;
  font-weight: 700;
  color: #174334;
  text-transform: capitalize;
}
.fecha-dia-numero {
  font-size: 1.8rem;
  font-family: Georgia, serif;
  font-weight: 700;
  line-height: 1;
  color: #0b2b20;
}
.fecha-mes-ano {
  font-size: .78rem;
  color: #605747;
  text-transform: capitalize;
}

.franja-meta-hoja {
  display: flex;
  flex-wrap: wrap;
  gap: 1.2rem;
  background: #f6efe1;
  border-radius: .35rem;
  padding: .45rem .8rem;
  font-size: .82rem;
  margin-bottom: 1rem;
}
.meta-etiqueta { color: #5c5547; margin-right: .3rem; }
.meta-valor { color: #15372a; }
.meta-feriado { color: #8e4420; font-weight: 700; }

.contenedor-tabla-hoja {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  margin-bottom: 1.2rem;
  border-radius: .4rem;
  border: 1px solid #ddd1ba;
}

.tabla-hoja-agenda {
  width: 100%;
  min-width: 48rem;
  border-collapse: collapse;
  font-size: .83rem;
  margin-bottom: 0;
}
.tabla-hoja-agenda th {
  background: #15372a;
  color: #fcf6e8;
  font-weight: 600;
  text-align: left;
  padding: .5rem .45rem;
  border: 1px solid #0f2a20;
  font-size: .78rem;
  text-transform: uppercase;
  letter-spacing: .04em;
}
.tabla-hoja-agenda td {
  padding: .5rem .45rem;
  border: 1px solid #ddd1ba;
  vertical-align: top;
  background: #fffdf9;
}
.tabla-hoja-agenda tbody tr:nth-child(even) td {
  background: #faf6ed;
}
.celda-hora { white-space: nowrap; font-variant-numeric: tabular-nums; font-weight: 700; color: #0b2b20; }
.minutos-duracion { display: block; color: #625c50; font-size: .75rem; }
.sena-si { color: #166534; font-weight: 600; }
.sena-no { color: #854d0e; }
.asistencia-impresa { font-weight: 600; color: #15372a; }
.casilleros-asistencia { font-size: .75rem; color: #5a5242; white-space: nowrap; }
.sin-turnos-hoja { text-align: center; padding: 1.8rem; font-style: italic; color: #6b6352; }
.fila-bloqueo td { background: #fdf2e4 !important; color: #78350f; font-style: italic; }
.fila-preparacion td { background: #f0f7f3 !important; color: #166534; font-style: italic; }

.celda-renglones {
  min-width: 9rem;
}
.linea-punteada {
  border-bottom: 1px dashed #d1c5ae;
  height: 1.1rem;
}

.pie-hoja-agenda {
  margin-top: 1rem;
  padding-top: .9rem;
  border-top: 2px solid #dfd3bd;
  font-size: .8rem;
}
.bloque-anotaciones h3 {
  font-size: .82rem;
  font-family: Georgia, serif;
  margin: 0 0 .4rem;
  color: #2b251a;
}
.renglon-cuaderno {
  border-bottom: 1px solid #e2d7c3;
  height: 1.4rem;
}
.bloque-cierre {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 1rem;
  margin-top: 1rem;
  padding-top: .6rem;
  color: #4f4738;
}
.checks-cierre { display: flex; gap: 1.2rem; font-weight: 600; }
.firma-responsable { font-family: Georgia, serif; }

/* Impresión física de la hoja del día */
@media print {
  body * {
    visibility: hidden !important;
  }
  .modal-hoja-dia, .modal-hoja-dia * {
    visibility: visible !important;
  }
  .modal-hoja-dia {
    position: absolute !important;
    left: 0 !important;
    top: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
    border: none !important;
    box-shadow: none !important;
    background: #fff !important;
  }
  .hoja-papel-agenda {
    border: none !important;
    box-shadow: none !important;
    padding: 0 !important;
  }
  .contenedor-tabla-hoja {
    overflow: visible !important;
    border: none !important;
  }
  .tabla-hoja-agenda {
    min-width: 0 !important;
  }
  .no-imprimir {
    display: none !important;
  }
  @page {
    size: portrait;
    margin: 8mm;
  }
}

@media (max-width: 42rem) {
  .celda { font-size: .72rem; padding: .25rem; }
}
@media (max-width: 42rem) {
  .turnos li { grid-template-columns: 1fr; }
}

/* Modo Demo Interactivo */
.banner-modo-demo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
  border: 1px solid #f59e0b;
  border-radius: 8px;
  padding: 0.75rem 1.1rem;
  margin-bottom: 1rem;
  box-shadow: 0 2px 8px rgba(217, 119, 6, 0.12);
}
.caja-banner-demo {
  display: flex;
  align-items: center;
  gap: 0.85rem;
}
.icono-banner-demo {
  font-size: 1.6rem;
  line-height: 1;
}
.texto-banner-demo {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  color: #78350f;
}
.texto-banner-demo strong {
  font-size: 0.92rem;
  letter-spacing: 0.04em;
  color: #92400e;
}
.texto-banner-demo small {
  font-size: 0.84rem;
  color: #78350f;
  line-height: 1.35;
}
.boton-salir-demo {
  background: #d97706;
  color: #ffffff;
  border: none;
  border-radius: 6px;
  padding: 0.45rem 0.95rem;
  font-size: 0.86rem;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
  transition: background 0.15s ease;
}
.boton-salir-demo:hover {
  background: #b45309;
}
.boton-demo-rapida {
  border-color: #d97706 !important;
  color: #92400e !important;
  font-weight: 600;
}
.boton-demo-rapida:hover {
  background: #fef3c7 !important;
}
.boton-salir-demo-rapida {
  background: #d97706 !important;
  color: #ffffff !important;
  border: 1px solid #b45309 !important;
  border-radius: 6px;
  padding: 0.5rem 0.9rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease;
}
.boton-salir-demo-rapida:hover {
  background: #b45309 !important;
}
@media (max-width: 640px) {
  .banner-modo-demo {
    flex-direction: column;
    align-items: flex-start;
  }
  .boton-salir-demo {
    align-self: flex-end;
  }
}

.conmutador-tipo-modal {
  display: inline-grid;
  grid-template-columns: 1fr 1fr;
  gap: .3rem;
  background: #f1eee4;
  border: 1px solid #ded9cc;
  border-radius: .5rem;
  padding: .22rem;
  margin: .35rem 0 .75rem;
  width: 100%;
  box-sizing: border-box;
}
.conmutador-tipo-modal button {
  background: transparent;
  color: #254739;
  border: none;
  border-radius: .35rem;
  padding: .42rem .65rem;
  font-size: .86rem;
  font-weight: 600;
  cursor: pointer;
}
.conmutador-tipo-modal button.activo {
  background: #174334;
  color: #fff6dc;
  cursor: default;
  opacity: 1;
}
.fila-fecha-hora-prep {
  display: flex;
  flex-wrap: wrap;
  gap: .75rem;
  align-items: flex-end;
}
.badge-promocion {
  display: inline-flex;
  align-items: center;
  gap: .2rem;
  margin-left: .35rem;
  padding: .1rem .45rem;
  border-radius: 999px;
  background: #faebd4;
  border: 1px solid #d7b272;
  color: #6e4410;
  font-size: .74rem;
  font-weight: 700;
  vertical-align: middle;
}
.promo-hoja {
  margin-top: .2rem;
  font-size: .74rem;
  font-weight: 700;
  color: #6e4410;
}
.chip-filtro--promo {
  border-color: #d7b272;
  color: #6e4410;
  background: #fff8eb;
}
.chip-filtro--promo.activo {
  background: #8f631e;
  border-color: #8f631e;
  color: #fffdfa;
}
.boton-wa-turno { cursor: pointer; }
.boton-historial-rapido { padding: .24rem .55rem; font-size: .82rem; }
.modal-recordatorio, .modal-historial-rapido {
  width: min(38rem, calc(100% - 1.5rem));
  max-height: 90dvh;
  overflow-y: auto;
  box-sizing: border-box;
  padding: 1.25rem;
  border: 1px solid #d9cca9;
  border-radius: .85rem;
  background: #fffaf1;
  color: #15372a;
}
.modal-recordatorio::backdrop, .modal-historial-rapido::backdrop { background: #071b13a8; }
.resumen-turno-recordatorio {
  display: flex;
  flex-wrap: wrap;
  gap: .3rem .5rem;
  padding: .55rem .75rem;
  border-radius: .45rem;
  background: #f5eee0;
  font-size: .88rem;
  margin-block: .5rem .8rem;
}
.alerta-recordatorio-no-contactar {
  background: #fdf0ed;
  border: 1px solid #e4978e;
  border-left: 4px solid #c63e30;
  color: #7d1d14;
  border-radius: .45rem;
  padding: .75rem .9rem;
  margin-bottom: .8rem;
  display: grid;
  gap: .4rem;
}
.alerta-recordatorio-no-contactar p { margin: 0; font-size: .88rem; }
.opcion-confirmar-no-contactar {
  display: flex;
  align-items: flex-start;
  gap: .5rem;
  font-weight: 700;
  font-size: .86rem;
  color: #6b160e;
  cursor: pointer;
}
.aviso-recordatorio-ok {
  background: #e3f2e7;
  color: #154229;
  border: 1px solid #b7d8c0;
  border-radius: .4rem;
  padding: .5rem .7rem;
  font-size: .86rem;
}
.form-recordatorio textarea, .form-plantilla-centro textarea { width: 100%; box-sizing: border-box; resize: vertical; }
.acciones-recordatorio {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: .6rem;
}
.boton-wa-enviar {
  background: #25d366;
  border-color: #1ebe5d;
  color: #072a15;
  font-weight: 700;
  cursor: pointer;
}
.boton-wa-enviar:hover:not(:disabled) { background: #20ba59; color: #000; }
.bloque-plantilla-centro {
  margin-top: 1rem;
  padding-top: .85rem;
  border-top: 1px solid #e4dac3;
  display: grid;
  gap: .65rem;
}
.boton-toggle-plantilla { font-size: .84rem; padding: .4rem .65rem; }
.form-plantilla-centro {
  background: #f8f2e4;
  border: 1px solid #e4dac3;
  border-radius: .55rem;
  padding: .8rem;
}
.variables-plantilla { color: #526255; font-size: .8rem; line-height: 1.4; }
.variables-plantilla code { background: #ece3cf; padding: .08rem .3rem; border-radius: .25rem; color: #15372a; }
.contacto-rapido { display: flex; flex-wrap: wrap; gap: .6rem 1.2rem; margin: .4rem 0 .7rem; font-size: .88rem; color: #364e41; }
.resumen-rapido-pildoras { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .9rem; }
.pildora-rapida { display: inline-flex; align-items: center; gap: .25rem; padding: .2rem .55rem; border-radius: 2rem; border: 1px solid #dcd1ba; background: #f7f1e3; color: #2a4638; font-size: .82rem; }
.pildora-rapida--atendido { background: #e3f2e7; border-color: #b7d8c0; color: #154229; }
.pildora-rapida--ausente { background: #fbe9e6; border-color: #e9c0b9; color: #7e261c; }
.bloque-historial-rapido { margin-bottom: .95rem; }
.bloque-historial-rapido h3 { margin: 0 0 .45rem; font-family: Georgia, serif; font-size: 1rem; color: #15372a; }
.texto-suave-modal { margin: 0; color: #526255; font-size: .86rem; }
.lista-notas-rapidas, .lista-turnos-rapidos { list-style: none; padding: 0; margin: 0; display: grid; gap: .45rem; }
.lista-notas-rapidas li { padding: .5rem .65rem; background: #f8f3e6; border: 1px solid #e6dcc6; border-radius: .45rem; }
.lista-notas-rapidas p { margin: .2rem 0 0; white-space: pre-wrap; font-size: .88rem; }
.lista-notas-rapidas small, .lista-turnos-rapidos small { display: block; color: #526255; font-size: .8rem; }
.lista-turnos-rapidos li {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: .5rem;
  padding: .5rem .65rem;
  background: #fffdf8;
  border: 1px solid #e6dcc6;
  border-radius: .45rem;
}
.acciones-historial-rapido {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: .6rem;
  margin-top: .75rem;
  padding-top: .75rem;
  border-top: 1px solid #e4dac3;
}
</style>
