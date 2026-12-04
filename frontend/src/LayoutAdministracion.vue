<script setup>
import { computed, ref } from 'vue'
import { gruposMenu } from './navegacionAdministracion.js'

defineProps({
  usuario: { type: Object, default: null },
  soloAgenda: Boolean,
  seccion: { type: String, required: true },
})

const menuAbierto = ref(false)
const grupoAgendaConfig = computed(() => gruposMenu.find(grupo => grupo.id === 'agenda-config'))
const grupoSitio = computed(() => gruposMenu.find(grupo => grupo.id === 'sitio'))
const grupoAcceso = computed(() => gruposMenu.find(grupo => grupo.id === 'acceso'))
</script>

<template>
  <div class="estructura" :class="{ autenticada: usuario }">
    <aside v-if="usuario" class="menu">
      <button type="button" class="boton-menu" aria-controls="navegacion-admin" :aria-expanded="menuAbierto" @click="menuAbierto = !menuAbierto">
        <span aria-hidden="true">☰</span> {{ menuAbierto ? 'Cerrar menú' : 'Menú' }}
      </button>
      <nav id="navegacion-admin" :class="{ abierto: menuAbierto }" aria-label="Menú de administración">
        <section class="bloque-menu bloque-menu--agenda" aria-label="Agenda">
          <div class="bloque-cabecera">
            <p class="bloque-titulo">{{ usuario.admin ? 'Agenda' : 'Mi agenda' }}</p>
          </div>
          <div class="grupo-menu">
            <a href="/admin/agenda#turnos" class="enlace-agenda" :aria-current="seccion === 'agenda' ? 'page' : undefined" @click="menuAbierto = false">
              {{ usuario.admin ? 'Turnos' : 'Mi agenda' }}
            </a>
            <template v-if="usuario.profesional_id && !soloAgenda">
              <a href="/admin/agenda#mis-horarios" :aria-current="seccion === 'mis-horarios' ? 'page' : undefined" @click="menuAbierto = false">Mis horarios</a>
              <a href="/admin/agenda#horarios-no-disponibles" :aria-current="seccion === 'horarios-no-disponibles' ? 'page' : undefined" @click="menuAbierto = false">Horarios no disponibles</a>
            </template>
            <a v-if="!soloAgenda" href="/admin/agenda#clientes" :aria-current="seccion === 'clientes' ? 'page' : undefined" @click="menuAbierto = false">Clientes</a>
            <a v-if="!soloAgenda" href="/admin/agenda#resumen" :aria-current="seccion === 'resumen' ? 'page' : undefined" @click="menuAbierto = false">Resumen operativo</a>
            <a v-if="!soloAgenda" href="/admin/agenda#mensajes" :aria-current="seccion === 'mensajes' ? 'location' : undefined" @click="menuAbierto = false">Mensajes privados</a>
          </div>
          <div v-if="usuario.admin && !soloAgenda && grupoAgendaConfig" class="grupo-menu subgrupo-agenda">
            <p class="subtitulo-grupo">Configuración</p>
            <a v-for="item in grupoAgendaConfig.enlaces" :key="item.id" :href="'/admin#' + item.id"
              :aria-current="seccion === item.id ? 'page' : undefined" @click="menuAbierto = false">
              {{ item.nombre }}
            </a>
          </div>
        </section>

        <section v-if="usuario.admin && !soloAgenda && grupoSitio" class="bloque-menu bloque-menu--sitio" aria-label="Sitio web">
          <div class="bloque-cabecera">
            <p class="bloque-titulo">{{ grupoSitio.nombre }}</p>
            <a href="/" class="enlace-ver-sitio" title="Abrir el sitio público">Ver ↗</a>
          </div>
          <div class="grupo-menu">
            <a v-for="item in grupoSitio.enlaces" :key="item.id" :href="'/admin#' + item.id"
              :aria-current="seccion === item.id ? 'page' : undefined" @click="menuAbierto = false">
              {{ item.nombre }}
            </a>
          </div>
        </section>

        <section v-if="usuario.admin && !soloAgenda && grupoAcceso" class="bloque-menu bloque-menu--acceso" aria-label="Acceso y seguridad">
          <div class="bloque-cabecera">
            <p class="bloque-titulo">{{ grupoAcceso.nombre }}</p>
          </div>
          <div class="grupo-menu">
            <a v-for="item in grupoAcceso.enlaces" :key="item.id" :href="'/admin#' + item.id"
              :aria-current="seccion === item.id ? 'page' : undefined" @click="menuAbierto = false">
              {{ item.nombre }}
            </a>
          </div>
        </section>
      </nav>
    </aside>
    <slot />
  </div>
</template>

<style scoped>
.estructura { width: min(calc(100% - 2rem), 80rem); margin-inline: auto; }
.estructura.autenticada { display: grid; grid-template-columns: minmax(12.5rem, 15.5rem) minmax(0, 1fr); gap: clamp(1rem, 3vw, 2.4rem); align-items: start; }
:slotted(main) { min-width: 0; }
.menu { position: sticky; top: 1rem; margin-block: clamp(1.25rem, 4vw, 2.6rem); max-height: calc(100dvh - 2rem); overflow-y: auto; }
.menu nav { display: grid; gap: .75rem; }
.bloque-menu { display: grid; gap: .35rem; padding: .75rem; border: 1px solid #e4dac3; border-radius: .9rem; background: #fffaf1; }
.bloque-menu--agenda { border-color: #c8dbce; border-left: 4px solid #214d3a; }
.bloque-menu--sitio { background: #fcf4e1; border-color: #dfc68e; border-left: 4px solid #a87a2a; }
.bloque-menu--acceso { background: #faf6ee; border-color: #dfd6c3; border-left: 4px solid #6c7a70; }
.bloque-cabecera { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: 0 .4rem .25rem; }
.bloque-titulo { margin: 0; font-size: .73rem; letter-spacing: .09em; text-transform: uppercase; font-weight: 800; color: #214d3a; }
.bloque-menu--sitio .bloque-titulo { color: #79571c; }
.bloque-menu--acceso .bloque-titulo { color: #4e5e53; }
.bloque-cabecera .enlace-ver-sitio { display: inline-block; padding: .15rem .45rem; border-radius: .35rem; font-size: .74rem; font-weight: 700; color: #79571c; text-decoration: none; background: #f3e4be; line-height: 1.2; }
.bloque-cabecera .enlace-ver-sitio:hover { background: #ead39c; }
.grupo-menu { display: grid; gap: .12rem; }
.subgrupo-agenda { margin-top: .35rem; padding-top: .55rem; border-top: 1px solid #e4dac3; }
.subtitulo-grupo { margin: 0 0 .2rem .55rem; color: #526255; font-size: .67rem; letter-spacing: .08em; text-transform: uppercase; font-weight: 700; }
.grupo-menu a { display: block; padding: .5rem .6rem; border-radius: .45rem; color: #214d3a; font-size: .89rem; text-decoration: none; line-height: 1.3; }
.grupo-menu a:hover { background: #f1e8d6; }
.grupo-menu a[aria-current] { background: #dceadf; color: #143c2a; font-weight: 750; }
.bloque-menu--sitio .grupo-menu a { color: #4e3711; }
.bloque-menu--sitio .grupo-menu a:hover { background: #f3e4be; }
.bloque-menu--sitio .grupo-menu a[aria-current] { background: #ebd39a; color: #3c2808; font-weight: 750; }
.menu .enlace-agenda { font-weight: 700; }
.boton-menu { display: none; padding: .56rem .85rem; border: 1px solid #214d3a; border-radius: .4rem; background: #fff9ec; color: #214d3a; cursor: pointer; font: inherit; font-weight: 650; }
.menu :is(a, button):focus-visible { outline: 2px solid #8f631e; outline-offset: 2px; }
@media (max-width: 46rem) {
  .estructura.autenticada { display: block; }
  .menu { position: static; margin-block: .75rem 0; max-height: none; overflow: visible; }
  .menu nav { display: none; margin-top: .45rem; }
  .menu nav.abierto { display: grid; }
  .boton-menu { display: inline-flex; gap: .5rem; align-items: center; width: 100%; justify-content: center; }
}
</style>
