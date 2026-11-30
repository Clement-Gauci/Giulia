#!/usr/bin/env python3
"""Rapport ✔/✖ du tour visuel final.

  python3 tools/verif-finale/rapport.py <dossier du tour> [<dossier de référence>]

Lit tour.json, applique les critères (statut attendu, 0 erreur console, 0 ressource en échec, 0 image cassée, pas de
débordement horizontal, 0 violation axe) et, si une référence est donnée (tour précédent), mesure la part de pixels
changés par page et produit une image de différence. Écrit rapport.md et index.html (captures côte à côte).
"""
import html
import json
import sys
from pathlib import Path

from PIL import Image, ImageChops


def diff(a_path, b_path, d_path):
    a, b = Image.open(a_path).convert("RGB"), Image.open(b_path).convert("RGB")
    h = min(a.height, b.height)
    a, b = a.crop((0, 0, a.width, h)), b.crop((0, 0, b.width, h))
    if a.size != b.size:
        b = b.resize(a.size)
    d = ImageChops.difference(a, b).convert("L").point(lambda v: 255 if v > 24 else 0)
    n = d.histogram()[255]
    over = Image.blend(b, Image.new("RGB", b.size, (255, 0, 160)), 0)
    over.paste((255, 0, 160), mask=d)
    over.save(d_path)
    return 100 * n / (a.size[0] * a.size[1]), d.getbbox()


def main():
    out = Path(sys.argv[1]); ref = Path(sys.argv[2]) if len(sys.argv) > 2 else None
    data = json.loads((out / "tour.json").read_text(encoding="utf-8"))
    lines = [f"# Tour visuel final — {data['base']} — {data['date'][:16].replace('T', ' ')} UTC", ""]
    lines += ["| Page | Largeur | HTTP | Console | Ressources | Images | Débordement | axe | Pixels changés | Verdict |", "|---|---|---|---|---|---|---|---|---|---|"]
    cards, ok_all = [], True
    for r in data["results"]:
        problems = []
        if r.get("error"): problems.append("erreur : " + r["error"])
        if r.get("status") != r["expected"]: problems.append(f"HTTP {r.get('status')} au lieu de {r['expected']}")
        failed = [f for f in r.get("failed", []) if "favicon" not in f]
        console = list(r.get("console", []))
        if r["expected"] == 404 and not failed:  # le navigateur signale le 404 de la page elle-même : attendu
            console = [c for c in console if "status of 404" not in c]
        r["console"] = console
        if console: problems.append(f"{len(console)} erreur(s) console")
        if failed: problems.append(f"{len(failed)} ressource(s) en échec")
        if r.get("broken"): problems.append(f"{len(r['broken'])} image(s) cassée(s)")
        if (r.get("overflow") or 0) > 0: problems.append(f"débordement {r['overflow']} px")
        if r.get("fontErrors"): problems.append("police(s) en échec")
        if r.get("axe"): problems.append("axe : " + ", ".join(r["axe"]))
        pct = ""
        if ref and r.get("png") and (ref / r["png"]).exists():
            p, box = diff(ref / r["png"], out / r["png"], out / ("diff-" + r["png"]))
            pct = f"{p:.2f} %"
            r["diff"] = p
        verdict = "✔" if not problems else "✖"
        ok_all &= not problems
        lines.append(f"| {r['name']} | {r['w']} | {r.get('status')} | {len(r.get('console', []))} | {len(failed)} | {len(r.get('broken', []))} | {r.get('overflow')} | {len(r.get('axe') or [])} | {pct} | {verdict} {'; '.join(problems)} |")
        imgs = f'<img src="{r.get("png")}" alt="">' + (f'<img src="diff-{r["png"]}" alt="différence">' if r.get("diff") is not None else "")
        cards.append(f'<section><h2>{verdict} {html.escape(r["name"])} · {r["w"]} px {html.escape(pct)}</h2><p>{html.escape("; ".join(problems) or "aucun problème")}</p><div class="imgs">{imgs}</div></section>')
    lines += ["", f"**Verdict global : {'✔ conforme' if ok_all else '✖ à corriger'}**"]
    (out / "rapport.md").write_text("\n".join(lines) + "\n", encoding="utf-8")
    (out / "index.html").write_text(
        '<!DOCTYPE html><html lang="fr"><meta charset="utf-8"><title>Tour visuel final</title><style>body{font:14px system-ui;margin:24px}'
        'section{margin:0 0 32px}.imgs{display:flex;gap:12px;align-items:flex-start;overflow-x:auto}.imgs img{max-width:600px;border:1px solid #ddd}</style>'
        + "".join(cards) + "</html>", encoding="utf-8")
    print("\n".join(lines))


if __name__ == "__main__":
    main()
