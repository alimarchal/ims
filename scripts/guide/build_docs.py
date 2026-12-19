"""Builds the print-ready HTML of the Urdu docs (user guide and the two proposals).

    python3 scripts/guide/build_docs.py            # writes the .html files next to the .md files
    node scripts/guide/pdf.mjs                     # then prints them to PDF with Chromium
"""

from __future__ import annotations

import datetime as dt
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from urdu_html import ROOT, md_to_html, page  # noqa: E402

DOCS = [
    ("docs/guides/urdu/user-guide.md", "آئی ایم ایس — صارف گائیڈ", "داخلہ، فیس، کلاسیں، سرٹیفکیٹ اور حسابات: ہر عہدے کے لیے قدم بہ قدم، تصویروں کے ساتھ"),
    ("docs/pitch/proposal-short.md", "آئی ایم ایس — مختصر تجویز", "تعلیمی اداروں کے لیے مکمل انتظامی سافٹ ویئر", "compact"),
    ("docs/pitch/proposal-long.md", "آئی ایم ایس — تفصیلی تجویز", "تعلیمی اداروں کے لیے مکمل انتظامی سافٹ ویئر"),
]

URDU_MONTHS = ["جنوری", "فروری", "مارچ", "اپریل", "مئی", "جون", "جولائی", "اگست", "ستمبر", "اکتوبر", "نومبر", "دسمبر"]


COMPACT_CSS = """
html{font-size:12.6px} body{line-height:1.95} h2{margin:.7em 0 .25em;font-size:1.35rem} p,li{margin:.15em 0}
table{margin:.35em 0 .7em} th,td{padding:.1em .5em}
.cover.compact{min-height:0;padding:5mm 8mm;margin-bottom:3mm;break-after:auto;page-break-after:auto}
.cover.compact h1{font-size:1.9rem} .cover.compact .meta{margin-top:.2em}
"""


def cover(title: str, subtitle: str, compact: bool = False) -> str:
    today = dt.date.today()
    return (
        f'<section class="cover{" compact" if compact else ""}">'
        f"<h1>{title}</h1><p>{subtitle}</p>"
        f'<p class="meta">Institute Management System (IMS) · {URDU_MONTHS[today.month - 1]} <bdi dir="ltr">{today.year}</bdi></p>'
        "</section>"
    )


def main() -> None:
    for rel, title, subtitle, *flags in DOCS:
        compact = "compact" in flags
        src = ROOT / rel
        if not src.exists():
            print(f"skip {rel} (missing)")
            continue
        text = src.read_text(encoding="utf-8")
        text = re.sub(r"^# .*\n", "", text, count=1, flags=re.M)  # the cover carries the title
        html = page(title, md_to_html(text), cover(title, subtitle, compact), COMPACT_CSS if compact else "")
        out = src.with_suffix(".html")
        out.write_text(html, encoding="utf-8")
        print(f"wrote {out.relative_to(ROOT)} ({out.stat().st_size // 1024} KB)")


if __name__ == "__main__":
    main()
