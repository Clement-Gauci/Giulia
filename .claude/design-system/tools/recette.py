#!/usr/bin/env python3
"""Recette visuelle d'un écran du dashboard : le vrai écran (en dev) à côté de sa maquette validée.

  python3 tools/recette.py <plan.json> --out <dossier> [--base https://giulia-pizza-gorges.local]
                           [--mode demo|parcours] [--etats A1,B3] [--largeurs 375,1280]
                           [--var email=marco@exemple.fr] [--cookie NOM=valeur] [--chrome google-chrome-stable]

- Le plan (tools/recette/<CODE>.json) liste les états, comment les atteindre (URL de démonstration et/ou
  parcours d'étapes) et la configuration d'écran exportée (dashboard/…/<CODE>-….json) qui sert à rendre
  la maquette de chaque état.
- Pour chaque état et chaque largeur : capture de la maquette, capture du vrai écran (Chrome sans
  interface piloté par tools/recette/capture.mjs, Node 22+), puis carte des différences si Pillow est
  installé (pixels qui diffèrent en rouge sur le vrai écran grisé, et leur pourcentage).
- Sortie : <dossier>/index.html (maquette · réel · différences, avec la colonne « écart » à remplir :
  bloquant ou mineur) et les PNG. Les animations sont figées (prefers-reduced-motion) des deux côtés.

Le pourcentage de pixels différents est un indicateur, pas un verdict : une police qui n'a pas fini de
charger ou une date du jour suffisent à le faire monter. On lit toujours les trois images.
"""
import argparse
import html
import json
import re
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
import export  # noqa: E402

HIDE_DEV_TOOLBAR = "document.querySelectorAll('.sf-toolbar, [id^=sfwdt], .sf-minitoolbar').forEach((e) => e.remove())"
FOCUS_CSS = ".ui .is-focus { outline: 2px solid var(--ui-ring); outline-offset: 2px; }\n.ui-input.is-focus { border-color: var(--ui-ring); }\n"


def maquette_html(screen_cfg: dict, screen_base: Path, vals: dict, width: int, height: int, tmp: Path) -> Path:
    """Rend un état de la maquette en page autonome, à la largeur demandée (CSS en @container)."""
    src = (screen_base / screen_cfg["component"]).read_text(encoding="utf-8")
    body = re.search(r"<x-dc>(.*)</x-dc>", src, re.S).group(1)
    body = re.sub(r"<helmet>.*?</helmet>", "", body, flags=re.S).strip()
    blobs = {k: str((screen_base / v).resolve()) for k, v in screen_cfg.get("blobs", {}).items()}
    inner = export.render_static(body, {**vals, "hauteur": height}, {k: "file://" + v for k, v in blobs.items()})
    tokens = (screen_base / screen_cfg["tokens_css"]).read_text(encoding="utf-8")
    comps = (screen_base / screen_cfg["components_css"]).read_text(encoding="utf-8")
    comps = re.sub(r"@media \((min|max)-width:", r"@container (\1-width:", comps)
    comps = re.sub(r'^@import url\([^)]*\);\n', "", comps, flags=re.M)
    page = f"""<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600&amp;family=Geist+Mono:wght@500&amp;display=swap" rel="stylesheet">
<style>{tokens}\n{comps}\n{FOCUS_CSS}body{{margin:0}}.frame{{width:100%;height:{height}px;overflow:hidden;container-type:inline-size}}.frame>*{{height:100%}}</style>
</head><body><div class="frame">{inner}</div></body></html>"""
    out = tmp / f"maquette-{width}-{abs(hash(json.dumps(vals, sort_keys=True)))}.html"
    out.write_text(page, encoding="utf-8")
    return out


def substitute(obj, variables):
    if isinstance(obj, str):
        return re.sub(r"\{(\w+)\}", lambda m: variables.get(m.group(1), m.group(0)), obj)
    if isinstance(obj, list):
        return [substitute(x, variables) for x in obj]
    if isinstance(obj, dict):
        return {k: substitute(v, variables) for k, v in obj.items()}
    return obj


def absolutize(steps, base_url):
    """Les étapes « goto » relatives (/admin/…) prennent la base de l'environnement."""
    out = []
    for s in steps:
        s = dict(s)
        if isinstance(s.get("goto"), str) and s["goto"].startswith("/"):
            s["goto"] = base_url + s["goto"]
        if "steps" in s:
            s["steps"] = absolutize(s["steps"], base_url)
        out.append(s)
    return out


def diff_png(a: Path, b: Path, out: Path):
    try:
        from PIL import Image, ImageChops
    except ImportError:
        return None
    ia, ib = Image.open(a).convert("RGB"), Image.open(b).convert("RGB")
    if ia.size != ib.size:
        ib = ib.resize(ia.size)
    d = ImageChops.difference(ia, ib).convert("L").point(lambda v: 255 if v > 24 else 0)
    base = ib.convert("L").point(lambda v: 160 + v * 95 // 255).convert("RGB")
    base.paste((220, 38, 38), mask=d)
    base.save(out)
    hist = d.histogram()
    return round(100 * hist[255] / (ia.size[0] * ia.size[1]), 2)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("plan")
    ap.add_argument("--out", required=True)
    ap.add_argument("--base")
    ap.add_argument("--mode", choices=["demo", "parcours"], default="demo")
    ap.add_argument("--etats")
    ap.add_argument("--largeurs", default="375,1280")
    ap.add_argument("--var", action="append", default=[])
    ap.add_argument("--cookie", action="append", default=[])
    ap.add_argument("--chrome", default="google-chrome-stable")
    a = ap.parse_args()

    plan_path = Path(a.plan).resolve()
    plan = json.loads(plan_path.read_text(encoding="utf-8"))
    # Deux sortes de plans : « screen » (maquette rendue depuis sa configuration) ou « reference » par état
    # (image de référence figée, ex. lot 3 : captures des maquettes construites dans les vrais écrans).
    if plan.get("screen"):
        screen_path = (plan_path.parent / plan["screen"]).resolve()
        screen_cfg = json.loads(screen_path.read_text(encoding="utf-8"))
        screen_states = {s["id"]: s for s in screen_cfg["states"]}
    else:
        screen_path, screen_cfg = plan_path, None
        screen_states = {s["id"]: s for s in plan["states"]}
    base_url = (a.base or plan["base_url"]).rstrip("/")
    variables = {**plan.get("variables", {}), **dict(v.split("=", 1) for v in a.var)}
    widths = [int(w) for w in a.largeurs.split(",")]
    wanted = set(a.etats.split(",")) if a.etats else None
    out = Path(a.out).resolve()
    (out / "img").mkdir(parents=True, exist_ok=True)
    host = re.sub(r"^https?://", "", base_url).split("/")[0].split(":")[0]
    cookies = [{"name": c.split("=", 1)[0], "value": c.split("=", 1)[1], "domain": host, "path": "/"} for c in a.cookie]

    jobs, rows = [], []
    with tempfile.TemporaryDirectory() as t:
        tmp = Path(t)
        for st in plan["states"]:
            if wanted and st["id"] not in wanted:
                continue
            sid = st["id"]
            if sid not in screen_states and not st.get("reference"):
                print(f"! {sid} absent de {screen_path.name}, ignoré"); continue
            reach = None
            if a.mode == "demo" and st.get("demo"):
                reach = {"url": base_url + substitute(st["demo"], variables), "steps": substitute(st.get("steps_demo", []), variables)}
            elif st.get("path"):
                reach = {"url": base_url + substitute(st["path"], variables), "steps": substitute(st.get("steps", []), variables)}
            if reach:
                # La barre de débogage Symfony (dev) n'existe pas dans la maquette : on la retire avant la capture.
                reach["steps"] = absolutize(reach["steps"], base_url) + [{"eval": HIDE_DEV_TOOLBAR}]
            for w in widths:
                h = st.get("hauteur", {}).get(str(w)) or (844 if w < 640 else 800)
                m_png, r_png, d_png = out / "img" / f"{sid}-{w}-maquette.png", out / "img" / f"{sid}-{w}-reel.png", out / "img" / f"{sid}-{w}-diff.png"
                if screen_cfg is None or st.get("reference"):
                    ref = st.get("reference", {}).get(str(w))
                    if ref:
                        from PIL import Image  # image de référence : réduite à la taille CSS de la capture réelle
                        im = Image.open(plan_path.parent / ref).convert("RGB")
                        im.resize((w, round(im.height * w / im.width))).save(m_png)
                else:
                    mq = maquette_html(screen_cfg, screen_path.parent, screen_states[sid]["vals"], w, h, tmp)
                    jobs.append({"url": mq.as_uri(), "width": w, "height": h, "out": str(m_png), "settle": 600})
                if reach:
                    jobs.append({"url": reach["url"], "width": w, "height": h, "out": str(r_png), "steps": reach["steps"], "settle": 600})
                rows.append((st, w, m_png, r_png if reach else None, d_png))
        job_file = tmp / "jobs.json"
        job_file.write_text(json.dumps({"chrome": a.chrome, "cookies": cookies, "jobs": jobs}, ensure_ascii=False), encoding="utf-8")
        r = subprocess.run(["node", str(HERE / "recette" / "capture.mjs"), str(job_file)])

    cells = []
    for st, w, m_png, r_png, d_png in rows:
        pct = None
        if r_png and r_png.exists() and m_png.exists():
            pct = diff_png(m_png, r_png, d_png)
        rel = lambda p: "img/" + p.name if p and p.exists() else None  # noqa: E731
        def img(p, alt):
            return f'<img src="{rel(p)}" alt="{html.escape(alt)}" width="{min(w, 420)}">' if rel(p) else f'<div class="miss">{html.escape(alt)} : pas de capture</div>'
        how = html.escape(st.get("how", ""))
        pct_txt = "—" if pct is None else f"{pct} %"
        cells.append(f"""<tr><th scope="row"><b>{html.escape(st['id'])}</b> {html.escape(st.get('label', ''))}<br><span>{w}px</span><p>{how}</p></th>
<td>{img(m_png, 'Maquette')}</td><td>{img(r_png, 'Écran réel')}</td><td>{img(d_png if pct is not None else None, 'Différences')}<p class="pct">{pct_txt} de pixels différents</p></td>
<td><select aria-label="Écart {html.escape(st['id'])} {w}"><option>—</option><option>Conforme</option><option>Mineur</option><option>Bloquant</option></select><textarea aria-label="Note" rows="4"></textarea></td></tr>""")
    report = f"""<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Recette {html.escape(plan['code'])}</title>
<style>body{{margin:0;padding:32px;font:14px/20px system-ui,sans-serif;color:#09090b;background:#fafafa}}h1{{font-size:24px;margin:0 0 4px}}
table{{border-collapse:collapse;background:#fff}}th,td{{border:1px solid #e4e4e7;padding:12px;vertical-align:top;text-align:left}}th{{width:220px;font-weight:400}}th span,th p,.pct{{color:#52525b;margin:4px 0 0}}
img{{display:block;height:auto;border:1px solid #e4e4e7}}.miss{{width:200px;padding:24px;color:#b42318;background:#fef3f2}}select,textarea{{display:block;width:180px;margin-bottom:8px;font:inherit}}</style></head><body>
<h1>Recette visuelle · {html.escape(plan['code'])} {html.escape(plan.get('title', ''))}</h1>
<p>Base : {html.escape(base_url)} · mode {a.mode} · maquette : {html.escape(screen_path.name)}. Rouge = pixels qui diffèrent de plus de 24 niveaux. Classez chaque écart : conforme, mineur ou bloquant.</p>
<table><thead><tr><th>État</th><th>Maquette</th><th>Réel</th><th>Différences</th><th>Écart</th></tr></thead><tbody>{''.join(cells)}</tbody></table></body></html>"""
    (out / "index.html").write_text(report, encoding="utf-8")
    print(f"rapport : {out / 'index.html'}")
    return r.returncode


if __name__ == "__main__":
    sys.exit(main())
