<?php
namespace App\Access\Application;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\CodeGenerator;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginBlocked;
use App\Access\Domain\LoginCode;
use App\Access\Domain\LoginCodeMailerInterface;
use App\Access\Domain\LoginCodeStoreInterface;
use App\Access\Domain\LoginThrottle;
use App\Access\Domain\TooManyCodeRequests;
use App\Shared\Domain\Clock;

/**
 * Étape 1 de la connexion : demander un code pour une adresse.
 *
 * L'issue visible est la même que l'adresse soit autorisée ou non. Pour une
 * adresse inconnue, rien n'est envoyé NI rangé : aucune écriture ne dépend
 * d'une adresse saisie par un inconnu.
 */
final readonly class RequestLoginCode
{
    public function __construct(
        private AllowedEmailRepositoryInterface $allowedEmails,
        private LoginCodeStoreInterface $codes,
        private CodeGenerator $generator,
        private LoginCodeMailerInterface $mailer,
        private LoginThrottle $throttle,
        private Clock $clock,
    ) {}

    /**
     * @throws LoginBlocked        trop de codes erronés pour cette adresse depuis cette IP
     * @throws TooManyCodeRequests trop de demandes depuis cette IP, ou sur tout le site
     */
    public function __invoke(EmailAddress $email, string $ip): void
    {
        if (null !== $retryAt = $this->throttle->consumeGlobalAttempt()) {
            throw new TooManyCodeRequests($retryAt);
        }
        if (null !== $retryAt = $this->throttle->blockedUntil($email, $ip)) {
            throw new LoginBlocked($retryAt);
        }

        if (null !== $retryAt = $this->throttle->consumeCodeRequest($ip)) {
            throw new TooManyCodeRequests($retryAt);
        }

        // Quota d'envois par adresse atteint : réponse neutre, mais rien n'est
        // envoyé ni remplacé. Le code déjà reçu reste donc valable.
        if (!$this->throttle->allowCodeSend($email)) {
            return;
        }

        $now = $this->clock->now();

        if (!$this->allowedEmails->contains($email)) {
            return;
        }

        $code = $this->generator->generate();
        $this->codes->save(LoginCode::issue($email, $code, $now));
        $this->mailer->send($email, $code, $now);
    }
}
