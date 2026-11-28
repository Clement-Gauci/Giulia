<?php
namespace App\Tests\Access\Support;

use App\Access\Infrastructure\RateLimiterLoginThrottle;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/** Le vrai limiteur, avec les réglages de `rate_limiter.yaml`, en mémoire. */
final class Throttles
{
    public static function real(): RateLimiterLoginThrottle
    {
        $factory = static fn (string $id, int $limit) => new RateLimiterFactory(
            ['id' => $id, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '15 minutes'],
            new InMemoryStorage(),
        );

        return new RateLimiterLoginThrottle($factory('login_global', 60), $factory('login_request', 5), $factory('login_send', 3), $factory('login_check', 5));
    }
}
