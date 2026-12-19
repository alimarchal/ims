"""Builds the English user guide: legends into the Markdown, print-ready HTML, and an A4 PDF.

    python3 scripts/guide/build_en.py            # md legends + docs/guides/user-guide-en.html + .pdf
    python3 scripts/guide/build_en.py --no-pdf   # md legends + html only

Source: docs/guides/user-guide-en.md. Every `![caption](../screenshots/guide-en/<id>.png)` gets its legend from
docs/screenshots/guide-en/legends.json (written by `GUIDE=en node scripts/guide/shoot.mjs`), so the numbers in a picture
and in its legend always match. In the text, `[2]` refers to call-out 2 of the picture above.

The PDF is made in three passes with Chromium (scripts/guide/pdf-en.mjs) and pypdf:
1. render once to learn on which page every heading lands (from the PDF outline);
2. render again with those page numbers in the table of contents;
3. stamp a running header (guide title, chapter) and footer (page n of N) on every page except the cover, from an
   overlay rendered by Chromium too, so the fonts match.
"""

from __future__ import annotations

import datetime as dt
import html
import json
import re
import subprocess
import sys
import tempfile
from pathlib import Path

import markdown
from pypdf import PdfReader, PdfWriter

sys.path.insert(0, str(Path(__file__).resolve().parent))
from urdu_html import FONTS, ROOT, _font  # noqa: E402

SRC = ROOT / "docs/guides/user-guide-en.md"
OUT_HTML = SRC.with_suffix(".html")
OUT_PDF = SRC.with_suffix(".pdf")
LEGENDS = ROOT / "docs/screenshots/guide-en/legends.json"
TITLE = "IMS User Guide"
VERSION = "Version 1.0"

# front-matter sections that share a page with the section before them
NO_BREAK = {"Quick start: first day in ten steps", "Keyboard shortcuts"}

IMG = re.compile(r"^!\[(?P<cap>[^\]]*)\]\((?P<src>\.\./screenshots/guide-en/(?P<id>[\w-]+)\.png)\)[ \t]*\n(?:\n?<!-- legend:[\w-]+ -->\n(?:[^\n<][^\n]*\n)?<!-- /legend -->\n)?", re.M)


def font_css() -> str:
    """Static Inter (real fonts in the PDF; the variable font would be printed as Type 3) plus Nastaliq for Urdu words."""
    import base64

    rules = []
    # TrueType outlines (converted from the OFL Inter release): Chromium embeds them as real fonts, not Type 3
    static = Path(__file__).resolve().parent / "fonts"
    for w, name in ((400, "Regular"), (600, "SemiBold"), (700, "Bold"), (800, "ExtraBold")):
        f = static / f"Inter-{name}.ttf"
        if f.exists():
            rules.append("@font-face{font-family:'Inter';font-weight:%d;src:url(data:font/ttf;base64,%s) format('truetype');}" % (w, base64.b64encode(f.read_bytes()).decode()))
    if not rules:  # no static Inter on this machine: the variable font from node_modules
        rules.append("@font-face{font-family:'Inter';font-weight:100 900;src:url(data:font/woff2;base64,%s) format('woff2');}" % _font("@fontsource-variable/inter/files/inter-latin-wght-normal.woff2"))
    nq = "@fontsource/noto-nastaliq-urdu/files/noto-nastaliq-urdu-arabic-400-normal.woff2"
    if (FONTS / nq).exists():
        rules.append("@font-face{font-family:'Nastaliq';src:url(data:font/woff2;base64,%s) format('woff2');unicode-range:U+0600-06FF,U+FB50-FDFF,U+FE70-FEFF;}" % _font(nq))
    return "\n".join(rules)


def legend_md(entry: dict) -> str:
    parts = [f"**{m['n']}** {'(see) ' if m['see'] else ''}{m['label']}" for m in entry["marks"]]
    return "Legend: " + " · ".join(parts) if parts else "Legend: (no call-outs)"


def refresh_markdown(text: str, legends: dict) -> str:
    """Insert or refresh the legend block under every guide-en image."""

    def sub(m: re.Match) -> str:
        entry = legends.get(m["id"])
        if entry is None:
            raise SystemExit(f"no legend for {m['id']}: shoot it first (GUIDE=en ONLY={m['id']} node scripts/guide/shoot.mjs)")
        return f"![{m['cap']}]({m['src']})\n\n<!-- legend:{m['id']} -->\n{legend_md(entry)}\n<!-- /legend -->\n"

    return IMG.sub(sub, text)


def figure_html(n: int, cap: str, src: str, entry: dict) -> str:
    items = "".join(
        f'<li><span class="b {"see" if m["see"] else "do"}">{m["n"]}</span><span class="t">{html.escape(m["label"])}</span></li>'
        for m in entry["marks"]
    )
    cls = "fig mobile" if entry.get("mobile") else "fig"
    return (
        f'<figure class="{cls}"><img src="{src}" alt="{html.escape(cap)}">'
        f'<figcaption><b>Figure {n}.</b> {html.escape(cap)}</figcaption>'
        f'<ol class="legend">{items}</ol></figure>'
    )


def slug(text: str) -> str:
    return re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")


CSS = r"""
:root{--ink:#0f172a;--muted:#475569;--line:#cbd5e1;--brand:#1e3a8a;--do:#B91C1C;--see:#1D4ED8;--soft:#f1f5f9}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
html{font-size:10.4pt}
body{margin:0;color:var(--ink);font-family:'Inter','Nastaliq',sans-serif;line-height:1.5;background:#fff}
main{max-width:178mm;margin:0 auto}
h1,h2,h3,h4{color:var(--brand);line-height:1.25;break-after:avoid;page-break-after:avoid}
h2{font-size:1.75rem;margin:0 0 .5em;padding-bottom:.2em;border-bottom:.8mm solid var(--brand);break-before:page;page-break-before:always}
h2.nobreak{break-before:auto;page-break-before:auto;margin-top:1.4em}
h3{font-size:1.22rem;margin:1.1em 0 .35em}
p,li{margin:.3em 0}
ul,ol{padding-left:1.4em}
a{color:var(--see);text-decoration:none}
code{font-family:'JetBrains Mono','DejaVu Sans Mono',monospace;font-size:.86em;background:var(--soft);padding:0 .25em;border-radius:2px}
pre{background:#f8fafc;border:.3mm solid var(--line);border-left:1.2mm solid var(--brand);padding:2.5mm 3mm;border-radius:1mm;white-space:pre-wrap;word-break:break-all;break-inside:avoid;font-size:.84rem}
pre code{background:none;padding:0;font-size:1em}
table{width:100%;border-collapse:collapse;margin:.5em 0 1em;font-size:.9rem;break-inside:avoid;page-break-inside:avoid}
th,td{border:.25mm solid var(--line);padding:1.1mm 1.8mm;vertical-align:top;text-align:left}
th{background:#e2e8f0;color:var(--brand)}
tr{break-inside:avoid}
hr{display:none}
strong{color:#0b1f4d}
.keep{break-inside:avoid;page-break-inside:avoid}
.fig{margin:2.5mm 0 5mm;break-inside:avoid;page-break-inside:avoid}
.fig img{display:block;max-width:100%;max-height:90mm;width:auto;height:auto;margin:0 auto;border:.3mm solid #64748b;border-radius:1mm}
.fig.mobile img{max-height:100mm}
.fig figcaption{font-size:.84rem;color:var(--muted);margin:1.4mm 0 1mm;text-align:center}
.legend{list-style:none;padding:1.8mm 2.5mm;margin:0;border:.3mm solid var(--line);border-radius:1mm;background:#f8fafc;
  display:grid;grid-template-columns:1fr 1fr;gap:.8mm 5mm;font-size:.86rem}
.legend li{display:flex;align-items:flex-start;gap:2mm;margin:0;line-height:1.35}
.b{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;width:5.2mm;height:5.2mm;font-weight:800;font-size:.8rem;line-height:1}
.b.do{border-radius:50%;background:var(--do);color:#fff;box-shadow:0 0 0 .35mm #fff,0 0 0 .6mm #111}
.b.see{border-radius:1.1mm;background:#fff;color:var(--see);border:.55mm dashed var(--see)}
.ref{display:inline-flex;align-items:center;justify-content:center;min-width:4.3mm;height:4.3mm;padding:0 .6mm;border:.35mm solid #111;border-radius:2.2mm;
  font-size:.72rem;font-weight:800;line-height:1;vertical-align:.12em;margin:0 .3mm}
.sym{font-family:'DejaVu Sans',sans-serif}
/* cover */
.cover{height:257mm;display:flex;flex-direction:column;break-after:page;page-break-after:always}
.cover .band{background:var(--brand);color:#fff;padding:14mm 12mm 10mm;border-radius:2mm}
.cover .band h1{color:#fff;font-size:2.9rem;margin:0 0 2mm}
.cover .band p{margin:0;font-size:1.15rem;opacity:.95}
.cover img{display:block;width:100%;margin:8mm 0 6mm;border:.3mm solid #64748b;border-radius:1.5mm}
.cover .roles{display:grid;grid-template-columns:repeat(3,1fr);gap:2mm;font-size:.95rem}
.cover .roles div{border:.3mm solid var(--line);border-radius:1mm;padding:2mm 3mm}
.cover .roles b{display:block;color:var(--brand)}
.cover .meta{margin-top:auto;display:flex;justify-content:space-between;color:var(--muted);font-size:.9rem;border-top:.3mm solid var(--line);padding-top:2mm}
/* contents */
.toc{break-after:page;page-break-after:always}
.toc h2{break-before:auto}
.toc ol{list-style:none;padding:0;margin:0}
.toc li{margin:0}
.toc a{color:var(--ink);display:flex;gap:2mm;align-items:baseline}
.toc a .dots{flex:1;border-bottom:.3mm dotted #94a3b8;transform:translateY(-.8mm)}
.toc a .pg{min-width:7mm;text-align:right;font-variant-numeric:tabular-nums}
.toc .l2>a{font-weight:700;color:var(--brand);margin-top:2mm;font-size:1.02rem}
.toc .l3>a{padding-left:6mm;font-size:.9rem;color:#334155}
@page{size:A4;margin:19mm 16mm 17mm}
@media screen{body{background:#e2e8f0} main{background:#fff;padding:14mm 16mm;margin:6mm auto;max-width:210mm;box-shadow:0 1px 6px rgba(0,0,0,.12)}
  h2{break-before:auto;margin-top:1.8em}}
"""


def cover_html() -> str:
    today = dt.date.today()
    roles = [
        ("Owner / head office", "Branches, staff, fees, reports"),
        ("Branch manager", "Branch admissions, approvals"),
        ("Receptionist", "Admission, enrolment, fees"),
        ("Accountant", "Receipts, expenses, payroll"),
        ("Teacher", "Attendance, marks, payslips"),
        ("Super admin", "Install, backups, institutes"),
    ]
    tiles = "".join(f"<div><b>{a}</b>{b}</div>" for a, b in roles)
    return (
        '<section class="cover"><div class="band">'
        f"<h1>{TITLE}</h1><p>Institute Management System: admissions, fees, classes, certificates, payroll and accounts.</p>"
        "<p>Step-by-step tasks for every role, with annotated screenshots.</p></div>"
        '<img src="../screenshots/clean/02-dashboard-owner.png" alt="IMS dashboard">'
        f'<div class="roles">{tiles}</div>'
        f'<div class="meta"><span>{VERSION} · {today:%B %Y}</span><span>English · A4 print edition</span></div>'
        "</section>"
    )


def build_html(md_text: str, legends: dict, pages: dict[str, int] | None) -> tuple[str, list[tuple[int, str, str]]]:
    body_md = md_text.split("\n## ", 1)[1]  # drop the title block (the cover replaces it)
    body_md = "## " + body_md

    figs: list[str] = []

    def fig(m: re.Match) -> str:
        figs.append(figure_html(len(figs) + 1, m["cap"], m["src"], legends[m["id"]]))
        return f"\n%%FIG{len(figs) - 1}%%\n"

    body_md = IMG.sub(fig, body_md)
    body = markdown.markdown(body_md, extensions=["tables", "fenced_code", "sane_lists"])
    body = re.sub(r"<p>%%FIG(\d+)%%</p>", lambda m: figs[int(m[1])], body)

    # headings: ids, chapter breaks
    heads: list[tuple[int, str, str]] = []

    def head(m: re.Match) -> str:
        level, inner = int(m[1]), m[2]
        text = re.sub(r"<[^>]+>", "", inner)
        hid = slug(text)
        heads.append((level, text, hid))
        cls = ' class="nobreak"' if level == 2 and (text in NO_BREAK or len(heads) == 1) else ""
        return f'<h{level} id="{hid}"{cls}>{inner}</h{level}>'

    body = re.sub(r"<h([23])>(.*?)</h\1>", head, body)
    # call-out references [n] (not inside code)
    parts = re.split(r"(<pre>.*?</pre>|<code>.*?</code>)", body, flags=re.S)
    body = "".join(p if p.startswith(("<pre>", "<code>")) else re.sub(r"\[(\d{1,2})\]", r'<span class="ref">\1</span>', p) for p in parts)
    # keep a heading (or a bold-only step title) with what follows; a short intro line also stays with its figure
    block = r"(?:<figure.*?</figure>|<p>.*?</p>|<ol>.*?</ol>|<ul>.*?</ul>|<table>.*?</table>|<pre>.*?</pre>)"
    body = re.sub(
        rf"(<h3[^>]*>.*?</h3>\s*(?:<p>[^\n]{{0,240}}?</p>\s*(?=<figure))?{block})",
        r'<div class="keep">\1</div>',
        body,
        flags=re.S,
    )
    body = re.sub(rf"(<p><strong>[^<]*</strong></p>\s*{block})", r'<div class="keep">\1</div>', body, flags=re.S)
    # a short line that introduces a figure ("Fees & Billing → Receipts, open a receipt:") stays with it
    body = re.sub(r'(?<!<div class="keep">)(<p>(?:(?!</p>).){0,200}</p>\s*<figure.*?</figure>)', r'<div class="keep">\1</div>', body, flags=re.S)
    body = re.sub(rf'(<h2 id="[^"]+"( class="nobreak")?>.*?</h2>\s*{block})', r'<div class="keep">\1</div>', body, flags=re.S)

    # ⇄ is not in Inter; without a hint Chromium takes it from the colour-emoji font (a Type 3 font in the PDF)
    body = "".join(t if t.startswith("<") else t.replace("⇄", '<span class="sym">⇄</span>') for t in re.split(r"(<[^>]+>)", body))

    # contents
    items = []
    for level, text, hid in heads:
        pg = pages.get(norm(text), "") if pages else "00"
        items.append(f'<li class="l{level}"><a href="#{hid}"><span>{html.escape(text)}</span><span class="dots"></span><span class="pg">{pg}</span></a></li>')
    toc = f'<section class="toc"><h2 id="contents" class="nobreak">Contents</h2><ol>{"".join(items)}</ol></section>'

    doc = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{TITLE}</title>
<style>{font_css()}{CSS}</style>
</head>
<body>
<main>
{cover_html()}
{toc}
{body}
</main>
</body>
</html>
"""
    return doc, heads


def node(*args: str) -> None:
    subprocess.run(["node", str(ROOT / "scripts/guide/pdf-en.mjs"), *args], check=True, cwd=ROOT)


def norm(title: str) -> str:
    """Outline titles lose the spaces where a heading wrapped, so compare without any whitespace."""
    return re.sub(r"\s+", "", html.unescape(title))


def outline_pages(pdf: Path) -> list[tuple[str, int]]:
    r = PdfReader(str(pdf))
    out: list[tuple[str, int]] = []

    def walk(items):
        for it in items:
            if isinstance(it, list):
                walk(it)
            else:
                out.append((norm(it.title), r.get_destination_page_number(it) + 1))

    walk(r.outline)
    return out


OVERLAY_CSS = r"""
*{margin:0;padding:0;box-sizing:border-box}
@page{size:A4;margin:0}
body{font-family:'Inter',sans-serif;color:#334155}
.p{width:210mm;height:297mm;position:relative;break-after:page;page-break-after:always}
.h{position:absolute;left:16mm;right:16mm;top:9mm;display:flex;justify-content:space-between;font-size:8.2pt;border-bottom:.3mm solid #94a3b8;padding-bottom:1.2mm}
.h b{color:#1e3a8a}
.f{position:absolute;left:16mm;right:16mm;bottom:8mm;display:flex;justify-content:space-between;font-size:8.2pt;border-top:.3mm solid #94a3b8;padding-top:1.2mm}
"""


def stamp(pdf: Path, chapters: list[tuple[int, str]]) -> None:
    reader = PdfReader(str(pdf))
    total = len(reader.pages)
    pages = []
    for i in range(1, total + 1):
        if i == 1:
            pages.append('<div class="p"></div>')
            continue
        chap = "Contents" if i < (chapters[0][0] if chapters else 2) else next((t for p, t in reversed(chapters) if p <= i), "")
        pages.append(
            f'<div class="p"><div class="h"><b>{TITLE}</b><span>{html.escape(chap)}</span></div>'
            f'<div class="f"><span>Institute Management System · {VERSION}</span><span>Page {i} of {total}</span></div></div>'
        )
    with tempfile.TemporaryDirectory() as tmp:
        ov_html = Path(tmp) / "overlay.html"
        ov_pdf = Path(tmp) / "overlay.pdf"
        ov_html.write_text(f"<!DOCTYPE html><html><head><meta charset='utf-8'><style>{font_css()}{OVERLAY_CSS}</style></head><body>{''.join(pages)}</body></html>", encoding="utf-8")
        node(str(ov_html), str(ov_pdf), "--bare")
        overlay = PdfReader(str(ov_pdf))
        writer = PdfWriter(clone_from=reader)
        for i, page in enumerate(writer.pages):
            if i > 0:
                page.merge_page(overlay.pages[i])
                page.compress_content_streams()  # merge_page leaves the page's text uncompressed
        writer.add_metadata({"/Title": TITLE, "/Subject": "Institute Management System user guide", "/Author": "IMS"})
        writer.compress_identical_objects(remove_duplicates=True, remove_unreferenced=True)
        with open(pdf, "wb") as fh:
            writer.write(fh)


def main() -> None:
    legends = json.loads(LEGENDS.read_text(encoding="utf-8"))
    md_text = refresh_markdown(SRC.read_text(encoding="utf-8"), legends)
    SRC.write_text(md_text, encoding="utf-8")
    print(f"legends refreshed in {SRC.relative_to(ROOT)}")

    doc, heads = build_html(md_text, legends, None)
    OUT_HTML.write_text(doc, encoding="utf-8")
    if "--no-pdf" in sys.argv:
        print(f"wrote {OUT_HTML.relative_to(ROOT)}")
        return

    node(str(OUT_HTML), str(OUT_PDF))
    outline = outline_pages(OUT_PDF)
    pages: dict[str, int] = {}
    for title, pg in outline:
        pages.setdefault(title, pg)
    missing = [t for _, t, _ in heads if norm(t) not in pages]
    if missing:
        print("warning: no page found for", missing)
    doc, heads = build_html(md_text, legends, pages)
    OUT_HTML.write_text(doc, encoding="utf-8")
    node(str(OUT_HTML), str(OUT_PDF))
    # second check: the contents did not move anything
    again = dict(outline_pages(OUT_PDF))
    moved = [t for t, p in pages.items() if again.get(t) not in (None, p)]
    if moved:
        print("warning: headings moved after filling the contents:", moved[:5])
    chapters = [(again[norm(t)], t) for lvl, t, _ in heads if lvl == 2]
    stamp(OUT_PDF, sorted(chapters))
    n = len(PdfReader(str(OUT_PDF)).pages)
    print(f"wrote {OUT_HTML.relative_to(ROOT)} and {OUT_PDF.relative_to(ROOT)} ({n} pages, {OUT_PDF.stat().st_size // 1024} KB)")


if __name__ == "__main__":
    main()
