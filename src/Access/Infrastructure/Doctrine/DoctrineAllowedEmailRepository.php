<?php
namespace App\Access\Infrastructure\Doctrine;

use App\Access\Domain\AccessEntry;
use App\Access\Domain\AccessStoreInterface;
use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Shared\Domain\Clock;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAllowedEmailRepository implements AllowedEmailRepositoryInterface, AccessStoreInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private Clock $clock,
    ) {}

    public function add(EmailAddress $email): bool
    {
        if ($this->contains($email)) {
            return false;
        }

        $this->em->persist(new AllowedEmailEntity($email->value, $this->clock->now()));
        $this->em->flush();

        return true;
    }

    public function remove(EmailAddress $email): bool
    {
        $entity = $this->em->find(AllowedEmailEntity::class, $email->value);

        if (null === $entity) {
            return false;
        }

        $this->em->remove($entity);
        $this->em->flush();
        // « Rester connecté » : ses jetons persistants disparaissent avec l'accès
        // (sinon une adresse rajoutée plus tard retrouverait d'anciens cookies).
        $this->em->getConnection()->executeStatement('DELETE FROM rememberme_token WHERE username = ?', [$email->value]);

        return true;
    }

    public function contains(EmailAddress $email): bool
    {
        return null !== $this->em->find(AllowedEmailEntity::class, $email->value);
    }

    public function all(): array
    {
        $entities = $this->em->getRepository(AllowedEmailEntity::class)->findBy([], ['email' => 'ASC']);

        return array_map(static fn (AllowedEmailEntity $e) => EmailAddress::fromString($e->email), $entities);
    }

    public function entries(): array
    {
        return array_map(
            static fn (AllowedEmailEntity $e) => new AccessEntry(EmailAddress::fromString($e->email), $e->addedAt, $e->addedBy, $e->lastLoginAt),
            $this->em->getRepository(AllowedEmailEntity::class)->findBy([], ['email' => 'ASC']),
        );
    }

    public function grant(EmailAddress $email, \DateTimeImmutable $at, string $by): bool
    {
        if ($this->contains($email)) {
            return false;
        }
        $this->em->persist(new AllowedEmailEntity($email->value, $at, $by));
        $this->em->flush();

        return true;
    }

    public function revoke(EmailAddress $email): bool
    {
        return $this->remove($email);
    }

    public function recordLogin(EmailAddress $email, \DateTimeImmutable $at): void
    {
        $entity = $this->em->find(AllowedEmailEntity::class, $email->value);
        if ($entity !== null) {
            $entity->lastLoginAt = $at;
            $this->em->flush();
        }
    }
}
