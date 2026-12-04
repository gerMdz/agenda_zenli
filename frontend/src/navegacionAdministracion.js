export const gruposMenu = [
  {
    id: 'agenda-config',
    area: 'agenda',
    nombre: 'Configuración de agenda',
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
