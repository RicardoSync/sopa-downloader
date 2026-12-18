<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Consulta el tamaño de un archivo remoto con una petición HEAD (sin descargarlo).
 */
final class RemoteProbe
{
    /** @return int|null tamaño en bytes, o null si el servidor no lo informa */
    public function size(string $url): ?int
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY          => true,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_CONNECTTIMEOUT  => 5,
            CURLOPT_TIMEOUT         => 10,
            CURLOPT_PROTOCOLS_STR   => 'http,https,ftp',
            CURLOPT_REDIR_PROTOCOLS_STR => 'http,https,ftp',
            CURLOPT_USERAGENT       => 'aria2/1.37.0',
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $len  = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);

        if (($code >= 200 && $code < 300) || ($code === 0 && $len > 0)) {
            return $len > 0 ? (int) $len : null;
        }
        return null;
    }
}
