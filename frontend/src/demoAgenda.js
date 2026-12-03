// Datos y utilidades para el Modo Demo interactivo (en memoria) de Agenda Zenli

export function generarDatosDemo(fechaReferencia, usuario) {
  const [ano, mes, dia] = fechaReferencia.split('-').map(Number)
  const ahora = new Date()
  const esHoy = ahora.getFullYear() === ano && (ahora.getMonth() + 1) === mes && ahora.getDate() === dia

  // Formato ISO local para Mendoza (UTC-3)
  function formatearInstante(horas, minutos) {
    const h = String(horas).padStart(2, '0')
    const m = String(minutos).padStart(2, '0')
    return `${fechaReferencia}T${h}:${m}:00-03:00`
  }

  // Si se está visualizando el día de hoy, ajustamos los horarios para que haya
  // un turno en curso ahora mismo y uno próximo dentro de un rato, activando
  // el banner de status de cabina en tiempo real.
  let horaActualH = ahora.getHours()
  let horaActualM = ahora.getMinutes()

  // Valores predeterminados diurnos
  let t1Inicio = formatearInstante(9, 30)
  let t1Fin = formatearInstante(10, 30)

  let t2Inicio = formatearInstante(11, 0)
  let t2Fin = formatearInstante(12, 0)

  let t3Inicio = formatearInstante(14, 0)
  let t3Fin = formatearInstante(15, 0)

  let t4Inicio = formatearInstante(15, 30)
  let t4Fin = formatearInstante(16, 30)

  let t5Inicio = formatearInstante(17, 0)
  let t5Fin = formatearInstante(18, 30)

  let prepInicio = formatearInstante(18, 30)
  let prepFin = formatearInstante(18, 45)

  let bloqInicio = formatearInstante(13, 0)
  let bloqFin = formatearInstante(14, 0)

  if (esHoy) {
    // Si estamos en horario operativo (8 a 21 hs), centramos el Turno 2 en el momento actual
    if (horaActualH >= 8 && horaActualH <= 20) {
      const inicioMinTotal = Math.max(8 * 60, horaActualH * 60 + horaActualM - 20)
      const finMinTotal = inicioMinTotal + 60
      const proximoMinTotal = finMinTotal + 30

      t2Inicio = formatearInstante(Math.floor(inicioMinTotal / 60), inicioMinTotal % 60)
      t2Fin = formatearInstante(Math.floor(finMinTotal / 60), finMinTotal % 60)

      t3Inicio = formatearInstante(Math.floor(proximoMinTotal / 60), proximoMinTotal % 60)
      t3Fin = formatearInstante(Math.floor((proximoMinTotal + 60) / 60), (proximoMinTotal + 60) % 60)
    }
  }

  const servicios = [
    { id: '1', nombre: 'Descontracturante', duracion_minima: 60, profesionales_requeridos: 1, espacios_ids: [], vigente: true },
    { id: '2', nombre: 'Relajante', duracion_minima: 60, profesionales_requeridos: 1, espacios_ids: [], vigente: true },
    { id: '3', nombre: 'Mixto', duracion_minima: 60, profesionales_requeridos: 1, espacios_ids: [], vigente: true },
    { id: '4', nombre: 'Tailandés', duracion_minima: 90, profesionales_requeridos: 1, espacios_ids: [], vigente: true },
    { id: '5', nombre: 'Bruxismo cervicocraneofacial', duracion_minima: 45, profesionales_requeridos: 1, espacios_ids: [], vigente: true },
    { id: '6', nombre: 'Reflexología de pies', duracion_minima: 45, profesionales_requeridos: 1, espacios_ids: [], vigente: true },
  ]

  const promociones = [
    { id: 'demo-promo-1', nombre: 'Promo ejemplo portada', visible: true, vigente: true },
    { id: 'demo-promo-2', nombre: 'Beneficio ejemplo solo agenda', visible: false, vigente: true },
  ]

  const profesionales = [
    { id: '1', nombre: 'Nataly', tiene_cuenta: 1, servicios_ids: [] },
    { id: '2', nombre: 'Micaela', tiene_cuenta: 1, servicios_ids: [] },
  ]

  const espacios = [
    { id: '1', nombre: 'Sala principal' },
  ]

  const turnos = [
    {
      id: 'demo-1',
      servicio: 'Descontracturante',
      servicio_id: '1',
      cliente: 'Camila Morales',
      cliente_id: 'demo-c-1',
      cliente_telefono: '+5492615112233',
      cliente_no_contactar: false,
      cliente_observacion: 'Tensión cervical acumulada por postura en computadora. Prefiere aceite neutro.',
      cliente_ultima_visita: '14/10/2026 · Descontracturante',
      inicio: t1Inicio,
      fin: t1Fin,
      duracion: 60,
      asistencia: 'atendido',
      sena_pagada: true,
      sena_importe_centavos: '500000',
      promocion_id: null,
      promocion_nombre: null,
      espacio_id: '1',
      espacio: 'Sala principal',
      equipo: ['1'],
      profesionales: 'Nataly',
      profesionales_requeridos: 1,
      equipo_incompleto: false,
      editable: true,
      revision: 1,
    },
    {
      id: 'demo-2',
      servicio: 'Relajante',
      servicio_id: '2',
      cliente: 'Valentina Castro',
      cliente_id: 'demo-c-2',
      cliente_telefono: '+5492615779911',
      cliente_no_contactar: false,
      cliente_observacion: 'Alergia al aceite de lavanda y almendras. Utilizar únicamente aceite neutro de jojoba.',
      cliente_ultima_visita: '02/11/2026 · Relajante',
      inicio: t2Inicio,
      fin: t2Fin,
      duracion: 60,
      asistencia: esHoy && (ahora >= new Date(t2Inicio) && ahora < new Date(t2Fin)) ? 'programado' : 'programado',
      sena_pagada: true,
      sena_importe_centavos: '500000',
      promocion_id: 'demo-promo-1',
      promocion_nombre: 'Promo ejemplo portada',
      espacio_id: '1',
      espacio: 'Sala principal',
      equipo: ['2'],
      profesionales: 'Micaela',
      profesionales_requeridos: 1,
      equipo_incompleto: false,
      editable: true,
      revision: 1,
    },
    {
      id: 'demo-3',
      servicio: 'Mixto',
      servicio_id: '3',
      cliente: 'Martín Benítez',
      cliente_id: 'demo-c-3',
      cliente_telefono: '+5492616224455',
      cliente_no_contactar: true,
      cliente_observacion: 'Solicitó explícitamente NO ser contactado por WhatsApp ni llamadas. Confirmar solo en recepción.',
      cliente_ultima_visita: '28/09/2026 · Mixto',
      inicio: t3Inicio,
      fin: t3Fin,
      duracion: 60,
      asistencia: 'programado',
      sena_pagada: false,
      sena_importe_centavos: null,
      promocion_id: null,
      promocion_nombre: null,
      espacio_id: '1',
      espacio: 'Sala principal',
      equipo: ['1'],
      profesionales: 'Nataly',
      profesionales_requeridos: 1,
      equipo_incompleto: false,
      editable: true,
      revision: 1,
    },
    {
      id: 'demo-4',
      servicio: 'Relajante',
      servicio_id: '2',
      cliente: 'Sofía Rossi',
      cliente_id: 'demo-c-4',
      cliente_telefono: '+5492614338899',
      cliente_no_contactar: false,
      cliente_observacion: 'Embarazo de 5 meses. Atención en decúbito lateral con almohadas de apoyo. Presión muy suave.',
      cliente_ultima_visita: '19/11/2026 · Relajante',
      inicio: t4Inicio,
      fin: t4Fin,
      duracion: 60,
      asistencia: 'programado',
      sena_pagada: false,
      sena_importe_centavos: '600000',
      promocion_id: null,
      promocion_nombre: 'Promoción del momento (demo)',
      espacio_id: '1',
      espacio: 'Sala principal',
      equipo: ['2'],
      profesionales: 'Micaela',
      profesionales_requeridos: 1,
      equipo_incompleto: false,
      editable: true,
      revision: 1,
    },
    {
      id: 'demo-5',
      servicio: 'Tailandés',
      servicio_id: '4',
      cliente: 'Lucas Gómez',
      cliente_id: 'demo-c-5',
      cliente_telefono: '+5492617441122',
      cliente_no_contactar: false,
      cliente_observacion: 'Deportista (trail running). Foco en gemelos, isquiotibiales y elongación lumbar.',
      cliente_ultima_visita: '05/11/2026 · Tailandés',
      inicio: t5Inicio,
      fin: t5Fin,
      duracion: 90,
      asistencia: 'programado',
      sena_pagada: true,
      sena_importe_centavos: '800000',
      promocion_id: null,
      promocion_nombre: null,
      espacio_id: '1',
      espacio: 'Sala principal',
      equipo: ['1'],
      profesionales: 'Nataly',
      profesionales_requeridos: 1,
      equipo_incompleto: false,
      editable: true,
      revision: 1,
    },
  ]

  const preparaciones = [
    {
      id: 'demo-prep-prev-1',
      tipo: 'previa',
      turno_id: 'demo-5',
      espacio_id: '1',
      espacio: 'Sala principal',
      inicio: formatearInstante(16, 50),
      fin: formatearInstante(17, 0),
      revision: 1,
      editable: true,
    },
    {
      id: 'demo-prep-item-1',
      tipo: 'posterior',
      turno_id: 'demo-5',
      espacio_id: '1',
      espacio: 'Sala principal',
      inicio: prepInicio,
      fin: prepFin,
      revision: 1,
      editable: true,
    },
  ]

  const bloqueos = [
    {
      id: 'demo-bloqueo-item-1',
      profesional_id: '1',
      profesionales: 'Nataly',
      inicio: bloqInicio,
      fin: bloqFin,
      todo_el_dia: false,
    },
  ]

  return {
    servicios,
    promociones,
    profesionales,
    espacios,
    preparacion: {
      modo: 'por_servicio',
      minutos: 15,
      minutos_previos: 10,
      minutos_posteriores: 15,
      servicios: { '1': 15, '2': 15, '3': 20, '4': 10 },
      servicios_previos: { '1': 10, '2': 5, '3': 15, '4': 5 },
    },
    preparaciones,
    turnos,
    bloqueos,
    bloqueos_espacios: [],
    feriados: [],
    ocupaciones_espacios: [],
  }
}

export function buscarTurnosDemo(turnos, query) {
  const termino = query.trim().toLowerCase()
  if (!termino) return { turnos: [], hay_mas: false }
  const coincidentes = turnos.filter(t =>
    !t.bloqueado && !t.esPreparacion && (
      t.cliente?.toLowerCase().includes(termino) ||
      t.servicio?.toLowerCase().includes(termino) ||
      t.cliente_observacion?.toLowerCase().includes(termino)
    ),
  )
  return {
    turnos: coincidentes,
    hay_mas: false,
  }
}
