<?php
namespace App\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCodeMailerException;
use App\Access\Domain\LoginCodeMailerInterface;
use App\Shared\Domain\Month;
use App\Shared\Domain\Weekday;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final readonly class SymfonyLoginCodeMailer implements LoginCodeMailerInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private string $fromEmail,
        #[Autowire('%kernel.project_dir%/assets/images/email')]
        private string $imagesDir,
    ) {}

    public function send(EmailAddress $to, string $code, \DateTimeImmutable $requestedAt): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromEmail, 'Giulia'))
            ->to($to->value)
            ->subject(sprintf('Votre code de connexion : %s', $code))
            ->htmlTemplate('access/emails/login_code.html.twig')
            ->textTemplate('access/emails/login_code.txt.twig')
            // Mot-signe embarqué (CID) plutôt que lié : rien à charger depuis
            // le site, et l'image s'affiche même quand le client bloque les
            // images distantes. Variante claire pour le mode sombre.
            ->embedFromPath($this->imagesDir.'/giulia-wordmark.png', 'giulia-wordmark', 'image/png')
            ->embedFromPath($this->imagesDir.'/giulia-wordmark-light.png', 'giulia-wordmark-light', 'image/png')
            ->context(['code' => $code, 'requested_at' => self::frenchDateTime($requestedAt)]);

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            throw new LoginCodeMailerException('Échec de la remise du code de connexion.', previous: $e);
        }
    }

    /** « mercredi 18 novembre 2026 à 18:42 », à l'heure de la pizzeria. */
    private static function frenchDateTime(\DateTimeImmutable $at): string
    {
        $local = $at->setTimezone(new \DateTimeZone('Europe/Paris'));

        return sprintf(
            '%s %s %s %s à %s',
            mb_strtolower(Weekday::fromDate($local)->label()),
            $local->format('j'),
            Month::fromDate($local)->label(),
            $local->format('Y'),
            $local->format('H:i'),
        );
    }
}
