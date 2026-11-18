<?php
namespace App\Access\Domain;

interface LoginCodeMailerInterface
{
    /**
     * @throws LoginCodeMailerException si le message n'a pas pu être remis au transport
     */
    public function send(EmailAddress $to, string $code, \DateTimeImmutable $requestedAt): void;
}
