<?php

namespace App\Tests\Support;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\Security\AdminUser;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Écrans du dashboard : base de test remplie, connecté avec une adresse autorisée. */
abstract class AdminTestCase extends PublicSiteTestCase
{
    public const EMAIL = 'hello@giulia-pizza-gorges.fr';

    protected function loggedIn(): KernelBrowser
    {
        $client = static::createClient();
        // Jetons CSRF sans état : un navigateur envoie l'en-tête Origin.
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        static::getContainer()->get(AllowedEmailRepositoryInterface::class)->add(EmailAddress::fromString(self::EMAIL));
        $client->loginUser(new AdminUser(self::EMAIL), 'admin');

        return $client;
    }
}
