<?php
namespace App\Access\Infrastructure\Security;

use App\Access\Application\VerifyLoginCode;
use App\Access\Domain\VerificationOutcome;
use App\Access\UI\LoginSession;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Étape 2 : vérifie le code saisi. La décision revient à `VerifyLoginCode` ;
 * cette classe ne fait que traduire son verdict pour le pare-feu.
 *
 * Point d'entrée aussi : un visiteur anonyme qui vise /admin est renvoyé vers
 * l'écran de connexion.
 */
final class LoginCodeAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly VerifyLoginCode $verify,
        private readonly LoginSession $session,
        private readonly UrlGeneratorInterface $urls,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {}

    public function supports(Request $request): ?bool
    {
        return $request->isMethod('POST') && 'admin_login_code' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        // Vérifié AVANT le code (et non via un CsrfTokenBadge, contrôlé après) :
        // un formulaire piégé sur un autre site ne doit pas pouvoir griller
        // les essais de quelqu'un.
        if (!$this->csrf->isTokenValid(new CsrfToken('authenticate', $request->request->getString('_csrf_token')))) {
            throw new InvalidCsrfTokenException();
        }

        $email = $this->session->pendingEmail();

        if (null === $email) {
            throw new AuthenticationException('Aucune demande de code en cours.');
        }

        // Le visiteur peut coller « 204 815 » ou « 204-815 » : seuls les
        // chiffres comptent.
        $candidate = preg_replace('/\D/', '', $request->request->getString('code')) ?? '';
        $verification = ($this->verify)($email, $candidate, $request->getClientIp() ?? 'inconnue', $this->session->requestedAt());

        if (VerificationOutcome::Accepted !== $verification->outcome) {
            throw new LoginCodeRejected($verification, $candidate);
        }

        return new SelfValidatingPassport(
            new UserBadge($email->value),
            // Activé seulement si la case `_remember_me` est cochée.
            [new RememberMeBadge()],
        );
    }

    public function onAuthenticationSuccess(Request $request, mixed $token, string $firewallName): ?Response
    {
        $this->session->clear();

        return new RedirectResponse($this->urls->generate('admin_home'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        if ($exception instanceof LoginCodeRejected) {
            $this->session->reportVerification($exception->verification, $exception->entered);

            return new RedirectResponse($this->urls->generate('admin_login_code'));
        }

        // Demande perdue, jeton CSRF invalide… : on repart de l'étape 1.
        return new RedirectResponse($this->urls->generate('admin_login'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->urls->generate('admin_login'));
    }
}
