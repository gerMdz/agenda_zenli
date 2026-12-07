# Manual de uso — Agenda Zenli

Guía práctica para el equipo del centro (profesionales y administración).

---

## 1. Primeros pasos (todo el equipo)

### Iniciar sesión por primera vez
1. Abrí `/admin` en el navegador de tu celular o computadora.
2. Ingresá tu **correo** y **contraseña** y tocá **Ingresar**.
3. Al iniciar sesión, el sistema abre directamente tu **Agenda** (`/admin/agenda`).

> Por seguridad, la sesión se cierra automáticamente tras **1 hora sin actividad**.

### Activar el ingreso con huella, rostro o PIN del celular
Para poder tocar el botón **«Ingresar con datos de tu teléfono o equipo»** en la pantalla de login, **primero tenés que vincular ese dispositivo una sola vez**:

1. Iniciá sesión normalmente con tu **correo y contraseña**.
2. Abrí el menú de tu cuenta:
   - En la **Agenda** (`/admin/agenda`): tocá tu cuenta arriba a la derecha → **Huella o PIN del dispositivo**.
   - En **Administración** (`/admin`): tocá el botón **Huella o PIN** en la barra superior.
3. Escribí tu **contraseña de Zenli** para confirmar identidad y tocá **Habilitar en este dispositivo**.
4. Confirmá con tu huella, Face ID o PIN del teléfono.

A partir de ese momento ya podés ingresar sin escribir contraseña desde ese teléfono (o desde otros equipos si usás passkeys sincronizadas con tu cuenta de Google o iCloud).

- Podés registrar hasta **10 dispositivos** por cuenta y quitar cualquiera desde el mismo modal (**Quitar acceso → Confirmar retiro**).
- Si se desactiva tu cuenta o tu perfil profesional desde Administración, el ingreso por huella/PIN deja de funcionar de inmediato y cualquier sesión abierta se cierra.

### Ingresar con Google o Facebook (opcional)
Si en la pantalla de `/admin` aparecen los botones **Continuar con Google** o **Continuar con Facebook**:

1. Primero, **Administración debe habilitar esa opción** en tu cuenta (al crearla o desde **Profesionales / Cuentas → Editar cuenta → Ingreso externo**).
2. El correo de tu cuenta de Google o Facebook debe **coincidir exactamente** con tu correo registrado en Zenli.
3. Si se desactiva tu cuenta, se da de baja tu perfil profesional o se desmarca esa opción desde Administración, el acceso externo deja de funcionar de inmediato.

### Instalar Agenda Zenli como app en el celular
Podés agregar un acceso directo con el icono de Zenli a la pantalla de inicio:
- **Android (Chrome):** abrí el menú **⋮** → **Instalar aplicación** (o **Agregar a la pantalla principal**).
- **iPhone (Safari):** tocá **Compartir → Agregar a inicio** (si aparece *Abrir como app web*, dejalo activado).

Desde la Agenda también podés consultar estas instrucciones en **Menú de cuenta → Descargar app**.

---

## 2. Guía para profesionales (`/admin/agenda`)

### Consultar la agenda
- Alterná entre vista **Día**, **Semana** y **Mes** y navegá con los botones de fecha o **Hoy**.
- Arriba del día se muestra el estado de cabina en tiempo real (**En sesión** cuando hay un turno en curso o **Próximo turno**).
- Usá los filtros rápidos (**Todos**, **Por atender**, **Atendidos**, **Seña pendiente**, **🏷️ Con promoción**) o el botón **Buscar turnos** para encontrar un cliente por nombre.
- En tu cuenta profesional solo ves tus propios turnos y tus propios horarios no disponibles (respetando la privacidad del resto del equipo).

### Cargar y editar turnos
- Tocá **+ Nuevo turno** o tocá directamente cualquier **franja libre** de la grilla horaria: el formulario se abre en ventana modal con la fecha y la hora (formato **24 horas**, sin AM/PM) precargadas.
- Si tu perfil tiene **servicios habilitados (especialidades)** configurados en Administración, el selector muestra automáticamente los servicios vigentes que atendés.
- Podés indicar si el turno tiene una **Promoción** (opcional): elegí una promoción vigente del catálogo (incluso las marcadas como *solo agenda*) o seleccioná **Otra / promoción del momento…** para escribir una promoción puntual. El distintivo `🏷️` aparece en la grilla, la lista del día, la búsqueda, el modal de asistencia y la Hoja del día.
- Al elegir un servicio, los **espacios** disponibles se filtran según las salas o boxes habilitados para ese servicio, y se muestra el tiempo de preparación previa/posterior si está configurado.
- Podés editar o cancelar tus turnos individuales. Los turnos compartidos (**en equipo**) se muestran como solo lectura para profesionales y los gestiona Administración.

### Asistencia, historial rápido, recordatorio y «No contactar»
- En cada tarjeta de turno podés ver la última observación de cabina, la fecha de la última visita y el estado de la seña.
- Tocá **Historial** en cualquier turno vinculado a una ficha para ver sin salir de la agenda el resumen de visitas, las últimas observaciones y los últimos turnos del cliente (con acceso directo a la ficha completa).
- Tocá **💬 Recordar** para abrir el modal de recordatorio por WhatsApp: el texto viene precargado con día, hora y servicio, pero **podés editarlo libremente** antes de abrir WhatsApp o restaurarlo con un clic. Si tenés permiso de administración, desde el mismo modal también podés editar la **plantilla predeterminada del centro**.
- Usá **Asistencia** para registrar si el turno está *Programado*, *Atendido* o *Ausente*.
- Si la ficha del cliente tiene marcada la preferencia **🚫 No contactar**, el modal de recordatorio muestra una advertencia destacada en rojo y exige tildar confirmación consciente antes de habilitar el botón de WhatsApp.

### Consultar horarios, disponibilidad y bloqueos
- **Disponibilidad:** muestra los huecos libres reales por espacio para una fecha (y opcionalmente un servicio), descontando turnos, preparaciones, bloqueos personales y bloqueos de mantenimiento del espacio.
- **Mis horarios** y **Horarios no disponibles** (en el menú lateral): permiten consultar tus franjas habituales, excepciones por fecha y bloqueos cargados.
- **Resumen operativo (`/admin/agenda#resumen`):** vista de solo lectura e imprimible con totales de turnos activos, atendidos, programados, ausentes, cancelados, promociones y señas, y desgloses por servicio, profesional y promoción para la semana, el mes o el rango de fechas que elijas. Si ingresás como profesional sin administración, el resumen muestra únicamente tus propios turnos.

### Uso sin conexión (modo avión)
- Al abrir la agenda con internet, el dispositivo guarda una copia local de los próximos días.
- Si te quedás sin señal, podés consultar esa copia y cargar turnos nuevos como **pendientes** en el dispositivo; al recuperar conexión, se validan y sincronizan con el servidor (las ediciones, cancelaciones y consultas de disponibilidad requieren conexión).

### Hoja del día, Mensajes privados, Tickets y Modo Demo
- **Hoja del día:** abre una planilla diaria imprimible (o exportable a PDF) con horarios, clientes, teléfonos, señas, promociones aplicadas, avisos de «No contactar» y espacio para notas de gabinete.
- **Mensajes privados:** bandeja interna entre integrantes del equipo; solo el remitente y el destinatario pueden leer cada mensaje.
- **Tickets y pedidos (`/admin/tickets`):** accesible desde **Soporte → Tickets y pedidos** en tu menú; permite enviar pedidos, reclamos o consultas a Administración en ventana modal y seguir sus respuestas y estado (*Abierto*, *En curso*, *Resuelto*, *Cerrado*). Cada profesional solo ve sus propios tickets.
- **✨ Ver demo:** abre un entorno de práctica en memoria (identificado con un banner superior ámbar) para probar la agenda, el recordatorio editable, el historial rápido, el resumen operativo, la Hoja del día o el aviso de «No contactar» sin modificar datos reales.

---

## 3. Guía para administración (`/admin`, `/admin/agenda`, `/admin/sitio`, `/admin/configuracion` y `/admin/tickets`)

Además de todo lo anterior, una cuenta con permiso de administración dispone de una **barra superior de áreas** (**Inicio**, **Agenda**, **Sitio web**, **Configuración** y **Tickets**) para mantener cada tarea separada y sin ruido visual:

- **`/admin` (Inicio):** tablero limpio con accesos directos a las tres áreas del panel (al iniciar sesión te lleva directo a la Agenda; podés volver al tablero en cualquier momento tocando **Inicio**).
- **`/admin/agenda` (Agenda):** operación diaria únicamente (*Turnos*, *Clientes*, *Resumen operativo*, *Mensajes privados* y, si tenés perfil profesional, una tarjeta aparte **Mi perfil** con *Mis horarios* y *Horarios no disponibles*).
- **`/admin/sitio` (Sitio web):** todo lo que se muestra en la página pública.
- **`/admin/configuracion` (Configuración):** estructura del gabinete (*Servicios*, *Profesionales*, *Espacios*, *Horarios*, *Preparación*) y *Acceso y seguridad* (*Cuentas administradoras* y *Auditoría*).
- **`/admin/tickets` (Tickets y pedidos):** ruta independiente accesible desde cualquier sección del panel. Cuenta con dos pestañas: **Del equipo** (responder y resolver pedidos de profesionales hacia administración, 100% internos) y **Servidor y desarrollo** (crear reclamos o pedidos técnicos dirigidos a `admin_server` o `desarrollador`; cuando GitHub está configurado en el servidor, se crean automáticamente como Issues etiquetadas en el repositorio con botón de reintento si hay error de red).

### Operación diaria en la Agenda (`/admin/agenda`)
- **Conmutador de vista:** cambiá en un toque entre **General** (todo el centro), **Mi agenda** (si tenés perfil profesional) y **Profesional** (ver la agenda de una integrante puntual).
- **Toque en la grilla:** al tocar un hueco libre se abre **Nuevo turno** y, desde el mismo modal, podés alternar a **Horario no disponible** para bloquear una franja de una profesional sin bloquear el espacio.
- **Equipos y turnos sin asignar:** al cargar o editar un turno podés dejarlo sin profesional asignada o marcar **Participa más de una profesional**; el selector filtra automáticamente a las profesionales habilitadas para el servicio elegido.
- **Preparaciones y bloqueos en la grilla:** podés ajustar manualmente el bloque de **Prep. previa** o **Prep. posterior** de un turno, marcar/quitar **feriados** y quitar bloqueos de espacio o de profesional.
- **Plantilla de recordatorio:** al tocar **💬 Recordar** en cualquier turno, podés desplegar **Editar texto predeterminado del centro** para personalizar el mensaje base con variables como `{cliente}`, `{servicio}`, `{dia}`, `{hora}`, `{profesional}` y `{promocion}`.
- **Resumen operativo (`/admin/agenda#resumen`):** permite consultar los totales generales del centro o filtrar por una profesional específica, e imprimir el reporte.
- **Historial del turno:** muestra la cronología de alta, cambios (incluida la promoción aplicada), señas, preparaciones y cancelaciones.

### Gestión del sitio público en `/admin/sitio`
Todos los formularios de alta y edición se abren en ventanas modales.

1. **Portada y secciones (`/admin/sitio#portada`):** en una única lista ordenada tal como aparece el sitio público, cada bloque muestra si está **Visible** u **Oculto**, un resumen actual y sus botones **Ocultar / Mostrar** y **Editar** en ventana modal:
   - **Portada principal**, **Método Zenli**, **Nuestro espacio** y **Tarjeta de sitio bajado («Solo imagen»):** textos, imagen propia (o restauración de la imagen/textos originales).
   - **Servicios**, **Promociones**, **Nuestro equipo** y **Preguntas frecuentes:** título y texto introductorio de la sección, más un acceso directo para editar su contenido detallado.
   - **Ubicación**, **Horarios** y **Consultas:** abren el modal de **Datos de contacto** (WhatsApp, dirección, horarios generales informativos y redes) enfocado en el campo elegido.
   - **Cabecera, títulos de contacto y pie:** subtítulo bajo la marca, títulos de los bloques de contacto y pie de página.
2. **Servicios en el sitio (`/admin/sitio#servicios-portada`) y Promociones (`/admin/sitio#promociones`):** lo que se muestra en el sitio público se edita sin acotar la agenda. En servicios podés cargar título comercial para la web (opcional, si queda vacío usa el nombre de agenda), subtítulo/enfoque breve, resumen de tarjeta, explicación «¿De qué se trata?», lista de beneficios (uno por línea), aclaraciones/recomendaciones, duración informada en la web, referencia de valor opcional e imagen. En promociones podés cargar nombre corto de agenda y, por separado para la web, título comercial, etiqueta destacada, texto de vigencia, descripción principal, detalle ampliado, condiciones e imagen.
3. **Equipo en el sitio (`/admin/sitio#equipo-portada`):** elegí cómo presentar al equipo (oculto, solo nombres o nombres con foto), su orden y visibilidad individual.
4. **Preguntas frecuentes (`/admin/sitio#preguntas-frecuentes`):** creá, editá, reordená, ocultá o eliminá preguntas frecuentes que se muestran en formato desplegable en el sitio público (si no hay ninguna visible, la sección no aparece en la web).

### Configuración del centro y seguridad en `/admin/configuracion`
Todos los formularios de alta y edición se abren en ventanas modales.

1. **Servicios (`/admin/configuracion#servicios`):**
   - Creá o editá servicios, su duración informativa y cantidad de profesionales requeridos.
   - Definí **tiempos de preparación previa y posterior** propios para cada servicio (o dejá vacío para heredar el respaldo general de `/admin/configuracion#preparacion`).
   - Marcá **Espacios habilitados** si un servicio solo puede realizarse en determinadas salas o boxes. Si no marcás ninguno, admite cualquier espacio activo.
   - **Vigente vs. Oculto en web:** tanto servicios como promociones distinguen **Vigencia** (si se pueden aplicar a turnos nuevos) de **Visibilidad en web** (si se muestran en el sitio público). Un ítem **vigente y oculto en web** se puede seguir usando en la agenda (*solo agenda*). Al marcarlo **no vigente**, se oculta automáticamente de la web y deja de ofrecerse para turnos nuevos, conservando intactos los turnos anteriores.

2. **Espacios (`/admin/configuracion#espacios`):**
   - Creá o editá salas/boxes y su detalle.
   - **Desactivar / Reactivar:** impide desactivar un espacio si tiene turnos o preparaciones vigentes/futuras. Un espacio inactivo deja de ofrecerse al agendar.
   - **Bloqueos:** cargá bloqueos de mantenimiento por franja horaria o día completo (con motivo opcional). No se superponen con turnos ni preparaciones existentes y se descuentan de la disponibilidad.

3. **Profesionales (`/admin/configuracion#profesionales`):**
   - Creá perfiles profesionales (con o sin cuenta de acceso) y editá su nombre y **Servicios habilitados** (especialidades). Si no marcás ningún servicio, la profesional puede atender todos.
   - Dá de baja o reactivá perfiles (la baja se impide si existen turnos futuros asignados).
   - Desde **Cuenta** podés crear o vincular una cuenta, cambiar el correo de ingreso, activar/desactivar el acceso, otorgar o revocar permisos de administración, generar una nueva contraseña temporal y **ver o revocar las claves de acceso (huella/PIN)** de esa persona (útil si perdió o cambió el teléfono).

4. **Horarios habituales (`/admin/configuracion#horarios-profesionales`):**
   - Elegí entre **agendado manual** o **horarios por franjas** (semanales o fechas puntuales), excepciones por fecha y horarios no disponibles de cada profesional. El sistema impide guardar cambios que dejen afuera turnos futuros ya cargados.

5. **Fichas de clientes (`/admin/agenda#clientes`):**
   - Buscá, creá o editá fichas desde la agenda, vinculalas a turnos, cargá notas de cabina y marcá **No contactar** cuando el cliente lo solicite.

6. **Cuentas administradoras (`/admin/configuracion#cuentas`):**
   - Gestión centralizada de cuentas con acceso al panel (incluidas administradoras sin perfil profesional), contraseñas, permisos y claves de acceso.

7. **Accesos y seguridad (`/admin/configuracion#auditoria`):**
   - Consulta de registros de auditoría: ingresos, intentos fallidos, demoras de seguridad, salidas, cambios de correo/permisos y creación o revocación de claves de acceso.
