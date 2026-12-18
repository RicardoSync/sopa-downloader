<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Cliente mínimo de la API de bots de Telegram (sendMessage, getMe, getUpdates).
 * El bot se crea con @BotFather; los avisos van a uno o varios chats (personas que abrieron el bot o grupos).
 * TELEGRAM_API en .env permite cambiar la URL base (proxy o pruebas).
 */
final class TelegramService
{
    public const MAX_TEXT = 4000; // Telegram acepta 4096 caracteres
    public const MAX_CHATS = 10;

    private const ERRORS = [
        'Unauthorized'                => 'El token del bot no es válido (revisa lo que te dio @BotFather).',
        'chat not found'              => 'No se encontró el chat: abre el bot y presiona Iniciar (o agrégalo al grupo).',
        "can't initiate conversation" => 'Esa persona todavía no abre el chat con el bot: debe buscarlo y presionar Iniciar.',
        'bot was blocked by the user' => 'La persona bloqueó al bot.',
        'bot was kicked'              => 'El bot fue sacado del grupo.',
        'not enough rights'           => 'El bot no tiene permiso para escribir en el grupo.',
        'group chat was upgraded'     => 'El grupo cambió de ID (ahora es supergrupo): vuelve a detectarlo.',
    ];

    private string $token;
    private string $base;

    public function __construct(string $token)
    {
        $this->token = trim($token);
        $this->base = rtrim(\App\Config\Env::get('TELEGRAM_API', 'https://api.telegram.org'), '/');
    }

    public static function validToken(string $token): bool
    {
        return (bool) preg_match('/^\d{5,15}:[A-Za-z0-9_\-]{30,60}$/', trim($token));
    }

    /** "123, -100456" → ['123', '-100456'] sin repetidos. */
    public static function chats(string $text): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    public static function validChats(string $text): bool
    {
        $list = self::chats($text);
        if ($list === [] || count($list) > self::MAX_CHATS) {
            return false;
        }
        foreach ($list as $c) {
            if (!preg_match('/^(-?\d{3,20}|@[A-Za-z0-9_]{5,40})$/', $c)) {
                return false;
            }
        }
        return true;
    }

    /** 123456:AB…xyz para mostrar en pantalla sin revelar el token. */
    public static function mask(string $token): string
    {
        if ($token === '') {
            return '';
        }
        $p = strpos($token, ':');
        return $p === false ? '•••' : substr($token, 0, $p + 3) . '…' . substr($token, -3);
    }

    public static function esc(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return array{ok:bool,result?:mixed,error?:string} */
    public function send(string $chatId, string $html): array
    {
        if (mb_strlen($html) > self::MAX_TEXT) {
            $html = strip_tags(mb_substr($html, 0, self::MAX_TEXT - 20)) . "\n…";
        }
        return $this->call('sendMessage', [
            'chat_id'                  => $chatId,
            'text'                     => $html,
            'parse_mode'               => 'HTML',
            'disable_web_page_preview' => true,
        ]);
    }

    public function me(): array
    {
        return $this->call('getMe');
    }

    /**
     * Personas que abrieron el bot y grupos donde está, según los últimos mensajes que recibió.
     * @return array{ok:bool,chats:array<int,array{id:string,title:string,type:string}>,error?:string}
     */
    public function detectChats(): array
    {
        $r = $this->call('getUpdates', ['limit' => 100, 'timeout' => 0,
            'allowed_updates' => ['message', 'my_chat_member', 'channel_post']]);
        if (!$r['ok']) {
            return ['ok' => false, 'chats' => [], 'error' => $r['error']];
        }
        $chats = [];
        foreach (array_reverse((array) $r['result']) as $u) {
            $chat = $u['message']['chat'] ?? $u['my_chat_member']['chat'] ?? $u['channel_post']['chat'] ?? null;
            if (!$chat || array_key_exists($chat['id'], $chats)) {
                continue;
            }
            $state = $u['my_chat_member']['new_chat_member']['status'] ?? null;
            if (in_array($state, ['left', 'kicked'], true)) {
                $chats[$chat['id']] = null; // ya no está en ese grupo
                continue;
            }
            $title = $chat['title'] ?? trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? ''));
            $chats[$chat['id']] = ['id' => (string) $chat['id'], 'title' => $title ?: (string) $chat['id'], 'type' => $chat['type'] ?? ''];
        }
        return ['ok' => true, 'chats' => array_values(array_filter($chats))];
    }

    /** @return array{ok:bool,result?:mixed,error?:string} */
    private function call(string $method, array $params = []): array
    {
        if (!self::validToken($this->token)) {
            return ['ok' => false, 'error' => 'Token de bot no válido.'];
        }
        $ch = curl_init("{$this->base}/bot{$this->token}/{$method}");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        if ($body === false) {
            return ['ok' => false, 'error' => 'Sin conexión con Telegram: ' . $curlError];
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            return ['ok' => false, 'error' => "Respuesta no válida de Telegram (HTTP {$code})."];
        }
        if (empty($json['ok'])) {
            $desc = (string) ($json['description'] ?? "HTTP {$code}");
            if ($code === 409) {
                $desc = 'El bot tiene un webhook configurado en otro sistema: usa un bot exclusivo para Sopa.';
            }
            foreach (self::ERRORS as $needle => $text) {
                if (stripos($desc, $needle) !== false) {
                    $desc = $text;
                    break;
                }
            }
            return ['ok' => false, 'error' => $desc];
        }
        return ['ok' => true, 'result' => $json['result'] ?? null];
    }
}
