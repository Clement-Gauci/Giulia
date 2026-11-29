<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\OpcacheStatus;
use PHPUnit\Framework\TestCase;

final class OpcacheStatusTest extends TestCase
{
    public function test_an_active_opcache_shows_memory_and_hit_rate(): void
    {
        $status = ['opcache_enabled' => true, 'memory_usage' => ['used_memory' => 14_890_000], 'opcache_statistics' => ['hits' => 1200, 'opcache_hit_rate' => 99.4]];

        self::assertSame(['enabled' => true, 'value' => 'actif · 14,2 Mo utilisés · 99 % de succès'], OpcacheStatus::describe($status, '1', true));
    }

    public function test_a_disabled_opcache_is_reported_inactive(): void
    {
        self::assertSame(['enabled' => false, 'value' => 'inactif'], OpcacheStatus::describe(['opcache_enabled' => false], '0', true));
    }

    public function test_a_restricted_status_falls_back_on_the_configuration(): void
    {
        // opcache_get_status() refusée par l'hébergeur : false, alors qu'OPcache tourne.
        self::assertSame(['enabled' => true, 'value' => 'actif (chiffres non communiqués par l’hébergeur)'], OpcacheStatus::describe(false, '1', true));
        self::assertSame(['enabled' => false, 'value' => 'inactif'], OpcacheStatus::describe(false, '1', false));
        self::assertSame(['enabled' => false, 'value' => 'inactif'], OpcacheStatus::describe(false, false, false));
    }

    public function test_no_hit_rate_before_the_first_hit(): void
    {
        $status = ['opcache_enabled' => true, 'memory_usage' => ['used_memory' => 1_048_576], 'opcache_statistics' => ['hits' => 0, 'opcache_hit_rate' => 0]];

        self::assertSame('actif · 1,0 Mo utilisés', OpcacheStatus::describe($status, '1', true)['value']);
    }
}
