# Instructivo: Tickets, reclamos y pedidos con GitHub Issues

Guía práctica para entender cómo funciona el módulo de **Tickets y pedidos** (`/admin/tickets`) y cómo conectarlo para que los tickets técnicos creen automáticamente **Issues** en el repositorio `gerMdz/agenda_zenli`.

---

## 1. Cómo funciona en el día a día

El módulo vive en su propia ruta independiente **`/admin/tickets`** (API en `/api/admin/tickets`) porque un pedido, reclamo o aviso puede surgir desde cualquier parte del sistema (la agenda, el sitio web, la configuración o el gabinete).

### Flujos y visibilidad por rol

| Flujo | Quién lo crea | Quién lo ve | ¿Se publica en GitHub? |
|---|---|---|---|
| **1. Profesional → Administración** (`destino = admin`) | Cuenta profesional (sin admin) | La profesional que lo creó + Administración | **Nunca** (100 % interno y privado en PostgreSQL) |
| **2. Administración → Servidor** (`destino = admin_server`) | Solo Administración (`ROLE_ADMIN`) | Solo Administración | **Sí** (automático al crear, con etiqueta `servidor`) |
| **3. Administración → Desarrollo** (`destino = desarrollador`) | Solo Administración (`ROLE_ADMIN`) | Solo Administración | **Sí** (automático al crear, con etiqueta `desarrollo`) |

- **Acceso para administración:** botón **Tickets** en la barra superior de cualquier pantalla (`/admin`, `/admin/agenda`, `/admin/sitio`, `/admin/configuracion`). Adentro ve dos pestañas: **Del equipo (a Administración)** y **Servidor y desarrollo**.
- **Acceso para profesionales:** menú lateral de la agenda → **Soporte → Tickets y pedidos** (y adentro tiene el botón `← Mi agenda` para volver). Solo ve sus propios pedidos y puede responder mientras no estén marcados como *Cerrado*.
- **Estados disponibles (solo Administración los cambia):** `Abierto` → `En curso` → `Resuelto` → `Cerrado`.
- **Modales:** tanto **+ Nuevo ticket técnico / + Nuevo pedido o reclamo** como **Ver y responder** se abren en ventanas modales.

---

## 2. Qué se envía a GitHub (y qué NO se envía nunca)

Cuando Administración crea un ticket dirigido a **Servidor** (`admin_server`) o **Desarrollo** (`desarrollador`), Zenli:

1. **Primero guarda el ticket en PostgreSQL** dentro de una transacción. Así, aunque GitHub esté caído o el token venza, el ticket nunca se pierde.
2. **Fuera de la transacción**, llama por HTTPS estricto a `https://api.github.com/repos/gerMdz/agenda_zenli/issues` con:
   - **Título:** `[Servidor] <asunto>` o `[Desarrollo] <asunto>`
   - **Etiquetas:** `origen:panel`, `servidor` (o `desarrollo`) y el tipo (`pedido`, `reclamo` o `ticket`).
   - **Cuerpo:**
     ```markdown
     - **Ticket interno:** #12
     - **Destino:** Servidor (`admin_server`)
     - **Tipo:** Reclamo
     - **Fecha (Mendoza):** 08/12/2026 11:30

     ---

     <descripción escrita en el formulario>
     ```
3. **Guarda el resultado** en la fila del ticket (`#número` y enlace directo `Issue #N ↗`).

### Garantías de privacidad y seguridad
- **Nunca** se envían correos electrónicos, direcciones IP ni datos de clientes desde Zenli hacia GitHub.
- Los tickets del flujo **Profesional → Administración** jamás salen a GitHub (bloqueado tanto en el dominio `TicketsInternos` como en el firewall `security.yaml`).
- El modal de creación de tickets técnicos recuerda al administrador no pegar teléfonos ni datos personales de clientes en la descripción.
- **Sin duplicados:** si un ticket ya tiene `Issue #N` vinculada, cualquier reintento se rechaza con HTTP `409`. Si falló por red o porque aún no había token, queda en estado `Sin publicar en GitHub` o `Error GitHub` con un botón manual **Publicar en GitHub / Reintentar**.

---

## 3. Paso a paso: crear el token en GitHub (una sola vez)

Usaremos un **Fine-grained Personal Access Token** con el **mínimo permiso posible** (solo Issues de este repositorio, sin acceso al código ni a otros repositorios).

1. Entrá a GitHub con tu cuenta (`gerMdz`) y abrí:
   **Foto de perfil (arriba a la derecha) → Settings → Developer settings** (al final del menú izquierdo).
2. En el menú izquierdo elegí **Personal access tokens → Fine-grained tokens**.
3. Tocá **Generate new token** y completá:
   - **Token name:** `zenli-panel-tickets`
   - **Description (opcional):** `Publicación automática de tickets del panel Zenli como Issues`
   - **Expiration:** elegí la vigencia que prefieras (por ejemplo, `90 days` o `1 year`; agendate un recordatorio para renovarlo).
   - **Repository access:** seleccioná **Only select repositories** y elegí únicamente **`gerMdz/agenda_zenli`**.
4. Desplegá **Permissions → Repository permissions**:
   - Buscá **Issues** y cambialo a **`Read and write`**.
   - *(GitHub marca automáticamente **Metadata: Read-only**, es normal y necesario).*
   - Dejá **todo lo demás en `No access`** (no marques *Contents*, *Pull requests*, *Actions*, ni *Administration*).
5. Tocá **Generate token** al final y **copiá el valor** (`github_pat_...`). GitHub no lo vuelve a mostrar después de cerrar esa pantalla.

> **Opcional — Etiquetas con color en GitHub:** si las etiquetas todavía no existen, GitHub las crea automáticamente al recibir la primera issue con `Issues: Read and write`. Si querés que se vean ordenadas con colores desde el principio, podés crearlas en `https://github.com/gerMdz/agenda_zenli/labels`: `origen:panel`, `servidor`, `desarrollo`, `pedido`, `reclamo` y `ticket`.

---

## 4. Activar en producción (VPS)

1. Asegurate de tener desplegado el código actual y aplicada la migración de tickets (`Version20261206000100`):
   ```bash
   docker compose -f compose.prod.yaml --env-file .env.production exec app php bin/console doctrine:migrations:migrate --no-interaction
   ```
2. Editá `.env.production` en el servidor (este archivo nunca se sube al repositorio) y agregá al final:
   ```dotenv
   ZENLI_GITHUB_REPO=gerMdz/agenda_zenli
   ZENLI_GITHUB_TOKEN=github_pat_TU_TOKEN_AQUI
   ```
3. Recreá el contenedor `app` para que tome las variables de entorno (la base de datos no se reinicia ni pierde datos):
   ```bash
   docker compose -f compose.prod.yaml --env-file .env.production up -d app
   ```
4. Abrí `https://zenli.ar/admin/tickets` con una cuenta administradora y entrá a la pestaña **Servidor y desarrollo**:
   - Si el aviso amarillo (*«La publicación automática en GitHub Issues no está activa en este entorno»*) **desapareció**, la configuración está activa.
   - Creá un ticket de prueba (por ejemplo hacia *Desarrollo* con asunto `Prueba de integración desde panel Zenli`) y verificá que aparezca el badge verde **`Issue #N ↗`**. Al hacer clic, te abre la issue real en `gerMdz/agenda_zenli` (después podés cerrarla en GitHub).

---

## 5. Cómo probarlo en tu máquina local contra GitHub

Si querés probar la integración real desde tu PC antes de activarla en producción, **no pongas el token en `.env`** (porque `.env` está versionado en Git). Pasalo solo en la sesión de la terminal:

```bash
export ZENLI_GITHUB_REPO="gerMdz/agenda_zenli"
export ZENLI_GITHUB_TOKEN="github_pat_TU_TOKEN_AQUI"
docker compose up -d app nginx database
```

1. Aplicá la migración en la base local si todavía no corrió:
   ```bash
   docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
   ```
2. Ingresá a `http://localhost:8080/admin` como cuenta administradora y andá a **Tickets** (`/admin/tickets`).
3. Creá un ticket técnico en la pestaña **Servidor y desarrollo**. Debería crearse al instante y mostrar el enlace **`Issue #N ↗`** apuntando a `https://github.com/gerMdz/agenda_zenli/issues/N`.
4. Al terminar la prueba local, limpiá las variables de tu terminal y recreá `app` sin token:
   ```bash
   unset ZENLI_GITHUB_REPO ZENLI_GITHUB_TOKEN
   docker compose up -d app
   ```

---

## 6. Errores frecuentes y cómo resolverlos

Si al publicar aparece el badge rojo **`Error GitHub`**, abrí **Ver y responder** en el ticket para leer el motivo exacto:

| Mensaje / código | Causa más probable | Solución |
|---|---|---|
| Aviso amarillo de entorno no configurado | Falta `ZENLI_GITHUB_REPO` o `ZENLI_GITHUB_TOKEN`, o no se recreó el contenedor `app` tras editar `.env.production` | Verificar formato `owner/repo` (`gerMdz/agenda_zenli`), confirmar que el token no tenga espacios ni comillas rotas y ejecutar `up -d app`. |
| `HTTP 401 (Bad credentials)` | Token mal copiado, revocado o vencido | Generar un nuevo Fine-grained PAT en GitHub, actualizar `ZENLI_GITHUB_TOKEN`, recrear `app` y tocar **Reintentar publicación** en los tickets pendientes. |
| `HTTP 403 (Resource not accessible by personal access token)` | El token no tiene permiso `Issues: Read and write` sobre `gerMdz/agenda_zenli` | Revisar permisos del token en GitHub (*Repository permissions → Issues: Read and write*). |
| `HTTP 404 (Not Found)` | Nombre de repositorio mal escrito o el token no tiene asignado `gerMdz/agenda_zenli` | Comprobar `ZENLI_GITHUB_REPO=gerMdz/agenda_zenli` y que ese repo esté seleccionado en *Repository access* del token. |
| `GitHub no respondió correctamente` | Corte momentáneo de red o timeout (10 s) | El ticket quedó guardado en Zenli; cuando vuelva la conectividad, tocar **Reintentar publicación**. |

### Rotación del token (cuando esté por vencer)
1. Creá un token nuevo en GitHub con los mismos permisos (`Issues: Read and write` en `gerMdz/agenda_zenli`).
2. Reemplazá `ZENLI_GITHUB_TOKEN` en `.env.production` y corré `docker compose -f compose.prod.yaml --env-file .env.production up -d app`.
3. Recién después de verificar que funciona, revocá el token anterior en GitHub.
