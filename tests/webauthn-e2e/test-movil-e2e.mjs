import puppeteer from 'puppeteer-core'

const PUERTO = Number(process.env.ZENLI_E2E_PORT || 18082)
const ORIGEN = `http://localhost:${PUERTO}`
const EMAIL = process.env.ZENLI_E2E_EMAIL || 'vista@zenli.test'
const CLAVE = process.env.ZENLI_E2E_CLAVE || 'PruebaSegura123!'
const VIEWPORT_MOVIL = {
  width: 390,
  height: 844,
  deviceScaleFactor: 3,
  isMobile: true,
  hasTouch: true,
}

async function verificarSinDesborde(page, contexto) {
  const estado = await page.evaluate(() => {
    const ancho = window.innerWidth
    const scroll = document.documentElement.scrollWidth
    const culpables = []
    if (scroll > ancho + 1) {
      for (const el of document.querySelectorAll('*')) {
        const estilo = getComputedStyle(el)
        if (estilo.display === 'none' || estilo.visibility === 'hidden') continue
        const r = el.getBoundingClientRect()
        if (r.width === 0 || r.height === 0) continue
        if (r.right > ancho + 2) {
          // Ignorar descendientes dentro de un contenedor con scroll horizontal propio (ej. tablas responsivas).
          let padre = el.parentElement
          let encapsulado = false
          while (padre && padre !== document.documentElement) {
            const ox = getComputedStyle(padre).overflowX
            if (ox === 'auto' || ox === 'scroll' || ox === 'hidden' || ox === 'clip') {
              encapsulado = true
              break
            }
            padre = padre.parentElement
          }
          if (!encapsulado) {
            culpables.push({
              tag: el.tagName.toLowerCase(),
              clase: typeof el.className === 'string' ? el.className.slice(0, 80) : '',
              right: Math.round(r.right),
              width: Math.round(r.width),
            })
            if (culpables.length >= 5) break
          }
        }
      }
    }
    return { ancho, scroll, culpables }
  })

  if (estado.scroll > estado.ancho + 1) {
    throw new Error(
      `Desborde horizontal en móvil (${contexto}): scrollWidth=${estado.scroll}px > innerWidth=${estado.ancho}px. `
      + `Elementos: ${JSON.stringify(estado.culpables)}`,
    )
  }
}

async function verificarModalEnViewport(page, selector, nombre) {
  const caja = await page.evaluate((sel) => {
    const dlg = document.querySelector(sel)
    if (!dlg || !dlg.open) return null
    const r = dlg.getBoundingClientRect()
    return {
      left: Math.round(r.left),
      right: Math.round(r.right),
      width: Math.round(r.width),
      height: Math.round(r.height),
      innerWidth: window.innerWidth,
      innerHeight: window.innerHeight,
      overflowX: dlg.scrollWidth > dlg.clientWidth + 2,
      scrollWidth: dlg.scrollWidth,
      clientWidth: dlg.clientWidth,
    }
  }, selector)

  if (!caja) {
    throw new Error(`El modal ${nombre} (${selector}) no quedó abierto.`)
  }
  if (caja.left < -2 || caja.right > caja.innerWidth + 2) {
    throw new Error(`El modal ${nombre} sobresale del viewport móvil: ${JSON.stringify(caja)}`)
  }
  if (caja.overflowX) {
    throw new Error(`El modal ${nombre} tiene desborde horizontal interno (${caja.scrollWidth}px > ${caja.clientWidth}px).`)
  }
  return caja
}

async function tapElemento(page, selector) {
  await page.waitForSelector(selector, { visible: true, timeout: 6000 })
  await page.$eval(selector, el => el.scrollIntoView({ block: 'center', behavior: 'instant' }))
  await new Promise(r => setTimeout(r, 150))
  const punto = await page.$eval(selector, (el) => {
    const r = el.getBoundingClientRect()
    return { x: r.left + r.width / 2, y: r.top + r.height / 2 }
  })
  await page.touchscreen.tap(punto.x, punto.y)
}

async function tapBotonPorTexto(page, selectorContenedor, texto, coincidenciaExacta = false) {
  const punto = await page.evaluate((cont, txt, exacta) => {
    const raices = cont ? Array.from(document.querySelectorAll(cont)) : [document]
    const candidatos = raices.flatMap(raiz => Array.from(raiz.querySelectorAll('button, a')))
    const objetivo = candidatos.find((el) => {
      const estilo = getComputedStyle(el)
      if (estilo.display === 'none' || estilo.visibility === 'hidden') return false
      const r = el.getBoundingClientRect()
      if (r.width === 0 || r.height === 0) return false
      const contenido = el.innerText.trim()
      return exacta ? contenido === txt : contenido.includes(txt)
    })
    if (!objetivo) return null
    objetivo.scrollIntoView({ block: 'center', behavior: 'instant' })
    const r = objetivo.getBoundingClientRect()
    return { x: r.left + r.width / 2, y: r.top + r.height / 2 }
  }, selectorContenedor, texto, coincidenciaExacta)

  if (!punto) {
    throw new Error(`No se encontró control táctil visible con texto "${texto}" en ${selectorContenedor || 'document'}.`)
  }
  await new Promise(r => setTimeout(r, 120))
  await page.touchscreen.tap(punto.x, punto.y)
}

async function verificarMovil() {
  console.log('--- Iniciando prueba E2E en vista móvil (390x844, táctil) ---')
  const browser = await puppeteer.launch({
    executablePath: '/usr/bin/google-chrome',
    headless: true,
    args: [
      '--no-sandbox',
      '--disable-gpu',
      '--disable-dev-shm-usage',
      `--unsafely-treat-insecure-origin-as-secure=${ORIGEN}`,
    ],
  })

  try {
    const page = await browser.newPage()
    await page.setViewport(VIEWPORT_MOVIL)
    await page.setUserAgent(
      'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
    )

    let enPruebaOffline = false
    const errors = []
    page.on('pageerror', err => errors.push(`pageerror: ${err.message}`))
    page.on('console', msg => {
      if (msg.type() === 'error') {
        const texto = msg.text()
        if (enPruebaOffline && (texto.includes('ERR_INTERNET_DISCONNECTED') || texto.includes('Failed to load resource'))) {
          return
        }
        errors.push(`console.error: ${texto}`)
      }
    })

    // 1. Portada pública en móvil
    console.log('1. Verificando portada pública (/) en 390x844...')
    await page.goto(`${ORIGEN}/`, { waitUntil: 'networkidle0' })
    await verificarSinDesborde(page, 'Portada pública /')
    console.log('   ✓ Portada pública sin desbordes horizontales.')

    // 2. Login en móvil
    console.log('2. Iniciando sesión desde móvil en /admin...')
    await page.goto(`${ORIGEN}/admin`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('#email', { timeout: 10000 })
    await verificarSinDesborde(page, 'Login /admin')
    await page.type('#email', EMAIL)
    await page.type('#clave', CLAVE)
    await page.waitForFunction(() => {
      const btn = Array.from(document.querySelectorAll('form button')).find(b => b.textContent.includes('Ingresar'))
      return btn && !btn.disabled
    }, { timeout: 5000 })
    await tapBotonPorTexto(page, 'form', 'Ingresar')
    await page.waitForFunction(
      () => window.location.pathname === '/admin/agenda' || !!document.querySelector('.cabecera-zenli'),
      { timeout: 10000 },
    )
    console.log('   ✓ Sesión iniciada táctilmente.')

    // 3. Agenda en Modo Demo móvil
    console.log('3. Verificando Agenda en Modo Demo (/admin/agenda?demo=1) en 390x844...')
    await page.goto(`${ORIGEN}/admin/agenda?demo=1`, { waitUntil: 'networkidle2' })
    await page.waitForSelector('.banner-modo-demo', { timeout: 8000 })
    await verificarSinDesborde(page, 'Agenda Demo /admin/agenda?demo=1')

    const inputsAmPm = await page.$$eval('input[type="time"], input[type="datetime-local"]', els => els.length)
    if (inputsAmPm !== 0) {
      throw new Error(`Se encontraron ${inputsAmPm} inputs nativos con AM/PM en móvil.`)
    }
    const tarjetasPrep = await page.evaluate(() => ({
      previa: document.querySelectorAll('.tarjeta.preparacion.previa').length,
      posterior: document.querySelectorAll('.tarjeta.preparacion:not(.previa)').length,
    }))
    if (tarjetasPrep.previa < 1 || tarjetasPrep.posterior < 1) {
      throw new Error(`Faltan tarjetas de preparación previa/posterior en vista móvil: ${JSON.stringify(tarjetasPrep)}`)
    }
    console.log('   ✓ Agenda demo sin desborde, 24h estricto y preparaciones previa/posterior visibles.')

    // 4. Toque táctil real en franja horaria libre del calendario
    console.log('4. Probando toque táctil (touchscreen.tap) en franja libre de la grilla...')
    await page.$eval('.carril.seleccionado', el => el.scrollIntoView({ block: 'center', behavior: 'instant' }))
    await new Promise(r => setTimeout(r, 250))
    const puntoLibre = await page.$eval('.carril.seleccionado', (el) => {
      const r = el.getBoundingClientRect()
      const x = r.left + r.width / 2
      const esCarril = (yEval) => {
        const hit = document.elementFromPoint(x, yEval)
        return hit === el || hit?.classList?.contains('carril')
      }
      for (let pct = 0.08; pct <= 0.92; pct += 0.04) {
        const y = r.top + r.height * pct
        if (y < 36 || y > window.innerHeight - 36) continue
        if (esCarril(y) && esCarril(y - 16) && esCarril(y + 16)) {
          return { x, y }
        }
      }
      return null
    })
    if (!puntoLibre) {
      throw new Error('No se encontró ninguna franja horaria libre visible dentro del viewport móvil.')
    }
    await page.touchscreen.tap(puntoLibre.x, puntoLibre.y)
    await new Promise(r => setTimeout(r, 400))

    const modalTurnoCaja = await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-turno"]', 'Nuevo turno')
    const selectsTurno = await page.$$eval('dialog[aria-labelledby="titulo-turno"] .reloj-24h select', els => els.map(s => s.value))
    if (selectsTurno.length < 2 || !selectsTurno[0] || !selectsTurno[1]) {
      throw new Error(`El modal Nuevo turno no precargó la hora 24h al tocar en móvil: ${JSON.stringify(selectsTurno)}`)
    }
    console.log(`   ✓ Modal Nuevo turno abierto por toque (${modalTurnoCaja.width}px) con hora 24h: ${selectsTurno.join(':')}`)

    // Alternar táctilmente a Horario no disponible dentro del modal
    await tapBotonPorTexto(page, 'dialog[aria-labelledby="titulo-turno"] .conmutador-tipo-modal', 'Horario no disponible')
    await new Promise(r => setTimeout(r, 350))
    const modalBloqueoCaja = await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-bloqueo"]', 'Horario no disponible')
    const selectsBloqueo = await page.$$eval('dialog[aria-labelledby="titulo-bloqueo"] .reloj-24h select', els => els.map(s => s.value))
    if (selectsBloqueo.length < 4 || !selectsBloqueo[0] || !selectsBloqueo[2]) {
      throw new Error(`El modal Horario no disponible no precargó inicio/fin 24h en móvil: ${JSON.stringify(selectsBloqueo)}`)
    }
    console.log(`   ✓ Cambio a Horario no disponible OK (${modalBloqueoCaja.width}px) con rango ${selectsBloqueo[0]}:${selectsBloqueo[1]}–${selectsBloqueo[2]}:${selectsBloqueo[3]}`)

    await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-bloqueo"]')?.close())
    await new Promise(r => setTimeout(r, 250))

    // Verificar que tocar una tarjeta existente NO abre Nuevo turno
    await tapElemento(page, '.carril.seleccionado .tarjeta')
    await new Promise(r => setTimeout(r, 300))
    const abrioPorTarjeta = await page.evaluate(() => !!document.querySelector('dialog[aria-labelledby="titulo-turno"]')?.open)
    if (abrioPorTarjeta) {
      throw new Error('Tocar una tarjeta existente en móvil abrió indebidamente el modal Nuevo turno.')
    }
    console.log('   ✓ Tocar una tarjeta existente no abre Nuevo turno.')

    // 5. Hoja del día en móvil (scroll horizontal encapsulado en .contenedor-tabla-hoja)
    console.log('5. Verificando Hoja del día en 390x844...')
    await tapBotonPorTexto(page, null, 'Hoja del día')
    await page.waitForSelector('.modal-hoja-dia[open]', { timeout: 4000 })
    const hojaCaja = await verificarModalEnViewport(page, '.modal-hoja-dia', 'Hoja del día')
    await verificarSinDesborde(page, 'Hoja del día abierta')
    const tablaHoja = await page.evaluate(() => {
      const cont = document.querySelector('.modal-hoja-dia .contenedor-tabla-hoja')
      if (!cont) return null
      return {
        overflowX: getComputedStyle(cont).overflowX,
        filas: cont.querySelectorAll('tbody tr').length,
      }
    })
    if (!tablaHoja || (tablaHoja.overflowX !== 'auto' && tablaHoja.overflowX !== 'scroll') || tablaHoja.filas < 1) {
      throw new Error(`La tabla de Hoja del día no tiene contenedor táctil scrolleable válido: ${JSON.stringify(tablaHoja)}`)
    }
    console.log(`   ✓ Hoja del día móvil OK (${hojaCaja.width}px, ${tablaHoja.filas} filas, overflow-x: ${tablaHoja.overflowX}).`)
    await page.evaluate(() => document.querySelector('.modal-hoja-dia')?.close())
    await new Promise(r => setTimeout(r, 250))

    // 6. Búsqueda en memoria en móvil
    console.log('6. Verificando búsqueda de turnos en móvil...')
    await tapBotonPorTexto(page, '.acciones-rapidas', 'Buscar turnos')
    await page.waitForSelector('dialog[aria-labelledby="titulo-busqueda-turnos"][open] input[type="search"]', { timeout: 4000 })
    await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-busqueda-turnos"]', 'Buscar turnos')
    await page.type('dialog[aria-labelledby="titulo-busqueda-turnos"] input[type="search"]', 'Valentina')
    await tapElemento(page, 'dialog[aria-labelledby="titulo-busqueda-turnos"] button[type="submit"]')
    await new Promise(r => setTimeout(r, 350))
    const encontrados = await page.$$eval('.resultados-turnos li', els => els.length)
    if (encontrados < 1) {
      throw new Error('La búsqueda móvil de "Valentina" en modo demo no devolvió resultados.')
    }
    console.log(`   ✓ Búsqueda móvil OK (${encontrados} resultado/s).`)
    await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-busqueda-turnos"]')?.close())
    await new Promise(r => setTimeout(r, 250))

    // 7. Menú de cuenta móvil en la cabecera de la agenda
    console.log('7. Verificando menú de cuenta en cabecera móvil...')
    await tapElemento(page, 'details.cuenta-zenli summary')
    await new Promise(r => setTimeout(r, 250))
    const menuCuentaAbierto = await page.$eval('details.cuenta-zenli', el => el.open)
    if (!menuCuentaAbierto) {
      throw new Error('No se abrió el menú de cuenta al tocarlo en móvil.')
    }
    await verificarSinDesborde(page, 'Menú cuenta abierto en agenda')
    await tapElemento(page, 'details.cuenta-zenli summary')
    console.log('   ✓ Menú de cuenta móvil abre y cierra sin desborde.')

    // 8. Tablero /admin, /admin/sitio y menú hamburguesa en /admin/configuracion en móvil
    console.log('8. Verificando tablero /admin, /admin/sitio y /admin/configuracion en 390x844...')
    await page.goto(`${ORIGEN}/admin`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('.tablero-inicio .tarjeta-area', { visible: true, timeout: 8000 })
    const tarjetasInicio = await page.$$eval('.tablero-inicio .tarjeta-area', els => els.length)
    if (tarjetasInicio !== 3) {
      throw new Error(`Esperaba 3 tarjetas en el tablero /admin, encontré ${tarjetasInicio}.`)
    }
    await verificarSinDesborde(page, 'Tablero /admin')
    console.log('   ✓ Tablero /admin (3 áreas sin menú lateral) sin desborde móvil.')

    await page.goto(`${ORIGEN}/admin/sitio`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('.boton-menu', { visible: true, timeout: 8000 })
    await verificarSinDesborde(page, '/admin/sitio')
    console.log('   ✓ /admin/sitio sin desborde móvil.')

    await page.goto(`${ORIGEN}/admin/configuracion#servicios`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('.boton-menu', { visible: true, timeout: 8000 })
    await verificarSinDesborde(page, '/admin/configuracion#servicios')

    const navInicialOculta = await page.$eval('#navegacion-admin', el => getComputedStyle(el).display === 'none')
    if (!navInicialOculta) {
      throw new Error('El menú lateral de /admin/configuracion debería iniciar colapsado en móvil (390px).')
    }

    // Abrir modal de edición de servicio en móvil y comprobar que cabe sin desborde
    await tapBotonPorTexto(page, '.servicio-acciones', 'Editar')
    await page.waitForSelector('dialog[aria-labelledby="titulo-editar-servicio"][open]', { timeout: 5000 })
    const modalServicioCaja = await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-editar-servicio"]', 'Editar servicio')
    console.log(`   ✓ Modal Editar servicio móvil OK (${modalServicioCaja.width}px).`)
    await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-editar-servicio"]')?.close())
    await new Promise(r => setTimeout(r, 250))

    const seccionesAdmin = [
      { hash: 'profesionales', texto: 'Profesionales' },
      { hash: 'cuentas', texto: 'Cuentas internas' },
      { hash: 'preparacion', texto: 'Preparación' },
      { hash: 'espacios', texto: 'Espacios' },
      { hash: 'horarios-profesionales', texto: 'Horarios habituales' },
      { hash: 'auditoria', texto: 'Accesos y seguridad' },
    ]

    for (const seccion of seccionesAdmin) {
      await tapElemento(page, '.boton-menu')
      await page.waitForSelector('#navegacion-admin.abierto', { visible: true, timeout: 4000 })
      await tapElemento(page, `#navegacion-admin a[href="/admin/configuracion#${seccion.hash}"]`)
      await new Promise(r => setTimeout(r, 450))
      const cerradoTrasElegir = await page.$eval('#navegacion-admin', el => !el.classList.contains('abierto'))
      if (!cerradoTrasElegir) {
        throw new Error(`El menú hamburguesa no se cerró al seleccionar #${seccion.hash}.`)
      }
      await verificarSinDesborde(page, `/admin/configuracion#${seccion.hash}`)
      console.log(`   ✓ /admin/configuracion#${seccion.hash} (${seccion.texto}) sin desborde móvil.`)

      // En #profesionales, probar el modal Editar (con servicios habilitados) y, si hay cuenta, el modal Cuenta en 390px
      if (seccion.hash === 'profesionales') {
        const hayEditar = await page.evaluate(() =>
          Array.from(document.querySelectorAll('.lista button')).some((b) => {
            const r = b.getBoundingClientRect()
            return r.width > 0 && r.height > 0 && b.innerText.trim() === 'Editar'
          }),
        )
        if (hayEditar) {
          await tapBotonPorTexto(page, '.lista', 'Editar', true)
          await page.waitForSelector('dialog[aria-labelledby="titulo-dialogo-profesional"][open]', { timeout: 4000 })
          const modalEditarProfCaja = await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-dialogo-profesional"]', 'Editar profesional')
          console.log(`     ✓ Modal Editar profesional móvil OK (${modalEditarProfCaja.width}px).`)
          await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-dialogo-profesional"]')?.close())
          await new Promise(r => setTimeout(r, 200))
        }
        const hayCuenta = await page.evaluate(() =>
          Array.from(document.querySelectorAll('.lista button')).some((b) => {
            const r = b.getBoundingClientRect()
            return r.width > 0 && r.height > 0 && b.innerText.trim() === 'Cuenta'
          }),
        )
        if (hayCuenta) {
          await tapBotonPorTexto(page, '.lista', 'Cuenta', true)
          await page.waitForSelector('dialog[aria-labelledby="titulo-dialogo-cuenta"][open]', { timeout: 4000 })
          const modalCuentaCaja = await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-dialogo-cuenta"]', 'Cuenta profesional')
          console.log(`     ✓ Modal Cuenta profesional móvil OK (${modalCuentaCaja.width}px).`)
          await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-dialogo-cuenta"]')?.close())
          await new Promise(r => setTimeout(r, 200))
        }
      }

      // En #espacios, abrir el modal de Bloqueos del espacio en 390px
      if (seccion.hash === 'espacios') {
        const hayBloqueos = await page.evaluate(() =>
          Array.from(document.querySelectorAll('.lista button')).some((b) => {
            const r = b.getBoundingClientRect()
            return r.width > 0 && r.height > 0 && b.innerText.trim() === 'Bloqueos'
          }),
        )
        if (hayBloqueos) {
          await tapBotonPorTexto(page, '.lista', 'Bloqueos', true)
          await page.waitForSelector('dialog[aria-labelledby="titulo-bloqueos-espacio"][open]', { timeout: 4000 })
          const modalBloqueosEspacioCaja = await verificarModalEnViewport(page, 'dialog[aria-labelledby="titulo-bloqueos-espacio"]', 'Bloqueos del espacio')
          console.log(`     ✓ Modal Bloqueos del espacio móvil OK (${modalBloqueosEspacioCaja.width}px).`)
          await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-bloqueos-espacio"]')?.close())
          await new Promise(r => setTimeout(r, 200))
        }
      }
    }

    // 9. Resiliencia offline básica en móvil (carga agenda real -> pasa a modo avión)
    console.log('9. Verificando comportamiento offline (modo avión) en agenda móvil...')
    await page.goto(`${ORIGEN}/admin/agenda`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('.cabecera-zenli', { timeout: 8000 })
    await verificarSinDesborde(page, 'Agenda real /admin/agenda')
    // Dar tiempo a que la copia local en IndexedDB termine de guardarse
    await new Promise(r => setTimeout(r, 700))

    enPruebaOffline = true
    await page.setOfflineMode(true)
    await page.evaluate(() => window.dispatchEvent(new Event('offline')))
    await new Promise(r => setTimeout(r, 500))
    await verificarSinDesborde(page, 'Agenda real en modo offline')
    const avisoOfflineVisible = await page.evaluate(() => {
      const texto = document.body.innerText.toLowerCase()
      return texto.includes('sin conexión') || texto.includes('sin internet') || texto.includes('copia local') || texto.includes('offline')
    })
    console.log(`   ✓ Estado offline en 390x844 sin desborde (aviso visible: ${avisoOfflineVisible ? 'SÍ' : 'NO'}).`)
    await page.setOfflineMode(false)
    await page.evaluate(() => window.dispatchEvent(new Event('online')))
    enPruebaOffline = false

    if (errors.length > 0) {
      console.error('❌ Errores en consola/JS:', errors)
      throw new Error(`Se detectaron ${errors.length} errores en la corrida E2E móvil.`)
    }

    console.log('\n================================================')
    console.log(' ¡VERIFICACIÓN E2E MÓVIL (390x844) EXITOSA! ')
    console.log('================================================\n')
  } finally {
    await browser.close()
  }
}

verificarMovil().catch(err => {
  console.error('❌ Fallo en la prueba E2E móvil:', err)
  process.exit(1)
})
