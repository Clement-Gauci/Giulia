<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\Maintenance;
use App\Tests\Support\DatabaseTestCase;
use Doctrine\DBAL\Types\Types;

/** L'entretien supprime les jetons « Rester connecté » expirés : rien ne s'accumule. */
final class RememberMePurgeTest extends DatabaseTestCase
{
    private function token(string $series, string $lastUsed): void
    {
        $this->em->getConnection()->insert('rememberme_token', [
            'series' => $series, 'value' => 'v', 'class' => 'App\\Access\\Infrastructure\\Security\\AdminUser',
            'username' => 'hello@giulia-pizza-gorges.fr', 'lastUsed' => new \DateTimeImmutable($lastUsed),
        ], ['lastUsed' => Types::DATETIME_IMMUTABLE]);
    }

    public function test_tokens_unused_for_more_than_ninety_days_are_purged(): void
    {
        $this->token('ancien', '-91 days');
        $this->token('recent', '-89 days');
        $this->token('aujourdhui', 'now');

        $purged = self::getContainer()->get(Maintenance::class)->purgeRememberMeTokens();

        self::assertSame(1, $purged);
        self::assertSame(['aujourdhui', 'recent'], $this->em->getConnection()->fetchFirstColumn('SELECT series FROM rememberme_token ORDER BY series'));
    }

    public function test_the_lifetime_matches_the_remember_me_cookie(): void
    {
        $lifetime = self::getContainer()->getParameter('kernel.project_dir') . '/config/packages/security.yaml';
        self::assertStringContainsString('lifetime: ' . Maintenance::REMEMBER_ME_DAYS * 86400, (string) file_get_contents($lifetime));
    }
}
