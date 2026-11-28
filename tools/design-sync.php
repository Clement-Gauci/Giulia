<?php

/*
 * make design : recopie le CSS du design system du dashboard
 * (.claude/design-system/dashboard/{tokens,components}.css) dans
 * assets/styles/admin/, tel quel : toute correction passe par le design
 * system (tools/export.py). Les polices sont auto-hébergées
 * (assets/styles/admin/fonts.css) ; tests/Access/UI/AdminStylesTest vérifie
 * qu'aucune ressource externe n'est chargée.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$from = "$root/.claude/design-system/dashboard";
$to = "$root/assets/styles/admin";
@mkdir($to, 0777, true);

foreach (['tokens.css', 'components.css'] as $file) {
    copy("$from/$file", "$to/$file");
    echo "✔ $file\n";
}
