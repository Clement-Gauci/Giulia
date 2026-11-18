<?php
namespace App\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCode;
use App\Access\Domain\LoginCodeStoreInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Codes rangés dans le cache applicatif, sous une clé dérivée de l'adresse :
 * un code par adresse, tous appareils confondus, sans table à entretenir.
 * Revers assumé : un `cache:clear` (au déploiement) efface les codes en cours.
 */
final readonly class CacheLoginCodeStore implements LoginCodeStoreInterface
{
    public function __construct(private CacheItemPoolInterface $cacheApp) {}

    public function save(LoginCode $code): void
    {
        $item = $this->cacheApp->getItem(self::key($code->email));
        $item->set($code);
        $item->expiresAt($code->expiresAt());
        $this->cacheApp->save($item);
    }

    public function find(EmailAddress $email): ?LoginCode
    {
        $item = $this->cacheApp->getItem(self::key($email));
        $code = $item->isHit() ? $item->get() : null;

        return $code instanceof LoginCode ? $code : null;
    }

    public function remove(EmailAddress $email): void
    {
        $this->cacheApp->deleteItem(self::key($email));
    }

    private static function key(EmailAddress $email): string
    {
        // « @ » est un caractère réservé dans les clés PSR-6.
        return 'access_login_code.'.hash('sha256', $email->value);
    }
}
