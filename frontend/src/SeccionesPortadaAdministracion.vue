<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import portadaOriginal from './image/portada.webp'

const props = defineProps({
  portada: { type: Object, default: null },
  visibilidad: { type: Object, required: true },
  ocupadoExterno: { type: Boolean, default: false },
  csrf: { type: String, required: true },
})

const emit = defineEmits(['actualizada', 'cambiar-visibilidad', 'editar-contacto'])

const DEFINICIONES = [
  {
    id: 'hero',
    visibilidadId: 'hero',
    nombre: 'Portada principal',
    descripcion: 'Imagen de fondo y mensaje de bienvenida al abrir el sitio.',
    admiteImagen: true,
    imagenPorDefecto: portadaOriginal,
    etiquetaQuitarImagen: 'Usar imagen original',
    ayudaImagen: 'JPG, PNG o WebP, hasta 4 MB. Se recorta según el tamaño de pantalla.',
    campos: [
      { id: 'ceja', etiqueta: 'Texto superior (ceja)', defecto: 'Método Zenli', max: 80, tipo: 'text' },
      { id: 'titulo', etiqueta: 'Título principal', defecto: 'Bienestar, equilibrio\ny energía', max: 160, tipo: 'textarea', filas: 2, ayuda: 'Podés usar un salto de línea para dividir el título.' },
      { id: 'subtitulo', etiqueta: 'Bajada', defecto: 'Masajes que combinan técnicas tradicionales y orientales para tu bienestar integral.', max: 300, tipo: 'textarea', filas: 3 },
      { id: 'boton', etiqueta: 'Texto del botón', defecto: 'Conocé nuestros masajes', max: 80, tipo: 'text' },
    ],
  },
  {
    id: 'metodo',
    visibilidadId: 'metodo',
    nombre: 'Método Zenli',
    descripcion: 'Los 3 pilares debajo de la portada y una imagen opcional.',
    admiteImagen: true,
    imagenPorDefecto: null,
    etiquetaQuitarImagen: 'Quitar imagen de la sección',
    ayudaImagen: 'Opcional. JPG, PNG o WebP, hasta 4 MB. Si la cargás, se muestra debajo de los 3 pilares.',
    campos: [
      { id: 'pilar_1_titulo', etiqueta: 'Pilar 1 · Título', defecto: 'Cuerpo', max: 60, tipo: 'text' },
      { id: 'pilar_1_texto', etiqueta: 'Pilar 1 · Descripción', defecto: 'Alivio y bienestar', max: 160, tipo: 'text' },
      { id: 'pilar_2_titulo', etiqueta: 'Pilar 2 · Título', defecto: 'Mente', max: 60, tipo: 'text' },
      { id: 'pilar_2_texto', etiqueta: 'Pilar 2 · Descripción', defecto: 'Pausa y claridad', max: 160, tipo: 'text' },
      { id: 'pilar_3_titulo', etiqueta: 'Pilar 3 · Título', defecto: 'Energía', max: 60, tipo: 'text' },
      { id: 'pilar_3_texto', etiqueta: 'Pilar 3 · Descripción', defecto: 'Equilibrio y vitalidad', max: 160, tipo: 'text' },
    ],
  },
  {
    id: 'servicios',
    visibilidadId: 'servicios',
    nombre: 'Servicios',
    descripcion: 'Título y texto introductorio de la sección de masajes.',
    admiteImagen: false,
    enlaceGestion: { href: '#servicios-portada', texto: 'Servicios en el sitio' },
    campos: [
      { id: 'titulo', etiqueta: 'Título de la sección', defecto: 'Nuestros masajes', max: 100, tipo: 'text' },
      { id: 'subtitulo', etiqueta: 'Texto introductorio (opcional)', defecto: '', max: 320, tipo: 'textarea', filas: 3, ayuda: 'Dejá vacío si preferís mostrar solo el título.' },
    ],
  },
  {
    id: 'promociones',
    visibilidadId: 'promociones',
    nombre: 'Promociones',
    descripcion: 'Título y texto introductorio del bloque de promociones.',
    admiteImagen: false,
    enlaceGestion: { href: '#promociones', texto: 'Gestionar promociones' },
    campos: [
      { id: 'titulo', etiqueta: 'Título de la sección', defecto: 'Promociones', max: 100, tipo: 'text' },
      { id: 'subtitulo', etiqueta: 'Texto introductorio (opcional)', defecto: '', max: 320, tipo: 'textarea', filas: 3, ayuda: 'Dejá vacío si preferís mostrar solo el título.' },
    ],
  },
  {
    id: 'equipo',
    visibilidadId: 'equipo',
    nombre: 'Nuestro equipo',
    descripcion: 'Título y bajada opcional sobre la presentación del equipo.',
    admiteImagen: false,
    enlaceGestion: { href: '#equipo-portada', texto: 'Equipo en el sitio' },
    campos: [
      { id: 'titulo', etiqueta: 'Título de la sección', defecto: 'Nuestro equipo', max: 100, tipo: 'text' },
      { id: 'subtitulo', etiqueta: 'Texto introductorio (opcional)', defecto: '', max: 320, tipo: 'textarea', filas: 3, ayuda: 'Dejá vacío si preferís mostrar solo el título.' },
    ],
  },
  {
    id: 'nosotras',
    visibilidadId: 'nosotras',
    nombre: 'Nuestro espacio',
    descripcion: 'Bloque de presentación del centro con imagen opcional y botón de contacto.',
    admiteImagen: true,
    imagenPorDefecto: null,
    etiquetaQuitarImagen: 'Quitar imagen del espacio',
    ayudaImagen: 'Opcional. JPG, PNG o WebP, hasta 4 MB. Se muestra junto al texto de bienvenida.',
    campos: [
      { id: 'titulo', etiqueta: 'Título', defecto: 'Nuestro espacio', max: 100, tipo: 'text' },
      { id: 'texto', etiqueta: 'Mensaje de bienvenida', defecto: 'Te damos la bienvenida a Zenli, nuestro centro de masajes en Mendoza.', max: 600, tipo: 'textarea', filas: 4 },
      { id: 'boton', etiqueta: 'Texto del botón de contacto', defecto: 'Escribinos', max: 60, tipo: 'text' },
    ],
  },
  {
    id: 'preguntas',
    visibilidadId: 'preguntas',
    nombre: 'Preguntas frecuentes',
    descripcion: 'Título y bajada opcional del bloque de preguntas y respuestas.',
    admiteImagen: false,
    enlaceGestion: { href: '#preguntas-frecuentes', texto: 'Gestionar preguntas' },
    campos: [
      { id: 'titulo', etiqueta: 'Título de la sección', defecto: 'Preguntas frecuentes', max: 100, tipo: 'text' },
      { id: 'subtitulo', etiqueta: 'Texto introductorio (opcional)', defecto: '', max: 320, tipo: 'textarea', filas: 3, ayuda: 'Dejá vacío si preferís mostrar solo el título.' },
    ],
  },
  {
    id: 'ubicacion',
    visibilidadId: 'ubicacion',
    nombre: 'Ubicación',
    descripcion: 'Dirección pública con enlace a Google Maps.',
    campoContacto: 'direccion',
  },
  {
    id: 'horarios',
    visibilidadId: 'horarios',
    nombre: 'Horarios',
    descripcion: 'Horarios generales informativos del centro.',
    campoContacto: 'horarios',
  },
  {
    id: 'consultas',
    visibilidadId: 'consultas',
    nombre: 'Consultas',
    descripcion: 'Teléfono de WhatsApp y enlaces de Instagram y Facebook.',
    campoContacto: 'telefono',
  },
  {
    id: 'identidad',
    nombre: 'Cabecera, títulos de contacto y pie',
    descripcion: 'Subtítulo bajo la marca, títulos de ubicación/horarios/consultas y pie del sitio.',
    admiteImagen: false,
    campos: [
      { id: 'subtitulo_marca', etiqueta: 'Subtítulo bajo Zenli (cabecera)', defecto: 'Centro de masajes', max: 80, tipo: 'text' },
      { id: 'titulo_ubicacion', etiqueta: 'Título del bloque Ubicación', defecto: 'Ubicación', max: 80, tipo: 'text' },
      { id: 'titulo_horarios', etiqueta: 'Título del bloque Horarios', defecto: 'Horarios del centro', max: 80, tipo: 'text' },
      { id: 'titulo_consultas', etiqueta: 'Título del bloque Consultas', defecto: 'Consultas', max: 80, tipo: 'text' },
      { id: 'pie', etiqueta: 'Texto del pie de página', defecto: 'Zenli · Centro de masajes', max: 160, tipo: 'text' },
    ],
  },
  {
    id: 'solo_imagen',
    nombre: 'Tarjeta de sitio bajado («Solo imagen»)',
    descripcion: 'Imagen que se muestra al público cuando el sitio está bajado.',
    admiteImagen: true,
    imagenPorDefecto: '/og/zenli.jpg',
    etiquetaQuitarImagen: 'Usar tarjeta original',
    ayudaImagen: 'Opcional. JPG, PNG o WebP, hasta 4 MB. Si no subís una propia, se usa la tarjeta de Zenli.',
    campos: [
      { id: 'alt', etiqueta: 'Descripción accesible de la imagen', defecto: 'Zenli · Centro de masajes en Mendoza', max: 160, tipo: 'text' },
    ],
  },
]

const dialogo = ref(null)
const entradaArchivo = ref(null)
const seccionActiva = ref(null)
const formulario = ref({})
const archivo = ref(null)
const imagenTemporal = ref(null)
const eliminarImagen = ref(false)
const restaurarTextos = ref(false)
const ocupado = ref(false)
const error = ref('')
const mensaje = ref('')

const bloqueado = computed(() => ocupado.value || props.ocupadoExterno)
const seccionesActuales = computed(() => props.portada?.secciones ?? {})

const imagenActualSeccion = computed(() => {
  if (!seccionActiva.value) return null
  return seccionesActuales.value[seccionActiva.value.id]?.imagen ?? null
})

const vistaPrevia = computed(() => {
  if (!seccionActiva.value?.admiteImagen) return null
  if (imagenTemporal.value) return imagenTemporal.value
  if (eliminarImagen.value) return seccionActiva.value.imagenPorDefecto
  return imagenActualSeccion.value || seccionActiva.value.imagenPorDefecto
})

function estaVisible(definicion) {
  if (!definicion.visibilidadId) return true
  return props.visibilidad[definicion.visibilidadId] !== false
}

function resumenSeccion(definicion) {
  if (definicion.id === 'ubicacion') {
    return props.portada?.direccion?.trim() || 'Sin dirección cargada'
  }
  if (definicion.id === 'horarios') {
    const texto = props.portada?.horarios?.trim()
    return texto ? texto.replace(/\s*\n+\s*/g, ' · ') : 'Sin horarios cargados'
  }
  if (definicion.id === 'consultas') {
    const partes = []
    if (props.portada?.telefono) partes.push(props.portada.telefono)
    if (props.portada?.instagram) partes.push('Instagram')
    if (props.portada?.facebook) partes.push('Facebook')
    return partes.join(' · ') || 'Sin datos de contacto'
  }
  const actual = seccionesActuales.value[definicion.id] ?? {}
  if (definicion.id === 'hero') return (actual.titulo || definicion.campos[1].defecto).replace(/\n+/g, ' ')
  if (definicion.id === 'metodo') {
    const t1 = actual.pilar_1_titulo || 'Cuerpo'
    const t2 = actual.pilar_2_titulo || 'Mente'
    const t3 = actual.pilar_3_titulo || 'Energía'
    return `${t1} · ${t2} · ${t3}`
  }
  if (definicion.id === 'servicios' || definicion.id === 'promociones' || definicion.id === 'equipo' || definicion.id === 'preguntas') {
    const titulo = actual.titulo || definicion.campos[0].defecto
    const sub = actual.subtitulo || ''
    return sub ? `${titulo} — ${sub}` : titulo
  }
  if (definicion.id === 'nosotras') return actual.titulo || definicion.campos[0].defecto
  if (definicion.id === 'identidad') return `${actual.subtitulo_marca || 'Centro de masajes'} · ${actual.pie || 'Zenli · Centro de masajes'}`
  if (definicion.id === 'solo_imagen') return actual.imagen ? 'Imagen personalizada activa' : 'Tarjeta original de Zenli'
  return definicion.descripcion
}

function tieneImagenPersonalizada(definicion) {
  return Boolean(definicion.admiteImagen && seccionesActuales.value[definicion.id]?.imagen)
}

function limpiarImagenTemporal() {
  if (imagenTemporal.value) URL.revokeObjectURL(imagenTemporal.value)
  imagenTemporal.value = null
}

function editarFila(definicion) {
  if (definicion.campoContacto) {
    emit('editar-contacto', definicion.campoContacto)
    return
  }
  abrirEdicion(definicion)
}

function abrirEdicion(definicion) {
  limpiarImagenTemporal()
  seccionActiva.value = definicion
  const actual = seccionesActuales.value[definicion.id] ?? {}
  const valores = {}
  for (const campo of definicion.campos) {
    valores[campo.id] = actual[campo.id] ?? campo.defecto
  }
  formulario.value = valores
  archivo.value = null
  eliminarImagen.value = false
  restaurarTextos.value = false
  error.value = ''
  mensaje.value = ''
  if (entradaArchivo.value) entradaArchivo.value.value = ''
  dialogo.value?.showModal()
}

function cerrarModal() {
  if (ocupado.value) return
  dialogo.value?.close()
}

function alCerrarModal() {
  limpiarImagenTemporal()
  archivo.value = null
  eliminarImagen.value = false
  restaurarTextos.value = false
  if (entradaArchivo.value) entradaArchivo.value.value = ''
  seccionActiva.value = null
  error.value = ''
}

function elegirImagen(evento) {
  limpiarImagenTemporal()
  eliminarImagen.value = false
  error.value = ''
  const seleccionado = evento.target.files[0]
  if (!seleccionado) {
    archivo.value = null
    return
  }
  if (seleccionado.size > 4 * 1024 * 1024) {
    error.value = 'La imagen supera los 4 MB.'
    evento.target.value = ''
    archivo.value = null
    return
  }
  archivo.value = seleccionado
  imagenTemporal.value = URL.createObjectURL(seleccionado)
}

function marcarQuitarImagen() {
  limpiarImagenTemporal()
  archivo.value = null
  if (entradaArchivo.value) entradaArchivo.value.value = ''
  eliminarImagen.value = true
}

function restaurarTextosSeccion() {
  if (!seccionActiva.value) return
  const valores = {}
  for (const campo of seccionActiva.value.campos) {
    valores[campo.id] = campo.defecto
  }
  formulario.value = valores
  restaurarTextos.value = true
}

function marcarTextoEditado() {
  restaurarTextos.value = false
}

async function guardarSeccion() {
  if (!seccionActiva.value || ocupado.value) return
  ocupado.value = true
  error.value = ''
  mensaje.value = ''
  try {
    const datos = new FormData()
    for (const campo of seccionActiva.value.campos) {
      datos.set(campo.id, formulario.value[campo.id] ?? '')
    }
    if (restaurarTextos.value) datos.set('restaurar_textos', '1')
    if (archivo.value) datos.set('imagen', archivo.value)
    if (eliminarImagen.value) datos.set('eliminar_imagen', '1')

    const respuesta = await fetch(`/api/admin/portada/secciones/${seccionActiva.value.id}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-Zenli-CSRF': props.csrf },
      body: datos,
    })
    const cuerpo = await respuesta.json().catch(() => ({}))
    if (!respuesta.ok) throw new Error(cuerpo.error || 'No se pudo guardar la sección.')

    const nombreGuardado = seccionActiva.value.nombre
    emit('actualizada', cuerpo)
    dialogo.value?.close()
    mensaje.value = `Sección «${nombreGuardado}» actualizada.`
  } catch (fallo) {
    error.value = fallo.message
  } finally {
    ocupado.value = false
  }
}

onBeforeUnmount(() => {
  limpiarImagenTemporal()
})
</script>

<template>
  <div class="bloque-secciones">
    <div class="bloque-cabecera">
      <div>
        <h2>Secciones del sitio</h2>
        <small>Mostrá u ocultá cada bloque y editá sus textos, fotos o datos de contacto. Ocultar una sección conserva todo su contenido.</small>
      </div>
    </div>

    <p v-if="mensaje" class="mensaje" role="status">{{ mensaje }}</p>

    <ul class="lista-contenido-secciones">
      <li v-for="def in DEFINICIONES" :key="def.id" :class="{ oculta: !estaVisible(def) }">
        <div class="seccion-info">
          <div class="seccion-titulo-linea">
            <strong>{{ def.nombre }}</strong>
            <span v-if="def.visibilidadId" class="badge-estado" :class="estaVisible(def) ? 'badge-visible' : 'badge-oculta'">
              {{ estaVisible(def) ? 'Visible' : 'Oculta' }}
            </span>
            <span v-if="tieneImagenPersonalizada(def)" class="badge-imagen">Imagen personalizada</span>
          </div>
          <small class="seccion-resumen">{{ resumenSeccion(def) }}</small>
          <small class="seccion-desc">{{ def.descripcion }}</small>
        </div>
        <div class="seccion-acciones">
          <a v-if="def.enlaceGestion" :href="def.enlaceGestion.href" class="enlace-gestion">{{ def.enlaceGestion.texto }}</a>
          <button
            v-if="def.visibilidadId"
            type="button"
            class="secundario"
            :disabled="bloqueado || !portada"
            :aria-label="`${estaVisible(def) ? 'Ocultar' : 'Mostrar'} ${def.nombre}`"
            @click="emit('cambiar-visibilidad', def.visibilidadId)"
          >
            {{ estaVisible(def) ? 'Ocultar' : 'Mostrar' }}
          </button>
          <button
            type="button"
            class="secundario"
            :data-editar-seccion="def.id"
            :disabled="bloqueado || !portada"
            @click="editarFila(def)"
          >
            Editar
          </button>
        </div>
      </li>
    </ul>

    <dialog
      ref="dialogo"
      class="modal-seccion"
      aria-labelledby="titulo-modal-seccion"
      @close="alCerrarModal"
      @cancel="ocupado && $event.preventDefault()"
    >
      <template v-if="seccionActiva">
        <div class="modal-cabecera">
          <div>
            <span class="modal-etiqueta">PERSONALIZACIÓN DEL SITIO</span>
            <h2 id="titulo-modal-seccion">{{ seccionActiva.nombre }}</h2>
            <p>{{ seccionActiva.descripcion }}</p>
          </div>
          <button type="button" class="cerrar-modal" aria-label="Cerrar edición de sección" :disabled="ocupado" @click="cerrarModal">✕</button>
        </div>

        <p v-if="error" class="error" role="alert">{{ error }}</p>

        <form class="formulario-seccion" @submit.prevent="guardarSeccion">
          <template v-for="campo in seccionActiva.campos" :key="campo.id">
            <label :for="`seccion-${seccionActiva.id}-${campo.id}`">{{ campo.etiqueta }}</label>
            <textarea
              v-if="campo.tipo === 'textarea'"
              :id="`seccion-${seccionActiva.id}-${campo.id}`"
              v-model="formulario[campo.id]"
              :rows="campo.filas || 3"
              :maxlength="campo.max"
              :disabled="ocupado"
              @input="marcarTextoEditado"
            ></textarea>
            <input
              v-else
              :id="`seccion-${seccionActiva.id}-${campo.id}`"
              v-model="formulario[campo.id]"
              type="text"
              :maxlength="campo.max"
              :disabled="ocupado"
              @input="marcarTextoEditado"
            >
            <small v-if="campo.ayuda">{{ campo.ayuda }}</small>
          </template>

          <div class="acciones-restaurar">
            <button type="button" class="secundario" :disabled="ocupado" @click="restaurarTextosSeccion">Restaurar textos originales</button>
          </div>

          <template v-if="seccionActiva.admiteImagen">
            <div class="bloque-imagen-seccion">
              <label :for="`imagen-seccion-${seccionActiva.id}`">Imagen de la sección</label>
              <img v-if="vistaPrevia" class="vista-previa" :src="vistaPrevia" :alt="`Vista previa de ${seccionActiva.nombre}`">
              <p v-else class="sin-imagen-aviso">Sin imagen cargada en esta sección.</p>
              <input
                :id="`imagen-seccion-${seccionActiva.id}`"
                ref="entradaArchivo"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                :disabled="ocupado"
                @change="elegirImagen"
              >
              <small>{{ seccionActiva.ayudaImagen }}</small>
              <div v-if="(imagenActualSeccion && !eliminarImagen) || imagenTemporal" class="acciones-restaurar">
                <button type="button" class="secundario" :disabled="ocupado" @click="marcarQuitarImagen">{{ seccionActiva.etiquetaQuitarImagen }}</button>
              </div>
              <small v-if="eliminarImagen" class="aviso-quitar">Al guardar se quitará la imagen personalizada.</small>
            </div>
          </template>

          <div class="acciones-formulario">
            <button type="button" class="boton-formulario boton-formulario--cancelar" :disabled="ocupado" @click="cerrarModal">Cancelar</button>
            <button type="submit" class="boton-formulario boton-formulario--guardar" :disabled="ocupado">Guardar cambios</button>
          </div>
        </form>
      </template>
    </dialog>
  </div>
</template>

<style scoped>
.bloque-secciones { margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid #e4dac3; }
.bloque-cabecera h2 { font-family: Georgia, serif; margin: 0 0 .25rem; }
.lista-contenido-secciones { list-style: none; margin: .85rem 0 0; padding: 0; }
.lista-contenido-secciones li { display: flex; align-items: center; justify-content: space-between; gap: .85rem; padding: .75rem 0; border-bottom: 1px solid #e4dac3; }
.lista-contenido-secciones li.oculta { opacity: .72; }
.seccion-info { min-width: 0; display: grid; gap: .18rem; }
.seccion-titulo-linea { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
.seccion-resumen { color: #214d3a; font-weight: 600; overflow-wrap: anywhere; }
.seccion-desc { color: #526255; }
.badge-estado, .badge-imagen { display: inline-block; font-size: .72rem; padding: .1rem .48rem; border-radius: .35rem; font-weight: 650; }
.badge-visible { background: #e4efdf; color: #194832; }
.badge-oculta { background: #faebd4; color: #6e4410; }
.badge-imagen { background: #eef1e6; color: #365042; }
.seccion-acciones { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; flex-shrink: 0; justify-content: flex-end; }
.enlace-gestion { font-size: .84rem; color: #214d3a; font-weight: 650; text-underline-offset: .2rem; margin-right: .2rem; }
small { font-size: .8rem; color: #526255; }
button { width: fit-content; padding: .48rem .8rem; border: 1px solid #214d3a; border-radius: .4rem; background: #214d3a; color: #fffdfa; cursor: pointer; font: inherit; font-weight: 650; font-size: .86rem; }
button.secundario { background: #fff9ec; color: #214d3a; }
button:disabled { opacity: .54; cursor: default; }
button:focus-visible, input:focus-visible, textarea:focus-visible, a:focus-visible { outline: 2px solid #8f631e; outline-offset: 3px; }
.mensaje { margin: .75rem 0 0; padding: .65rem .8rem; border-radius: .4rem; background: #e4efdf; color: #194832; }
.error { margin: .75rem 0 0; padding: .65rem .8rem; border-radius: .4rem; background: #f9e3df; color: #75271f; }

dialog.modal-seccion { width: min(42rem, calc(100% - 2rem)); max-height: min(90svh, 60rem); box-sizing: border-box; padding: clamp(1.2rem, 4vw, 2rem); border: 1px solid #e4dac3; border-radius: 1.1rem; background: #fffaf1; color: #15372a; box-shadow: 0 1.5rem 5rem #08271c55; }
dialog.modal-seccion::backdrop { background: #08271cb8; }
.modal-cabecera { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #e4dac3; }
.modal-cabecera h2 { font-family: Georgia, serif; font-size: clamp(1.45rem, 3.5vw, 1.9rem); margin: .2rem 0; }
.modal-cabecera p { margin: 0; color: #526255; font-size: .9rem; }
.modal-etiqueta { color: #8f631e; font-size: .7rem; font-weight: 750; letter-spacing: .12em; }
button.cerrar-modal { flex-shrink: 0; border: 1px solid #e4dac3; border-radius: 50%; width: 2.4rem; height: 2.4rem; padding: 0; background: #fffdf7; color: #214d3a; }
.formulario-seccion { display: grid; gap: .55rem; margin-top: 1.1rem; }
.formulario-seccion label { font-weight: 650; font-size: .88rem; }
.formulario-seccion input, .formulario-seccion textarea { box-sizing: border-box; min-width: 0; width: 100%; padding: .6rem .7rem; border: 1px solid #aaab98; border-radius: .4rem; background: #fffdf7; color: #15372a; font: inherit; }
.formulario-seccion textarea { resize: vertical; }
.acciones-restaurar { margin-top: .25rem; }
.bloque-imagen-seccion { display: grid; gap: .45rem; margin-top: .75rem; padding-top: .85rem; border-top: 1px solid #e4dac3; }
.vista-previa { display: block; max-width: min(100%, 22rem); max-height: 13rem; object-fit: cover; border-radius: .5rem; border: 1px solid #e4dac3; }
.sin-imagen-aviso { margin: 0; color: #526255; font-style: italic; font-size: .88rem; }
.aviso-quitar { color: #75271f; font-weight: 600; }
.acciones-formulario { display: flex; justify-content: flex-end; gap: .6rem; margin-top: 1.1rem; padding-top: .95rem; border-top: 1px solid #e4dac3; }

@media (max-width: 46rem) {
  .lista-contenido-secciones li { flex-direction: column; align-items: flex-start; }
  .seccion-acciones { width: 100%; justify-content: flex-start; }
}
</style>
