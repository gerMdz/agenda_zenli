import { createApp } from 'vue'
import PrimeVue from 'primevue/config'
import Aura from '@primeuix/themes/aura'
import App from './App.vue'
import { prepararInstalacionAgenda } from './instalacionAgenda.js'
import './base.css'
import './botonesFormulario.css'

function agregarMetadatosAgenda() {
  for (const [rel, archivo] of [
    ['manifest', 'manifest.webmanifest'],
    ['apple-touch-icon', 'loto-180.png'],
  ]) {
    const enlace = document.createElement('link')
    enlace.rel = rel
    enlace.href = '/assets/agenda/' + archivo
    document.head.append(enlace)
  }
}

async function iniciar() {
  const ruta = window.location.pathname.replace(/\/$/, '')
  if (ruta === '/demo') {
    document.title = 'Página no disponible · Zenli'
    document.querySelector('#app').textContent = 'Esta página no está disponible.'
    return
  }
  let vista = App
  const esPanelAdmin = ruta === '/admin' || ruta === '/admin/sitio' || ruta === '/admin/configuracion'
  if (ruta === '/admin/agenda') prepararInstalacionAgenda()
  if (esPanelAdmin || ruta === '/admin/agenda' || ruta === '/admin/tickets') agregarMetadatosAgenda()

  if (esPanelAdmin) {
    vista = (await import('./Administracion.vue')).default
  } else if (ruta === '/admin/tickets') {
    vista = (await import('./TicketsPagina.vue')).default
  } else if (ruta === '/admin/agenda') {
    vista = (await import('./AgendaZenli.vue')).default
    if (import.meta.env.PROD && 'serviceWorker' in navigator) {
      navigator.serviceWorker.register('/admin/agenda-sw.js', { scope: '/admin/agenda' }).catch(console.error)
    }
  }

  createApp(vista)
    .use(PrimeVue, {
      theme: {
        preset: Aura,
        options: { darkModeSelector: false },
      },
    })
    .mount('#app')
}

iniciar()
