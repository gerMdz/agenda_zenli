export const areasNavegacion = [
  { id: 'inicio', nombre: 'Inicio', href: '/admin' },
  { id: 'agenda', nombre: 'Agenda', href: '/admin/agenda' },
  { id: 'sitio', nombre: 'Sitio web', href: '/admin/sitio' },
  { id: 'configuracion', nombre: 'Configuración', href: '/admin/configuracion' },
  { id: 'tickets', nombre: 'Tickets', href: '/admin/tickets' },
]

export const gruposMenu = [
  {
    id: 'agenda-config',
    area: 'configuracion',
    espacio: 'configuracion',
    nombre: 'Configuración del centro',
    enlaces: [
      { id: 'servicios', nombre: 'Servicios' },
      { id: 'profesionales', nombre: 'Profesionales' },
      { id: 'espacios', nombre: 'Espacios de atención' },
      { id: 'horarios-profesionales', nombre: 'Horarios' },
      { id: 'preparacion', nombre: 'Preparación' },
      { id: 'configuracion-agenda', nombre: 'Guía de configuración' },
    ],
  },
  {
    id: 'sitio',
    area: 'sitio',
    espacio: 'sitio',
    nombre: 'Sitio web',
    enlaces: [
      { id: 'portada', nombre: 'Portada y secciones' },
      { id: 'servicios-portada', nombre: 'Servicios en el sitio' },
      { id: 'promociones', nombre: 'Promociones' },
      { id: 'equipo-portada', nombre: 'Equipo en el sitio' },
      { id: 'preguntas-frecuentes', nombre: 'Preguntas frecuentes' },
    ],
  },
  {
    id: 'acceso',
    area: 'acceso',
    espacio: 'configuracion',
    nombre: 'Acceso y seguridad',
    enlaces: [
      { id: 'cuentas', nombre: 'Cuentas administradoras' },
      { id: 'auditoria', nombre: 'Auditoría' },
    ],
  },
]

export const secciones = gruposMenu.flatMap(grupo => grupo.enlaces)

export function grupoDeSeccion(id) {
  return gruposMenu.find(grupo => grupo.enlaces.some(item => item.id === id)) ?? gruposMenu[0]
}

export function espacioDeSeccion(id) {
  return grupoDeSeccion(id).espacio
}

export function seccionesDeEspacio(espacio) {
  return gruposMenu
    .filter(grupo => grupo.espacio === espacio)
    .flatMap(grupo => grupo.enlaces)
}

export function rutaDeSeccion(id) {
  const espacio = espacioDeSeccion(id)
  return `/admin/${espacio}#${id}`
}
