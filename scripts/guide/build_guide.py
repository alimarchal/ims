"""Builds the user guide in English and Urdu: legends into the Markdown, print-ready HTML and A4 PDFs.

    python3 scripts/guide/build_guide.py                 # both languages: legends, .html and .pdf next to the .md
    python3 scripts/guide/build_guide.py --client        # docs/guides/client/IMS-User-Manual-{English,Urdu}.pdf
    python3 scripts/guide/build_guide.py --lang=ur       # one language only
    python3 scripts/guide/build_guide.py --no-pdf        # legends and .html only

One source per language: docs/guides/user-guide-en.md and docs/guides/urdu/user-guide.md. Both have the same topics
(`<a id="..."></a>` before each heading), the same pictures and the same `[n]` call-out numbers; check_mirror() fails
when they drift apart. `<!-- server --> ... <!-- /server -->` marks what only the IT person needs: the client edition
and the help inside the app (build_help.py) leave it out.

Legends come from docs/screenshots/guide-en/legends.json (written by `node scripts/guide/shoot.mjs`); the Urdu
wording of each label is in legends-ur.json.

Each PDF is made in three passes with Chromium (pdf-en.mjs) and pypdf: learn the page of every heading, render again
with the page numbers in the contents, then stamp a running header and footer.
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
from PIL import Image
from pypdf import PdfReader, PdfWriter

sys.path.insert(0, str(Path(__file__).resolve().parent))
from urdu_html import FONTS, ROOT, _font, bidi_isolate  # noqa: E402

PICS = {"en": ROOT / "docs/screenshots/guide-en", "ur": ROOT / "docs/screenshots/guide-ur"}
CLIENT = ROOT / "docs/guides/client"
VERSION = "1.0"
URDU_MONTHS = ["جنوری", "فروری", "مارچ", "اپریل", "مئی", "جون", "جولائی", "اگست", "ستمبر", "اکتوبر", "نومبر", "دسمبر"]

LANG = {
    "en": {
        "src": ROOT / "docs/guides/user-guide-en.md",
        "client": "IMS-User-Manual-English",
        "title": "IMS User Guide",
        "client_title": "IMS User Manual",
        "tagline": "Institute Management System: admissions, fees, classes, certificates, payroll and accounts.",
        "sub": "Step by step for every role, with numbered pictures.",
        "roles": [
            ("Owner / head office", "Branches, staff, fees, reports"),
            ("Branch manager", "Branch admissions, approvals"),
            ("Receptionist", "Admission, enrolment, fees"),
            ("Accountant", "Receipts, expenses, payroll"),
            ("Teacher", "Attendance, marks, payslips"),
            ("Certificate officer", "Certificates, verification"),
        ],
        "version": "Version",
        "edition": "English · A4",
        "contents": "Contents",
        "figure": "Figure",
        "legend": "Legend: ",
        "none": "(no call-outs)",
        "see": "(see) ",
        "system": "Institute Management System",
        "page": "Page {i} of {n}",
    },
    "ur": {
        "src": ROOT / "docs/guides/urdu/user-guide.md",
        "client": "IMS-User-Manual-Urdu",
        "title": "آئی ایم ایس صارف گائیڈ",
        "client_title": "آئی ایم ایس صارف گائیڈ",
        "tagline": "ادارہ چلانے کا مکمل نظام: داخلے، فیس، کلاسیں، سرٹیفکیٹ، تنخواہیں اور حسابات۔",
        "sub": "ہر عہدے کے لیے قدم بہ قدم، نمبر لگی تصویروں کے ساتھ۔",
        "roles": [
            ("مالک / ہیڈ آفس", "برانچیں، عملہ، فیس، رپورٹس"),
            ("برانچ مینیجر", "برانچ کے داخلے، منظوری"),
            ("ریسپشنسٹ", "داخلہ، اندراج، فیس"),
            ("اکاؤنٹنٹ", "رسیدیں، خرچ، تنخواہیں"),
            ("استاد", "حاضری، نمبر، تنخواہ کی پرچی"),
            ("سرٹیفکیٹ آفیسر", "سرٹیفکیٹ اور تصدیق"),
        ],
        "version": "ورژن",
        "edition": "اردو · A4",
        "contents": "فہرست",
        "figure": "تصویر",
        "legend": "نشانات: ",
        "none": "(کوئی نشان نہیں)",
        "see": "(دیکھیں) ",
        "system": "ادارہ چلانے کا مکمل نظام",
        "page": "صفحہ {i} از {n}",
    },
}

IMG = re.compile(
    r"^!\[(?P<cap>[^\]]*)\]\((?P<src>(?:\.\./)+screenshots/guide-(?:en|ur)/(?P<id>[\w-]+)\.png)\)[ \t]*\n"
    r"(?:\n?<!-- legend:[\w-]+ -->\n(?:[^\n<][^\n]*\n)?<!-- /legend -->\n)?",
    re.M,
)
SERVER = re.compile(r"<!-- server -->.*?<!-- /server -->\n?", re.S)
TOC = re.compile(r"<!-- toc -->.*?<!-- /toc -->\n+", re.S)
HEAD = re.compile(r'^<a id="([\w-]+)"></a>\n\n(#{2,3}) (.+)$', re.M)


def load(lang: str) -> dict:
    """The legends of one language: {picture: {mobile, marks: [{n, see, label}]}}."""
    legends = json.loads((PICS["en"] / "legends.json").read_text(encoding="utf-8"))
    if lang == "ur":
        words = json.loads((Path(__file__).parent / "legends-ur.json").read_text(encoding="utf-8"))
        missing = sorted({m["label"] for e in legends.values() for m in e["marks"]} - words.keys())
        if missing:
            raise SystemExit("legends-ur.json has no Urdu for:\n  " + "\n  ".join(missing))
        for e in legends.values():
            for m in e["marks"]:
                m["label"] = words[m["label"]]
    return legends


def refresh_markdown(text: str, legends: dict, t: dict) -> str:
    """Refresh the list of chapters and the legend block under every picture."""

    def sub(m: re.Match) -> str:
        entry = legends.get(m["id"])
        if entry is None:
            raise SystemExit(f"no legend for {m['id']}: shoot it first (ONLY={m['id']} node scripts/guide/shoot.mjs)")
        marks = " · ".join(f"**{k['n']}** {t['see'] if k['see'] else ''}{k['label']}" for k in entry["marks"]) or t["none"]
        return f"![{m['cap']}]({m['src']})\n\n<!-- legend:{m['id']} -->\n{t['legend']}{marks}\n<!-- /legend -->\n"

    text = IMG.sub(sub, TOC.sub("", text))
    chapters = "\n".join(f"- [{title}](#{hid})" for hid, level, title in HEAD.findall(text) if level == "##")
    first = HEAD.search(text).start()
    return f"{text[:first]}<!-- toc -->\n**{t['contents']}**\n\n{chapters}\n<!-- /toc -->\n\n{text[first:]}"


def check_mirror(texts: dict[str, str]) -> None:
    """Both languages must have the same topics in the same order, with the same pictures and call-out numbers."""

    def shape(text: str) -> dict:
        text = SERVER.sub("", text)
        parts = re.split(r'^<a id="([\w-]+)"></a>\n', text, flags=re.M)[1:]
        return {
            i: ([m["id"] for m in IMG.finditer(b)], sorted(re.findall(r"\[(\d+)\](?!\()", b)), len(re.findall(r"^\|", b, re.M)))
            for i, b in zip(parts[::2], parts[1::2])
        }

    en, ur = shape(texts["en"]), shape(texts["ur"])
    if list(en) != list(ur):
        raise SystemExit(f"the guides do not have the same topics: {sorted(set(en) ^ set(ur)) or 'different order'}")
    wrong = [i for i in en if en[i] != ur[i]]
    if wrong:
        raise SystemExit(f"pictures, call-out numbers or table rows differ between English and Urdu in: {wrong}")


def render(md_text: str, lang: str, figure) -> str:
    """Markdown to HTML: pictures through figure(id, caption, src), `[n]` as call-out badges, Latin runs isolated in Urdu."""
    figs: list[str] = []

    def fig(m: re.Match) -> str:
        figs.append(figure(m["id"], m["cap"], m["src"]))
        return f"\n%%FIG{len(figs) - 1}%%\n"

    body = re.sub(r"^\s*</?div[^>]*>\s*$", "", IMG.sub(fig, md_text), flags=re.M)
    body = markdown.markdown(body, extensions=["tables", "fenced_code", "sane_lists"])
    parts = re.split(r"(<pre>.*?</pre>|<code>.*?</code>)", body, flags=re.S)
    body = "".join(p if p.startswith(("<pre>", "<code>")) else re.sub(r"\[(\d{1,2})\]", r'<span class="ref">\1</span>', p) for p in parts)
    if lang == "ur":
        body = bidi_isolate(body)
    return re.sub(r"<p>%%FIG(?:<bdi[^>]*>)?(\d+)(?:</bdi>)?%%</p>|<p>%%<bdi[^>]*>FIG(\d+)(?:%%</bdi>|</bdi>%%)</p>", lambda m: figs[int(m[1] or m[2])], body)


def legend_items(entry: dict, lang: str) -> str:
    items = "".join(
        f'<li><span class="b {"see" if m["see"] else "do"}">{m["n"]}</span><span class="t">{html.escape(m["label"], quote=False)}</span></li>'
        for m in entry["marks"]
    )
    return bidi_isolate(items) if lang == "ur" else items


def font_css() -> str:
    """Static Inter (real fonts in the PDF; the variable font would be printed as Type 3) and Nastaliq for Urdu."""
    import base64

    rules = []
    static = Path(__file__).resolve().parent / "fonts"
    for w, name in ((400, "Regular"), (600, "SemiBold"), (700, "Bold"), (800, "ExtraBold")):
        data = base64.b64encode((static / f"Inter-{name}.ttf").read_bytes()).decode()
        rules.append("@font-face{font-family:'Inter';font-weight:%d;src:url(data:font/ttf;base64,%s) format('truetype');}" % (w, data))
    for w in (400, 700):
        nq = f"@fontsource/noto-nastaliq-urdu/files/noto-nastaliq-urdu-arabic-{w}-normal.woff2"
        if (FONTS / nq).exists():
            rules.append(
                "@font-face{font-family:'Nastaliq';font-weight:%d;ascent-override:205%%;descent-override:45%%;src:url(data:font/woff2;base64,%s) format('woff2');"
                "unicode-range:U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFF,U+200C-200F;}" % (w, _font(nq))
            )
    return "\n".join(rules)


CSS = r"""
:root{--ink:#0f172a;--muted:#475569;--line:#cbd5e1;--brand:#1e3a8a;--do:#B91C1C;--see:#1D4ED8;--soft:#f1f5f9}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
html{font-size:10.4pt}
body{margin:0;color:var(--ink);font-family:'Inter','Nastaliq',sans-serif;line-height:1.55;background:#fff}
main{max-width:178mm;margin:0 auto}
h1,h2,h3{color:var(--brand);line-height:1.25;break-after:avoid;page-break-after:avoid}
h2{font-size:1.75rem;margin:0 0 .5em;padding-bottom:.2em;border-bottom:.8mm solid var(--brand);break-before:page;page-break-before:always}
h2.nobreak{break-before:auto;page-break-before:auto}
h3{font-size:1.22rem;margin:1.3em 0 .35em}
p,li{margin:.35em 0;orphans:2;widows:2}
ul,ol{padding-inline-start:1.5em}
a{color:var(--see);text-decoration:none}
code{font-family:'JetBrains Mono','DejaVu Sans Mono',monospace;font-size:.86em;background:var(--soft);padding:0 .25em;border-radius:2px;direction:ltr;unicode-bidi:isolate}
pre{background:#f8fafc;border:.3mm solid var(--line);border-left:1.2mm solid var(--brand);padding:2.5mm 3mm;border-radius:1mm;white-space:pre-wrap;word-break:break-all;break-inside:avoid;font-size:.84rem;direction:ltr;text-align:left}
pre code{background:none;padding:0;font-size:1em}
table{width:100%;border-collapse:collapse;margin:.5em 0 1em;font-size:.9rem;break-inside:avoid;page-break-inside:avoid}
table.long{break-inside:auto;page-break-inside:auto}
th,td{border:.25mm solid var(--line);padding:1.1mm 1.8mm;vertical-align:top;text-align:start}
th{background:#e2e8f0;color:var(--brand)}
thead{display:table-header-group}
tr{break-inside:avoid;page-break-inside:avoid}
strong{color:#0b1f4d}
bdi{font-family:'Inter',sans-serif;white-space:nowrap}
.keep{break-inside:avoid;page-break-inside:avoid}
.fig{margin:3mm 0 5mm;break-inside:avoid;page-break-inside:avoid}
.fig img{display:block;max-width:100%;max-height:90mm;width:auto;height:auto;margin:0 auto;border:.3mm solid #64748b;border-radius:1mm}
.fig.mobile img{max-height:100mm}
.fig figcaption{font-size:.84rem;color:var(--muted);margin:1.4mm 0 1mm;text-align:center}
.legend{list-style:none;padding:1.8mm 2.5mm;margin:0;border:.3mm solid var(--line);border-radius:1mm;background:#f8fafc;
  display:grid;grid-template-columns:1fr 1fr;gap:.8mm 5mm;font-size:.86rem}
.legend li{display:flex;align-items:flex-start;gap:2mm;margin:0;line-height:1.35}
.b{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;width:5.2mm;height:5.2mm;font-family:'Inter',sans-serif;font-weight:800;font-size:.8rem;line-height:1}
.b.do{border-radius:50%;background:var(--do);color:#fff;box-shadow:0 0 0 .35mm #fff,0 0 0 .6mm #111}
.b.see{border-radius:1.1mm;background:#fff;color:var(--see);border:.55mm dashed var(--see)}
.ref{display:inline-flex;align-items:center;justify-content:center;min-width:4.3mm;height:4.3mm;padding:0 .6mm;border:.35mm solid #111;border-radius:2.2mm;
  font-family:'Inter',sans-serif;font-size:.72rem;font-weight:800;line-height:1;vertical-align:.12em;margin:0 .3mm}
.sym{font-family:'DejaVu Sans','Apple Symbols',sans-serif}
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
.toc li{margin:0;break-inside:avoid}
.toc .l2{break-after:avoid}
.toc a{color:var(--ink);display:flex;gap:2mm;align-items:baseline}
.toc a .dots{flex:1;border-bottom:.3mm dotted #94a3b8;transform:translateY(-.8mm)}
.toc a .pg{min-width:7mm;text-align:end;font-family:'Inter',sans-serif;font-variant-numeric:tabular-nums}
.toc .l2>a{font-weight:700;color:var(--brand);margin-top:2mm;font-size:1.02rem}
.toc .l3>a{padding-inline-start:6mm;font-size:.9rem;color:#334155}
@page{size:A4;margin:19mm 16mm 17mm}
@media screen{body{background:#e2e8f0} main{background:#fff;padding:14mm 16mm;margin:6mm auto;max-width:210mm;box-shadow:0 1px 6px rgba(0,0,0,.12)}
  h2{break-before:auto;margin-top:1.8em}}
"""

# Nastaliq hangs far below and above its line: everything needs more room, and never a tight heading.
URDU_CSS = r"""
html{font-size:10.6pt}
body{font-family:'Nastaliq','Inter',sans-serif;line-height:2.5}
h1,h2,h3{line-height:2.1}
h2{font-size:1.6rem;padding-bottom:.35em;margin-bottom:.6em}
h3{font-size:1.16rem;margin-bottom:.15em}
/* tall words (ascent-override above) must stay inside their line box: ink above the first line of a page would be printed at the foot of the page before it */
h2,h3{padding-top:.75em;margin-top:.15em}
p,li,figcaption{margin:0;padding-top:.45em}
li>p{padding-top:0}
bdi,code{line-height:1.2;font-size:.93em}
bdi code{font-size:1em}
table{font-size:.86rem}
th,td{padding:1.3mm 1.8mm .7mm;line-height:2.15}
.fig figcaption{line-height:2.2;margin:.6mm 0 1.2mm}
.legend{gap:.4mm 5mm;padding:1.6mm 2.5mm 1.4mm;font-size:.84rem}
.legend li{line-height:2.1;align-items:baseline}
.cover .band{padding:9mm 12mm 11mm}
.cover .band h1{font-size:2.6rem;line-height:2.1}
.cover .band p{line-height:2.2}
.cover .roles div{line-height:2.1;padding:1.4mm 3mm 1mm}
.toc a{line-height:2.05}
.toc .l2>a{margin-top:.6mm}
"""


def cover_html(t: dict, title: str, lang: str) -> str:
    today = dt.date.today()
    month = f"{URDU_MONTHS[today.month - 1]} {today.year}" if t is LANG["ur"] else f"{today:%B %Y}"
    tiles = "".join(f"<div><b>{a}</b>{b}</div>" for a, b in t["roles"])
    return (
        f'<section class="cover"><div class="band"><h1>{title}</h1><p>{t["tagline"]}</p><p>{t["sub"]}</p></div>'
        f'<img src="{PICS[lang].as_uri()}/cover.png" alt="">'
        f'<div class="roles">{tiles}</div>'
        f'<div class="meta"><span>{t["version"]} {VERSION} · {month}</span><span>{t["edition"]}</span></div></section>'
    )


def build_html(md_text: str, lang: str, legends: dict, title: str, pages: list[int] | None) -> tuple[str, list[tuple[int, str, str]]]:
    t = LANG[lang]
    md_text = md_text[HEAD.search(md_text).start():]  # the cover replaces the title block
    heads = [(len(m[2]), m[3], m[1]) for m in HEAD.finditer(md_text)]
    md_text = HEAD.sub(r"\2 \3", md_text)
    count = 0

    def figure(pic: str, cap: str, src: str) -> str:
        nonlocal count
        count += 1
        label = f"<b>{t['figure']} {count}.</b> {html.escape(cap)}"
        return (
            f'<figure class="fig{" mobile" if legends[pic].get("mobile") else ""}"><img src="{src}" alt="{html.escape(cap)}">'
            f"<figcaption>{bidi_isolate(label) if lang == 'ur' else label}</figcaption>"
            f'<ol class="legend">{legend_items(legends[pic], lang)}</ol></figure>'
        )

    body = render(md_text, lang, figure)
    queue = iter(heads)

    def head(m: re.Match) -> str:
        level, _, hid = next(queue)
        assert level == int(m[1]), f"heading without an id before {hid}"
        return f'<h{level} id="{hid}"{" class=nobreak" if hid == heads[0][2] else ""}>{m[2]}</h{level}>'

    body = re.sub(r"<h([23])>(.*?)</h\1>", head, body)
    body = re.sub(r"<table>(.*?)</table>", lambda m: m[0].replace("<table>", '<table class="long">') if m[1].count("<tr>") > 14 else m[0], body, flags=re.S)

    # keep a heading (or a bold step title) with what follows; a short intro line also stays with its figure
    block = r'(?:<figure.*?</figure>|<p>(?:(?!</p>).)*</p>|<ol>(?:(?!</ol>).)*</ol>|<ul>(?:(?!</ul>).)*</ul>|<table>(?:(?!</table>).)*</table>)'
    short = r"<p>(?:(?!</p>).){0,420}</p>"
    keep = r'<div class="keep">\1</div>'
    body = re.sub(rf"(<h3[^>]*>(?:(?!</h3>).)*</h3>\s*(?:{short}\s*(?=<(?:figure|ol|ul|table)))?{block})", keep, body, flags=re.S)
    body = re.sub(rf"(?<!</h3>\n)(<p><strong>(?:(?!</p>).)*</strong>[:：]?</p>\s*(?:{short}\s*(?=<figure))?{block})", keep, body, flags=re.S)
    body = re.sub(rf'(?<!<div class="keep">)(?<!</h3>\n)({short}\s*<figure.*?</figure>)', keep, body, flags=re.S)
    # ⇄ is in neither font; without a hint Chromium takes it from the colour-emoji font (a Type 3 font in the PDF)
    body = "".join(x if x.startswith("<") else x.replace("⇄", '<span class="sym">⇄</span>') for x in re.split(r"(<[^>]+>)", body))

    toc = "".join(
        f'<li class="l{level}"><a href="#{hid}"><span>{html.escape(text)}</span><span class="dots"></span><span class="pg">{pages[i] if pages else "00"}</span></a></li>'
        for i, (level, text, hid) in enumerate(heads)
    )
    css = font_css() + CSS + (URDU_CSS if lang == "ur" else "")
    doc = (
        f'<!DOCTYPE html>\n<html lang="{lang}" dir="{"rtl" if lang == "ur" else "ltr"}">\n<head>\n<meta charset="utf-8">\n'
        f'<meta name="viewport" content="width=device-width, initial-scale=1">\n<title>{title}</title>\n<style>{css}</style>\n</head>\n<body>\n<main>\n'
        f'{cover_html(t, title, lang)}\n<section class="toc"><h2 id="contents" class="nobreak">{t["contents"]}</h2><ol>{toc}</ol></section>\n{body}\n</main>\n</body>\n</html>\n'
    )
    return doc, heads


def node(*args: str) -> None:
    subprocess.run(["node", str(ROOT / "scripts/guide/pdf-en.mjs"), *args], check=True, cwd=ROOT)


def outline(pdf: Path, count: int) -> list[tuple[int, float]]:
    """(page, distance from the bottom in points) of every heading: the outline is the cover, the contents, then ours."""
    r = PdfReader(str(pdf))
    out: list[tuple[int, float]] = []

    def walk(items):
        for it in items:
            if isinstance(it, list):
                walk(it)
            else:
                out.append((r.get_destination_page_number(it) + 1, float(it.top or 0)))

    walk(r.outline)
    if len(out) != count + 2:
        raise SystemExit(f"{pdf.name}: {len(out)} outline entries for {count} headings")
    return out[2:]


OVERLAY_CSS = r"""
*{margin:0;padding:0;box-sizing:border-box}
@page{size:A4;margin:0}
body{font-family:'Inter','Nastaliq',sans-serif;color:#334155;line-height:1.3}
.p{width:210mm;height:297mm;position:relative;break-after:page;page-break-after:always;overflow:hidden}
.h,.f{position:absolute;left:16mm;right:16mm;display:flex;justify-content:space-between;align-items:flex-end;font-size:8.2pt}
.h{bottom:283mm;border-bottom:.3mm solid #94a3b8;padding-bottom:1.2mm}
.h b{color:#1e3a8a}
.f{top:284mm;border-top:.3mm solid #94a3b8;padding-top:1.2mm}
[dir=rtl]{font-family:'Nastaliq','Inter',sans-serif;line-height:2}
[dir=rtl] .h{padding-bottom:.4mm}
[dir=rtl] .f{padding-top:.9mm}
"""


def stamp(pdf: Path, out: Path, lang: str, title: str, chapters: list[tuple[int, str]]) -> int:
    t = LANG[lang]
    reader = PdfReader(str(pdf))
    total = len(reader.pages)
    pages = ['<div class="p"></div>']
    for i in range(2, total + 1):
        chap = next((c for p, c in reversed(chapters) if p <= i), t["contents"])
        row = (
            f'<div class="h"><b>{title}</b><span>{html.escape(chap)}</span></div>'
            f'<div class="f"><span>{t["system"]} · {t["version"]} {VERSION}</span><span>{t["page"].format(i=i, n=total)}</span></div>'
        )
        pages.append(f'<div class="p">{bidi_isolate(row) if lang == "ur" else row}</div>')
    with tempfile.TemporaryDirectory() as tmp:
        ov_html, ov_pdf = Path(tmp) / "overlay.html", Path(tmp) / "overlay.pdf"
        ov_html.write_text(
            f"<!DOCTYPE html><html dir='{'rtl' if lang == 'ur' else 'ltr'}'><head><meta charset='utf-8'><style>{font_css()}{OVERLAY_CSS}</style></head><body>{''.join(pages)}</body></html>",
            encoding="utf-8",
        )
        node(str(ov_html), str(ov_pdf), "--bare")
        overlay = PdfReader(str(ov_pdf))
        writer = PdfWriter(clone_from=reader)
        for i, page in enumerate(writer.pages):
            if i > 0:
                page.merge_page(overlay.pages[i])
                page.compress_content_streams()  # merge_page leaves the page's text uncompressed
        writer.add_metadata({"/Title": title, "/Subject": t["system"], "/Author": "IMS"})
        writer.compress_identical_objects(remove_duplicates=True, remove_unreferenced=True)
        with open(out, "wb") as fh:
            writer.write(fh)
    return total


def print_pictures(folder: Path) -> None:
    """JPEG copies at 220 dpi of the printed width: the PDF stays small enough to send, small text stays sharp."""
    for f in [f for d in PICS.values() for f in d.glob("*.png")]:
        out = folder / f.parent.name / f"{f.stem}.jpg"
        out.parent.mkdir(exist_ok=True)
        im = Image.open(f).convert("RGB")
        im.thumbnail((1560, 2200), Image.Resampling.LANCZOS)
        im.save(out, quality=68, optimize=True)


def make_pdf(md_text: str, lang: str, legends: dict, title: str, out: Path, pics: Path) -> None:
    def print_version(pages, pdf: Path):
        doc, heads = build_html(md_text, lang, legends, title, pages)
        doc = re.sub(r'src="[^"]*/(guide-(?:en|ur))/([\w-]+)\.png"', rf'src="{pics.as_uri()}/\1/\2.jpg"', doc)
        tmp = pics / f"{out.stem}.html"
        tmp.write_text(doc, encoding="utf-8")
        node(str(tmp), str(pdf))
        return heads

    first, final = pics / f"{out.stem}-1.pdf", pics / f"{out.stem}-2.pdf"
    heads = print_version(None, first)
    pages = [p for p, _ in outline(first, len(heads))]
    print_version(pages, final)
    places = outline(final, len(heads))
    if [p for p, _ in places] != pages:
        raise SystemExit(f"{out.name}: headings moved after the contents were filled")
    stranded = [h[1] for h, (_, top) in zip(heads, places) if top < 48 + 60]  # 17 mm margin plus room for two lines
    if stranded:
        raise SystemExit(f"{out.name}: headings at the very bottom of a page: {stranded}")
    out.parent.mkdir(parents=True, exist_ok=True)
    total = stamp(final, out, lang, title, [(p, h[1]) for h, p in zip(heads, pages) if h[0] == 2])
    print(f"wrote {out.relative_to(ROOT)} ({total} pages, {out.stat().st_size // 1024} KB)")


def main() -> None:
    only = next((a[7:] for a in sys.argv if a.startswith("--lang=")), None)
    texts = {}
    for lang, t in LANG.items():
        texts[lang] = refresh_markdown(t["src"].read_text(encoding="utf-8"), load(lang), t)
        t["src"].write_text(texts[lang], encoding="utf-8")
    check_mirror(texts)

    with tempfile.TemporaryDirectory() as tmp:
        pics = Path(tmp).resolve()
        if "--no-pdf" not in sys.argv:
            print_pictures(pics)
        for lang, t in LANG.items():
            if only not in (None, lang):
                continue
            legends = load(lang)
            if "--client" in sys.argv:
                make_pdf(SERVER.sub("", texts[lang]), lang, legends, t["client_title"], CLIENT / f"{t['client']}.pdf", pics)
                continue
            doc, _ = build_html(texts[lang], lang, legends, t["title"], None)
            doc = doc.replace((ROOT / "docs/screenshots").as_uri(), "../../screenshots" if lang == "ur" else "../screenshots").replace('<span class="pg">00</span>', "")
            t["src"].with_suffix(".html").write_text(doc, encoding="utf-8")
            if "--no-pdf" not in sys.argv:
                make_pdf(texts[lang], lang, legends, t["title"], t["src"].with_suffix(".pdf"), pics)


if __name__ == "__main__":
    main()
