<?php
namespace App\Tests\Access\Support;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCodeMailerInterface;

final class RecordingLoginCodeMailer implements LoginCodeMailerInterface
{
    /** @var list<array{to: string, code: string}> */
    public array $sent = [];

    public function send(EmailAddress $to, string $code, \DateTimeImmutable $requestedAt): void
    {
        $this->sent[] = ['to' => $to->value, 'code' => $code];
    }
}
