# Sopa Downloader

Gestor web de descargas con varias conexiones por archivo (estilo XDM/JDownloader) sobre **aria2**.
PHP 8.5 + MySQL 8 + Bootstrap 5, arquitectura MVC (DTO / DAO / Service / Controller / View).

## Requisitos

* Ubuntu/Debian con Apache 2.4 + `libapache2-mod-php`
* PHP 8.1+ con `pdo_mysql`, `curl`, `mbstring`
* MySQL 8 / MariaDB 10.6+
* aria2 (el instalador lo instala si falta)

## Instalación

```bash
cd /var/www/html
git clone https://github.com/RicardoSync/sopa-downloader.git sopa
cd sopa

sudo bash deploy/install.sh   # 1ª vez: crea .env con secretos aleatorios y se detiene
nano .env                     # pon tus datos de MySQL (DB_HOST, DB_PORT, DB_USER, DB_PASS)
php autoschema.php            # crea la BD, tablas y el usuario inicial
sudo bash deploy/install.sh   # aria2 como servicio + Apache + permisos
```

Abre `http://TU-SERVIDOR/sopa/`, entra con `APP_ADMIN_USER` / `APP_ADMIN_PASS` (están en `.env`),
cambia la contraseña en **Cuenta** y borra `APP_ADMIN_PASS` del `.env`.

> ⚠️ No abras la app antes de ejecutar `install.sh`: sin el Alias de Apache, `.env` quedaría expuesto por web.

### Actualizar

```bash
cd /var/www/html/sopa && git pull && php autoschema.php && sudo bash deploy/install.sh
```

`autoschema.php` aplica solo las migraciones pendientes (columnas/tablas nuevas) sin tocar los datos.

Si cambias `DOWNLOAD_DIR`, `ARIA2_SECRET`, `DEFAULT_CONNECTIONS` o `MAX_CONCURRENT_DOWNLOADS`,
vuelve a ejecutar `sudo bash deploy/install.sh`.

## Cómo funciona

```
Navegador ──(fetch cada 1 s)──▶ public/index.php ──▶ Controller ──▶ Service ──▶ DAO ──▶ MySQL
                                                                      │
                                                                      └──JSON-RPC──▶ aria2 (servicio systemd, www-data)
                                                                                         │ 16 conexiones HTTP Range
                                                                                         ▼
                                                                                   DOWNLOAD_DIR
bin/worker.php (servicio sopa-worker) ──cada 3 s──▶ DownloadService::sync() ──▶ avisos de Telegram
```

* **aria2** descarga partiendo el archivo en segmentos con varias conexiones y los escribe en su posición
  (no hay que unir pedazos). Guarda su sesión en `storage/aria2/session.txt`, así las descargas
  sobreviven a reinicios.
* **MySQL** guarda el historial. `DownloadService::sync()` copia el estado de aria2 a la tabla `downloads`
  cada vez que el frontend consulta `downloads/list` **y** cada 3 s desde el worker (`sopa-worker`),
  así los avisos de Telegram llegan aunque nadie tenga la página abierta. Cada aviso se envía una sola vez
  (columna `notified_event`) aunque la web y el worker sincronicen al mismo tiempo.
* Antes de empezar se hace un `HEAD` para conocer el tamaño y se rechaza si no cabe en disco
  (respetando `DISK_RESERVE_MB`). Si aria2 falla por falta de espacio, se borra el parcial.

## Estructura

```
.env                    configuración (no se sirve por web)
autoschema.php          crea/actualiza la BD (solo CLI)
app/
  bootstrap.php         autoloader, .env, zona horaria
  Config/Env.php
  Core/                 Router, Controller, View, Database, Auth, Csrf
  DTO/                  UserDTO, DownloadDTO, FileDTO
  DAO/                  UserDAO, DownloadDAO, SettingDAO, LoginAttemptDAO
  Services/             Aria2Client, DownloadService, FileService, SettingsService, UrlValidator, RemoteProbe,
                        NetworkService (/proc/net/dev), TelegramService, NotificationService
  Controllers/          Auth, Download, File, Settings, Account
  Views/                layout + vistas Bootstrap
bin/worker.php          sincronización en segundo plano (servicio sopa-worker)
public/                 lo único expuesto por Apache (index.php + assets)
storage/downloads/      archivos descargados
storage/aria2/          aria2.conf, session.txt, aria2.log, dht.dat
storage/torrents/       .torrent subidos (para poder reintentar)
deploy/                 install.sh y render.php (genera aria2.conf, unidades systemd y conf de Apache)
```

## Fases

| Fase | Contenido | Estado |
|------|-----------|--------|
| 1 | aria2 como servicio, BD, agregar enlaces (varios a la vez), progreso en vivo | ✅ |
| 2 | Pausar, reanudar, cancelar (borra parcial), reintentar, conexiones por descarga | ✅ |
| 3 | Gestor de archivos: listar, bajar al PC (con reanudación HTTP Range), borrar, espacio en disco | ✅ |
| 4 | Login con límite de intentos, CSRF, protección SSRF, cola (`MAX_CONCURRENT_DOWNLOADS`) | ✅ |
| 5 | Límite de velocidad global y por descarga (en caliente), verificación SHA-256, subcarpetas, torrents (.torrent y magnet), notificaciones | ✅ |
| 6 | Modal para agregar enlaces, gráfica de tráfico de red en vivo, avisos por Telegram + worker en segundo plano | ✅ |
| 7 | Ideas: descargar carpetas como .zip, programar descargas por horario, API/extensión de navegador para mandar enlaces | 💡 |

### Fase 5 en detalle

* **Límite de velocidad**: global en *Ajustes* (se guarda en MySQL y se reaplica solo si aria2 se reinicia)
  y por descarga desde el botón <kbd>velocímetro</kbd> de cada tarjeta, sin pausarla.
* **SHA-256**: en *Opciones avanzadas* pega el hash esperado; aria2 verifica el archivo al terminar y lo marca
  como error si no coincide. En *Archivos* el botón de huella calcula el SHA-256 de cualquier archivo.
* **Subcarpetas**: campo *Carpeta* al agregar (con sugerencias), navegación con migas de pan, crear y borrar carpetas.
* **Torrents**: enlaces `magnet:` en la pestaña *Enlaces* o subida de `.torrent` en la pestaña *Torrent*.
  El ratio de compartición se configura en *Ajustes* (0 = dejar de compartir al terminar).
  Para mejores velocidades abre los puertos **6881-6889 TCP/UDP** en tu firewall/router.
* **Notificaciones**: aviso en pantalla al completar o fallar una descarga, progreso en el título de la pestaña,
  y notificaciones del sistema (botón 🔔) cuando la app se sirve por **HTTPS** o `localhost`.

### Fase 6 en detalle

* **Agregar desde un modal**: botón *Agregar* → una fila por enlace. Si pegas varios enlaces juntos se separan solos;
  <kbd>Enter</kbd> crea otra fila y <kbd>Ctrl</kbd>+<kbd>Enter</kbd> descarga. Con <kbd>Ctrl</kbd>+<kbd>V</kbd> en cualquier
  parte de la página (fuera de un campo) se abre el modal con los enlaces ya puestos, y soltar un `.torrent` en la página
  abre la pestaña de torrents. Los enlaces rechazados se quedan en el modal con su error.
* **Tráfico de red**: gráfica de los últimos 2 minutos con bajada y subida de la interfaz elegida (por defecto la de la
  ruta a internet), en Kbps/Mbps/Gbps, con el pico y un detalle al pasar el mouse. Lee `/proc/net/dev`, así que mide
  **todo** el tráfico del servidor, no solo el de aria2.
* **Telegram** (*Ajustes → Avisos por Telegram*): crea un bot con @BotFather, pega el token, presiona *Detectar* para
  elegir tu chat o grupo y *Enviar prueba*. Eventos: agregada, completada (con tamaño, duración y velocidad media),
  error (con el motivo), cancelada y reiniciada. Si defines `APP_URL` en `.env`, el aviso trae un enlace a la app.

## Identidad visual

El frontend sigue la marca de `marca/` (concepto "Cuenco": la flecha de descarga cae en un tazón).

| Color | Hex | Uso en la app |
|---|---|---|
| Verde pozole | `#1F9E6E` | logo, barras de progreso, serie de bajada en la gráfica |
| Verde pozole oscuro | `#157F57` | botones y enlaces (5:1 con blanco; el verde base da 3.4:1) |
| Amarillo elote | `#F4C430` | acción principal (**Agregar**, **Descargar**) con texto en Tinta |
| Tinta | `#0F2A22` | texto en modo claro, barra superior, fondo en modo oscuro |
| Papel | `#F1F7F2` | fondo de página en modo claro |

- El tema vive al inicio de `public/assets/css/app.css` y sobreescribe las variables de Bootstrap en modo claro y oscuro.
- El logo está en línea en `app/Views/partials/logo.php`, con el texto en `currentColor`: Tinta en fondo claro y blanco en oscuro. En la barra mide 34 px de alto (99 px de ancho), por encima del mínimo de 96 px.
- Los favicons y el manifest se copiaron de `marca/3-web-y-app/` a `public/assets/brand/`.
- La letra es Ubuntu, servida desde `public/assets/fonts/` con su licencia (`LICENCE.txt`).
- El amarillo nunca va como texto sobre fondo claro. Donde Bootstrap usaría `text-warning` en modo claro se cambia a ocre `#8A6500`.
- En la gráfica, la subida usa elote oscurecido (`#B5830B` en claro, `#C4930F` en oscuro), porque el elote puro se pierde sobre blanco.

## Seguridad

* Solo `public/` es accesible por web (Alias de Apache). `.env`, `app/` y `storage/` devuelven 403.
* Login obligatorio, contraseñas con `password_hash`, bloqueo tras 5 intentos fallidos en 15 min.
* Todas las acciones POST llevan token CSRF.
* URLs: solo http/https/ftp y se bloquean IPs privadas/reservadas (`ALLOW_PRIVATE_HOSTS=false`).
* El RPC de aria2 escucha solo en 127.0.0.1 y requiere `ARIA2_SECRET`.
* El token del bot de Telegram se guarda en MySQL y nunca se manda al navegador (solo una versión enmascarada).

## Comandos útiles

```bash
systemctl status sopa-aria2 sopa-worker
journalctl -u sopa-aria2 -f
journalctl -u sopa-worker -f        # errores del worker (aria2 o MySQL caídos)
tail -f storage/aria2/aria2.log
```
