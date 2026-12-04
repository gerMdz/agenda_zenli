<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import portadaOriginal from './image/portada.webp'
import ProfesionalesPortada from './ProfesionalesPortada.vue'

const SECCIONES_INICIALES = {
  hero: {
    ceja: 'Método Zenli',
    titulo: 'Bienestar, equilibrio\ny energía',
    subtitulo: 'Masajes que combinan técnicas tradicionales y orientales para tu bienestar integral.',
    boton: 'Conocé nuestros masajes',
    imagen: null,
  },
  metodo: {
    pilar_1_titulo: 'Cuerpo',
    pilar_1_texto: 'Alivio y bienestar',
    pilar_2_titulo: 'Mente',
    pilar_2_texto: 'Pausa y claridad',
    pilar_3_titulo: 'Energía',
    pilar_3_texto: 'Equilibrio y vitalidad',
    imagen: null,
  },
  servicios: { titulo: 'Nuestros masajes', subtitulo: '' },
  promociones: { titulo: 'Promociones', subtitulo: '' },
  equipo: { titulo: 'Nuestro equipo', subtitulo: '' },
  nosotras: {
    titulo: 'Nuestro espacio',
    texto: 'Te damos la bienvenida a Zenli, nuestro centro de masajes en Mendoza.',
    boton: 'Escribinos',
    imagen: null,
  },
  preguntas: { titulo: 'Preguntas frecuentes', subtitulo: '' },
  identidad: {
    subtitulo_marca: 'Centro de masajes',
    titulo_ubicacion: 'Ubicación',
    titulo_horarios: 'Horarios del centro',
    titulo_consultas: 'Consultas',
    pie: 'Zenli · Centro de masajes',
  },
  solo_imagen: {
    alt: 'Zenli · Centro de masajes en Mendoza',
    imagen: null,
  },
}

const telefono = ref('+5492616356192')
const direccion = ref('Espejo 167, Ciudad de Mendoza')
const horarios = ref('Lun, mié y vie · 10:00 a 20:00\nMar, jue y sáb · 11:00 a 19:00')
const imagen = ref(portadaOriginal)
const soloImagen = ref(false)
const imagenSoloImagen = ref('/og/zenli.jpg')
const portadaCargada = ref(false)
const redes = ref([])
const servicios = ref([])
const promociones = ref([])
const preguntasFrecuentes = ref([])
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
const secciones = ref(structuredClone(SECCIONES_INICIALES))
const servicioSeleccionado = ref(null)
const promocionSeleccionada = ref(null)
const modalAbierto = ref(false)
const enlaceContacto = computed(() => `https://wa.me/${telefono.value.slice(1)}`)
const telefonoVisible = computed(() =>
  telefono.value === '+5492616356192' ? '261 635 6192' : telefono.value,
)

function combinarSecciones(remotas) {
  const resultado = structuredClone(SECCIONES_INICIALES)
  if (!remotas || typeof remotas !== 'object') return resultado
  for (const clave of Object.keys(resultado)) {
    if (remotas[clave] && typeof remotas[clave] === 'object') {
      resultado[clave] = { ...resultado[clave], ...remotas[clave] }
    }
  }
  return resultado
}

function tituloServicio(servicio) {
  return servicio?.titulo_web || servicio?.nombre || ''
}

function tituloPromocion(promocion) {
  return promocion?.titulo_web || promocion?.nombre || ''
}

function tieneDetalleServicio(servicio) {
  return Boolean(
    servicio?.detalle
    || servicio?.beneficios
    || servicio?.indicaciones
    || servicio?.duracion_web
    || servicio?.precio_web,
  )
}

function tieneDetallePromocion(promocion) {
  return Boolean(promocion?.detalle || promocion?.condiciones)
}

function lineasLista(texto) {
  if (!texto) return []
  return texto
    .split(/\r?\n/)
    .map(linea => linea.trim().replace(/^[-•*·]\s*/, ''))
    .filter(Boolean)
}

function enlaceConsultaTema(prefijo, nombre) {
  const mensaje = `${prefijo} ${nombre}.`
  return `${enlaceContacto.value}?text=${encodeURIComponent(mensaje)}`
}

function abrirDetalle(servicio) {
  promocionSeleccionada.value = null
  servicioSeleccionado.value = servicio
  modalAbierto.value = true
  document.body.style.overflow = 'hidden'
}

function abrirDetallePromocion(promocion) {
  servicioSeleccionado.value = null
  promocionSeleccionada.value = promocion
  modalAbierto.value = true
  document.body.style.overflow = 'hidden'
}

function cerrarModal() {
  modalAbierto.value = false
  servicioSeleccionado.value = null
  promocionSeleccionada.value = null
  document.body.style.overflow = ''
}

function alPulsarTecla(evento) {
  if (evento.key === 'Escape' && modalAbierto.value) cerrarModal()
}

onMounted(async () => {
  window.addEventListener('keydown', alPulsarTecla)
  try {
    const respPortada = await fetch('/api/portada')
    if (respPortada.ok) {
      const portada = await respPortada.json()
      soloImagen.value = portada.solo_imagen === true
      visibilidad.value = { ...visibilidad.value, ...portada.visibilidad }
      secciones.value = combinarSecciones(portada.secciones)
      telefono.value = portada.telefono
      direccion.value = portada.direccion
      horarios.value = portada.horarios
      if (portada.imagen) imagen.value = portada.imagen
      if (secciones.value.solo_imagen.imagen) imagenSoloImagen.value = secciones.value.solo_imagen.imagen
      redes.value = [
        { nombre: 'Instagram', enlace: portada.instagram },
        { nombre: 'Facebook', enlace: portada.facebook },
      ].filter(red => red.enlace)
    }
  } catch {
    // Si falta la configuración, se usan los valores iniciales.
  } finally {
    portadaCargada.value = true
  }

  if (soloImagen.value) return

  try {
    const respServicios = await fetch('/api/servicios')
    if (respServicios.ok) {
      const datos = await respServicios.json()
      servicios.value = datos.servicios
    }
  } catch {
    // El contacto sigue visible aunque no se pueda cargar el catálogo.
  }
  try {
    const respuesta = await fetch('/api/promociones')
    if (respuesta.ok) promociones.value = (await respuesta.json()).promociones
  } catch {
    // La portada sigue disponible si no se pueden cargar las promociones.
  }
  try {
    const respFaq = await fetch('/api/preguntas-frecuentes')
    if (respFaq.ok) preguntasFrecuentes.value = (await respFaq.json()).preguntas
  } catch {
    // La portada sigue disponible si no se pueden cargar las preguntas frecuentes.
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', alPulsarTecla)
  document.body.style.overflow = ''
})
</script>

<template>
  <img
    v-if="portadaCargada && soloImagen"
    class="solo-imagen"
    :src="imagenSoloImagen"
    :alt="secciones.solo_imagen.alt"
    fetchpriority="high"
    @error="imagenSoloImagen = '/og/zenli.jpg'"
  >
  <div v-else-if="portadaCargada" class="sitio" id="inicio">
    <header class="cabecera">
      <div class="ancho cabecera-interior">
        <a class="marca" href="#inicio" aria-label="Zenli, inicio">
          <span class="loto" aria-hidden="true"><i></i></span>
          <span class="nombre-marca">Zenli</span>
          <span class="actividad">{{ secciones.identidad.subtitulo_marca }}</span>
        </a>
        <nav aria-label="Navegación principal">
          <a href="#inicio">Inicio</a>
          <a v-if="visibilidad.servicios" href="#masajes">Masajes</a>
          <a v-if="visibilidad.promociones && promociones.length" href="#promociones">Promociones</a>
          <a v-if="visibilidad.metodo" href="#metodo">Método Zenli</a>
          <a v-if="visibilidad.nosotras" href="#nosotras">Nosotras</a>
          <a v-if="visibilidad.preguntas && preguntasFrecuentes.length" href="#preguntas-frecuentes">Preguntas</a>
          <a v-if="visibilidad.ubicacion && direccion" href="#ubicacion">Ubicación</a>
        </nav>
        <a v-if="visibilidad.consultas" class="boton-dorado contacto-cabecera" :href="enlaceContacto" aria-label="Consultas por WhatsApp"><span class="etiqueta-contacto">Consultas por </span>WhatsApp</a>
      </div>
    </header>

    <main>
      <section v-if="visibilidad.hero" class="hero" aria-labelledby="titulo">
        <img :src="imagen" alt="" fetchpriority="high" @error="imagen = portadaOriginal">
        <div class="hero-texto">
          <p class="ceja">{{ secciones.hero.ceja }}</p>
          <h1 id="titulo">{{ secciones.hero.titulo }}</h1>
          <p class="hero-bajada">{{ secciones.hero.subtitulo }}</p>
          <a v-if="visibilidad.servicios" class="boton-dorado" href="#masajes">{{ secciones.hero.boton }} <span aria-hidden="true">↓</span></a>
        </div>
      </section>

      <section v-if="visibilidad.metodo" class="metodo" id="metodo" aria-label="Método Zenli">
        <div class="ancho pilares">
          <div><span class="simbolo" aria-hidden="true">❋</span><div><h2>{{ secciones.metodo.pilar_1_titulo }}</h2><p>{{ secciones.metodo.pilar_1_texto }}</p></div></div>
          <div><span class="simbolo" aria-hidden="true">✿</span><div><h2>{{ secciones.metodo.pilar_2_titulo }}</h2><p>{{ secciones.metodo.pilar_2_texto }}</p></div></div>
          <div><span class="simbolo" aria-hidden="true">✧</span><div><h2>{{ secciones.metodo.pilar_3_titulo }}</h2><p>{{ secciones.metodo.pilar_3_texto }}</p></div></div>
        </div>
        <div v-if="secciones.metodo.imagen" class="ancho metodo-foto">
          <img :src="secciones.metodo.imagen" alt="Método Zenli" loading="lazy">
        </div>
      </section>

      <section v-if="visibilidad.servicios" id="masajes" class="ancho masajes" aria-labelledby="titulo-masajes">
        <div class="titulo-seccion">
          <span class="loto" aria-hidden="true"><i></i></span>
          <h2 id="titulo-masajes">{{ secciones.servicios.titulo }}</h2>
          <p v-if="secciones.servicios.subtitulo" class="bajada-seccion">{{ secciones.servicios.subtitulo }}</p>
        </div>
        <div class="tratamientos">
          <article v-for="servicio in servicios" :key="servicio.id">
            <div class="foto-servicio">
              <img v-if="servicio.imagen_version" :src="`/api/servicios/${servicio.id}/imagen/${servicio.imagen_version}`" :alt="tituloServicio(servicio)" loading="lazy">
              <img v-else :src="imagen" alt="" loading="lazy" @error="imagen = portadaOriginal">
            </div>
            <div class="tratamiento-texto">
              <h3>{{ tituloServicio(servicio) }}</h3>
              <p v-if="servicio.subtitulo_web" class="subtitulo-tarjeta">{{ servicio.subtitulo_web }}</p>
              <div v-if="servicio.duracion_web || servicio.precio_web" class="meta-tarjeta">
                <span v-if="servicio.duracion_web" class="chip-web">{{ servicio.duracion_web }}</span>
                <span v-if="servicio.precio_web" class="chip-web chip-web--valor">{{ servicio.precio_web }}</span>
              </div>
              <p>{{ servicio.descripcion_corta }}</p>
              <button v-if="tieneDetalleServicio(servicio)" type="button" class="btn-detalle" @click="abrirDetalle(servicio)">Ver detalle</button>
            </div>
          </article>
        </div>
      </section>

      <section v-if="visibilidad.promociones && promociones.length" id="promociones" class="ancho masajes" aria-labelledby="titulo-promociones">
        <div class="titulo-seccion">
          <span class="loto" aria-hidden="true"><i></i></span>
          <h2 id="titulo-promociones">{{ secciones.promociones.titulo }}</h2>
          <p v-if="secciones.promociones.subtitulo" class="bajada-seccion">{{ secciones.promociones.subtitulo }}</p>
        </div>
        <div class="tratamientos">
          <article v-for="promocion in promociones" :key="promocion.id">
            <div v-if="promocion.imagen_version" class="foto-servicio"><img :src="`/api/promociones/${promocion.id}/imagen/${promocion.imagen_version}`" :alt="tituloPromocion(promocion)" loading="lazy"></div>
            <div class="tratamiento-texto">
              <span v-if="promocion.etiqueta_web" class="etiqueta-promocion">{{ promocion.etiqueta_web }}</span>
              <h3>{{ tituloPromocion(promocion) }}</h3>
              <p v-if="promocion.vigencia_texto" class="subtitulo-tarjeta">{{ promocion.vigencia_texto }}</p>
              <p class="descripcion-promocion">{{ promocion.descripcion }}</p>
              <button v-if="tieneDetallePromocion(promocion)" type="button" class="btn-detalle" @click="abrirDetallePromocion(promocion)">Ver detalle</button>
            </div>
          </article>
        </div>
      </section>

      <!-- Modal de detalle de servicio o promoción -->
      <Teleport to="body">
        <div v-if="modalAbierto && servicioSeleccionado" class="modal-overlay" @click.self="cerrarModal" role="dialog" aria-modal="true" aria-labelledby="modal-titulo">
          <div class="modal-contenido">
            <button type="button" class="modal-cerrar" aria-label="Cerrar" @click="cerrarModal">✕</button>
            <img v-if="servicioSeleccionado.imagen_version" :src="`/api/servicios/${servicioSeleccionado.id}/imagen/${servicioSeleccionado.imagen_version}`" :alt="tituloServicio(servicioSeleccionado)" class="modal-imagen">
            <p v-if="servicioSeleccionado.subtitulo_web" class="modal-subtitulo">{{ servicioSeleccionado.subtitulo_web }}</p>
            <h2 id="modal-titulo" class="modal-titulo">{{ tituloServicio(servicioSeleccionado) }}</h2>
            <div v-if="servicioSeleccionado.duracion_web || servicioSeleccionado.precio_web" class="modal-meta">
              <span v-if="servicioSeleccionado.duracion_web" class="chip-web">{{ servicioSeleccionado.duracion_web }}</span>
              <span v-if="servicioSeleccionado.precio_web" class="chip-web chip-web--valor">{{ servicioSeleccionado.precio_web }}</span>
            </div>
            <p class="modal-desc">{{ servicioSeleccionado.descripcion_corta }}</p>
            <section v-if="servicioSeleccionado.detalle" class="modal-bloque">
              <h3>De qué se trata</h3>
              <div class="modal-detalle">{{ servicioSeleccionado.detalle }}</div>
            </section>
            <section v-if="lineasLista(servicioSeleccionado.beneficios).length" class="modal-bloque">
              <h3>Beneficios y qué incluye</h3>
              <ul class="modal-lista">
                <li v-for="(item, idx) in lineasLista(servicioSeleccionado.beneficios)" :key="idx">{{ item }}</li>
              </ul>
            </section>
            <section v-if="servicioSeleccionado.indicaciones" class="modal-bloque">
              <h3>Aclaraciones y recomendaciones</h3>
              <div class="modal-detalle">{{ servicioSeleccionado.indicaciones }}</div>
            </section>
            <div v-if="visibilidad.consultas" class="modal-accion">
              <a class="boton-dorado" :href="enlaceConsultaTema('Hola, quiero consultar por el servicio', tituloServicio(servicioSeleccionado))" target="_blank" rel="noopener noreferrer">Consultar por WhatsApp <span aria-hidden="true">↗</span></a>
            </div>
          </div>
        </div>
        <div v-else-if="modalAbierto && promocionSeleccionada" class="modal-overlay" @click.self="cerrarModal" role="dialog" aria-modal="true" aria-labelledby="modal-titulo-promocion">
          <div class="modal-contenido">
            <button type="button" class="modal-cerrar" aria-label="Cerrar" @click="cerrarModal">✕</button>
            <img v-if="promocionSeleccionada.imagen_version" :src="`/api/promociones/${promocionSeleccionada.id}/imagen/${promocionSeleccionada.imagen_version}`" :alt="tituloPromocion(promocionSeleccionada)" class="modal-imagen">
            <span v-if="promocionSeleccionada.etiqueta_web" class="etiqueta-promocion etiqueta-promocion--modal">{{ promocionSeleccionada.etiqueta_web }}</span>
            <h2 id="modal-titulo-promocion" class="modal-titulo">{{ tituloPromocion(promocionSeleccionada) }}</h2>
            <p v-if="promocionSeleccionada.vigencia_texto" class="modal-subtitulo">{{ promocionSeleccionada.vigencia_texto }}</p>
            <p class="modal-desc">{{ promocionSeleccionada.descripcion }}</p>
            <section v-if="promocionSeleccionada.detalle" class="modal-bloque">
              <h3>Detalle de la promoción</h3>
              <div class="modal-detalle">{{ promocionSeleccionada.detalle }}</div>
            </section>
            <section v-if="promocionSeleccionada.condiciones" class="modal-bloque">
              <h3>Condiciones y aclaraciones</h3>
              <div class="modal-detalle">{{ promocionSeleccionada.condiciones }}</div>
            </section>
            <div v-if="visibilidad.consultas" class="modal-accion">
              <a class="boton-dorado" :href="enlaceConsultaTema('Hola, quiero consultar por la promoción', tituloPromocion(promocionSeleccionada))" target="_blank" rel="noopener noreferrer">Consultar esta promoción <span aria-hidden="true">↗</span></a>
            </div>
          </div>
        </div>
      </Teleport>

      <ProfesionalesPortada v-if="visibilidad.equipo" :titulo="secciones.equipo.titulo" :subtitulo="secciones.equipo.subtitulo" />
      <section v-if="visibilidad.nosotras" id="nosotras" class="ancho" aria-labelledby="titulo-nosotras">
        <div class="nosotras" :class="{ 'con-imagen': Boolean(secciones.nosotras.imagen) }">
          <img v-if="secciones.nosotras.imagen" :src="secciones.nosotras.imagen" :alt="secciones.nosotras.titulo" class="nosotras-foto" loading="lazy">
          <span v-else class="loto" aria-hidden="true"><i></i></span>
          <div class="nosotras-cuerpo">
            <h2 id="titulo-nosotras">{{ secciones.nosotras.titulo }}</h2>
            <p class="nosotras-texto">{{ secciones.nosotras.texto }}</p>
          </div>
          <a v-if="visibilidad.consultas" class="boton-dorado" :href="enlaceContacto">{{ secciones.nosotras.boton }} <span aria-hidden="true">↗</span></a>
        </div>
      </section>

      <section v-if="visibilidad.preguntas && preguntasFrecuentes.length" id="preguntas-frecuentes" class="ancho faq-seccion" aria-labelledby="titulo-preguntas">
        <div class="titulo-seccion">
          <span class="loto" aria-hidden="true"><i></i></span>
          <h2 id="titulo-preguntas">{{ secciones.preguntas.titulo }}</h2>
          <p v-if="secciones.preguntas.subtitulo" class="bajada-seccion">{{ secciones.preguntas.subtitulo }}</p>
        </div>
        <div class="faq-lista">
          <details v-for="item in preguntasFrecuentes" :key="item.id" class="faq-item">
            <summary>{{ item.pregunta }}</summary>
            <div class="faq-respuesta">{{ item.respuesta }}</div>
          </details>
        </div>
      </section>

      <section v-if="(visibilidad.ubicacion && direccion) || (visibilidad.horarios && horarios) || visibilidad.consultas" class="ancho datos" aria-label="Ubicación, horarios y consultas">
        <div v-if="visibilidad.ubicacion && direccion" id="ubicacion">
          <h2>{{ secciones.identidad.titulo_ubicacion }}</h2>
          <address><a :href="`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(direccion)}`" target="_blank" rel="noopener noreferrer">{{ direccion }} ↗</a></address>
        </div>
        <div v-if="visibilidad.horarios && horarios">
          <h2>{{ secciones.identidad.titulo_horarios }}</h2>
          <p class="horarios">{{ horarios }}</p>
        </div>
        <div v-if="visibilidad.consultas">
          <h2>{{ secciones.identidad.titulo_consultas }}</h2>
          <a class="telefono" :href="enlaceContacto" target="_blank" rel="noopener noreferrer">{{ telefonoVisible }} ↗</a>
          <ul v-if="redes.length" class="redes" aria-label="Redes sociales">
            <li v-for="red in redes" :key="red.nombre"><a :href="red.enlace" target="_blank" rel="noopener noreferrer">{{ red.nombre }} ↗</a></li>
          </ul>
        </div>
      </section>
    </main>

    <a
      v-if="visibilidad.consultas && !modalAbierto"
      class="whatsapp-flotante"
      :href="enlaceContacto"
      target="_blank"
      rel="noopener noreferrer"
      aria-label="Consultar por WhatsApp"
    >
      <svg class="whatsapp-icono" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <path fill="currentColor" d="M20.52 3.48A11.82 11.82 0 0 0 12.06 0C5.5 0 .16 5.34.16 11.9c0 2.1.55 4.14 1.6 5.95L0 24l6.33-1.66a11.86 11.86 0 0 0 5.73 1.46h.01c6.56 0 11.9-5.34 11.9-11.9 0-3.18-1.24-6.17-3.45-8.42Zm-8.46 18.3h-.01a9.87 9.87 0 0 1-5.04-1.38l-.36-.21-3.76.99 1-3.66-.24-.38a9.84 9.84 0 0 1-1.51-5.24c0-5.45 4.44-9.89 9.9-9.89 2.64 0 5.13 1.03 7 2.9a9.83 9.83 0 0 1 2.9 7c0 5.45-4.44 9.87-9.88 9.87Zm5.42-7.4c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.08-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.27.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.42.25-.7.25-1.3.17-1.42-.07-.12-.27-.2-.57-.35Z"/>
      </svg>
      <span class="whatsapp-texto">WhatsApp</span>
    </a>

    <footer class="pie"><div class="ancho">{{ secciones.identidad.pie }}</div></footer>
  </div>
</template>

<style scoped>
.solo-imagen {
  display: block;
  width: 100%;
  height: 100vh;
  height: 100dvh;
  object-fit: contain;
  background: #061b14;
}

.sitio {
  --verde: #092b20;
  --verde-oscuro: #061b14;
  --oro: #e9bf68;
  --oro-oscuro: #79571c;
  --borde: #e5dbc5;
  color: var(--verde-oscuro);
  background: #faf5e9;
  font-family: system-ui, sans-serif;
  line-height: 1.55;
}

.ancho { width: min(100% - 3rem, 75rem); margin-inline: auto; }
.cabecera { background: var(--verde-oscuro); color: #fff6e5; border-bottom: 1px solid #e9bf6838; }
.cabecera-interior { display: flex; align-items: center; justify-content: space-between; gap: 2rem; padding-block: .8rem; }
.marca { display: grid; justify-items: center; color: var(--oro); text-decoration: none; }
.nombre-marca { font: 400 2.75rem/.9 Georgia, serif; }
.actividad { font-size: .61rem; letter-spacing: .125em; text-transform: uppercase; white-space: nowrap; margin-top: .32rem; color: #fff6e5; }
.loto { width: 2.2rem; height: 1.2rem; display: inline-block; position: relative; color: inherit; }
.loto::before, .loto::after, .loto i { content: ''; position: absolute; bottom: .1rem; left: 50%; width: .78rem; height: .78rem; border: 1.25px solid currentColor; border-radius: 85% 0 85% 0; }
.loto i { transform: translateX(-50%) rotate(-45deg); bottom: .26rem; }
.loto::before { transform: translateX(-105%) rotate(-78deg); }
.loto::after { transform: translateX(4%) rotate(-12deg); }
nav { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: .65rem 1.65rem; }
nav a { color: inherit; font-size: .9rem; text-decoration: none; text-underline-offset: .32rem; }
nav a:hover { text-decoration: underline; color: var(--oro); }
.boton-dorado { display: inline-flex; gap: .65rem; align-items: center; justify-content: center; width: fit-content; padding: .73rem 1.24rem; border-radius: 2rem; color: var(--verde-oscuro); background: #eac26f; font-size: .91rem; font-weight: 700; text-decoration: none; box-shadow: inset 0 1px #fff3c9; }
.boton-dorado:hover { background: #f3d28b; }
.contacto-cabecera { display: inline-block; white-space: nowrap; }
.hero { position: relative; isolation: isolate; display: grid; place-items: center; min-height: clamp(29rem, 39vw, 36rem); text-align: center; color: #fff8e7; background: var(--verde-oscuro); }
.hero img, .hero::after { position: absolute; inset: 0; width: 100%; height: 100%; }
.hero img { object-fit: cover; z-index: -2; }
.hero::after { content: ''; z-index: -1; background: radial-gradient(ellipse at center, #061811aa, #04150c22 85%), linear-gradient(#06181130, #06181150); }
.hero-texto { padding: 3rem 1.25rem; max-width: 51rem; }
.ceja { display: flex; align-items: center; justify-content: center; gap: .85rem; color: #f3d18c; letter-spacing: .22em; text-transform: uppercase; font-size: .76rem; font-weight: 650; }
.ceja::before, .ceja::after { content: ''; width: clamp(1.5rem, 5vw, 4rem); height: 1px; background: var(--oro); }
.hero h1 { margin: .6rem 0 1rem; font: italic 500 clamp(2.9rem, 6vw, 5.4rem)/1.03 Georgia, serif; text-shadow: 0 2px 20px #0009; white-space: pre-line; }
.hero-bajada { max-width: 28rem; margin: 0 auto 1.5rem; font-size: clamp(1rem, 2vw, 1.2rem); white-space: pre-line; }
.metodo { border-block: 1px solid var(--borde); background: #f8efdc; }
.pilares { display: grid; grid-template-columns: repeat(3, 1fr); padding-block: 1.3rem; }
.pilares > div { display: flex; justify-content: center; align-items: center; gap: .85rem; padding-inline: .7rem; }
.pilares > div + div { border-left: 1px solid var(--borde); }
.simbolo { display: grid; place-items: center; flex: 0 0 2.8rem; height: 2.8rem; border: 1px solid #e3ca91; border-radius: 50%; background: #fef8e9; color: var(--oro-oscuro); font-size: 1.6rem; }
.pilares h2, .pilares p { margin: 0; }
.pilares h2 { font: bold 1.28rem Georgia, serif; }
.pilares p { font-size: .89rem; }
.metodo-foto { padding-bottom: 1.6rem; }
.metodo-foto img { display: block; width: 100%; max-height: 22rem; object-fit: cover; border-radius: .95rem; border: 1px solid var(--borde); }
.masajes { padding-block: 3rem; }
.titulo-seccion { display: grid; justify-items: center; color: var(--oro-oscuro); margin-bottom: 1.55rem; }
.titulo-seccion h2 { display: flex; align-items: center; gap: clamp(.65rem, 2vw, 1.3rem); margin: .25rem 0 0; color: var(--verde-oscuro); text-align: center; font: 600 clamp(1.9rem, 4vw, 3rem)/1.1 Georgia, serif; }
.titulo-seccion h2::before, .titulo-seccion h2::after { content: ''; width: clamp(1rem, 7vw, 5rem); height: 1px; background: #b9934f; }
.bajada-seccion { max-width: 42rem; margin: .7rem auto 0; text-align: center; color: #344238; font-size: .98rem; line-height: 1.55; white-space: pre-line; }
.tratamientos { display: flex; flex-wrap: wrap; justify-content: center; gap: 1rem; }
.tratamientos article { box-sizing: border-box; width: calc((100% - 3rem) / 4); overflow: hidden; border: 1px solid var(--borde); border-radius: 1rem; background: #fffaf0; text-align: center; box-shadow: 0 4px 12px #38281209; display: flex; flex-direction: column; }
.foto-servicio { position: relative; overflow: hidden; aspect-ratio: 1.6; background: #163426; }
.foto-servicio img { width: 100%; height: 100%; object-fit: cover; }
.tratamiento-texto { padding: 1rem .75rem 1.15rem; display: flex; flex-direction: column; gap: .45rem; flex: 1; }
.tratamiento-texto h3 { margin: 0; font: bold 1.18rem Georgia, serif; }
.tratamiento-texto p { margin: 0; font-size: .9rem; color: #344238; }
.tratamiento-texto .subtitulo-tarjeta { font-size: .8rem; font-weight: 600; color: var(--oro-oscuro, #79571c); letter-spacing: .02em; }
.tratamiento-texto .descripcion-promocion { white-space: pre-wrap; overflow-wrap: anywhere; }
.meta-tarjeta { display: flex; flex-wrap: wrap; justify-content: center; gap: .35rem; }
.chip-web { display: inline-flex; align-items: center; padding: .16rem .55rem; border-radius: 999px; border: 1px solid #dfd0ac; background: #f8efdc; color: #244335; font-size: .76rem; font-weight: 600; }
.chip-web--valor { background: #f2e2bb; border-color: #d7b86d; color: #5b3f10; }
.etiqueta-promocion { align-self: center; display: inline-block; padding: .18rem .65rem; border-radius: 999px; background: #092b20; color: #f3d18c; font-size: .73rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.etiqueta-promocion--modal { margin-bottom: .5rem; }
.btn-detalle { margin-top: auto; border: 1px solid var(--oro-oscuro); background: transparent; color: var(--oro-oscuro); padding: .4rem .8rem; border-radius: .4rem; font-size: .82rem; font-weight: 600; cursor: pointer; transition: background .2s, color .2s; }
.btn-detalle:hover { background: var(--oro-oscuro); color: #fffaf0; }

/* Modal */
.modal-overlay { position: fixed; inset: 0; background: rgba(6, 27, 20, .75); display: flex; align-items: center; justify-content: center; z-index: 1000; padding: 1rem; }
.modal-contenido { position: relative; background: #fffaf0; color: #061b14; font-family: system-ui, sans-serif; line-height: 1.55; border-radius: 1rem; max-width: 42rem; width: 100%; max-height: 90vh; overflow-y: auto; padding: 2rem; box-shadow: 0 8px 32px rgba(0,0,0,.3); }
.modal-cerrar { position: absolute; top: .75rem; right: .75rem; width: 2rem; height: 2rem; border: none; background: transparent; font-size: 1.2rem; cursor: pointer; color: #344238; border-radius: 50%; display: grid; place-items: center; }
.modal-cerrar:hover { background: #f0e6cc; }
.modal-imagen { width: 100%; max-height: 20rem; object-fit: cover; border-radius: .5rem; margin-bottom: 1rem; }
.modal-subtitulo { margin: 0 0 .35rem; font-size: .84rem; font-weight: 650; color: #79571c; letter-spacing: .04em; text-transform: uppercase; }
.modal-titulo { margin: 0 0 .5rem; font: 600 1.8rem Georgia, serif; color: #061b14; }
.modal-meta { display: flex; flex-wrap: wrap; gap: .45rem; margin-bottom: .9rem; }
.modal-desc { margin: 0 0 1.15rem; font-size: 1rem; color: #344238; font-style: italic; }
.modal-bloque { margin: 0 0 1.25rem; padding-top: .95rem; border-top: 1px solid #e5dbc5; }
.modal-bloque h3 { margin: 0 0 .45rem; font: 600 1.05rem Georgia, serif; color: #092b20; }
.modal-detalle { margin: 0; font-size: .95rem; line-height: 1.65; color: #344238; white-space: pre-wrap; overflow-wrap: anywhere; }
.modal-lista { margin: 0; padding-left: 1.25rem; display: grid; gap: .35rem; font-size: .95rem; color: #344238; }
.modal-lista li::marker { color: #79571c; }
.modal-accion { text-align: center; margin-top: 1.5rem; }
.nosotras { display: flex; align-items: center; gap: 1.2rem; padding: 1.45rem clamp(1rem, 4vw, 2.8rem); border-radius: 1rem; background: var(--verde); color: #fff6e5; }
.nosotras.con-imagen { gap: 1.5rem; padding: 1.5rem; }
.nosotras-foto { width: min(16rem, 35%); aspect-ratio: 4 / 3; object-fit: cover; border-radius: .75rem; border: 1px solid #e9bf6845; flex-shrink: 0; }
.nosotras-cuerpo { flex: 1; min-width: 0; }
.nosotras > .loto { flex: 0 0 2.2rem; color: var(--oro); }
.nosotras h2 { font: 600 1.6rem Georgia, serif; margin: 0 0 .25rem; color: #f6d995; }
.nosotras p { margin: 0; }
.nosotras-texto { white-space: pre-line; }
.nosotras a { margin-left: auto; flex-shrink: 0; }
.faq-seccion { padding-top: 2.8rem; }
.faq-lista { max-width: 50rem; margin-inline: auto; display: grid; gap: .65rem; }
.faq-item { border: 1px solid var(--borde); border-radius: .85rem; background: #fffaf0; overflow: hidden; box-shadow: 0 2px 8px #38281207; }
.faq-item summary { list-style: none; display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 1.2rem; cursor: pointer; font: 600 1.02rem/1.35 Georgia, serif; color: var(--verde-oscuro); }
.faq-item summary::-webkit-details-marker { display: none; }
.faq-item summary::after { content: '+'; flex-shrink: 0; font-family: system-ui, sans-serif; font-size: 1.35rem; font-weight: 400; color: var(--oro-oscuro); line-height: 1; transition: transform .2s; }
.faq-item[open] summary::after { content: '−'; }
.faq-item summary:hover { background: #f8efdc; }
.faq-respuesta { padding: 0 1.2rem 1.05rem; color: #344238; font-size: .95rem; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; border-top: 1px solid #efe4cc; padding-top: .85rem; }
.datos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.25rem; padding-block: 2.4rem; }
.datos h2 { margin: 0 0 .25rem; font: 700 1.18rem Georgia, serif; }
.datos a { color: inherit; text-underline-offset: .2em; }
.datos address { font-style: normal; }
.datos p { margin: 0; }
.horarios { white-space: pre-line; }
.telefono { font-weight: 650; }
.redes { display: flex; flex-wrap: wrap; gap: .35rem 1rem; padding: 0; margin: .5rem 0 0; list-style: none; }
.pie { padding-block: 1.1rem; background: var(--verde-oscuro); color: #f4dfb2; font-size: .82rem; }
.whatsapp-flotante { position: fixed; right: 1.1rem; bottom: calc(1.1rem + env(safe-area-inset-bottom, 0px)); z-index: 900; display: inline-flex; align-items: center; gap: .5rem; padding: .68rem 1rem; border-radius: 999px; border: 1px solid #e9bf68b8; background: #092b20f2; color: #fff8e7; font-size: .88rem; font-weight: 650; text-decoration: none; box-shadow: 0 6px 20px rgba(6, 27, 20, .32); backdrop-filter: blur(6px); transition: transform .15s, background .15s; }
.whatsapp-flotante:hover { background: #104231; transform: translateY(-2px); }
.whatsapp-icono { width: 1.25rem; height: 1.25rem; color: #e9bf68; flex-shrink: 0; }
a:focus-visible, summary:focus-visible { outline: 2px solid #a87a2a; outline-offset: 4px; }

@media (max-width: 55rem) {
  .cabecera-interior { flex-wrap: wrap; gap: .8rem 1rem; }
  nav { order: 1; width: 100%; padding: .4rem 0 .2rem; border-top: 1px solid #e9bf6838; }
}

@media (max-width: 43rem) {
  .ancho { width: calc(100% - 2rem); }
  .etiqueta-contacto { display: none; }
  nav { gap: .42rem .72rem; }
  nav a { font-size: .8rem; }
  .hero img { object-position: 73% center; }
  .tratamientos { gap: .65rem; }
  .tratamientos article { width: calc((100% - .65rem) / 2); }
  .modal-contenido { padding: 1.25rem; }
  .modal-titulo { font-size: 1.4rem; }
  .pilares > div { flex-direction: column; gap: .35rem; text-align: center; padding-inline: .25rem; }
  .pilares p { font-size: .78rem; }
  .simbolo { width: 2.4rem; height: 2.4rem; flex-basis: auto; }
  .nosotras { align-items: flex-start; flex-wrap: wrap; }
  .nosotras.con-imagen { flex-direction: column; }
  .nosotras-foto { width: 100%; max-height: 15rem; }
  .nosotras > .loto { display: none; }
  .nosotras a { margin-left: 0; }
  .faq-item summary { padding: .85rem 1rem; font-size: .95rem; }
  .faq-respuesta { padding: .75rem 1rem .95rem; font-size: .9rem; }
  .datos { grid-template-columns: 1fr; }
  .pie { padding-bottom: 4.5rem; }
  .whatsapp-flotante { right: .85rem; bottom: calc(.85rem + env(safe-area-inset-bottom, 0px)); padding: .62rem .88rem; font-size: .84rem; }
}
</style>
