<?php

namespace App\Maintenance\Infrastructure;

/**
 * État de l'accélération PHP (OPcache) tel que le voit la page Santé.
 *
 * opcache_get_status() peut être désactivée ou restreinte par l'hébergeur
 * (opcache.restrict_api) : elle renvoie alors false même quand OPcache
 * tourne. Dans ce cas, on se rabat sur la configuration (opcache.enable et
 * l'extension chargée), sans les chiffres.
 */
final class OpcacheStatus
{
    /** @return array{enabled: bool, value: string} lu sur le serveur qui répond */
    public static function probe(): array
    {
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;

        return self::describe($status, ini_get('opcache.enable'), extension_loaded('Zend OPcache'));
    }

    /**
     * @param array<string, mixed>|false $status résultat d'opcache_get_status(false)
     * @param string|false               $ini    valeur d'opcache.enable
     *
     * @return array{enabled: bool, value: string}
     */
    public static function describe(array|false $status, string|false $ini, bool $loaded): array
    {
        if (is_array($status)) {
            if (!($status['opcache_enabled'] ?? false)) {
                return ['enabled' => false, 'value' => 'inactif'];
            }
            $parts = ['actif'];
            $used = $status['memory_usage']['used_memory'] ?? null;
            if (is_int($used) || is_float($used)) {
                $parts[] = str_replace('.', ',', sprintf('%.1f Mo utilisés', $used / 1048576));
            }
            $rate = $status['opcache_statistics']['opcache_hit_rate'] ?? null;
            if ((is_int($rate) || is_float($rate)) && ($status['opcache_statistics']['hits'] ?? 0) > 0) {
                $parts[] = sprintf('%d %% de succès', (int) floor($rate));
            }

            return ['enabled' => true, 'value' => implode(' · ', $parts)];
        }

        $on = $loaded && in_array(strtolower(trim((string) $ini)), ['1', 'on', 'true', 'yes'], true);

        return ['enabled' => $on, 'value' => $on ? 'actif (chiffres non communiqués par l’hébergeur)' : 'inactif'];
    }
}
