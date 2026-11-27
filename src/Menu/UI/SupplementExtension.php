<?php

namespace App\Menu\UI;

use App\Menu\Domain\SupplementRepositoryInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class SupplementExtension extends AbstractExtension
{
    public function __construct(private SupplementRepositoryInterface $supplements) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('supplements', $this->supplements->all(...))];
    }
}
