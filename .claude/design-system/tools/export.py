#!/usr/bin/env python3
"""Export du design system Giulia vers le miroir local (.claude/design-system/dashboard/).

Source de vérité : les artefacts claude.ai (voir ../README.md). Ce script ne télécharge rien :
on récupère d'abord les fichiers de l'artefact (Artifact « read » avec `paths`) dans un dossier
local, puis on lance l'une des commandes ci-dessous. Tout ce qu'il écrit est GÉNÉRÉ : ne pas
éditer les fichiers de sortie à la main, corriger la source et relancer.

  python3 tools/export.py tokens     <tokens.json> <sortie.css> [--maquette]
      tokens.json (format liste du type Design System) -> variables CSS + classes de styles de texte.
      Par défaut (export du dashboard) : sans les polices du site public. --maquette : tout, pour un canevas.

  python3 tools/export.py components <bundle.css> <sortie.css> [--keep-site]
      bundle.css du design system -> CSS prêt pour le code : @import retirés, section site public (gs-*)
      retirée, @container (min-width: N) réécrit en @media (min-width: N), aides de maquette retirées.
      tokens et components échouent si la sortie contient « http » ou « @import ».

  python3 tools/export.py screen     <config.json>
      Planche statique d'un écran (tous ses états, mobile et ordinateur) à partir d'un composant
      .dc.html du canevas. Voir SCREEN_CONFIG plus bas pour le format.

Uniquement la bibliothèque standard (Python 3.9+).
"""
import html
import json
import re
import sys
from pathlib import Path

HEADER = "/* {title} — généré par .claude/design-system/tools/export.py depuis {src}. Ne pas éditer à la main. */\n"


# ───────────────────────────── tokens ─────────────────────────────

SITE_FAMILIES = ("display", "body")  # polices du site public (Bricolage, DM Sans) : jamais dans l'export du dashboard


def tokens_css(tokens: dict, src: str, dashboard: bool = False) -> str:
    out = [HEADER.format(title=tokens.get("name", "Design system"), src=src)]
    color = tokens.get("color", {})
    themes = color.get("themes") or [{"id": "light"}]
    first = themes[0]["id"]

    def value_for(tok, theme):
        v = tok["value"]
        if isinstance(v, dict):
            v = v.get(theme, v.get(first))
        m = re.fullmatch(r"\{(.+)\}", str(v))
        return f"var(--{m.group(1)})" if m else v

    for i, th in enumerate(themes):
        sel = f':root, [data-theme="{th["id"]}"]' if i == 0 else f'[data-theme="{th["id"]}"]'
        out.append(sel + " {\n")
        for tok in color.get("tokens", []):
            out.append(f"  --{tok['name']}: {value_for(tok, th['id'])};\n")
        out.append("}\n")

    out.append(":root {\n")
    for fam in ("spacing", "radius", "shadow"):
        for tok in tokens.get(fam, {}).get("tokens", []):
            out.append(f"  --{tok['name']}: {tok['value']};\n")
    families = tokens.get("type", {}).get("families", {})
    for name, stack in families.items():
        if dashboard and name in SITE_FAMILIES:
            continue
        out.append(f"  --font-{name}: {stack};\n")
    out.append("}\n")

    for group in tokens.get("type", {}).get("groups", []):
        for st in group.get("styles", []):
            fam = st.get("family", group.get("family"))
            if dashboard and fam in SITE_FAMILIES:
                continue
            decl = [f"font-family: var(--font-{fam})"] if fam else []
            for key, prop in (("fontSize", "font-size"), ("lineHeight", "line-height"),
                              ("fontWeight", "font-weight"), ("letterSpacing", "letter-spacing")):
                if key in st:
                    decl.append(f"{prop}: {st[key]}")
            out.append(f".{st['name']} {{ {'; '.join(decl)}; }}\n")
    return "".join(out)


# ─────────────────────────── components ───────────────────────────

SITE_MARK = "/* ───────────────────────── Site public (gs-*)"


def components_css(bundle: str, src: str, keep_site: bool = False) -> str:
    css = re.sub(r"^@import [^\n]*\n", "", bundle, flags=re.M)  # polices auto-hébergées en prod : aucun @import
    if not keep_site and SITE_MARK in css:
        start = css.index(SITE_MARK)
        nxt = css.find("/* ─────────────────────────", start + len(SITE_MARK))
        css = css[:start] + (css[nxt:] if nxt != -1 else "")
    # Les maquettes réagissent à la largeur de leur cadre ; le code, à celle de l'écran.
    css = re.sub(r"@container\s*\((min|max)-width:", r"@media (\1-width:", css)
    css = re.sub(r"^\.(gd|ui)-viewport \{ container-type: inline-size; \}\n", "", css, flags=re.M)
    # .is-focus ne sert qu'à figer l'état focus dans une maquette.
    css = re.sub(r"^\.ui \.is-focus \{[^}]*\}\n", "", css, flags=re.M)
    css = css.replace(", .ui-input.is-focus", "")
    return HEADER.format(title="Composants du dashboard", src=src) + css.lstrip()


def assert_self_contained(css: str, name: str) -> None:
    """L'export livré au dev ne doit charger aucune ressource externe (polices auto-hébergées uniquement)."""
    def scan(line):  # les images en ligne (url("data:…") avec xmlns http://www.w3.org) ne chargent rien
        return re.sub(r"""url\((["']?)data:[^)]*\1\)""", "", line)
    bad = [(i + 1, line.strip()) for i, line in enumerate(css.splitlines())
           if "@import" in scan(line) or re.search(r"https?:", scan(line))]
    if bad:
        detail = "\n".join(f"  ligne {n} : {txt[:120]}" for n, txt in bad[:10])
        raise SystemExit(f"ÉCHEC {name} : « http » ou « @import » trouvé (le dashboard ne charge aucune ressource externe) :\n{detail}")


# ───────────────────────────── screen ─────────────────────────────

SCREEN_CONFIG = """
{
  "title": "ACC-01 Connexion v2",                // titre de la planche
  "code": "ACC-01", "version": "v2", "status": "Validé v2",
  "component": "src/ConnexionV2.dc.html",   // copie versionnée du composant du canevas (sc-if + {{trous}})
  "tokens_css": "../tokens.css",                  // embarqué dans la planche
  "components_css": "../components.css",          // embarqué, @media (min/max-width) réécrit en @container :
                                                  // chaque cadre réagit à sa propre largeur
  "blobs": {"6ce7f6b0…": "../../assets/giulia-wordmark.png"},  // /_blob/<id> -> fichier local
  "links": {"canvas": "https://claude.ai/artifact/…", "ds": "https://claude.ai/artifact/…"},
  "sizes": [{"name": "Mobile", "width": 390, "height": 844}, {"name": "Ordinateur", "width": 1280, "height": 800}],
  "states": [
    {"id": "A1", "label": "Adresse", "vals": {"isA1": true, "hauteur": "100%", "footNote": "…"},
     "spec": "Texte de spec sous le cadre."}
  ],
  "out": "ACC-01-connexion-v2.html"
}
"""

# Le plus interne d'abord (contenu sans autre <sc-if>) ; render_static boucle jusqu'à stabilité.
SC_IF = re.compile(r'<sc-if value="\{\{\s*([\w.]+)\s*\}\}"[^>]*>((?:(?!<sc-if\b).)*?)</sc-if>', re.S)
HOLE = re.compile(r"\{\{\s*([\w.]+)\s*\}\}")


def render_static(markup: str, vals: dict, blobs: dict) -> str:
    prev = None
    while prev != markup:  # sc-if imbriqués : on boucle jusqu'à stabilité
        prev = markup
        markup = SC_IF.sub(lambda m: m.group(2) if vals.get(m.group(1)) else "", markup)
    markup = re.sub(r'\s(on[A-Z]\w*)="\{\{[^}]*\}\}"', "", markup)  # gestionnaires du prototype
    markup = HOLE.sub(lambda m: html.escape(str(vals.get(m.group(1), "")), quote=True), markup)
    for blob, path in blobs.items():
        markup = markup.replace(f"/_blob/{blob}", path)
    markup = re.sub(r'href="[^"#]*\.dc\.html"', 'href="#"', markup)
    return markup


def screen(cfg_path: str) -> None:
    cfg_file = Path(cfg_path)
    # Commentaires « // … » tolérés en fin de ligne (précédés d'une espace : les URL https:// restent intactes).
    cfg = json.loads(re.sub(r"(^|\s)//[^\n]*", r"\1", cfg_file.read_text(encoding="utf-8")))
    base = cfg_file.parent
    src = (base / cfg["component"]).read_text(encoding="utf-8")
    body = re.search(r"<x-dc>(.*)</x-dc>", src, re.S).group(1)
    body = re.sub(r"<helmet>.*?</helmet>", "", body, flags=re.S).strip()

    frames = []
    for size in cfg["sizes"]:
        cells = []
        for st in cfg["states"]:
            vals = {"hauteur": size["height"], **st.get("vals", {})}
            inner = render_static(body, vals, cfg.get("blobs", {}))
            cells.append(
                f'<figure class="frame">\n<figcaption><b>{html.escape(st["id"])}</b> {html.escape(st["label"])}'
                f' · {size["width"]}×{size["height"]}</figcaption>\n'
                f'<div class="frame-box" style="width:{size["width"]}px;height:{size["height"]}px">{inner}</div>\n'
                f'<p class="spec">{html.escape(st.get("spec", ""))}</p>\n</figure>')
        frames.append(f'<h2>{html.escape(size["name"])}</h2>\n<div class="row">\n' + "\n".join(cells) + "\n</div>")

    links = cfg.get("links", {})
    tokens = (base / cfg["tokens_css"]).read_text(encoding="utf-8")
    if "bundle_css" in cfg:  # bundle du design system, déjà en @container
        bundle = (base / cfg["bundle_css"]).read_text(encoding="utf-8")
    else:  # components.css du miroir : on rétablit les @container de maquette
        bundle = (base / cfg["components_css"]).read_text(encoding="utf-8")
        bundle = re.sub(r"@media \((min|max)-width:", r"@container (\1-width:", bundle)
    bundle = re.sub(r'^@import url\([^)]*\);\n', "", bundle, flags=re.M)
    page = f"""<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{html.escape(cfg["title"])}</title>
<!-- Généré par .claude/design-system/tools/export.py depuis {html.escape(cfg["component"])}. Ne pas éditer à la main.
     Référence visuelle : {html.escape(links.get("canvas", ""))} · design system : {html.escape(links.get("ds", ""))}
     .board, .frame, .spec : présentation uniquement. Le CSS à porter est dans tokens.css et components.css
     (même contenu que le CSS embarqué ici, mais en @media au lieu de @container). -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600&amp;family=Geist+Mono:wght@500&amp;display=swap" rel="stylesheet">
<style>
{tokens}
{bundle}
/* Maquette uniquement : état focus figé sur un cadre. */
.ui .is-focus {{ outline: 2px solid var(--ui-ring); outline-offset: 2px; }}
.ui-input.is-focus {{ border-color: var(--ui-ring); }}
</style>
<style>
  body {{ margin: 0; background: #f4f4f5; font-family: 'Instrument Sans', Arial, sans-serif; color: #09090b; }}
  .board {{ padding: 48px 32px 96px; }}
  .board-head {{ max-width: 880px; margin-bottom: 40px; }}
  .board-head h1 {{ margin: 0 0 8px; font-size: 30px; line-height: 36px; font-weight: 600; letter-spacing: -0.03em; }}
  .board-head p {{ margin: 0; font-size: 14px; line-height: 20px; color: #52525b; }}
  .board-head a {{ color: #a35f2c; }}
  .status {{ display: inline-block; margin-left: 8px; padding: 2px 8px; border-radius: 999px; border: 1px solid #e4e4e7; background: #fff; font-size: 12px; vertical-align: middle; }}
  h2 {{ margin: 48px 0 16px; font-size: 20px; line-height: 28px; font-weight: 600; }}
  .row {{ display: flex; flex-wrap: wrap; gap: 48px; align-items: flex-start; }}
  .frame {{ margin: 0; }}
  .frame figcaption {{ margin-bottom: 8px; font-size: 13px; color: #52525b; }}
  .frame figcaption b {{ color: #09090b; margin-right: 4px; }}
  .frame-box {{ overflow: hidden; border-radius: 12px; background: #fff; box-shadow: 0 0 0 1px rgba(9,9,11,.08), 0 16px 32px -16px rgba(9,9,11,.25); container-type: inline-size; }}
  .frame-box > * {{ height: 100%; }}
  .spec {{ max-width: 390px; margin: 10px 0 0; font-size: 13px; line-height: 20px; color: #52525b; }}
</style>
</head>
<body>
<div class="board">
<div class="board-head">
<h1>{html.escape(cfg["title"])}<span class="status">{html.escape(cfg.get("status", ""))}</span></h1>
<p>{html.escape(cfg.get("intro", ""))} Référence visuelle : <a href="{html.escape(links.get("canvas", "#"))}">canevas</a> · <a href="{html.escape(links.get("ds", "#"))}">design system</a>.</p>
</div>
{chr(10).join(frames)}
</div>
</body>
</html>
"""
    out = base / cfg["out"]
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(page, encoding="utf-8")
    print(f"écrit : {out}")


def main(argv):
    if len(argv) < 2 or argv[1] in ("-h", "--help"):
        print(__doc__)
        return 0
    cmd = argv[1]
    if cmd == "tokens" and len(argv) >= 4:
        src = Path(argv[2])
        css = tokens_css(json.loads(src.read_text(encoding="utf-8")), src.name, dashboard="--maquette" not in argv)
        if "--maquette" not in argv:
            assert_self_contained(css, argv[3])
        Path(argv[3]).write_text(css, encoding="utf-8")
    elif cmd == "components" and len(argv) >= 4:
        src = Path(argv[2])
        css = components_css(src.read_text(encoding="utf-8"), src.name, "--keep-site" in argv)
        assert_self_contained(css, argv[3])
        Path(argv[3]).write_text(css, encoding="utf-8")
    elif cmd == "screen" and len(argv) == 3:
        screen(argv[2])
    else:
        print(__doc__)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
