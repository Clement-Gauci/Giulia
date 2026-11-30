#!/usr/bin/env python3
"""Recette « Actuel responsive » (lecture seule).

  python3 recette.py <base de la branche> <dossier de sortie> [<base de la production>]

1. Capture accueil, carte, fiche Giulia et contact en 375, 768, 1280 et 1440 sur la branche (directions/dir.mjs,
   bandeau cookies masqué, aucune feuille injectée).
2. Compare chaque capture à references/<page>-<largeur>.webp (part de pixels différents).
3. Si une base de production est donnée, compare aussi le 375 de la branche au 375 de la production actuelle
   (0 % attendu, sauf contact : boutons empilés sous 400 px).
Écrit rapport.md dans le dossier de sortie. axe : lancer ensuite directions/axe-dir.mjs avec P=<chemin> et une
feuille vide (« - ») pour chaque page.
"""
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageChops

HERE = Path(__file__).resolve().parent
PAGES = [("accueil", "/"), ("carte", "/nos-pizzas"), ("fiche", "/nos-pizzas/giulia"), ("contact", "/contact")]
WIDTHS = [375, 768, 1280, 1440]


def capture(base, out, suffix, widths):
    for name, path in PAGES:
        subprocess.run(["node", str(HERE / "directions" / "dir.mjs"), base.rstrip("/") + path, str(out), name + suffix, "-",
                        ",".join(map(str, widths))], check=False)


def diff(a, b):
    a, b = a.convert("RGB"), b.convert("RGB")
    if b.width != a.width:
        b = b.resize((a.width, round(b.height * a.width / b.width)), Image.LANCZOS)
    h = min(a.height, b.height)
    d = ImageChops.difference(a.crop((0, 0, a.width, h)), b.crop((0, 0, b.width, h))).convert("L").point(lambda v: 255 if v > 32 else 0)
    return 100 * d.histogram()[255] / (a.width * h), a.height, b.height


def main():
    base, out = sys.argv[1], Path(sys.argv[2]); prod = sys.argv[3] if len(sys.argv) > 3 else None
    out.mkdir(parents=True, exist_ok=True)
    capture(base, out, "", WIDTHS)
    if prod:
        capture(prod, out, "-prod", [375])
    lines = ["# Recette « Actuel responsive »", "", f"Branche : {base}", "", "| Page | Largeur | Écart / référence | Hauteurs (réf. / branche) | Écart 375 / production |", "|---|---|---|---|---|"]
    for name, _ in PAGES:
        for w in WIDTHS:
            cap = out / f"{name}-{w}.png"
            ref = HERE / "references" / f"{name}-{w}.webp"
            if not cap.exists():
                lines.append(f"| {name} | {w} | capture manquante | | |"); continue
            p, hr, hc = diff(Image.open(ref), Image.open(cap)) if ref.exists() else (None, 0, 0)
            prod_txt = ""
            if prod and w == 375 and (out / f"{name}-prod-375.png").exists():
                pp, _, _ = diff(Image.open(out / f"{name}-prod-375.png"), Image.open(cap))
                prod_txt = f"{pp:.3f} %"
            lines.append(f"| {name} | {w} | {'' if p is None else f'{p:.2f} %'} | {hr} / {hc // 2} | {prod_txt} |")
    (out / "rapport.md").write_text("\n".join(lines) + "\n", encoding="utf-8")
    print("\n".join(lines))


if __name__ == "__main__":
    main()
