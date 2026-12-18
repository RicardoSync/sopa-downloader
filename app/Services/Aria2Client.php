<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;

/**
 * Cliente JSON-RPC para aria2 (https://aria2.github.io/manual/en/html/aria2c.html#rpc-interface).
 */
final class Aria2Client
{
    private const STATUS_KEYS = [
        'gid', 'status', 'totalLength', 'completedLength', 'downloadSpeed',
        'connections', 'errorCode', 'errorMessage', 'files', 'dir',
        'followedBy', 'bittorrent', 'seeder', 'numSeeders',
    ];

    private string $url;
    private string $token;

    public function __construct(?string $url = null, ?string $secret = null)
    {
        $this->url   = $url ?? Env::get('ARIA2_RPC_URL', 'http://127.0.0.1:6800/jsonrpc');
        $this->token = 'token:' . ($secret ?? Env::require('ARIA2_SECRET'));
    }

    public function addUri(string $uri, array $options = []): string
    {
        // aria2 exige que todos los valores de opción sean strings
        $options = array_map('strval', $options);
        return $this->call('aria2.addUri', [[$uri], (object) $options]);
    }

    /** Agrega un .torrent (contenido binario). */
    public function addTorrent(string $torrentBinary, array $options = []): string
    {
        $options = array_map('strval', $options);
        return $this->call('aria2.addTorrent', [base64_encode($torrentBinary), [], (object) $options]);
    }

    /** Cambia opciones de una descarga en curso (ej. max-download-limit). */
    public function changeOption(string $gid, array $options): void
    {
        $this->call('aria2.changeOption', [$gid, (object) array_map('strval', $options)]);
    }

    /** Id de sesión de aria2: cambia cada vez que el proceso se reinicia. */
    public function getSessionId(): string
    {
        return (string) ($this->call('aria2.getSessionInfo', [])['sessionId'] ?? '');
    }

    public function tellStatus(string $gid): array
    {
        return $this->call('aria2.tellStatus', [$gid, self::STATUS_KEYS]);
    }

    /**
     * Estado de varias descargas en una sola petición.
     * @return array<string, array|null> gid => estado (null si aria2 ya no la conoce)
     */
    public function tellStatusMany(array $gids): array
    {
        if ($gids === []) {
            return [];
        }
        $calls = array_map(fn(string $gid) => [
            'methodName' => 'aria2.tellStatus',
            'params'     => [$this->token, $gid, self::STATUS_KEYS],
        ], $gids);

        $results = $this->request('system.multicall', [$calls]);

        $out = [];
        foreach (array_values($gids) as $i => $gid) {
            // Cada resultado es [estado] si fue bien o {code, message} si falló
            $r = $results[$i] ?? null;
            $out[$gid] = (is_array($r) && isset($r[0]) && is_array($r[0])) ? $r[0] : null;
        }
        return $out;
    }

    public function pause(string $gid): void
    {
        $this->call('aria2.pause', [$gid]);
    }

    public function unpause(string $gid): void
    {
        $this->call('aria2.unpause', [$gid]);
    }

    public function forceRemove(string $gid): void
    {
        $this->call('aria2.forceRemove', [$gid]);
    }

    public function removeDownloadResult(string $gid): void
    {
        $this->call('aria2.removeDownloadResult', [$gid]);
    }

    public function getGlobalStat(): array
    {
        return $this->call('aria2.getGlobalStat', []);
    }

    public function getVersion(): array
    {
        return $this->call('aria2.getVersion', []);
    }

    public function changeGlobalOption(array $options): void
    {
        $this->call('aria2.changeGlobalOption', [(object) array_map('strval', $options)]);
    }

    public function isAlive(): bool
    {
        try {
            $this->getVersion();
            return true;
        } catch (Aria2Exception) {
            return false;
        }
    }

    /** Llamada a un método aria2.* (agrega el token secreto). */
    private function call(string $method, array $params): mixed
    {
        array_unshift($params, $this->token);
        return $this->request($method, $params);
    }

    private function request(string $method, array $params): mixed
    {
        $payload = json_encode([
            'jsonrpc' => '2.0',
            'id'      => bin2hex(random_bytes(4)),
            'method'  => $method,
            'params'  => $params,
        ], JSON_UNESCAPED_SLASHES);

        $ch = curl_init($this->url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 5,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);

        if ($body === false) {
            throw new Aria2Exception("No se pudo conectar con aria2: {$err}", true);
        }

        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            throw new Aria2Exception('Respuesta inválida de aria2');
        }
        if (isset($data['error'])) {
            throw new Aria2Exception($data['error']['message'] ?? 'Error desconocido de aria2');
        }
        return $data['result'] ?? null;
    }
}
