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

    // 3b. Verificar tarjetas de preparación previa y posterior en la grilla demo
    const tarjetasPrep = await page.evaluate(() => ({
      previa: Array.from(document.querySelectorAll('.tarjeta.preparacion.previa')).map(el => el.innerText.trim().replace(/\s+/g, ' ')),
      posterior: Array.from(document.querySelectorAll('.tarjeta.preparacion:not(.previa)')).map(el => el.innerText.trim().replace(/\s+/g, ' ')),
    }))
    console.log('   ✓ Tarjetas de preparación previa:', tarjetasPrep.previa)
    console.log('   ✓ Tarjetas de preparación posterior:', tarjetasPrep.posterior)
    if (tarjetasPrep.previa.length < 1 || !tarjetasPrep.previa[0].includes('Prep. previa')) {
      throw new Error('No se renderizó la tarjeta de preparación previa en la agenda demo')
    }
    if (tarjetasPrep.posterior.length < 1 || !tarjetasPrep.posterior[0].includes('Prep. posterior')) {
      throw new Error('No se renderizó la tarjeta de preparación posterior en la agenda demo')
    }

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
      for (let pct = 0.06; pct <= 0.94; pct += 0.04) {
        const y = r.top + r.height * pct
        const hit = document.elementFromPoint(x, y)
        if (hit === el || hit?.classList?.contains('carril')) {
          return { x, y, hitClass: hit?.className, hitTag: hit?.tagName }
        }
      }
      return null
    })
    if (!carrilBox) throw new Error('No se encontró ninguna franja horaria libre en el carril seleccionado')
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

    // 9b. Elegir servicio Mixto (id='3') y comprobar resumen de tiempos previos y posteriores
    await page.select('dialog[aria-labelledby="titulo-turno"] select[required]', '3')
    await new Promise(r => setTimeout(r, 200))
    const textoPrepServicio = await page.evaluate(() => {
      const dlg = document.querySelector('dialog[aria-labelledby="titulo-turno"]')
      return dlg ? dlg.innerText : ''
    })
    const muestraPreviaYPosterior = textoPrepServicio.includes('15 min antes · 20 min después')
    console.log('   ✓ ¿Modal Nuevo turno muestra "15 min antes · 20 min después" para Mixto?:', muestraPreviaYPosterior ? 'SÍ' : 'NO')
    if (!muestraPreviaYPosterior) {
      throw new Error('El modal de Nuevo turno no mostró los tiempos previos y posteriores del servicio')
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

    // 11. Probar configuración de tiempos previos y posteriores por servicio en /admin#servicios
    console.log('10. Probando configuración por servicio en /admin#servicios...')
    await page.goto(`${ORIGEN}/admin#servicios`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('.servicio-acciones button', { timeout: 8000 })

    // Guardar configuración previa de preparación para restaurar al finalizar
    const prepOriginal = await page.evaluate(async () => {
      const res = await fetch('/api/admin/agenda/configuracion', { credentials: 'same-origin' })
      const data = await res.json()
      return data.preparacion || null
    })

    // Abrir modal de edición del primer servicio
    await page.evaluate(() => {
      const btn = Array.from(document.querySelectorAll('.servicio-acciones button')).find(b => b.innerText.includes('Editar'))
      if (btn) btn.click()
    })
    await page.waitForSelector('dialog[aria-labelledby="titulo-editar-servicio"] input[placeholder="Heredar general"]', { timeout: 5000 })

    const camposPrepServicio = await page.evaluate(() => {
      const dlg = document.querySelector('dialog[aria-labelledby="titulo-editar-servicio"]')
      const inputs = Array.from(dlg.querySelectorAll('input[placeholder="Heredar general"]'))
      return { cantidad: inputs.length, texto: dlg.innerText }
    })
    console.log('   ✓ Campos previa/posterior en modal de servicio:', camposPrepServicio.cantidad)
    if (camposPrepServicio.cantidad !== 2 || !camposPrepServicio.texto.includes('Tiempo previo (minutos)') || !camposPrepServicio.texto.includes('Tiempo posterior (minutos)')) {
      throw new Error('El modal de servicio no mostró los campos de tiempo previo y posterior')
    }

    // Completar 10 min previos y 15 min posteriores y guardar
    const inputsPrep = await page.$$('dialog[aria-labelledby="titulo-editar-servicio"] input[placeholder="Heredar general"]')
    await inputsPrep[0].click({ clickCount: 3 })
    await inputsPrep[0].type('10')
    await inputsPrep[1].click({ clickCount: 3 })
    await inputsPrep[1].type('15')
    await page.evaluate(() => {
      const dlg = document.querySelector('dialog[aria-labelledby="titulo-editar-servicio"]')
      const btn = Array.from(dlg.querySelectorAll('button[type="submit"]')).find(b => b.innerText.includes('Guardar tiempos de preparación'))
      if (btn) btn.click()
    })
    await page.waitForFunction(() => document.body.innerText.includes('10 min previos · 15 min posteriores'), { timeout: 5000 })
    console.log('   ✓ Tiempos por servicio guardados y reflejados en /admin#servicios (10 min previos · 15 min posteriores).')

    // Restaurar configuración original para dejar el entorno local intacto
    await page.evaluate(async (original) => {
      const sesion = await (await fetch('/api/admin/sesion', { credentials: 'same-origin' })).json()
      const csrf = sesion.csrf || ''
      const cuerpo = original
        ? {
            modo: original.modo || 'predeterminado',
            minutos: Number(original.minutos ?? 0),
            minutos_previos: Number(original.minutos_previos ?? 0),
            minutos_posteriores: Number(original.minutos_posteriores ?? original.minutos ?? 0),
            servicios: original.servicios || {},
            servicios_previos: original.servicios_previos || {},
          }
        : { modo: 'predeterminado' }
      await fetch('/api/admin/agenda/preparacion', {
        method: 'PUT',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-Zenli-CSRF': csrf },
        body: JSON.stringify(cuerpo),
      })
    }, prepOriginal)
    console.log('   ✓ Configuración de preparación local restaurada.')

    // 12. Probar gestión de cuentas profesionales en /admin#profesionales
    console.log('11. Probando gestión de cuentas profesionales en /admin#profesionales...')
    await page.goto(`${ORIGEN}/admin#profesionales`, { waitUntil: 'networkidle0' })
    await page.waitForSelector('.lista li', { timeout: 8000 })

    const botonCuentaEncontrado = await page.evaluate(() => {
      const botones = Array.from(document.querySelectorAll('.lista button'))
      const btn = botones.find(b => b.innerText.trim() === 'Cuenta')
      if (btn) {
        btn.click()
        return true
      }
      return false
    })
    if (botonCuentaEncontrado) {
      await page.waitForSelector('dialog[aria-labelledby="titulo-dialogo-cuenta"][open] #editar-email', { timeout: 5000 })
      // Probar botón "Generar clave segura"
      await page.evaluate(() => {
        const dlg = document.querySelector('dialog[aria-labelledby="titulo-dialogo-cuenta"]')
        const btn = Array.from(dlg.querySelectorAll('.herramientas-clave button')).find(b => b.innerText.includes('Generar clave segura'))
        if (btn) btn.click()
      })
      await new Promise(r => setTimeout(r, 300))
      const estadoModalCuenta = await page.evaluate(() => {
        const dlg = document.querySelector('dialog[aria-labelledby="titulo-dialogo-cuenta"]')
        const emailVal = dlg.querySelector('#editar-email')?.value || ''
        const claveEl = dlg.querySelector('#editar-clave')
        const tienePasskeys = !!dlg.querySelector('.bloque-passkeys')
        const tieneCopiar = Array.from(dlg.querySelectorAll('.herramientas-clave button')).some(b => b.innerText.includes('Copiar'))
        return {
          emailVal,
          claveLen: claveEl?.value?.length || 0,
          claveTipo: claveEl?.type || '',
          tienePasskeys,
          tieneCopiar,
        }
      })
      console.log('   ✓ Modal Cuenta profesional verificado:', estadoModalCuenta)
      if (!estadoModalCuenta.emailVal || estadoModalCuenta.claveLen !== 16 || estadoModalCuenta.claveTipo !== 'text' || !estadoModalCuenta.tienePasskeys || !estadoModalCuenta.tieneCopiar) {
        throw new Error('El modal de cuenta profesional no mostró todos los controles esperados')
      }
      await page.evaluate(() => document.querySelector('dialog[aria-labelledby="titulo-dialogo-cuenta"]')?.close())
    } else {
      console.log('   ℹ Sin profesionales con cuenta en la base local; se omite apertura de modal Cuenta.')
    }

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
