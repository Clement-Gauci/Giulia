# ACC-01 Connexion v2 — specs et checklist d'acceptation

**Statut : Validé v2 le 28/11/2026** (Clément). Remplace la v1 (`ACC-01-connexion-v1.html`, en production).
Référence visuelle : canevas « Dashboard · Accès », page « ACC-01 Connexion v2 »
(https://claude.ai/artifact/MY4nhKcUfrw5bqLfW3eyB2#page-acc01v2). Planche statique : `ACC-01-connexion-v2.html`.
Choix retenus : 1A dégradé maillé atténué (ordinateur), 2B formulaire nu sur mobile, 3A mot-signe au-dessus
de la carte, 6A sans pastille d'étape. Le fonctionnement et les règles de la v1 sont **inchangés**.

## À livrer

- Copier `../tokens.css` et `../components.css` dans `assets/styles/` (importés par l'entrée `admin`).
  Ne pas réécrire le CSS : toute correction passe par le design system puis `tools/export.py`.
- Gabarit `/admin/connexion` en classes `ui-*` uniquement (aucune classe `gd-*` sur cet écran).
  Composants Twig suggérés dans `templates/admin/ui/` : bouton, champ, case à cocher, alerte.
- Retirer de `admin.css` les règles `gd-*` propres à la connexion quand plus rien ne les utilise
  (l'accueil v1 garde les siennes jusqu'à ACC-02 v2).

## Structure

```
.ui-viewport? (inutile en production)
div.ui.ui-auth.ui-auth--fond-maille           fond blanc < 640px ; ui-canvas + dégradé ≥ 640px
├── div.ui-auth-bg                            décor, aria-hidden
├── div.ui-auth-stack                         400px max, centré
│   ├── a.ui-auth-brand → /                   mot-signe 18px de haut + pastille « Admin »
│   ├── div.ui-card                           nue < 640px ; bordure, ombre lg, padding 32px ≥ 640px
│   │   ├── div.ui-card-header > h1.ui-card-title + p.ui-card-desc
│   │   ├── [alerte d'état]
│   │   └── form.ui-form (POST, CSRF)
│   ├── p.ui-auth-note                        note de l'état courant
│   └── a.ui-btn.ui-btn--link → /             « ← Retour au site » (absent en C1)
└── p.ui-auth-foot                            « Giulia · Pizzeria napolitaine · Gorges »
```

Seuil unique : **640px** (`@media (min-width: 640px)`, déjà écrit dans `components.css`).
En dessous : formulaire nu sur fond blanc, champs 44px et texte 16px (pas de zoom iOS).
Au-dessus : carte sur `ui-canvas`, dégradé maillé atténué, champs 40px et texte 14px, touche « ↵ » visible.

## États et textes exacts

Titre / description de la carte :
- A* : « Connexion » / « Saisissez votre adresse e-mail pour recevoir un code de connexion. »
- B1, B1c, B2, B3, B3d : « Vérifiez vos e-mails » / « Si **{adresse}** est autorisée, un code à 6 chiffres vient d’y être envoyé. »
- B4 : « Code expiré » / « Pour **{adresse}**. »
- C1 : « Connexion suspendue » / « Trop de tentatives incorrectes pour cette adresse ou cet appareil. »

| État | Contenu propre | Bouton principal | Note sous la carte |
|---|---|---|---|
| A1 Adresse | champ « Adresse e-mail » (placeholder `prenom@exemple.fr`) | « Recevoir un code » | Connexion sans mot de passe : un code à 6 chiffres, valable 10 minutes, vous est envoyé par e-mail. |
| A1c Envoi en cours | champ en lecture seule | occupé : icône + « Envoi du code… », `aria-busy="true"` | idem A1 |
| A2 Adresse invalide | champ `aria-invalid`, erreur « Adresse incomplète, par exemple prenom@exemple.fr. » | « Recevoir un code » | idem A1 |
| A3 Trop de demandes | alerte avertissement « **Trop de demandes depuis cet appareil.** Patientez quelques minutes avant de demander un nouveau code. » | désactivé « Réessayer à HH:MM » | idem A1 |
| A4 Après déconnexion | alerte succès « **Vous êtes déconnecté.** Votre session est fermée sur cet appareil. », champ vide | « Recevoir un code » | idem A1 |
| B1 Code envoyé | champ « Code de vérification » ; case « Rester connecté 90 jours » / « Sur cet appareil uniquement. » (décochée) ; liens « Renvoyer le code » · « Changer d’adresse » | « Se connecter » | Le code expire 10 minutes après son envoi. Pensez à regarder dans les courriers indésirables. |
| B1c Vérification | champ et case en lecture seule | occupé : « Vérification… » | idem B1 |
| B2 Code renvoyé | alerte neutre « **Nouveau code envoyé.** Le précédent ne fonctionne plus. » ; « Renvoyer dans 0:45 » (compte à rebours 60 s, chiffres tabulaires) | « Se connecter » | idem B1 |
| B3 Code incorrect | champ `aria-invalid`, erreur « Code incorrect. N essais restants. » (N = 4 à 2) ; au dernier essai (N = 1) : « Code incorrect. Dernier essai avant une suspension de 15 minutes. » (`role="alert"`) | « Se connecter » | Après 5 essais, la connexion est suspendue 15 minutes. |
| B3d Dernier essai | comme B3, erreur « Code incorrect. Dernier essai avant une suspension de 15 minutes. » | « Se connecter » | Après 5 essais, la connexion est suspendue 15 minutes. |
| B4 Code expiré | alerte avertissement « **Ce code n’est plus valable.** Un code expire 10 minutes après son envoi. » ; lien « Changer d’adresse » | « Recevoir un nouveau code » (→ B2) | Un nouveau code annule le précédent. |
| C1 Suspendue | alerte erreur « **Réessayez à HH:MM.** Par sécurité, aucun code ne peut être demandé pendant 15 minutes. » | contour « Retour au site » (→ /) | Besoin d’aide ? Appelez la pizzeria au 02 85 52 87 42. |

Heures au format 24 h, heure de Paris. Apostrophes typographiques (’) dans les textes affichés.

## Règles fonctionnelles (inchangées)

Code à 6 chiffres valable 10 minutes ; 5 essais par code ; suspension de 15 minutes (adresse ou appareil,
sans dire lequel) ; réponse neutre après la demande de code ; « Rester connecté 90 jours » décoché par
défaut ; renvoi possible après 60 s ; pas de mot de passe, pas d'inscription, pas de lien dans l'e-mail.

## Accessibilité

- Un `h1` par écran (le titre de la carte). `lang="fr"`.
- Libellés visibles reliés (`label for`). E-mail : `type="email" autocomplete="email" autocapitalize="none" spellcheck="false"`.
- Code : **un seul champ**, `inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"`.
- Erreurs : `aria-invalid="true"` + `aria-describedby` vers le message ; focus renvoyé au champ en erreur.
- Alertes : `role="status"` (neutre, succès), `role="alert"` (avertissement, erreur). Icônes `aria-hidden`.
- Chargement : bouton `aria-busy="true"`, pas de double soumission. Animation ralentie si `prefers-reduced-motion`.
- Focus : anneau terracotta 2px décalé de 2px sur tous les éléments (`:focus-visible`), jamais supprimé.
- Contrastes : texte ≥ 4,5:1 (secondaire #71717a sur blanc 4,8:1), bordure des champs #8e8e98 3,2:1, focus 3,5:1.
- Cibles tactiles ≥ 44px sur mobile (champs et boutons pleins).

## Checklist d'acceptation (recette visuelle)

Captures du vrai écran à **375px** et **1280px**, comparées à la planche ; écarts classés bloquant ou mineur.

- [ ] Les 12 états (dont B3d, dernier essai) sont atteignables et conformes (textes exacts ci-dessus, aucune variante).
- [ ] Mobile : formulaire nu sur fond blanc, pas de carte ; ordinateur : carte sur fond gris clair et dégradé atténué.
- [ ] Mot-signe et pastille « Admin » au-dessus de la carte, aucune pastille d'étape.
- [ ] Bouton principal en aplat noir, touche « ↵ » visible seulement à partir de 640px.
- [ ] Champs 44px / 16px sur mobile, 40px / 14px sur ordinateur ; code en Geist Mono 24px, espacé.
- [ ] Chargement : « Envoi du code… » et « Vérification… » avec l'icône qui tourne.
- [ ] C1 : un seul « Retour au site » (le bouton contour).
- [ ] Focus clavier visible partout ; parcours complet au clavier (Tab, Entrée).
- [ ] Autoremplissage du code sur iOS et Android.
- [ ] Aucune classe `gd-*` sur la page ; aucune couleur ni valeur hors `tokens.css`.
- [ ] Polices auto-hébergées (Instrument Sans 400/500/600, Geist Mono 500), aucun appel à Google Fonts.
