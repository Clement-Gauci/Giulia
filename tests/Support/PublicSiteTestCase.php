<?php

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels du site public : chaque client démarre sur une base de
 * test reconstruite et remplie avec les contenus réels du site.
 */
abstract class PublicSiteTestCase extends WebTestCase
{
    protected static function createClient(array $options = [], array $server = []): KernelBrowser
    {
        $client = parent::createClient($options, $server);
        ContentFixtures::seed(static::getContainer());

        return $client;
    }
}
