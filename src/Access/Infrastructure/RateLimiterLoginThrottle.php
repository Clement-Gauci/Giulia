<?php
namespace App\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginThrottle;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limiteurs Symfony (stockage : cache), déclarés dans `rate_limiter.yaml` :
 * - login_global  : toutes les tentatives du site, une seule clé ;
 * - login_request : demandes de code par IP ;
 * - login_send    : envois de mail par adresse ;
 * - login_check   : codes erronés par couple adresse + IP. La clé combinée
 *   empêche quiconque de bloquer à distance une adresse autorisée.
 */
final readonly class RateLimiterLoginThrottle implements LoginThrottle
{
    public function __construct(
        #[Target('loginGlobalLimiter')]
        private RateLimiterFactoryInterface $loginGlobalLimiter,
        #[Target('loginRequestLimiter')]
        private RateLimiterFactoryInterface $loginRequestLimiter,
        #[Target('loginSendLimiter')]
        private RateLimiterFactoryInterface $loginSendLimiter,
        #[Target('loginCheckLimiter')]
        private RateLimiterFactoryInterface $loginCheckLimiter,
    ) {}

    public function consumeGlobalAttempt(): ?\DateTimeImmutable
    {
        $limit = $this->loginGlobalLimiter->create('site')->consume();

        return $limit->isAccepted() ? null : $limit->getRetryAfter();
    }

    public function consumeCodeRequest(string $ip): ?\DateTimeImmutable
    {
        $limit = $this->loginRequestLimiter->create($ip)->consume();

        return $limit->isAccepted() ? null : $limit->getRetryAfter();
    }

    public function allowCodeSend(EmailAddress $email): bool
    {
        return $this->loginSendLimiter->create($email->value)->consume()->isAccepted();
    }

    public function blockedUntil(EmailAddress $email, string $ip): ?\DateTimeImmutable
    {
        // Consommer 0 jeton lit l'état sans le modifier.
        $limit = $this->check($email, $ip)->consume(0);

        return 0 === $limit->getRemainingTokens() ? $limit->getRetryAfter() : null;
    }

    public function recordFailure(EmailAddress $email, string $ip): int
    {
        $limiter = $this->check($email, $ip);
        $left = $limiter->consume()->getRemainingTokens();

        if (0 === $left) {
            // La fenêtre fixe court depuis le PREMIER échec : la rouvrir pleine
            // au dernier fait durer le blocage 15 minutes entières à partir de
            // maintenant.
            $limiter->reset();
            $limiter->consume($limiter->consume(0)->getLimit());
        }

        return $left;
    }

    public function clearFailures(EmailAddress $email, string $ip): void
    {
        $this->check($email, $ip)->reset();
    }

    private function check(EmailAddress $email, string $ip): LimiterInterface
    {
        return $this->loginCheckLimiter->create($email->value.'|'.$ip);
    }
}
