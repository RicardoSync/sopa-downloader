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
```

* **aria2** descarga partiendo el archivo en segmentos con varias conexiones y los escribe en su posición
  (no hay que unir pedazos). Guarda su sesión en `storage/aria2/session.txt`, así las descargas
  sobreviven a reinicios.
* **MySQL** guarda el historial. Cada vez que el frontend consulta `downloads/list`, `DownloadService::sync()`
  copia el estado de aria2 a la tabla `downloads`.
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
  DAO/                  UserDAO, DownloadDAO, LoginAttemptDAO
  Services/             Aria2Client, DownloadService, FileService, UrlValidator, RemoteProbe
  Controllers/          Auth, Download, File, Account
  Views/                layout + vistas Bootstrap
public/                 lo único expuesto por Apache (index.php + assets)
storage/downloads/      archivos descargados
storage/aria2/          aria2.conf, session.txt, aria2.log
deploy/                 install.sh y render.php (genera aria2.conf, unidad systemd y conf de Apache)
```

## Fases

| Fase | Contenido | Estado |
|------|-----------|--------|
| 1 | aria2 como servicio, BD, agregar enlaces (varios a la vez), progreso en vivo | ✅ |
| 2 | Pausar, reanudar, cancelar (borra parcial), reintentar, conexiones por descarga | ✅ |
| 3 | Gestor de archivos: listar, bajar al PC (con reanudación HTTP Range), borrar, espacio en disco | ✅ |
| 4 | Login con límite de intentos, CSRF, protección SSRF, cola (`MAX_CONCURRENT_DOWNLOADS`) | ✅ |
| 5 | Pendiente: límite de velocidad global/por descarga, checksum SHA256, subcarpetas, torrents/magnet, notificaciones | ⏳ |

## Seguridad

* Solo `public/` es accesible por web (Alias de Apache). `.env`, `app/` y `storage/` devuelven 403.
* Login obligatorio, contraseñas con `password_hash`, bloqueo tras 5 intentos fallidos en 15 min.
* Todas las acciones POST llevan token CSRF.
* URLs: solo http/https/ftp y se bloquean IPs privadas/reservadas (`ALLOW_PRIVATE_HOSTS=false`).
* El RPC de aria2 escucha solo en 127.0.0.1 y requiere `ARIA2_SECRET`.

## Comandos útiles

```bash
systemctl status sopa-aria2
journalctl -u sopa-aria2 -f
tail -f storage/aria2/aria2.log
```
