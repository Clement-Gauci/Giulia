<?php
namespace App\Tests\Access\Support;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;

final class InMemoryAllowedEmailRepository implements AllowedEmailRepositoryInterface
{
    /** @var array<string, EmailAddress> */
    private array $emails = [];

    public function __construct(string ...$emails)
    {
        foreach ($emails as $email) {
            $this->add(EmailAddress::fromString($email));
        }
    }

    public function add(EmailAddress $email): bool
    {
        if (isset($this->emails[$email->value])) {
            return false;
        }
        $this->emails[$email->value] = $email;

        return true;
    }

    public function remove(EmailAddress $email): bool
    {
        if (!isset($this->emails[$email->value])) {
            return false;
        }
        unset($this->emails[$email->value]);

        return true;
    }

    public function contains(EmailAddress $email): bool
    {
        return isset($this->emails[$email->value]);
    }

    public function all(): array
    {
        ksort($this->emails);

        return array_values($this->emails);
    }
}
