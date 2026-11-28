<?php

namespace App\Maintenance\UI;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Pastille de l'entrée « Santé du site » du menu (SYS-01) : même verdict que
 * l'écran, calculé une fois par requête.
 */
final class HealthExtension extends AbstractExtension
{
    public function __construct(private readonly SiteHealthView $health) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('admin_health', $this->health->status(...))];
    }
}
