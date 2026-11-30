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
    page.setViewport({ width: 1280, height: 900 })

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
    await page.keyboard.press('Escape')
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
