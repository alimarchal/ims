"""Shared helpers: turn the Urdu Markdown docs into print-ready, offline HTML.

- Noto Nastaliq Urdu and Inter are embedded as base64 (no CDN, works offline).
- Every run of Latin text / digits inside Urdu text is wrapped in <bdi dir="ltr"> so English UI terms
  ("Collect fee", "0300-1234567") keep their order inside right-to-left lines.
"""

from __future__ import annotations

import base64
import re
from pathlib import Path

import markdown

ROOT = Path(__file__).resolve().parents[2]
FONTS = ROOT / "node_modules"


def _font(path: str) -> str:
    return base64.b64encode((FONTS / path).read_bytes()).decode()


def font_css() -> str:
    nq = "@fontsource/noto-nastaliq-urdu/files/noto-nastaliq-urdu-{sub}-{w}-normal.woff2"
    rules = []
    for w in (400, 700):
        rules.append(
            "@font-face{font-family:'Nastaliq';font-weight:%d;font-display:block;"
            "src:url(data:font/woff2;base64,%s) format('woff2');unicode-range:U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFF,U+200C-200F,U+060C,U+061B,U+061F,U+06D4;}"
            % (w, _font(nq.format(sub="arabic", w=w)))
        )
    rules.append(
        "@font-face{font-family:'Inter';font-weight:100 900;font-display:block;"
        "src:url(data:font/woff2;base64,%s) format('woff2');}" % _font("@fontsource-variable/inter/files/inter-latin-wght-normal.woff2")
    )
    return "\n".join(rules)


BASE_CSS = r"""
:root{--ink:#0f172a;--muted:#475569;--line:#e2e8f0;--brand:#1d4ed8;--accent:#e11d48;--soft:#f1f5f9}
*{box-sizing:border-box}
html{font-size:15px}
body{margin:0;color:var(--ink);font-family:'Nastaliq','Inter',sans-serif;line-height:2.15;background:#fff}
bdi,code,pre,.ltr{font-family:'Inter',sans-serif;line-height:1.5}
bdi{unicode-bidi:isolate}
main{max-width:190mm;margin:0 auto;padding:10mm 0}
h1,h2,h3,h4{line-height:1.9;margin:1.2em 0 .4em;color:#0b1f4d}
h1{font-size:2rem}
h2{font-size:1.5rem;border-bottom:3px solid var(--brand);padding-bottom:.1em;break-after:avoid;page-break-after:avoid}
h3{font-size:1.18rem;break-after:avoid;page-break-after:avoid}
p,li{font-size:1rem}
ul,ol{padding-inline-start:1.6em}
a{color:var(--brand);text-decoration:none}
img{max-width:100%;height:auto;display:block;margin:.4em auto 1em;border:1px solid var(--line);border-radius:6px;break-inside:avoid;page-break-inside:avoid}
table{width:100%;border-collapse:collapse;margin:.6em 0 1.2em;break-inside:avoid;page-break-inside:avoid}
th,td{border:1px solid var(--line);padding:.25em .6em;vertical-align:top;text-align:start}
th{background:var(--soft)}
td img{margin:0 auto;max-height:118mm;width:auto}
blockquote{margin:.8em 0;padding:.3em 1em;background:#eff6ff;border-inline-start:4px solid var(--brand);border-radius:4px}
pre{direction:ltr;text-align:left;background:#0f172a;color:#e2e8f0;padding:.8em 1em;border-radius:6px;overflow:auto;font-size:.78rem;white-space:pre-wrap;break-inside:avoid}
code{direction:ltr;unicode-bidi:isolate;background:var(--soft);padding:0 .3em;border-radius:3px;font-size:.85em}
pre code{background:none;padding:0;font-size:1em}
hr{border:0;border-top:1px solid var(--line);margin:1.5em 0}
strong{color:#0b1f4d}
.cover{min-height:250mm;display:flex;flex-direction:column;justify-content:center;gap:.6em;padding:0 8mm;break-after:page;page-break-after:always;
  background:linear-gradient(135deg,#1d4ed8 0%,#4f46e5 60%,#7c3aed 100%);color:#fff;border-radius:10px}
.cover h1{color:#fff;font-size:2.6rem;margin:0}
.cover p{font-size:1.2rem;margin:0;opacity:.95}
.cover .meta{margin-top:2em;font-size:.95rem;opacity:.85}
@page{size:A4;margin:14mm 14mm 16mm}
@media print{main{padding:0;max-width:none} a{color:inherit} .cover{min-height:262mm}}
@media screen{body{background:#f8fafc} main{background:#fff;padding:12mm 14mm;box-shadow:0 1px 6px rgba(0,0,0,.08);margin:6mm auto}}
"""

LATIN = re.compile(r"[A-Za-z0-9][A-Za-z0-9 .,:;/&()'\"+\-–⇄→×@#%_=*?!]*[A-Za-z0-9)%?!]|[A-Za-z0-9]")
SKIP = {"pre", "code", "script", "style", "bdi", "title"}


def _isolate(m: re.Match) -> str:
    """A closing bracket that belongs to the Urdu text around the run, as in `محفوظ کریں (Save)`, stays outside."""
    run, tail = m.group(0), ""
    while run.endswith(")") and run.count(")") > run.count("("):
        run, tail = run[:-1], ")" + tail
    return f'<bdi dir="ltr">{run}</bdi>{tail}'


def bidi_isolate(html: str) -> str:
    """Wrap Latin runs of text nodes (not inside pre/code/script/style) in <bdi dir="ltr">."""
    out, depth = [], 0
    for part in re.split(r"(<[^>]+>)", html):
        if part.startswith("<"):
            m = re.match(r"</?\s*([a-zA-Z0-9]+)", part)
            if m and m.group(1).lower() in SKIP and not part.endswith("/>"):
                depth += -1 if part.startswith("</") else 1
            out.append(part)
        elif depth > 0 or not part.strip():
            out.append(part)
        else:
            out.append(LATIN.sub(_isolate, part))
    return "".join(out)


def md_to_html(text: str) -> str:
    # the GitHub wrappers (<div dir="rtl">, <div dir="ltr">) are only for github.com; the page sets the direction itself
    text = re.sub(r"^\s*</?div[^>]*>\s*$", "", text, flags=re.M)
    html = markdown.markdown(text, extensions=["tables", "fenced_code", "sane_lists", "attr_list"])
    return bidi_isolate(html)


def page(title: str, body: str, cover: str = "", extra_css: str = "") -> str:
    return f"""<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<style>{font_css()}{BASE_CSS}{extra_css}</style>
</head>
<body>
<main>
{cover}
{body}
</main>
</body>
</html>
"""
