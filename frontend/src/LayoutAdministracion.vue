<script setup>
import { computed, ref } from 'vue'
import { areasNavegacion, gruposMenu } from './navegacionAdministracion.js'

const props = defineProps({
  usuario: { type: Object, default: null },
  soloAgenda: Boolean,
  seccion: { type: String, default: '' },
  area: { type: String, default: 'agenda' },
})

const menuAbierto = ref(false)
const mostrarBarraAreas = computed(() => Boolean(
  props.usuario && !props.soloAgenda && (props.usuario.admin || props.area === 'tickets'),
))
const enlacesBarraAreas = computed(() => {
  if (props.usuario?.admin) return areasNavegacion
  return [
    { id: 'agenda', nombre: '← Mi agenda', href: '/admin/agenda' },
    { id: 'tickets', nombre: 'Tickets', href: '/admin/tickets' },
  ]
})
const mostrarMenuLateral = computed(() => Boolean(props.usuario && props.area !== 'inicio' && props.area !== 'tickets'))
const grupoAgendaConfig = computed(() => gruposMenu.find(grupo => grupo.id === 'agenda-config'))
const grupoSitio = computed(() => gruposMenu.find(grupo => grupo.id === 'sitio'))
const grupoAcceso = computed(() => gruposMenu.find(grupo => grupo.id === 'acceso'))
</script>

<template>
  <div class="estructura" :class="{ autenticada: mostrarMenuLateral, 'con-barra': mostrarBarraAreas }">
    <nav v-if="mostrarBarraAreas" class="barra-areas" :class="{ 'barra-areas--profesional': !usuario?.admin }" aria-label="Áreas de navegación">
      <a
        v-for="item in enlacesBarraAreas"
        :key="item.id"
        :href="item.href"
        class="area-enlace"
        :class="'area-enlace--' + item.id"
        :aria-current="area === item.id ? 'page' : undefined"
      >
        {{ item.nombre }}
      </a>
    </nav>

    <aside v-if="mostrarMenuLateral" class="menu">
      <button type="button" class="boton-menu" aria-controls="navegacion-admin" :aria-expanded="menuAbierto" @click="menuAbierto = !menuAbierto">
        <span aria-hidden="true">☰</span> {{ menuAbierto ? 'Cerrar menú' : 'Menú' }}
      </button>
      <nav id="navegacion-admin" :class="{ abierto: menuAbierto }" aria-label="Menú de sección">
        <template v-if="area === 'agenda'">
          <section class="bloque-menu bloque-menu--agenda" aria-label="Agenda">
            <div class="bloque-cabecera">
              <p class="bloque-titulo">{{ usuario.admin ? 'Agenda' : 'Mi agenda' }}</p>
            </div>
            <div class="grupo-menu">
              <a href="/admin/agenda#turnos" class="enlace-agenda" :aria-current="seccion === 'agenda' ? 'page' : undefined" @click="menuAbierto = false">
                {{ usuario.admin ? 'Turnos' : 'Mi agenda' }}
              </a>
              <a v-if="!soloAgenda" href="/admin/agenda#clientes" :aria-current="seccion === 'clientes' ? 'page' : undefined" @click="menuAbierto = false">Clientes</a>
              <a v-if="!soloAgenda" href="/admin/agenda#resumen" :aria-current="seccion === 'resumen' ? 'page' : undefined" @click="menuAbierto = false">Resumen operativo</a>
              <a v-if="!soloAgenda" href="/admin/agenda#mensajes" :aria-current="seccion === 'mensajes' ? 'location' : undefined" @click="menuAbierto = false">Mensajes privados</a>
            </div>
          </section>

          <section v-if="usuario.profesional_id && !soloAgenda" class="bloque-menu bloque-menu--perfil" aria-label="Mi perfil profesional">
            <div class="bloque-cabecera">
              <p class="bloque-titulo">Mi perfil</p>
            </div>
            <div class="grupo-menu">
              <a href="/admin/agenda#mis-horarios" :aria-current="seccion === 'mis-horarios' ? 'page' : undefined" @click="menuAbierto = false">Mis horarios</a>
              <a href="/admin/agenda#horarios-no-disponibles" :aria-current="seccion === 'horarios-no-disponibles' ? 'page' : undefined" @click="menuAbierto = false">Horarios no disponibles</a>
            </div>
          </section>

          <section v-if="!usuario.admin && !soloAgenda" class="bloque-menu bloque-menu--soporte" aria-label="Soporte y pedidos">
            <div class="bloque-cabecera">
              <p class="bloque-titulo">Soporte</p>
            </div>
            <div class="grupo-menu">
              <a href="/admin/tickets" @click="menuAbierto = false">Tickets y pedidos</a>
            </div>
          </section>
        </template>

        <section v-else-if="area === 'sitio' && usuario.admin && grupoSitio" class="bloque-menu bloque-menu--sitio" aria-label="Sitio web">
          <div class="bloque-cabecera">
            <p class="bloque-titulo">{{ grupoSitio.nombre }}</p>
            <a href="/" class="enlace-ver-sitio" title="Abrir el sitio público">Ver ↗</a>
          </div>
          <div class="grupo-menu">
            <a v-for="item in grupoSitio.enlaces" :key="item.id" :href="'/admin/sitio#' + item.id"
              :aria-current="seccion === item.id ? 'page' : undefined" @click="menuAbierto = false">
              {{ item.nombre }}
            </a>
          </div>
        </section>

        <template v-else-if="area === 'configuracion' && usuario.admin">
          <section v-if="grupoAgendaConfig" class="bloque-menu bloque-menu--config" aria-label="Configuración del centro">
            <div class="bloque-cabecera">
              <p class="bloque-titulo">{{ grupoAgendaConfig.nombre }}</p>
            </div>
            <div class="grupo-menu">
              <a v-for="item in grupoAgendaConfig.enlaces" :key="item.id" :href="'/admin/configuracion#' + item.id"
                :aria-current="seccion === item.id ? 'page' : undefined" @click="menuAbierto = false">
                {{ item.nombre }}
              </a>
            </div>
          </section>

          <section v-if="grupoAcceso" class="bloque-menu bloque-menu--acceso" aria-label="Acceso y seguridad">
            <div class="bloque-cabecera">
              <p class="bloque-titulo">{{ grupoAcceso.nombre }}</p>
            </div>
            <div class="grupo-menu">
              <a v-for="item in grupoAcceso.enlaces" :key="item.id" :href="'/admin/configuracion#' + item.id"
                :aria-current="seccion === item.id ? 'page' : undefined" @click="menuAbierto = false">
                {{ item.nombre }}
              </a>
            </div>
          </section>
        </template>
      </nav>
    </aside>
    <slot />
  </div>
</template>

<style scoped>
.estructura { width: min(calc(100% - 2rem), 80rem); margin-inline: auto; }
.estructura.autenticada { display: grid; grid-template-columns: minmax(12.5rem, 15.5rem) minmax(0, 1fr); gap: 1rem clamp(1rem, 3vw, 2.4rem); align-items: start; }
:slotted(main) { min-width: 0; }

.barra-areas {
  grid-column: 1 / -1;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .35rem;
  margin-top: 1rem;
  padding: .35rem;
  border: 1px solid #ddd2bc;
  border-radius: .85rem;
  background: #fffaf1;
  box-shadow: 0 4px 14px rgba(8, 37, 27, .12);
}
.area-enlace {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: .46rem .9rem;
  border-radius: .58rem;
  color: #1f4434;
  font-size: .88rem;
  font-weight: 650;
  text-decoration: none;
  line-height: 1.25;
  transition: background-color .15s ease, color .15s ease;
}
.area-enlace:hover { background: #f1e8d6; color: #143325; }
.area-enlace[aria-current="page"] { background: #214d3a; color: #fffdfa; font-weight: 700; }
.area-enlace--sitio[aria-current="page"] { background: #8c631c; color: #fffdfa; }
.area-enlace--configuracion[aria-current="page"] { background: #364b41; color: #fffdfa; }
.area-enlace--tickets { margin-left: auto; }
.barra-areas--profesional .area-enlace--tickets { margin-left: 0; }
.area-enlace--tickets[aria-current="page"] { background: #265347; color: #fffdfa; }
.barra-areas a:focus-visible { outline: 2px solid #8f631e; outline-offset: 2px; }

.menu { position: sticky; top: 1rem; margin-block: clamp(.5rem, 2vw, 1.4rem) clamp(1.25rem, 4vw, 2.6rem); max-height: calc(100dvh - 2rem); overflow-y: auto; }
.menu nav { display: grid; gap: .75rem; }
.bloque-menu { display: grid; gap: .35rem; padding: .75rem; border: 1px solid #e4dac3; border-radius: .9rem; background: #fffaf1; }
.bloque-menu--agenda { border-color: #c8dbce; border-left: 4px solid #214d3a; }
.bloque-menu--perfil { background: #f7f4ec; border-color: #d9d1bf; border-left: 4px solid #5c7a69; }
.bloque-menu--soporte { background: #f5f2ea; border-color: #d7cfbc; border-left: 4px solid #265347; }
.bloque-menu--sitio { background: #fcf4e1; border-color: #dfc68e; border-left: 4px solid #a87a2a; }
.bloque-menu--config { border-color: #cbd5cf; border-left: 4px solid #364b41; }
.bloque-menu--acceso { background: #faf6ee; border-color: #dfd6c3; border-left: 4px solid #6c7a70; }
.bloque-cabecera { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: 0 .4rem .25rem; }
.bloque-titulo { margin: 0; font-size: .73rem; letter-spacing: .09em; text-transform: uppercase; font-weight: 800; color: #214d3a; }
.bloque-menu--perfil .bloque-titulo { color: #3f5c4c; }
.bloque-menu--soporte .bloque-titulo { color: #265347; }
.bloque-menu--sitio .bloque-titulo { color: #79571c; }
.bloque-menu--config .bloque-titulo { color: #2d4238; }
.bloque-menu--acceso .bloque-titulo { color: #4e5e53; }
.bloque-cabecera .enlace-ver-sitio { display: inline-block; padding: .15rem .45rem; border-radius: .35rem; font-size: .74rem; font-weight: 700; color: #79571c; text-decoration: none; background: #f3e4be; line-height: 1.2; }
.bloque-cabecera .enlace-ver-sitio:hover { background: #ead39c; }
.grupo-menu { display: grid; gap: .12rem; }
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
  .barra-areas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .3rem; padding: .3rem; }
  .area-enlace { padding: .45rem .55rem; font-size: .84rem; }
  .area-enlace--tickets { margin-left: 0; grid-column: 1 / -1; }
  .barra-areas--profesional .area-enlace--tickets { grid-column: auto; }
  .menu { position: static; margin-block: .65rem 0; max-height: none; overflow: visible; }
  .menu nav { display: none; margin-top: .45rem; }
  .menu nav.abierto { display: grid; }
  .boton-menu { display: inline-flex; gap: .5rem; align-items: center; width: 100%; justify-content: center; }
}
</style>
