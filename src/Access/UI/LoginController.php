<?php
namespace App\Access\UI;

use App\Access\Application\RequestLoginCode;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use App\Access\Domain\LoginBlocked;
use App\Access\Domain\LoginThrottle;
use App\Access\Domain\TooManyCodeRequests;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Écrans de connexion au dashboard. Le POST du code est intercepté par
 * `LoginCodeAuthenticator` : il doit passer par le pare-feu.
 */
final class LoginController extends AbstractController
{
    public function __construct(
        private readonly RequestLoginCode $requestCode,
        private readonly LoginThrottle $throttle,
        private readonly LoginSession $session,
    ) {}

    #[Route('/admin/connexion', name: 'admin_login', methods: ['GET'])]
    public function emailStep(): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('admin_home');
        }

        if (null !== $this->session->pendingEmail()) {
            return $this->redirectToRoute('admin_login_code');
        }

        return $this->renderLogin('email', ['email' => $this->session->prefill()]);
    }

    #[Route('/admin/connexion', name: 'admin_login_request', methods: ['POST'])]
    public function requestCode(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('authenticate', $request->request->getString('_csrf_token'))) {
            return $this->redirectToRoute('admin_login');
        }

        $raw = $request->request->getString('email');

        try {
            $email = EmailAddress::fromString($raw);
        } catch (InvalidEmailAddress) {
            return $this->renderLogin('email', ['email' => $raw, 'invalid' => true], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->issue($email, $request, resent: false);
    }

    #[Route('/admin/connexion/code', name: 'admin_login_code', methods: ['GET', 'POST'])]
    public function codeStep(Request $request): Response
    {
        // Un POST n'arrive ici que si l'authenticator ne l'a pas pris en charge.
        $email = $this->session->pendingEmail();

        if (null === $email) {
            return $this->redirectToRoute('admin_login');
        }

        // Le blocage se relit auprès du limiteur : un rafraîchissement ne le
        // fait pas disparaître tant qu'il court.
        if (null !== $retryAt = $this->throttle->blockedUntil($email, $request->getClientIp() ?? 'inconnue')) {
            return $this->renderLogin('blocked', ['retry_at' => $retryAt], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $notice = $this->session->pullNotice();
        $step = 'expired' === ($notice['type'] ?? null) ? 'expired' : 'code';

        return $this->renderLogin($step, ['email' => $email->value, 'notice' => $notice]);
    }

    #[Route('/admin/connexion/renvoi', name: 'admin_login_resend', methods: ['POST'])]
    public function resend(Request $request): Response
    {
        $email = $this->session->pendingEmail();

        if (null === $email || !$this->isCsrfTokenValid('authenticate', $request->request->getString('_csrf_token'))) {
            return $this->redirectToRoute('admin_login');
        }

        return $this->issue($email, $request, resent: true);
    }

    #[Route('/admin/connexion/changer', name: 'admin_login_change', methods: ['GET'])]
    public function changeEmail(): Response
    {
        $this->session->changeEmail();

        return $this->redirectToRoute('admin_login');
    }

    #[Route('/admin/deconnexion', name: 'admin_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Interceptée par le pare-feu (voir security.yaml).');
    }

    private function issue(EmailAddress $email, Request $request, bool $resent): Response
    {
        try {
            ($this->requestCode)($email, $request->getClientIp() ?? 'inconnue');
        } catch (LoginBlocked) {
            // L'écran du code affichera le blocage.
            $this->session->start($email);

            return $this->redirectToRoute('admin_login_code');
        } catch (TooManyCodeRequests $e) {
            if ($resent) {
                $this->session->reportTooManyRequests($e->retryAt);

                return $this->redirectToRoute('admin_login_code');
            }

            return $this->renderLogin(
                'email',
                ['email' => $email->value, 'notice' => ['type' => 'too_many_requests', 'retry_at' => $e->retryAt]],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        $this->session->start($email);
        $this->session->reportSent($resent);

        return $this->redirectToRoute('admin_login_code');
    }

    /** @param array<string, mixed> $context */
    private function renderLogin(string $step, array $context = [], int $status = Response::HTTP_OK): Response
    {
        if (!\array_key_exists('notice', $context)) {
            $context['notice'] = $this->session->pullNotice();
        }
        $context += ['email' => null, 'invalid' => false];

        return $this->render('access/login.html.twig', ['step' => $step] + $context, new Response(status: $status));
    }
}
