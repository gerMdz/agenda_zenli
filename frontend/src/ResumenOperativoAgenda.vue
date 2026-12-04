<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { generarResumenDemo } from './demoAgenda.js'

const props = defineProps({
  api: { type: Function, required: true },
  usuario: { type: Object, required: true },
  modoDemo: { type: Boolean, default: false },
  datosDemo: { type: Object, default: null },
})

const zona = 'America/Argentina/Mendoza'
const calendario = new Intl.DateTimeFormat('sv-SE', { timeZone: zona })

function hoyTexto() {
  return calendario.format(new Date())
}

function rangoMesActual() {
  const hoy = hoyTexto()
  const [anio, mes] = hoy.split('-').map(Number)
  const ultimo = new Date(Date.UTC(anio, mes, 0)).getUTCDate()
  return {
    desde: `${anio}-${String(mes).padStart(2, '0')}-01`,
    hasta: `${anio}-${String(mes).padStart(2, '0')}-${String(ultimo).padStart(2, '0')}`,
  }
}

function rangoMesAnterior() {
  const hoy = hoyTexto()
  const [anio, mes] = hoy.split('-').map(Number)
  const d = new Date(Date.UTC(anio, mes - 2, 1))
  const a = d.getUTCFullYear()
  const m = d.getUTCMonth() + 1
  const ultimo = new Date(Date.UTC(a, m, 0)).getUTCDate()
  return {
    desde: `${a}-${String(m).padStart(2, '0')}-01`,
    hasta: `${a}-${String(m).padStart(2, '0')}-${String(ultimo).padStart(2, '0')}`,
  }
}

function rangoSemanaActual() {
  const hoy = new Date(`${hoyTexto()}T00:00:00Z`)
  const desplazamiento = (hoy.getUTCDay() + 6) % 7
  const lunes = new Date(hoy.getTime() - desplazamiento * 86_400_000)
  const domingo = new Date(lunes.getTime() + 6 * 86_400_000)
  return {
    desde: lunes.toISOString().slice(0, 10),
    hasta: domingo.toISOString().slice(0, 10),
  }
}

const inicial = rangoMesActual()
const desde = ref(inicial.desde)
const hasta = ref(inicial.hasta)
const profesionalId = ref('')
const atajoActivo = ref('mes')
const resumen = ref(null)
const ocupado = ref(false)
const error = ref('')

const profesionales = computed(() => resumen.value?.profesionales_filtro ?? props.datosDemo?.profesionales ?? [])

function formatearHoras(minutos) {
  const total = Number(minutos) || 0
  if (total <= 0) return '0 min'
  const horas = Math.floor(total / 60)
  const resto = total % 60
  if (!horas) return `${resto} min`
  return resto ? `${horas} h ${resto} min` : `${horas} h`
}

function formatearImporte(centavos) {
  const valor = Number(centavos) || 0
  if (valor <= 0) return ''
  return new Intl.NumberFormat('es-AR', {
    style: 'currency',
    currency: 'ARS',
    minimumFractionDigits: valor % 100 === 0 ? 0 : 2,
    maximumFractionDigits: 2,
  }).format(valor / 100)
}

async function cargar() {
  error.value = ''
  if (!desde.value || !hasta.value) {
    error.value = 'Indicá las fechas de inicio y fin del período.'
    return
  }
  if (desde.value > hasta.value) {
    error.value = 'La fecha de inicio no puede ser posterior a la fecha de fin.'
    return
  }
  if (props.modoDemo) {
    resumen.value = generarResumenDemo(props.datosDemo, desde.value, hasta.value, profesionalId.value, props.usuario)
    return
  }
  ocupado.value = true
  try {
    const params = new URLSearchParams({ desde: desde.value, hasta: hasta.value })
    if (props.usuario?.admin && profesionalId.value) {
      params.set('profesional', profesionalId.value)
    }
    resumen.value = await props.api('/api/admin/agenda/resumen?' + params.toString())
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

function aplicarAtajo(tipo) {
  atajoActivo.value = tipo
  const rango = tipo === 'semana'
    ? rangoSemanaActual()
    : (tipo === 'mes_anterior' ? rangoMesAnterior() : rangoMesActual())
  desde.value = rango.desde
  hasta.value = rango.hasta
  void cargar()
}

function alCambiarFechas() {
  atajoActivo.value = 'personalizado'
  void cargar()
}

function imprimir() {
  window.print()
}

watch(() => [props.modoDemo, props.datosDemo], () => {
  void cargar()
})

onMounted(() => {
  void cargar()
})
</script>

<template>
  <section class="resumen-operativo" aria-labelledby="titulo-resumen-operativo">
    <header class="cabecera-resumen">
      <div>
        <h1 id="titulo-resumen-operativo">Resumen operativo</h1>
        <p class="subtitulo-resumen">
          <template v-if="usuario.admin">Panorama de turnos, asistencia, promociones y señas del período seleccionado.</template>
          <template v-else>Panorama de tus propios turnos, asistencia, promociones y señas del período seleccionado.</template>
        </p>
      </div>
      <div class="acciones-cabecera no-imprimir">
        <button type="button" class="secundario" :disabled="ocupado" @click="cargar">Actualizar</button>
        <button type="button" class="secundario" :disabled="ocupado || !resumen" @click="imprimir">🖨️ Imprimir</button>
      </div>
    </header>

    <div class="controles-resumen no-imprimir">
      <div class="atajos-periodo" role="group" aria-label="Períodos rápidos">
        <button type="button" class="chip-periodo" :class="{ activo: atajoActivo === 'semana' }" :disabled="ocupado" @click="aplicarAtajo('semana')">Esta semana</button>
        <button type="button" class="chip-periodo" :class="{ activo: atajoActivo === 'mes' }" :disabled="ocupado" @click="aplicarAtajo('mes')">Este mes</button>
        <button type="button" class="chip-periodo" :class="{ activo: atajoActivo === 'mes_anterior' }" :disabled="ocupado" @click="aplicarAtajo('mes_anterior')">Mes anterior</button>
      </div>

      <form class="filtros-fechas" @submit.prevent="cargar">
        <label>
          Desde
          <input v-model="desde" type="date" required :disabled="ocupado" @change="alCambiarFechas">
        </label>
        <label>
          Hasta
          <input v-model="hasta" type="date" required :disabled="ocupado" @change="alCambiarFechas">
        </label>
        <label v-if="usuario.admin && profesionales.length">
          Profesional
          <select v-model="profesionalId" :disabled="ocupado" @change="cargar">
            <option value="">Todas las profesionales</option>
            <option v-for="p in profesionales" :key="p.id" :value="p.id">{{ p.nombre }}</option>
          </select>
        </label>
        <button type="submit" :disabled="ocupado">Consultar</button>
      </form>
    </div>

    <p v-if="ocupado && !resumen" role="status">Calculando resumen…</p>
    <p v-if="error" role="alert">{{ error }}</p>

    <template v-if="resumen">
      <p class="etiqueta-periodo-impresion">
        Período: <strong>{{ resumen.desde }}</strong> al <strong>{{ resumen.hasta }}</strong>
        <template v-if="resumen.alcance_propio"> · Solo tus turnos</template>
        <template v-else-if="resumen.profesional_id"> · Profesional: {{ profesionales.find(p => p.id === resumen.profesional_id)?.nombre ?? resumen.profesional_id }}</template>
      </p>

      <div class="grilla-kpis">
        <article class="tarjeta-kpi tarjeta-kpi--principal">
          <span class="kpi-etiqueta">Turnos activos</span>
          <strong class="kpi-valor">{{ resumen.totales.activos }}</strong>
          <small class="kpi-detalle">{{ formatearHoras(resumen.totales.minutos_activos) }} en agenda</small>
        </article>
        <article class="tarjeta-kpi tarjeta-kpi--atendido">
          <span class="kpi-etiqueta">Atendidos</span>
          <strong class="kpi-valor">{{ resumen.totales.atendidos }}</strong>
          <small class="kpi-detalle">{{ formatearHoras(resumen.totales.minutos_atendidos) }} de sesión</small>
        </article>
        <article class="tarjeta-kpi">
          <span class="kpi-etiqueta">Programados</span>
          <strong class="kpi-valor">{{ resumen.totales.programados }}</strong>
          <small class="kpi-detalle">Pendientes de atención</small>
        </article>
        <article class="tarjeta-kpi tarjeta-kpi--alerta">
          <span class="kpi-etiqueta">Ausentes</span>
          <strong class="kpi-valor">{{ resumen.totales.ausentes }}</strong>
          <small class="kpi-detalle">No asistieron</small>
        </article>
        <article class="tarjeta-kpi">
          <span class="kpi-etiqueta">Cancelados</span>
          <strong class="kpi-valor">{{ resumen.totales.cancelados }}</strong>
          <small class="kpi-detalle">De {{ resumen.totales.total }} registrados</small>
        </article>
        <article class="tarjeta-kpi tarjeta-kpi--promo">
          <span class="kpi-etiqueta">Con promoción</span>
          <strong class="kpi-valor">{{ resumen.totales.con_promocion }}</strong>
          <small class="kpi-detalle">Sobre turnos activos</small>
        </article>
        <article class="tarjeta-kpi tarjeta-kpi--sena">
          <span class="kpi-etiqueta">Señas pagadas</span>
          <strong class="kpi-valor">{{ resumen.totales.senas_pagadas }}</strong>
          <small class="kpi-detalle">{{ formatearImporte(resumen.totales.sena_importe_pagado_centavos) || 'Sin importe informado' }}</small>
        </article>
        <article class="tarjeta-kpi">
          <span class="kpi-etiqueta">Señas pendientes</span>
          <strong class="kpi-valor">{{ resumen.totales.senas_pendientes }}</strong>
          <small class="kpi-detalle">{{ formatearImporte(resumen.totales.sena_importe_pendiente_centavos) || 'Con importe cargado' }}</small>
        </article>
      </div>

      <p v-if="!resumen.totales.total" class="vacio-resumen">
        No hay turnos registrados en el período seleccionado.
      </p>

      <div v-else class="desgloses">
        <section class="bloque-desglose" aria-labelledby="titulo-por-servicio">
          <h2 id="titulo-por-servicio">Por servicio</h2>
          <div class="tabla-envoltorio">
            <table class="tabla-resumen">
              <thead>
                <tr>
                  <th>Servicio</th>
                  <th class="num">Activos</th>
                  <th class="num">Atendidos</th>
                  <th class="num">Programados</th>
                  <th class="num">Ausentes</th>
                  <th class="num">Cancelados</th>
                  <th class="num">Tiempo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="fila in resumen.por_servicio" :key="fila.servicio">
                  <td><strong>{{ fila.servicio }}</strong></td>
                  <td class="num">{{ fila.activos }}</td>
                  <td class="num">{{ fila.atendidos }}</td>
                  <td class="num">{{ fila.programados }}</td>
                  <td class="num">{{ fila.ausentes }}</td>
                  <td class="num">{{ fila.cancelados }}</td>
                  <td class="num">{{ formatearHoras(fila.minutos_activos) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section v-if="resumen.por_profesional.length" class="bloque-desglose" aria-labelledby="titulo-por-profesional">
          <h2 id="titulo-por-profesional">Por profesional</h2>
          <div class="tabla-envoltorio">
            <table class="tabla-resumen">
              <thead>
                <tr>
                  <th>Profesional</th>
                  <th class="num">Activos</th>
                  <th class="num">Atendidos</th>
                  <th class="num">Programados</th>
                  <th class="num">Ausentes</th>
                  <th class="num">Tiempo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="fila in resumen.por_profesional" :key="fila.profesional_id ?? 'sin-asignar'">
                  <td><strong>{{ fila.nombre }}</strong></td>
                  <td class="num">{{ fila.activos }}</td>
                  <td class="num">{{ fila.atendidos }}</td>
                  <td class="num">{{ fila.programados }}</td>
                  <td class="num">{{ fila.ausentes }}</td>
                  <td class="num">{{ formatearHoras(fila.minutos_activos) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="bloque-desglose" aria-labelledby="titulo-por-promocion">
          <h2 id="titulo-por-promocion">Por promoción</h2>
          <p v-if="!resumen.por_promocion.length" class="texto-suave">No se registraron turnos activos con promoción en este período.</p>
          <div v-else class="tabla-envoltorio">
            <table class="tabla-resumen">
              <thead>
                <tr>
                  <th>Promoción</th>
                  <th class="num">Turnos activos</th>
                  <th class="num">Atendidos</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="fila in resumen.por_promocion" :key="fila.promocion">
                  <td><strong>🏷️ {{ fila.promocion }}</strong></td>
                  <td class="num">{{ fila.cantidad }}</td>
                  <td class="num">{{ fila.atendidos }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </template>
  </section>
</template>

<style scoped>
.resumen-operativo { background: #fffaf1; color: #15372a; border: 1px solid #e4dac3; border-radius: .9rem; padding: 1.15rem; display: grid; gap: 1rem; }
.cabecera-resumen { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: .75rem; }
.cabecera-resumen h1 { margin: 0 0 .2rem; font-family: Georgia, serif; font-size: clamp(1.5rem, 2.8vw, 2rem); }
.subtitulo-resumen { margin: 0; color: #526255; font-size: .9rem; }
.acciones-cabecera { display: flex; flex-wrap: wrap; gap: .5rem; }
.controles-resumen { display: grid; gap: .75rem; padding: .85rem; background: #f8f2e4; border: 1px solid #e4dac3; border-radius: .7rem; }
.atajos-periodo { display: flex; flex-wrap: wrap; gap: .4rem; }
.chip-periodo { padding: .35rem .75rem; border: 1px solid #cbbda0; border-radius: 2rem; background: #fffdf7; color: #214d3a; font: inherit; font-size: .85rem; font-weight: 600; cursor: pointer; }
.chip-periodo:hover { background: #eee4cf; }
.chip-periodo.activo { background: #174334; border-color: #174334; color: #fff9e7; }
.filtros-fechas { display: flex; flex-wrap: wrap; align-items: end; gap: .7rem; }
.filtros-fechas label { display: grid; gap: .25rem; font-size: .84rem; font-weight: 600; color: #2a4638; }
.filtros-fechas input, .filtros-fechas select { font: inherit; padding: .45rem .55rem; border: 1px solid #a4ad9f; border-radius: .35rem; background: #fffdf7; color: #15372a; }
button { width: fit-content; padding: .5rem .8rem; border: 1px solid #214d3a; border-radius: .4rem; background: #214d3a; color: white; font: inherit; cursor: pointer; }
button.secundario { background: #fffaf1; color: #214d3a; }
button:disabled { opacity: .55; cursor: not-allowed; }
.etiqueta-periodo-impresion { margin: 0; font-size: .88rem; color: #43574a; }
.grilla-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(10.5rem, 1fr)); gap: .65rem; }
.tarjeta-kpi { display: grid; gap: .2rem; padding: .8rem .9rem; background: #fffdf8; border: 1px solid #e2d7be; border-radius: .65rem; }
.tarjeta-kpi--principal { border-left: 4px solid #214d3a; background: #f2f8f3; }
.tarjeta-kpi--atendido { border-left: 4px solid #2a7b4f; }
.tarjeta-kpi--alerta { border-left: 4px solid #c25747; }
.tarjeta-kpi--promo { border-left: 4px solid #b58429; }
.tarjeta-kpi--sena { border-left: 4px solid #256e57; }
.kpi-etiqueta { font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; color: #526255; font-weight: 700; }
.kpi-valor { font-family: Georgia, serif; font-size: 1.65rem; line-height: 1.1; color: #15372a; }
.kpi-detalle { font-size: .78rem; color: #526255; }
.vacio-resumen, .texto-suave { margin: 0; color: #526255; font-size: .9rem; }
.desgloses { display: grid; gap: 1.1rem; }
.bloque-desglose { display: grid; gap: .45rem; }
.bloque-desglose h2 { margin: 0; font-family: Georgia, serif; font-size: 1.15rem; color: #15372a; }
.tabla-envoltorio { overflow-x: auto; border: 1px solid #e4dac3; border-radius: .55rem; background: #fffdf8; }
.tabla-resumen { width: 100%; border-collapse: collapse; font-size: .88rem; }
.tabla-resumen th, .tabla-resumen td { padding: .55rem .7rem; border-bottom: 1px solid #ece3cf; text-align: left; }
.tabla-resumen thead th { background: #f5eedf; color: #2b4738; font-weight: 700; font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; }
.tabla-resumen tbody tr:last-child td { border-bottom: 0; }
.tabla-resumen .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
[role=alert] { background: #f9e3df; color: #75271f; padding: .65rem .8rem; border-radius: .4rem; margin: 0; }
@media print {
  .no-imprimir { display: none !important; }
  .resumen-operativo { border: 0; padding: 0; background: #fff; }
}
</style>
