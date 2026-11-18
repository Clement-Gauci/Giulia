<?php
namespace App\Tests\Access\UI;

use App\Tests\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class AccessCommandsTest extends DatabaseTestCase
{
    private function console(string $command, array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find($command));
        $tester->execute($input);

        return $tester;
    }

    public function test_add_list_and_remove(): void
    {
        $this->console('app:acces:ajouter', ['email' => 'Hello@Giulia-Pizza-Gorges.fr'])->assertCommandIsSuccessful();
        $this->console('app:acces:ajouter', ['email' => 'marco@exemple.fr'])->assertCommandIsSuccessful();

        $list = $this->console('app:acces:lister');
        $list->assertCommandIsSuccessful();
        self::assertStringContainsString('hello@giulia-pizza-gorges.fr', $list->getDisplay());
        self::assertStringContainsString('marco@exemple.fr', $list->getDisplay());

        $this->console('app:acces:retirer', ['email' => 'marco@exemple.fr'])->assertCommandIsSuccessful();
        self::assertStringNotContainsString('marco@exemple.fr', $this->console('app:acces:lister')->getDisplay());
    }

    public function test_adding_an_address_twice_is_not_an_error(): void
    {
        $this->console('app:acces:ajouter', ['email' => 'hello@giulia-pizza-gorges.fr']);
        $again = $this->console('app:acces:ajouter', ['email' => 'hello@giulia-pizza-gorges.fr']);

        $again->assertCommandIsSuccessful();
        self::assertStringContainsString('déjà autorisée', $again->getDisplay());
    }

    public function test_an_invalid_address_is_refused(): void
    {
        $tester = $this->console('app:acces:ajouter', ['email' => 'marco@']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('Aucune adresse', $this->console('app:acces:lister')->getDisplay());
    }

    public function test_removing_an_unknown_address_fails(): void
    {
        self::assertSame(Command::FAILURE, $this->console('app:acces:retirer', ['email' => 'inconnu@exemple.fr'])->getStatusCode());
    }
}
