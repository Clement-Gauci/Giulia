<?php
namespace App\Access\UI;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\Verification;
use App\Access\Domain\VerificationOutcome;
use App\Shared\Domain\Clock;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Ce que la session retient du parcours de connexion : l'adresse en cours et
 * le message à afficher à l'écran suivant. Rien de ce qui protège la connexion
 * n'y vit (code, compteurs) : supprimer le cookie ne contourne rien.
 */
final readonly class LoginSession
{
    private const string PENDING = 'access.pending_email';
    private const string REQUESTED_AT = 'access.requested_at';
    private const string PREFILL = 'access.prefill_email';
    private const string NOTICE = 'access';

    public function __construct(private RequestStack $requests, private Clock $clock) {}

    public function start(EmailAddress $email): void
    {
        $this->session()->set(self::PENDING, $email->value);
        $this->session()->set(self::REQUESTED_AT, $this->clock->now()->getTimestamp());
        $this->session()->remove(self::PREFILL);
    }

    public function pendingEmail(): ?EmailAddress
    {
        $value = $this->session()->get(self::PENDING);

        return \is_string($value) ? EmailAddress::fromString($value) : null;
    }

    /** Heure de la dernière demande de code (voir VerifyLoginCode). */
    public function requestedAt(): ?\DateTimeImmutable
    {
        $value = $this->session()->get(self::REQUESTED_AT);

        return \is_int($value) ? (new \DateTimeImmutable('@' . $value))->setTimezone($this->clock->now()->getTimezone()) : null;
    }

    /** Abandonne la demande en cours ; l'adresse reste proposée à l'étape 1. */
    public function changeEmail(): void
    {
        $pending = $this->session()->get(self::PENDING);
        $this->session()->remove(self::PENDING);

        if (\is_string($pending)) {
            $this->session()->set(self::PREFILL, $pending);
        }
    }

    public function prefill(): ?string
    {
        $value = $this->session()->get(self::PREFILL);

        return \is_string($value) ? $value : null;
    }

    public function clear(): void
    {
        $this->session()->remove(self::PENDING);
        $this->session()->remove(self::REQUESTED_AT);
        $this->session()->remove(self::PREFILL);
    }

    public function reportSent(bool $resent): void
    {
        $this->notify(['type' => $resent ? 'resent' : 'sent']);
    }

    public function reportTooManyRequests(\DateTimeImmutable $retryAt): void
    {
        $this->notify(['type' => 'too_many_requests', 'retry_at' => $retryAt]);
    }

    public function reportLoggedOut(): void
    {
        $this->notify(['type' => 'logged_out']);
    }

    /** @param string $entered le code saisi, rendu dans le champ pour corriger vite */
    public function reportVerification(Verification $verification, string $entered = ''): void
    {
        $this->notify(match ($verification->outcome) {
            VerificationOutcome::Wrong => ['type' => 'wrong', 'attempts_left' => $verification->attemptsLeft, 'entered' => $entered],
            VerificationOutcome::Expired => ['type' => 'expired'],
            // Le blocage se relit à chaque affichage auprès du limiteur ; rien
            // à retenir ici.
            VerificationOutcome::Blocked, VerificationOutcome::Accepted => ['type' => 'none'],
        });
    }

    /** @return array{type: string, retry_at?: \DateTimeImmutable, attempts_left?: int, entered?: string}|null */
    public function pullNotice(): ?array
    {
        $notices = $this->session()->getFlashBag()->get(self::NOTICE);

        return \is_array($notices[0] ?? null) ? $notices[0] : null;
    }

    /** @param array<string, mixed> $notice */
    private function notify(array $notice): void
    {
        $this->session()->getFlashBag()->set(self::NOTICE, [$notice]);
    }

    private function session(): FlashBagAwareSessionInterface
    {
        /** @var FlashBagAwareSessionInterface */
        return $this->requests->getSession();
    }
}
