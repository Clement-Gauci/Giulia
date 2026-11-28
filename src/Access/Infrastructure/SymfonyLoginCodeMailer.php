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
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Mime\Address;

final readonly class SymfonyLoginCodeMailer implements LoginCodeMailerInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private string $fromEmail,
        #[Autowire('%kernel.project_dir%/templates/access/emails/images')]
        private string $imagesDir,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    /** Images embarquées par le mail (nom de fichier => identifiant CID). */
    /**
     * Une seule image : le mot-signe sur une pastille blanche opaque, intégrée
     * à l'image. Les modes sombres des messageries (qui assombrissent les
     * fonds sans toucher aux images) ne peuvent donc plus le rendre illisible.
     */
    public const IMAGES = ['giulia-logo-mail.png' => 'giulia-logo'];

    public function imagesDir(): string
    {
        return $this->imagesDir;
    }

    public function send(EmailAddress $to, string $code, \DateTimeImmutable $requestedAt): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromEmail, 'Giulia'))
            ->to($to->value)
            ->subject(sprintf('Votre code de connexion : %s', $code))
            ->htmlTemplate('access/emails/login_code.html.twig')
            ->textTemplate('access/emails/login_code.txt.twig')
            ->context(['code' => $code, 'requested_at' => self::frenchDateTime($requestedAt)]);

        // Mot-signe embarqué (CID) plutôt que lié : rien à charger depuis le
        // site, et l'image s'affiche même quand le client bloque les images
        // distantes. Une image absente ne
        // doit JAMAIS empêcher le code de partir : le mail part sans elle.
        foreach (self::IMAGES as $file => $cid) {
            $path = $this->imagesDir.'/'.$file;
            if (is_file($path)) {
                $email->embedFromPath($path, $cid, 'image/png');
            } else {
                $this->logger->error('Image du mail de code de connexion introuvable : envoi sans elle.', ['fichier' => $path]);
            }
        }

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
