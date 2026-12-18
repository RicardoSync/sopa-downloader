<?php
declare(strict_types=1);

/**
 * Genera los archivos de configuración del servidor a partir del .env:
 *   storage/aria2/aria2.conf        configuración de aria2
 *   deploy/generated/sopa-aria2.service   unidad systemd de aria2
 *   deploy/generated/sopa-worker.service  unidad systemd del worker (sincroniza y avisa por Telegram)
 *   deploy/generated/sopa-apache.conf     alias de Apache
 *
 * Uso: php deploy/render.php   (install.sh lo llama solo)
 */

if (PHP_SAPI !== 'cli') {
    exit("Solo CLI\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Config\Env;

$base       = BASE_PATH;
$aria2Dir   = "{$base}/storage/aria2";
$downloads  = rtrim(Env::get('DOWNLOAD_DIR', BASE_PATH . '/storage/downloads'), '/');
$secret     = Env::require('ARIA2_SECRET');
$port       = (int) (parse_url(Env::get('ARIA2_RPC_URL', 'http://127.0.0.1:6800/jsonrpc'), PHP_URL_PORT) ?: 6800);
$concurrent = max(1, Env::int('MAX_CONCURRENT_DOWNLOADS', 3));
$conns      = max(1, min(16, Env::int('DEFAULT_CONNECTIONS', 16)));
$outDir     = __DIR__ . '/generated';

if (!preg_match('/^[A-Za-z0-9]{16,}$/', $secret)) {
    fwrite(STDERR, "ARIA2_SECRET debe tener al menos 16 caracteres alfanuméricos (openssl rand -hex 24)\n");
    exit(1);
}

@mkdir($outDir, 0775, true);
@mkdir($aria2Dir, 0775, true);

$aria2Conf = <<<CONF
# Generado por deploy/render.php a partir del .env — no editar a mano.

# ── RPC (solo accesible desde el propio servidor) ──
enable-rpc=true
rpc-listen-all=false
rpc-listen-port={$port}
rpc-secret={$secret}
rpc-max-request-size=4M

# ── Descargas ──
dir={$downloads}
continue=true
max-concurrent-downloads={$concurrent}
max-connection-per-server={$conns}
split={$conns}
min-split-size=1M
file-allocation=falloc
disk-cache=32M
auto-file-renaming=true
allow-overwrite=false
max-tries=5
retry-wait=5
timeout=60
connect-timeout=30
check-certificate=true
max-download-result=500

# ── BitTorrent / magnet ──
follow-torrent=mem
follow-metalink=mem
bt-save-metadata=false
listen-port=6881-6889
dht-listen-port=6881-6889
enable-dht=true
enable-dht6=false
dht-file-path={$aria2Dir}/dht.dat
bt-enable-lpd=false
enable-peer-exchange=true
bt-max-peers=60
seed-time=0
bt-remove-unselected-file=true

# ── Sesión: las descargas sobreviven a reinicios ──
input-file={$aria2Dir}/session.txt
save-session={$aria2Dir}/session.txt
save-session-interval=30

# ── Log ──
log={$aria2Dir}/aria2.log
log-level=warn

CONF;

$service = <<<UNIT
[Unit]
Description=aria2 RPC para Sopa Downloader
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=www-data
Group=www-data
UMask=0002
ExecStartPre=/usr/bin/touch {$aria2Dir}/session.txt
ExecStart=/usr/bin/aria2c --conf-path={$aria2Dir}/aria2.conf
Restart=on-failure
RestartSec=5

# Endurecimiento
NoNewPrivileges=true
PrivateTmp=true
ProtectHome=true
ProtectSystem=strict
ReadWritePaths={$aria2Dir} {$downloads}

[Install]
WantedBy=multi-user.target

UNIT;

$php = PHP_BINARY ?: '/usr/bin/php';
$worker = <<<UNIT
[Unit]
Description=Worker de Sopa Downloader (sincroniza aria2 y envía avisos de Telegram)
After=network-online.target mysql.service sopa-aria2.service
Wants=network-online.target

[Service]
Type=simple
User=www-data
Group=www-data
UMask=0002
WorkingDirectory={$base}
ExecStart={$php} {$base}/bin/worker.php
Restart=always
RestartSec=5

NoNewPrivileges=true
PrivateTmp=true
ProtectHome=true
ProtectSystem=strict
ReadWritePaths={$base}/storage {$downloads}

[Install]
WantedBy=multi-user.target

UNIT;

$apache = <<<APACHE
# Generado por deploy/render.php — Sopa Downloader
# Solo la carpeta public/ queda expuesta en /sopa; .env, app/ y storage/ son inaccesibles.
Alias /sopa {$base}/public

<Directory {$base}>
    Require all denied
</Directory>

<Directory {$base}/public>
    Options -Indexes +FollowSymLinks
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
</Directory>

APACHE;

file_put_contents("{$aria2Dir}/aria2.conf", $aria2Conf);
chmod("{$aria2Dir}/aria2.conf", 0640);
file_put_contents("{$outDir}/sopa-aria2.service", $service);
file_put_contents("{$outDir}/sopa-worker.service", $worker);
file_put_contents("{$outDir}/sopa-apache.conf", $apache);

echo "✔ {$aria2Dir}/aria2.conf\n";
echo "✔ {$outDir}/sopa-aria2.service\n";
echo "✔ {$outDir}/sopa-worker.service\n";
echo "✔ {$outDir}/sopa-apache.conf\n";
