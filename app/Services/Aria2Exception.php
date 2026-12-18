<?php
declare(strict_types=1);

namespace App\Services;

final class Aria2Exception extends \RuntimeException
{
    /** true si aria2 no responde (servicio caído), false si respondió con un error. */
    public function __construct(string $message, public readonly bool $unreachable = false)
    {
        parent::__construct($message);
    }
}
