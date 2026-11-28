<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\HealthCheck;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Pastille de l'entrée « Santé du site » du menu (SYS-01) : le pire niveau
 * des contrôles, calculé une fois par requête.
 */
final class HealthExtension extends AbstractExtension
{
    private ?string $level = null;

    public function __construct(private readonly HealthCheck $health) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('admin_health', $this->level(...))];
    }

    /** @return 'ok'|'warning'|'error' */
    public function level(): string
    {
        if ($this->level === null) {
            $levels = array_column($this->health->run(), 'level');
            $this->level = in_array('error', $levels, true) ? 'error' : (in_array('warning', $levels, true) ? 'warning' : 'ok');
        }

        return $this->level;
    }
}
