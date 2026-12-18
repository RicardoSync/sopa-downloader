<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Contadores de tráfico de las interfaces de red de Linux (/proc/net/dev).
 * El navegador calcula la velocidad con la diferencia entre dos lecturas.
 */
final class NetworkService
{
    /** Interfaces virtuales que no interesan en la gráfica. */
    private const HIDDEN = '/^(lo|veth|docker|br-|virbr|lxcbr|vnet|tap|dummy)/';

    /** @return array{t:float,ifaces:array<string,array{rx:int,tx:int}>,default:?string} */
    public function snapshot(): array
    {
        return [
            't'       => microtime(true),
            'ifaces'  => $this->counters(),
            'default' => $this->defaultInterface(),
        ];
    }

    /** @return array<string,array{rx:int,tx:int}> */
    public function counters(): array
    {
        $lines = @file('/proc/net/dev', FILE_IGNORE_NEW_LINES) ?: [];
        $out = [];
        foreach (array_slice($lines, 2) as $line) {
            [$name, $data] = array_pad(explode(':', $line, 2), 2, '');
            $name = trim($name);
            if ($name === '' || preg_match(self::HIDDEN, $name)) {
                continue;
            }
            $f = preg_split('/\s+/', trim($data));
            if (count($f) >= 9) {
                $out[$name] = ['rx' => (int) $f[0], 'tx' => (int) $f[8]];
            }
        }
        return $out;
    }

    /** Interfaz de la ruta por defecto (la que sale a internet). */
    public function defaultInterface(): ?string
    {
        foreach (array_slice(@file('/proc/net/route', FILE_IGNORE_NEW_LINES) ?: [], 1) as $line) {
            $f = preg_split('/\s+/', trim($line));
            if (($f[1] ?? '') === '00000000' && ($f[7] ?? '') === '00000000') {
                return $f[0];
            }
        }
        return null;
    }
}
