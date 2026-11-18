<?php
namespace App\Tests\Access\Support;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCode;
use App\Access\Domain\LoginCodeStoreInterface;

final class InMemoryLoginCodeStore implements LoginCodeStoreInterface
{
    /** @var array<string, LoginCode> */
    public array $codes = [];

    public function save(LoginCode $code): void
    {
        $this->codes[$code->email->value] = $code;
    }

    public function find(EmailAddress $email): ?LoginCode
    {
        return $this->codes[$email->value] ?? null;
    }

    public function remove(EmailAddress $email): void
    {
        unset($this->codes[$email->value]);
    }
}
