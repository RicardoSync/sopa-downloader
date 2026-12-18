<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use InvalidArgumentException;

/**
 * Valida que una URL sea descargable y que no apunte a la red interna (protección SSRF).
 */
final class UrlValidator
{
    private const SCHEMES = ['http', 'https', 'ftp'];

    public function validate(string $url): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 4000) {
            throw new InvalidArgumentException('URL vacía o demasiado larga');
        }
        // Enlaces magnet de BitTorrent: no tienen host que validar
        if (str_starts_with(strtolower($url), 'magnet:?')) {
            if (!preg_match('/[?&]xt=urn:btih:([a-f0-9]{40}|[a-z2-7]{32})(&|$)/i', $url)) {
                throw new InvalidArgumentException('Enlace magnet inválido (falta xt=urn:btih:…)');
            }
            return $url;
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('URL inválida');
        }

        $parts  = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host   = $parts['host'] ?? '';

        if (!in_array($scheme, self::SCHEMES, true)) {
            throw new InvalidArgumentException('Solo se permiten URLs http, https o ftp');
        }
        if ($host === '') {
            throw new InvalidArgumentException('La URL no tiene host');
        }

        if (!Env::bool('ALLOW_PRIVATE_HOSTS')) {
            $this->assertPublicHost(trim($host, '[]'));
        }

        return $url;
    }

    private function assertPublicHost(string $host): void
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if ($ips === []) {
            throw new InvalidArgumentException("No se pudo resolver el host {$host}");
        }
        foreach ($ips as $ip) {
            $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            if ($public === false) {
                throw new InvalidArgumentException("El host {$host} apunta a una IP privada o reservada ({$ip})");
            }
        }
    }

    /** @return string[] IPv4 + IPv6 del host */
    private function resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($aaaa as $rec) {
            if (!empty($rec['ipv6'])) {
                $ips[] = $rec['ipv6'];
            }
        }
        return array_unique($ips);
    }
}
