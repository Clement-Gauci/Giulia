# ACC-03 E-mail du code v2 — specs et checklist

**Statut : Validé v2 le 28/11/2026.** Déjà en production (fusion `be12e36`, branche `fix/logo-mail`, giulia-dashboard,
à la demande directe de Clément). Cette planche documente ce choix.

## Problème corrigé

Dans Mail sur iPhone en mode sombre, la bascule `giulia-wordmark` (encre) / `giulia-wordmark-light` (clair) ne se
faisait pas : mot-signe foncé sur fond foncé. La bascule CSS dépend trop des clients (Gmail inverse lui-même, Outlook
utilise `[data-ogsc]`, Apple inverse parfois de son côté).

## Choix (piste b)

- **Une seule image**, sans bascule : `giulia-logo-mail.png`, le mot-signe encre posé sur une **pastille blanche opaque
  arrondie intégrée au PNG**. Elle ne dépend donc pas du fond : identique en clair et en sombre.
- 504 × 168 px (rendu ×3), affichée en **168 × 56 px**, 17 Ko, coins transparents.
- Embarquée en CID : `cid:giulia-logo` (`templates/access/emails/images/giulia-logo-mail.png`, copie dans
  `../../assets/`).
- `<img>` avec `width`/`height` en attributs et en style, `display: block`, `alt="GIULIA"` stylé (Arial gras 22px,
  espacement 3px) pour les clients qui bloquent les images ; classe `gl-text` pour que ce texte passe en clair en
  mode sombre.
- Piste (a) écartée (mot-signe terracotta `#b05e2c`, contraste 4,7:1 sur blanc et 4,0:1 sur `#111113`) : lisible
  partout, mais elle change la couleur de la marque, et Apple ou Gmail peuvent encore la retoucher.

## Aperçus

`ACC-03-email-v2-apercus.html` : le gabarit en client mail, téléphone, mode sombre, puis le logo seul sur blanc,
`#111113` et `#1c1c1f`. Dans un navigateur, le CID ne se résout pas : les cadres de l'e-mail montrent le texte
alternatif ; la dernière rangée montre la vraie image.

## Checklist

- [ ] Logo lisible dans Mail iOS (clair et sombre), Gmail web et appli (clair et sombre), Outlook.
- [ ] Aucune bascule CSS ni seconde image dans le gabarit ; une seule pièce jointe en ligne.
- [ ] Image nette sur écran ×2 et ×3 (rendu 504 × 168).
- [ ] Images bloquées : « GIULIA » lisible, en encre sur fond clair, en clair sur fond sombre.
