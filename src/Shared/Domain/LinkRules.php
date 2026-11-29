<?php
namespace App\Shared\Domain;

/** Contrôle des adresses saisies dans le dashboard : https seulement, domaine attendu le cas échéant. */
final class LinkRules
{
    public const URL_MAX_LENGTH = 500;

    /**
     * @param list<string>|null $hosts domaines permis (sous-domaines compris), null : tout domaine
     *
     * @throws SiteSettingsRejected
     */
    public static function url(string $url, string $label, ?array $hosts, bool $required): string
    {
        $url = trim($url);
        if ($url === '') {
            if ($required) {
                throw new SiteSettingsRejected(sprintf('%s : adresse obligatoire (ou désactivez ce lien).', $label));
            }

            return '';
        }
        if (mb_strlen($url) > self::URL_MAX_LENGTH) {
            throw new SiteSettingsRejected(sprintf('%s : adresse trop longue (%d caractères au plus).', $label, self::URL_MAX_LENGTH));
        }
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host']) || filter_var($url, \FILTER_VALIDATE_URL) === false) {
            throw new SiteSettingsRejected(sprintf('%s : l’adresse doit commencer par https:// (copiez-la depuis la barre d’adresse).', $label));
        }
        if ($hosts !== null) {
            $host = strtolower($parts['host']);
            $allowed = false;
            foreach ($hosts as $expected) {
                if ($host === $expected || str_ends_with($host, '.' . $expected)) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                throw new SiteSettingsRejected(sprintf('%s : l’adresse doit mener à %s.', $label, implode(' ou ', $hosts)));
            }
        }

        return $url;
    }
}
