import puppeteer from 'puppeteer-core'

const PUERTO = 18082
const ORIGEN = `http://localhost:${PUERTO}`
const EMAIL = 'vista@zenli.test'
const CLAVE = 'PruebaSegura123!'

async function verificarDemo() {
  console.log('--- Iniciando prueba E2E de Modo Demo en Chrome ---')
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
    await page.setViewport({ width: 1280, height: 900 })

    const errors = []
    page.on('pageerror', err => errors.push(err.message))
    page.on('console', msg => {
      if (msg.type() === 'error') errors.push(msg.text())
    })

    // 1. Ingreso al panel
    console.log('1. Iniciando sesión en /admin...')
    await page.goto(`${ORIGEN}/admin`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('#email', { timeout: 10000 })
    await page.type('#email', EMAIL)
    await page.type('#clave', CLAVE)

    await page.waitForFunction(() => {
      const btn = Array.from(document.querySelectorAll('form button')).find(b => b.textContent.includes('Ingresar'))
      return btn && !btn.disabled
    }, { timeout: 5000 })

    await page.evaluate(() => {
      const btn = Array.from(document.querySelectorAll('form button')).find(b => b.textContent.includes('Ingresar'))
      btn.click()
    })

    await page.waitForFunction(() => window.location.pathname === '/admin/agenda' || !!document.querySelector('.cabecera-zenli'), { timeout: 10000 })
    console.log('   ✓ Sesión iniciada con éxito.')

    // 2. Acceder a la agenda directamente con ?demo=1
    console.log('2. Navegando a /admin/agenda?demo=1...')
    await page.goto(`${ORIGEN}/admin/agenda?demo=1`, { waitUntil: 'networkidle2' })
    await page.waitForSelector('.banner-modo-demo', { timeout: 8000 })

    const textoBanner = await page.$eval('.banner-modo-demo', el => el.innerText.trim())
    console.log('   ✓ Banner demo detectado correctamente:')
    console.log('     ', textoBanner.split('\n').join(' | '))

    // 3. Comprobar turnos de prueba generados
    const turnosTexto = await page.$$eval('.turnos li', els => els.map(e => e.innerText.trim().split('\n')[0]))
    console.log(`   ✓ ${turnosTexto.length} elementos renderizados en la agenda:`)
    turnosTexto.forEach((t, i) => console.log(`     [${i+1}] ${t}`))

    // 4. Probar búsqueda en memoria
    console.log('3. Probando búsqueda en memoria (abrir modal)...')
    await page.evaluate(() => {
      const btns = Array.from(document.querySelectorAll('.acciones-rapidas button'))
      const btn = btns.find(b => b.innerText.includes('Buscar turnos'))
      if (btn) btn.click()
    })
    await page.waitForSelector('dialog[aria-labelledby="titulo-busqueda-turnos"] input[type="search"]', { timeout: 3000 })
    await page.type('dialog[aria-labelledby="titulo-busqueda-turnos"] input[type="search"]', 'Valentina')
    await page.evaluate(() => {
      const form = document.querySelector('dialog[aria-labelledby="titulo-busqueda-turnos"] form')
      const btn = form?.querySelector('button[type="submit"]')
      if (btn) btn.click()
    })
    await new Promise(r => setTimeout(r, 400))
    const resultadosBusqueda = await page.$$eval('.resultados-turnos li', els => els.map(e => e.innerText.trim()))
    console.log(`   ✓ Resultados de búsqueda para "Valentina":`, resultadosBusqueda.length > 0 ? resultadosBusqueda[0].split('\n')[0] : 'Ninguno')

    // Cerrar modal de búsqueda
    await page.evaluate(() => {
      document.querySelector('dialog[aria-labelledby="titulo-busqueda-turnos"]')?.close()
    })
    await new Promise(r => setTimeout(r, 400))

    // 5. Probar Hoja del Día con datos de la demo
    console.log('4. Abriendo Hoja del Día con datos demo...')
    await page.evaluate(() => {
      const btns = Array.from(document.querySelectorAll('button'))
      const btn = btns.find(b => b.innerText.includes('Hoja del día'))
      if (btn) btn.click()
    })
    await page.waitForSelector('.modal-hoja-dia', { timeout: 3000 })
    const filasHoja = await page.$$eval('.tabla-hoja-agenda tbody tr', els => els.map(e => e.innerText.trim().replace(/\s+/g, ' ')))
    console.log(`   ✓ Hoja del día con ${filasHoja.length} filas renderizadas:`)
    filasHoja.slice(0, 3).forEach(f => console.log(`     - ${f}`))

    // Cerrar Hoja del día
    await page.evaluate(() => {
      const dialog = document.querySelector('.modal-hoja-dia')
      if (dialog) dialog.close()
    })
    await new Promise(r => setTimeout(r, 400))

    // 6. Probar botón de Salir de la Demo
    console.log('5. Probando botón Salir de la demo...')
    await page.evaluate(() => {
      const btn = document.querySelector('.boton-salir-demo')
      if (btn) btn.click()
    })
    await new Promise(r => setTimeout(r, 800))

    const bannerExiste = await page.$('.banner-modo-demo')
    console.log('   ✓ ¿Banner demo removido al salir?:', bannerExiste === null ? 'SÍ (Restaurado a modo real)' : 'NO')

    // 7. Probar botón de activar demo desde las acciones rápidas
    console.log('6. Probando botón "✨ Ver demo" desde acciones rápidas...')
    await page.evaluate(() => {
      const btns = Array.from(document.querySelectorAll('button'))
      const btn = btns.find(b => b.innerText.includes('Ver demo'))
      if (btn) btn.click()
    })
    await new Promise(r => setTimeout(r, 800))
    const bannerVuelve = await page.$('.banner-modo-demo')
    console.log('   ✓ ¿Banner demo vuelve al pulsar "Ver demo"?:', bannerVuelve !== null ? 'SÍ' : 'NO')

    // 8. Verificar que no existan inputs nativos con AM/PM (type=time ni datetime-local)
    console.log('7. Verificando formato 24h estricto (sin inputs AM/PM)...')
    const inputsAmPm = await page.$$eval('input[type="time"], input[type="datetime-local"]', els => els.length)
    console.log('   ✓ Inputs nativos time/datetime-local encontrados:', inputsAmPm)
    if (inputsAmPm !== 0) throw new Error(`Se encontraron ${inputsAmPm} inputs nativos time/datetime-local`)

    // 9. Probar clic directo en una franja horaria libre del calendario
    console.log('8. Probando creación con clic en franja libre del calendario...')
    await page.$eval('.carril.seleccionado', el => el.scrollIntoView({ block: 'center', behavior: 'instant' }))
    await new Promise(r => setTimeout(r, 200))
    const carrilBox = await page.$eval('.carril.seleccionado', el => {
      const r = el.getBoundingClientRect()
      const x = r.left + r.width / 2
      const y = r.top + r.height * 0.30
      const hit = document.elementFromPoint(x, y)
      return { x, y, hitClass: hit?.className, hitTag: hit?.tagName }
    })
    console.log('   -> Clic en coordenada:', carrilBox)
    await page.mouse.click(carrilBox.x, carrilBox.y)
    await new Promise(r => setTimeout(r, 400))

    const estadoModalTurno = await page.evaluate(() => {
      const dlg = document.querySelector('dialog[aria-labelledby="titulo-turno"]')
      if (!dlg || !dlg.open) return null
      const fecha = dlg.querySelector('input[type="date"]')?.value || ''
      const selects = Array.from(dlg.querySelectorAll('.reloj-24h select')).map(s => s.value)
      return { abierto: dlg.open, fecha, selects }
    })
    console.log('   ✓ Modal Nuevo turno abierto desde franja:', estadoModalTurno)
    if (!estadoModalTurno?.abierto || !estadoModalTurno.selects[0] || !estadoModalTurno.selects[1]) {
      throw new Error('El modal de Nuevo turno no precargó la hora 24h al tocar la franja')
    }

    // 10. Cambiar dentro del modal a "Horario no disponible" y verificar precarga
    console.log('9. Probando cambio directo a "Horario no disponible" desde el modal...')
    await page.evaluate(() => {
      const dlg = document.querySelector('dialog[aria-labelledby="titulo-turno"]')
      const btn = Array.from(dlg.querySelectorAll('.conmutador-tipo-modal button')).find(b => b.innerText.includes('Horario no disponible'))
      if (btn) btn.click()
    })
    await new Promise(r => setTimeout(r, 400))

    const estadoModalBloqueo = await page.evaluate(() => {
      const dlg = document.querySelector('dialog[aria-labelledby="titulo-bloqueo"]')
      if (!dlg || !dlg.open) return null
      const selects = Array.from(dlg.querySelectorAll('.reloj-24h select')).map(s => s.value)
      return { abierto: dlg.open, selects }
    })
    console.log('   ✓ Modal Horario no disponible precargado (inicio + fin 24h):', estadoModalBloqueo)
    if (!estadoModalBloqueo?.abierto || estadoModalBloqueo.selects.length < 4 || !estadoModalBloqueo.selects[0] || !estadoModalBloqueo.selects[2]) {
      throw new Error('El modal de Horario no disponible no heredó inicio y fin en formato 24h')
    }

    // Cerrar modal de bloqueo y comprobar que tocar una tarjeta NO abre Nuevo turno
    await page.evaluate(() => {
      document.querySelector('dialog[aria-labelledby="titulo-bloqueo"]')?.close()
    })
    await new Promise(r => setTimeout(r, 300))
    await page.click('.carril.seleccionado .tarjeta')
    await new Promise(r => setTimeout(r, 300))
    const turnoAbiertoPorTarjeta = await page.evaluate(() => !!document.querySelector('dialog[aria-labelledby="titulo-turno"]')?.open)
    console.log('   ✓ ¿Tocar una tarjeta existente evita abrir Nuevo turno?:', !turnoAbiertoPorTarjeta ? 'SÍ' : 'NO')
    if (turnoAbiertoPorTarjeta) throw new Error('Tocar una tarjeta existente abrió indebidamente Nuevo turno')

    if (errors.length > 0) {
      console.error('❌ Errores en consola:', errors)
      throw new Error(`Se detectaron ${errors.length} errores de consola/JS`)
    }

    console.log('\n==========================================')
    console.log(' ¡VERIFICACIÓN DE MODO DEMO EXITOSA! ')
    console.log('==========================================\n')
  } finally {
    await browser.close()
  }
}

verificarDemo().catch(err => {
  console.error('Fallo en la prueba:', err)
  process.exit(1)
})
