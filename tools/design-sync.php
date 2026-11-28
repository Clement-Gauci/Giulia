<?php

/*
 * make design : recopie le CSS du design system du dashboard
 * (.claude/design-system/dashboard/{tokens,components}.css) dans
 * assets/styles/admin/, sans le réécrire.
 *
 * TEMPORAIRE : l'export actuel de components.css importe Google Fonts, interdit
 * en production ; cette seule ligne d'@import est retirée à la copie (les
 * polices sont auto-hébergées, voir assets/styles/admin/fonts.css). Dès que
 * l'export n'en contient plus, la copie redevient pure.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$from = "$root/.claude/design-system/dashboard";
$to = "$root/assets/styles/admin";
@mkdir($to, 0777, true);

foreach (['tokens.css', 'components.css'] as $file) {
    $css = (string) file_get_contents("$from/$file");
    $stripped = preg_replace('#^@import\s+url\(\s*["\']?https?://[^)]*\)\s*;\s*\R#m', '', $css, -1, $count);
    file_put_contents("$to/$file", $stripped);
    printf("✔ %s%s\n", $file, $count > 0 ? " ($count import de police externe retiré)" : '');
}
