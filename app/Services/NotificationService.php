<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\Core\View;
use App\DAO\DownloadDAO;
use App\DAO\SettingDAO;
use App\DTO\DownloadDTO;
use DateTimeImmutable;
use Throwable;

/**
 * Avisos por Telegram de los eventos de las descargas.
 * Cada evento se envía una sola vez aunque la web y el worker sincronicen a la vez
 * (DownloadDAO::claimNotification). Si Telegram falla, se guarda el error para mostrarlo en Ajustes.
 */
final class NotificationService
{
    public const ENABLED   = 'tg_enabled';
    public const TOKEN     = 'tg_token';
    public const CHATS     = 'tg_chat_id';
    public const EVENTS    = 'tg_events';
    public const LAST_ERR  = 'tg_last_error';
    public const LAST_SENT = 'tg_last_sent';

    /** evento => [emoji, título, activo por defecto] */
    public const EVENT_TYPES = [
        'added'     => ['📥', 'Descarga agregada', false],
        'done'      => ['✅', 'Descarga completada', true],
        'error'     => ['❌', 'Error en la descarga', true],
        'cancelled' => ['🚫', 'Descarga cancelada', true],
        'retry'     => ['🔄', 'Descarga reiniciada', true],
    ];

    private ?array $config = null;

    public function __construct(
        private readonly SettingDAO $settings = new SettingDAO(),
        private readonly DownloadDAO $downloads = new DownloadDAO(),
    ) {
    }

    /** @return array{enabled:bool,token:string,chats:string,events:string[],last_error:?string,last_sent:?string} */
    public function config(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }
        $s = $this->settings->all();
        $events = isset($s[self::EVENTS])
            ? array_values(array_filter(explode(',', $s[self::EVENTS])))
            : array_keys(array_filter(self::EVENT_TYPES, fn($e) => $e[2]));
        return $this->config = [
            'enabled'    => ($s[self::ENABLED] ?? '0') === '1',
            'token'      => (string) ($s[self::TOKEN] ?? ''),
            'chats'      => (string) ($s[self::CHATS] ?? ''),
            'events'     => $events,
            'last_error' => ($s[self::LAST_ERR] ?? '') ?: null,
            'last_sent'  => ($s[self::LAST_SENT] ?? '') ?: null,
        ];
    }

    /** Guarda la configuración. Un token vacío conserva el guardado. */
    public function save(bool $enabled, string $token, string $chats, array $events): void
    {
        $token = trim($token);
        if ($token === '') {
            $token = $this->config()['token'];
        } elseif (!TelegramService::validToken($token)) {
            throw new \InvalidArgumentException('El token no tiene el formato que da @BotFather (números:letras).');
        }
        $chats = trim($chats);
        if ($chats !== '' && !TelegramService::validChats($chats)) {
            throw new \InvalidArgumentException('Los chats no son válidos (usa "Detectar"; máximo ' . TelegramService::MAX_CHATS . ').');
        }
        if ($enabled && ($token === '' || $chats === '')) {
            throw new \InvalidArgumentException('Para activar los avisos falta el token del bot o el chat.');
        }
        $events = array_values(array_intersect(array_keys(self::EVENT_TYPES), $events));

        $this->settings->set(self::ENABLED, $enabled ? '1' : '0');
        $this->settings->set(self::TOKEN, $token);
        $this->settings->set(self::CHATS, implode(',', TelegramService::chats($chats)));
        $this->settings->set(self::EVENTS, implode(',', $events));
        $this->config = null;
    }

    public function isActive(string $event): bool
    {
        $c = $this->config();
        return $c['enabled'] && $c['token'] !== '' && $c['chats'] !== '' && in_array($event, $c['events'], true);
    }

    /** Avisa un evento de una descarga (una sola vez por evento). Nunca lanza excepciones. */
    public function downloadEvent(DownloadDTO $d, string $event): void
    {
        try {
            if ($d->id === null || !$this->isActive($event) || !$this->downloads->claimNotification($d->id, $event)) {
                return;
            }
            $this->broadcast($this->message($d, $event));
        } catch (Throwable $e) {
            $this->recordError($e->getMessage());
        }
    }

    /** Envía a todos los chats configurados. @return string[] errores por chat */
    public function broadcast(string $html, ?string $token = null, ?string $chats = null): array
    {
        $c = $this->config();
        $tg = new TelegramService($token ?? $c['token']);
        $errors = [];
        foreach (TelegramService::chats($chats ?? $c['chats']) as $chat) {
            $r = $tg->send($chat, $html);
            if (!$r['ok']) {
                $errors[] = "{$chat}: {$r['error']}";
            }
        }
        if ($errors) {
            $this->recordError(implode(' · ', $errors));
        } else {
            $this->settings->set(self::LAST_SENT, date('Y-m-d H:i:s'));
            $this->settings->set(self::LAST_ERR, '');
        }
        return $errors;
    }

    public function message(DownloadDTO $d, string $event): string
    {
        [$emoji, $title] = self::EVENT_TYPES[$event] ?? ['ℹ️', $event];
        $e = [TelegramService::class, 'esc'];
        $lines = ["{$emoji} <b>{$title}</b>", '<code>' . $e($d->displayName()) . '</code>'];

        $info = [];
        if ($d->subdir) {
            $info[] = '📁 ' . $e($d->subdir);
        }
        if ($d->totalBytes > 0) {
            $info[] = '💾 ' . View::bytes($d->totalBytes);
        }
        if ($event === 'done' && ($elapsed = $this->elapsed($d)) !== null) {
            $info[] = '⏱ ' . self::duration($elapsed);
            if ($elapsed > 0 && $d->totalBytes > 0) {
                $info[] = '⚡ ' . View::bytes((int) ($d->totalBytes / $elapsed)) . '/s';
            }
        }
        if ($event === 'error' && $d->totalBytes > 0 && $d->progress() > 0 && $d->progress() < 100) {
            $info[] = sprintf('📊 %d%%', (int) $d->progress());
        }
        if ($info) {
            $lines[] = implode(' · ', $info);
        }
        if ($event === 'error' && $d->errorMessage) {
            $lines[] = '⚠️ ' . $e($d->errorMessage);
        }
        $appUrl = rtrim(Env::get('APP_URL', ''), '/');
        if ($appUrl !== '' && in_array($event, ['done', 'error'], true)) {
            $route = $event === 'done' ? 'files/index' : 'downloads/index';
            $query = ['r' => $route] + ($event === 'done' && $d->subdir ? ['path' => $d->subdir] : []);
            $lines[] = '<a href="' . $e("{$appUrl}/index.php?" . http_build_query($query)) . '">Abrir en '
                . $e(Env::get('APP_NAME', 'Sopa Downloader')) . '</a>';
        }
        return implode("\n", $lines);
    }

    private function elapsed(DownloadDTO $d): ?int
    {
        if (!$d->createdAt) {
            return null;
        }
        try {
            return max(0, time() - (new DateTimeImmutable($d->createdAt))->getTimestamp());
        } catch (Throwable) {
            return null;
        }
    }

    private static function duration(int $s): string
    {
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        return $h ? "{$h}h {$m}m" : ($m ? "{$m}m " . ($s % 60) . 's' : "{$s}s");
    }

    private function recordError(string $message): void
    {
        try {
            $this->settings->set(self::LAST_ERR, date('Y-m-d H:i') . ' — ' . mb_substr($message, 0, 400));
        } catch (Throwable) {
        }
    }
}
