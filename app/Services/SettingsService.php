<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\DAO\SettingDAO;
use InvalidArgumentException;

/**
 * Ajustes globales editables desde la web. Se guardan en MySQL y se aplican a aria2 en caliente;
 * si aria2 se reinicia (cambia su sessionId) se vuelven a aplicar solos.
 */
final class SettingsService
{
    public const GLOBAL_LIMIT = 'global_download_limit'; // KB/s, 0 = sin límite
    public const CONCURRENT   = 'max_concurrent_downloads';
    public const SEED_RATIO   = 'bt_seed_ratio';         // 0 = no compartir al terminar
    private const SESSION     = 'aria2_session_id';

    public function __construct(
        private readonly SettingDAO $dao = new SettingDAO(),
        private readonly Aria2Client $aria2 = new Aria2Client(),
    ) {
    }

    /** @return array{global_download_limit:int,max_concurrent_downloads:int,bt_seed_ratio:float} */
    public function all(): array
    {
        $s = $this->dao->all();
        return [
            self::GLOBAL_LIMIT => (int) ($s[self::GLOBAL_LIMIT] ?? 0),
            self::CONCURRENT   => (int) ($s[self::CONCURRENT] ?? Env::int('MAX_CONCURRENT_DOWNLOADS', 3)),
            self::SEED_RATIO   => (float) ($s[self::SEED_RATIO] ?? 0),
        ];
    }

    public function save(int $globalLimitKb, int $concurrent, float $seedRatio): void
    {
        if ($globalLimitKb < 0 || $globalLimitKb > 10_000_000) {
            throw new InvalidArgumentException('Límite global fuera de rango');
        }
        if ($concurrent < 1 || $concurrent > 20) {
            throw new InvalidArgumentException('Descargas simultáneas: entre 1 y 20');
        }
        if ($seedRatio < 0 || $seedRatio > 10) {
            throw new InvalidArgumentException('Ratio de compartición: entre 0 y 10');
        }
        $this->dao->set(self::GLOBAL_LIMIT, (string) $globalLimitKb);
        $this->dao->set(self::CONCURRENT, (string) $concurrent);
        $this->dao->set(self::SEED_RATIO, (string) $seedRatio);
        $this->apply();
    }

    /** Envía los ajustes a aria2. */
    public function apply(): void
    {
        $s = $this->all();
        $this->aria2->changeGlobalOption([
            'max-overall-download-limit' => self::limit($s[self::GLOBAL_LIMIT]),
            'max-concurrent-downloads'   => $s[self::CONCURRENT],
        ]);
        $this->dao->set(self::SESSION, $this->aria2->getSessionId());
    }

    /** Llamado en cada sincronización: reaplica si aria2 se reinició desde la última vez. */
    public function ensureApplied(): void
    {
        $current = $this->aria2->getSessionId();
        if ($current !== '' && $current !== $this->dao->get(self::SESSION)) {
            $this->apply();
        }
    }

    /** Opciones de BitTorrent para cada torrent nuevo. */
    public function torrentOptions(): array
    {
        $ratio = $this->all()[self::SEED_RATIO];
        return $ratio > 0
            ? ['seed-ratio' => number_format($ratio, 1, '.', '')]
            : ['seed-time' => '0'];
    }

    /** KB/s → formato de aria2 ("512K" o "0"). */
    public static function limit(int $kb): string
    {
        return $kb > 0 ? $kb . 'K' : '0';
    }
}
