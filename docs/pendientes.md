# Preguntas pendientes para Zenli

1. Días y franjas reales de Nataly y Micaela (los horarios publicados son generales).
2. Precio, duración y descripción definitiva de cada servicio; tiempos de preparación/limpieza. El centro ya ofrece servicios exprés de 20 minutos, que pueden cargarse con esa duración en la agenda interna.
3. En masaje en pareja, ¿una o dos profesionales atienden las sesiones consecutivas? ¿Cómo se asignan? ¿Son 30+30 minutos sin pausa?
4. Equipamiento físico real y capacidad efectiva del único espacio.
5. Política concreta para confirmación automática vs manual y reglas por tratamiento.
6. Vencimiento inicial de pendientes: se sugirieron 2 h, pero la migración v2 tiene 24 h; definir valor antes de usarlo.
7. Plazos reales para cancelación, reprogramación, anticipación y horizonte de reservas.
8. Vigencia, compatibilidad y condiciones de promociones.
9. Quién puede crear, aprobar y levantar bloqueos de clientes; categorías y política de conservación de incidencias.
10. Método de verificación del teléfono y comunicaciones por correo/WhatsApp.
11. Política de pagos/señas: importes exigidos, medios, devoluciones y demás condiciones no están definidos; la agenda solo registra estado e importe.
12. Confirmar identidad visual y contenidos públicos vigentes.

No transformar preguntas pendientes en reglas asumidas por defecto sin aprobación del centro.

## Retomar la agenda privada

### Cierre operativo de la agenda interna

1. Verificar en PostgreSQL el alta, la edición, la cancelación, la preparación, el alcance por profesional y la concurrencia. La suite de agenda pasó en PostgreSQL 17 temporal, incluido el caso de dos altas internas simultáneas sobre el mismo espacio.
2. Repetir el ciclo desde `/admin/agenda` con datos de prueba y cuentas de administración y profesional. Confirmar que al mover un turno se libera su horario anterior, que un destino ocupado conserva el turno original y que al cancelar se libera también su preparación. Revisar el flujo en pantalla chica.
3. Corregir los problemas observados y repetir los casos afectados. Para el uso cotidiano, cargar las franjas confirmadas de cada profesional y sus excepciones, y verificar la disponibilidad con ambas cuentas.

### Punto de partida desde otra PC

1. Actualizá `main` desde `origin/main` con `git pull --ff-only`. Si todavía no tenés el repositorio en esa PC, cloná `gerMdz/agenda_zenli`. El commit `ac3e69e` incluye los feriados, el cálculo diario de disponibilidad y los cambios visuales anteriores.
2. Levantá el entorno de desarrollo y verificá que responda. Revisá y aplicá las migraciones a esa base local, incluida `Version20261122000100` de feriados.

   ```sh
   docker compose up --build -d
   curl --fail http://127.0.0.1:8080/health
   docker compose exec --user www-data app php bin/console doctrine:migrations:migrate
   ```

3. Si la base local es nueva, creá una cuenta con `docker compose exec --user www-data app php bin/console zenli:admin:crear admin@ejemplo.com`. Entrá a `http://127.0.0.1:8080/admin`. Cada PC tiene su propio volumen de PostgreSQL. Git sincroniza el código, y los datos locales se recuperan por separado si se necesitan.
4. En la agenda, marcá un feriado de prueba y comprobá que aparezca el loto en la vista general y en la de una profesional. Cargá un turno válido ese día, consultá la disponibilidad de esa fecha y quitá la marca. Probá también una fecha sin horario especial para una profesional en modo manual.

La compilación del frontend y las pruebas de agenda y permisos pasaron en PostgreSQL 17 temporal. Queda pendiente la comprobación anterior en el navegador del nuevo entorno. Para el uso interno con datos reales, el próximo paso es cargar los horarios confirmados de cada profesional.

- La agenda abre después de iniciar sesión. «Mis horarios» y «Horarios no disponibles» son vistas de consulta del perfil propio. Las franjas semanales, las fechas puntuales y las indisponibilidades se editan desde **Administración → Horarios**.
- Verificamos la compilación del frontend y las dos secciones en Chrome contra el Docker local. Con el perfil de prueba de Micaela vimos el 25/11/2026 como «Todo el día» y el 27/11/2026 de 13:00 a 15:00. Son datos ficticios exclusivos del entorno local.
- En Chrome a 390 × 844 px verificamos el fondo a pantalla completa y el menú plegado al entrar. Las acciones de agenda y la grilla quedan antes del resumen y el horario habitual.
- Para habilitar el uso interno con datos reales, confirmar y cargar las franjas de cada profesional, revisar sus excepciones y comprobar la agenda con una cuenta profesional y otra administradora. Mantener `/demo` y las reservas públicas desactivadas. «Solicitudes pendientes» sigue como panel informativo.
- Verificar «Descargar app» en celulares reales con HTTPS. En Android, comprobar el diálogo de Chrome. En iPhone, seguir la guía desde Safari. En ambos, abrir el icono del loto y comprobar que lleve a la agenda después de iniciar sesión.
- Probar en Android y iPhone la consulta en modo avión tras la primera descarga, la caducidad de la copia y la sincronización al volver a abrir la app con conexión. Las ediciones, cancelaciones y la consulta de disponibilidad en tiempo real requieren conexión. Para habilitarlo en un despliegue, aplicar la migración de identificadores de altas sincronizadas.
- Para desplegar los estados de asistencia, aplicar la migración `Version20261124000200`. La búsqueda por nombre y el registro de asistencia se usan con conexión.
- Al desplegar las fichas, aplicar `Version20261124000300`. Vincular manualmente los turnos anteriores cuando se confirme la identidad del cliente.
- Probar en celulares reales la consulta de ocupaciones anónimas y el borrado de la copia de agenda en modo avión. El borrado actúa solo sobre la entrada de IndexedDB de la cuenta y conserva la cola de turnos.
- Antes de habilitar el ingreso con claves de acceso, aplicar `Version20261124000400` y verificar `ZENLI_ORIGEN_CLAVES_ACCESO` con el origen HTTPS canónico. El flujo completo (registro con confirmación de clave, ingreso biométrico por Passkey y revocación con auditoría) fue probado exitosamente en local mediante Chrome E2E con autenticador virtual. En el celular real con HTTPS se puede enrolar la huella directamente en el VPS activo.
- Para desplegar la persistencia de sesiones en PostgreSQL, aplicar la migración `Version20261128000100` (`sesiones_php`). Esto evita que los despliegues o reinicios del contenedor deslogueen a las profesionales o administradoras.
- Para desplegar la opción «No contactar» en clientes y turnos, aplicar la migración `Version20261128000200` (`ALTER TABLE clientes ADD COLUMN no_contactar BOOLEAN NOT NULL DEFAULT FALSE`).
- En la «Hoja del día», la tabla diaria se adaptó para celulares con contenedor de desplazamiento horizontal táctil suave (`.contenedor-tabla-hoja`), evitando desbordes o roturas visuales en pantallas estrechas. Además, se eliminó la firma jerárquica no acordada («responsable de turno») y se reemplazó por la indicación directa de autoría: `Generado por: [Nombre de la cuenta con sesión abierta]`.
- Modo Demo interactivo interno (implementado y verificado): disponible en `/admin/agenda?demo=1` y mediante el botón `✨ Ver demo` en las acciones rápidas de la agenda y en el menú de usuario. Funciona enteramente en la memoria del navegador (`demoAgenda.js`), con banner de alerta ámbar (`MODO DEMO INTERACTIVO`), botón de salida rápida para volver a la agenda real, turnos de muestra (en sesión en tiempo real, con seña pendiente, notas de salud para gabinete y cliente con restricción de «No contactar» con diálogo modal consciente para WhatsApp), búsqueda en memoria y soporte de «Hoja del día». Verificado mediante prueba automatizada en Chrome E2E (`test-demo-e2e.mjs`) y suite completa de pruebas.
- Tiempos previos y posteriores por servicio (implementado y verificado): se modelaron márgenes previos y posteriores independientes sobre el espacio (`preparaciones_agenda.tipo` con migración `Version20261201000100`), configurables directamente en el modal de cada servicio (`/admin#servicios`) o con respaldo general en `/admin#preparacion`, manteniendo `0` min por defecto hasta que Zenli confirme los tiempos comerciales reales de cada tratamiento. Se distinguen visualmente en la grilla (`Prep. previa` / `Prep. posterior`), se validan en PostgreSQL, se descuentan de la disponibilidad y se auditan por separado. Para desplegar en producción, aplicar la migración `Version20261201000100`.
- Creación rápida desde la grilla horaria y formato 24 horas sin AM/PM (implementado y verificado): tocar o hacer clic en cualquier hueco libre de `CalendarioHoras.vue` abre el modal de «Nuevo turno» con fecha y hora (ajuste cada 30 min) precargadas, permitiendo alternar dentro del modal a «Horario no disponible» con inicio y fin sugeridos. Además, `EntradaHora.vue` y la edición de preparaciones pasaron a selectores explícitos de 24 horas (`00`–`23` / `00`–`59`), eliminando AM/PM en todos los navegadores y teléfonos. Verificado en Chrome E2E (`test-demo-e2e.mjs`) y suite completa.
- Los commits, el push y el despliegue los realiza Gerardo.

## Servicios de la portada

- Las imágenes de los 4 servicios iniciales deben subirse desde Sitio público → Servicios en portada (`/admin#servicios-portada`) para reemplazar el placeholder. El archivo `masajes.webp` (sprite de imágenes) deja de ser necesario una vez que cada servicio tiene su imagen.
- Completar la duración informativa y la cantidad de profesionales de cada servicio cuando el centro las confirme; revisar los tratamientos importados antes de mostrarlos.
- Revisar la configuración de preparación interna con el centro. Sin configuración se usan cero minutos y la agenda informa que falta definirla.
- Para cargar datos ficticios en desarrollo, ejecutar `docker compose exec --user www-data app php bin/console zenli:agenda:datos-prueba`. El turno de prueba se crea para el 06/07/2099.
- Confirmar la autorización de cada profesional antes de publicar su nombre o imagen; definir cómo se registra y revoca el consentimiento. Completar todas las imágenes para mostrarlas en conjunto.
- Verificar en navegador la edición y baja de profesionales y la visibilidad individual. Agregar auditoría histórica de cambios de perfil. *(La concurrencia de la baja de profesionales frente al alta de turnos quedó cubierta y verificada con procesos paralelos reales en `tests/concurrencia-postgresql.sh`.)*
- Revisar la reversión de la migración inicial que elimina profesionales por nombre: no es segura con nombres editables.
- Validar la migración de visibilidad de portada y sus controles en PostgreSQL y navegador antes del despliegue.
- Verificar visualmente en navegador el orden de profesionales y las imágenes de promociones.

## Integración de agenda

- La lectura y escritura de las imágenes de servicios y de la portada sigue en SQL nativo (`bytea`). Doctrine no carga columnas en forma diferida: mapearlas en `ServicioPortada` cargaría todas las imágenes en cada listado. Decidir si se usa una entidad separada para la imagen, como en presentación de profesionales.
- Tras desplegar, confirmar que `eventos_acceso` registre la IP pública real y no una dirección 172.x de Docker (`SELECT tipo, host(ip) FROM eventos_acceso ORDER BY id DESC LIMIT 5`).
- Definir cuánto tiempo se conservan `eventos_acceso` (contiene direcciones IP, que son datos personales) y decidir si conviene mostrar los accesos en el panel.
- La demora por cuenta todavía permite que alguien que conozca un correo mantenga demorado su ingreso con un intento por período. El desbloqueo desde el panel lo alivia, pero no lo impide.
- Las sesiones se guardan en archivos dentro del contenedor: cada despliegue cierra todas las sesiones abiertas. Evaluar guardarlas en PostgreSQL si molesta.
- Validar en navegador las vistas nuevas de «Auditoría» (`/admin#auditoria`), el historial de turnos en `/admin/agenda` y las etiquetas de autoría en cada sección del panel antes del despliegue.
- La lista de contactos de mensajes muestra a las profesionales el correo de las administradoras sin perfil profesional. Decidir si se reemplaza por un nombre.
- Si se agregan procesos de larga duración (Messenger, workers), reiniciar el EntityManager después de un `flush` fallido.

- Validar en navegador la preparación previa y posterior. *(La concurrencia específica entre la edición de preparación y las reservas públicas quedó verificada en ambos sentidos con procesos paralelos reales en `tests/concurrencia-postgresql.sh`.)*
- Resolver el paso entre inicios que usará la consulta pública y cómo se configurará.
- Implementar el flujo de reservas pendientes, incluida la expiración y liberación transaccional de sus ocupaciones. Mientras exista una ocupación, el cálculo la considera ocupada.
- Concurrencia en PostgreSQL (implementado y verificado): se unificó el orden de bloqueos (`turnos_administrativos` → `preparaciones_agenda` → `recursos` → `servicios_portada` → `profesionales` ascendente → `clientes`) en `AgendaAdministrativa`, `AgendaPostgresql`, `HorariosProfesionales` y `RepositorioPerfilesProfesionales`, se corrigió el potencial deadlock AB-BA al vincular fichas de clientes en simultáneo con reservas públicas, se pasó `HorariosProfesionales::verificarTurnosExistentes()` a `statement_timestamp()` y se verificaron los 7 escenarios críticos (baja vs. alta, horarios vs. reserva pública, bloqueo vs. turno interno, preparación vs. reserva pública, equipos invertidos entre salas, misma ficha de cliente y misma profesional entre salas) con procesos paralelos reales en `tests/concurrencia-postgresql.sh` (integrado en `tests/ejecutar-todas.sh`). Si en el futuro se suman nuevas escrituras de bloqueos o horarios sobre otras tablas, deberán conservar `LOCK TABLE recursos IN EXCLUSIVE MODE` y el mismo orden de bloqueos.
- Implementar la capa de aplicación que autoriza las confirmaciones y aplica las políticas comerciales antes de exponer una ruta. Validar el esquema completo en la versión de PostgreSQL prevista para el despliegue.
- Gestión de cuentas profesionales desde Administración (implementado y verificado): desde `/admin#profesionales` y `/admin#cuentas` se puede activar/desactivar la cuenta, corregir el correo de acceso, otorgar o revocar permisos de administración en perfiles profesionales, restablecer contraseñas con generador seguro/copiado (recuperación asistida) y ver o revocar passkeys de la cuenta ante pérdida de teléfono, todo con invalidación de sesiones y auditoría en `eventos_acceso`. Para desplegar en producción, aplicar la migración `Version20261201000200`. (La recuperación autogestionada por correo electrónico queda sujeta a definir envío de correo en una etapa futura).
- Espacios habilitados por servicio (implementado y verificado): se agregó la tabla `servicios_portada_espacios` (migración `Version20261201000300`), los controles de espacios habilitados en el modal de edición de cada servicio (`/admin#servicios`), el filtrado automático de espacios compatibles en «Nuevo/Editar turno» y el filtro opcional por servicio en «Disponibilidad» (`/admin/agenda`). Todos los servicios existentes quedan sin restricción (`0` filas = cualquier espacio activo) hasta que cada gabinete defina sus salas o boxes. Para desplegar en producción, aplicar la migración `Version20261201000300`.
- Estado de espacios y bloqueos por mantenimiento (implementado y verificado, sin migración): desde `/admin#espacios` se puede desactivar o reactivar un espacio (bloqueando la baja si tiene turnos o preparaciones futuras) y gestionar bloqueos parciales o de día completo con motivo opcional, visibles en la grilla y lista diaria de `/admin/agenda` (con acción rápida «Quitar bloqueo» para administración) y descontados de la disponibilidad. No requiere migración de esquema porque reutiliza `recursos.activo` y `bloqueos.recurso_id`.
- Especialidades por profesional (implementado y verificado): se agregó la tabla `profesionales_servicios` (migración `Version20261202000100`), la selección opcional de «Servicios habilitados» en los modales de alta/edición de `/admin#profesionales` (`0` marcados = todos los servicios), la validación en `AgendaAdministrativa::cargar()` y `HorariosProfesionales::disponibilidad()` (`habilitada_para_servicio`), y el filtrado automático de servicios y profesionales compatibles en los modales de «Nuevo/Editar turno» y «Disponibilidad» de `/admin/agenda`. Para desplegar en producción, aplicar la migración `Version20261202000100`.
- Pruebas E2E en vista móvil táctil (`tests/webauthn-e2e/test-movil-e2e.mjs`): cubre portada pública, login táctil, modo demo, toque directo en la grilla horaria (`touchscreen.tap`), «Hoja del día» sin desborde horizontal, búsqueda, menú de cuenta, navegación móvil en `/admin` (incluyendo modales de edición de servicio, profesional, cuenta y bloqueos de espacio) y modo sin conexión en viewport 390×844.
- Manual de uso interno (`docs/manual-usuario.md`): guía práctica separada en primeros pasos (incluyendo vinculación de huella/PIN e instalación como app móvil), operación para profesionales y gestión para administración.
- Ingreso opcional con Google y Facebook (implementado y verificado): habilitable por cuenta desde los modales de alta y edición de `/admin#cuentas` y `/admin#profesionales` (`permite_google` / `permite_facebook`, migración `Version20261202000200`, evento de auditoría `OAUTH_CAMBIADO`). Sin alta automática: solo permite ingresar a cuentas internas activas autorizadas, vinculando `google_sub` / `facebook_id` en el primer ingreso y revocando la vinculación si se desmarca el proveedor o se cambia el correo. Para desplegar en producción, aplicar la migración `Version20261202000200` y definir en `.env.production` (solo para los proveedores que se quieran mostrar en `/admin`) `ZENLI_OAUTH_GOOGLE_CLIENT_ID` / `ZENLI_OAUTH_GOOGLE_CLIENT_SECRET` (URI de redirección autorizada en Google Cloud Console: `https://zenli.ar/api/admin/sesion/oauth/google/callback`) y/o `ZENLI_OAUTH_FACEBOOK_CLIENT_ID` / `ZENLI_OAUTH_FACEBOOK_CLIENT_SECRET` (URI de redirección OAuth válida en Meta for Developers: `https://zenli.ar/api/admin/sesion/oauth/facebook/callback`). Mientras una pareja de credenciales quede vacía, el botón de ese proveedor permanece oculto.
- Vigencia/visibilidad de servicios y promociones + turnos con promoción (Etapa 1 implementada y verificada): migración `Version20261203000100` (`servicios_portada.vigente`, `promociones_portada.vigente`, `turnos_administrativos.promocion_id` y `promocion_nombre`). Permite mantener servicios o promociones vigentes pero ocultos en la web (*solo agenda*), marcar como no vigentes (ocultándolos automáticamente de la web e impidiendo aplicarlos a turnos nuevos sin romper turnos históricos), y asignar a cada turno una promoción vigente del catálogo o una «promoción del momento» en texto libre, con filtro rápido, visualización en grilla/lista/búsqueda/asistencia/Hoja del día e historial auditado. Para desplegar en producción, aplicar la migración `Version20261203000100`.
- Ampliación de ficha web de servicios y promociones (Etapa 2 implementada y verificada): migración `Version20261203000200` (`servicios_portada`: `titulo_web`, `subtitulo_web`, `beneficios`, `indicaciones`, `duracion_web`, `precio_web`; `promociones_portada`: `titulo_web`, `etiqueta_web`, `vigencia_texto`, `detalle`, `condiciones`, todos opcionales `NULL` por defecto). Separa el catálogo operativo de agenda del contenido comercial/visual del sitio público, suma edición estructurada en `/admin#servicios-portada` y `/admin#promociones`, y agrega tarjetas enriquecidas y modales de detalle estructurados (tanto para servicios como para promociones) con consulta precargada por WhatsApp en el sitio público (`App.vue`). Para desplegar en producción, aplicar la migración `Version20261203000200`.
- Pendiente del plan web acordado con el centro (**Etapa 3**): personalización de imágenes y textos de cada sección del sitio público desde `/admin`.
- Definir qué servicios requieren un equipo y cómo se organiza cada una de sus sesiones.

## Próxima mejora sugerida: mensajes privados

- La bandeja ya tiene su propia sección en el menú lateral. La próxima mejora propuesta es el estado de lectura.
- Mostrar junto a «Mensajes privados» un contador de mensajes recibidos sin leer para la cuenta que inició sesión.
- Guardar el estado de lectura por destinatario. Se propone marcar un mensaje como leído cuando la destinataria lo abre y actualizar el contador en ese momento.
- Mantener la privacidad actual: solo la cuenta remitente y la destinataria pueden ver sus mensajes.
