"""Builds the help inside the app from the same Markdown as the printed manuals.

    python3 scripts/guide/build_guide.py --client   # first: the topics know their page in the manual
    python3 scripts/guide/build_help.py

Reads both guides (without the server parts) and resources/help/map.json, writes:
  resources/help/en.json, ur.json     pages (screen -> topic), chapters and topics: {id, chapter, title, words, page, href?, can?, html}
  resources/help/pictures/<lang>-<id>.webp   the annotated pictures of each language

map.json is kept by hand: `topics` gives each topic its page, the permission of that page and extra search words (English and
Roman Urdu); `pages` gives each screen (Inertia component) its topic. tests/Feature/Core/HelpTest.php checks both.
"""

from __future__ import annotations

import hashlib
import html
import json
import re

from build_guide import CLIENT, HEAD, LANG, PICS, ROOT, SERVER, legend_items, load, outline, render
from PIL import Image
from urdu_html import bidi_isolate

OUT = ROOT / "resources/help"
WIDTH = 1500


def picture(lang: str, pic: str, legends: dict) -> tuple[int, int, str]:
    out = OUT / "pictures" / f"{lang}-{pic}.webp"
    im = Image.open(PICS[lang] / f"{pic}.png").convert("RGB")
    im.thumbnail((900 if legends[pic].get("mobile") else WIDTH, 2400), Image.Resampling.LANCZOS)
    im.save(out, quality=78, method=6)
    return im.width, im.height, hashlib.sha1(out.read_bytes()).hexdigest()[:8]


def plain_title(title: str) -> str:
    return re.sub(r"^\d+(?:\.\d+)?\.? ", "", title)


def main() -> None:
    config = json.loads((OUT / "map.json").read_text(encoding="utf-8"))
    (OUT / "pictures").mkdir(parents=True, exist_ok=True)
    texts = {lang: SERVER.sub("", t["src"].read_text(encoding="utf-8")) for lang, t in LANG.items()}
    titles = {lang: {i: plain_title(title) for i, _, title in HEAD.findall(text)} for lang, text in texts.items()}
    used = sorted(set(re.findall(r"guide-en/([\w-]+)\.png", texts["en"])))
    for old in (OUT / "pictures").glob("*.webp"):
        if old.stem not in {f"{lang}-{pic}" for lang in texts for pic in used}:
            old.unlink()

    for lang, text in texts.items():
        legends = load(lang)
        sizes = {pic: picture(lang, pic, legends) for pic in used}

        def figure(pic: str, cap: str, _src: str) -> str:
            w, h, v = sizes[pic]
            src, alt = f"/help/picture?id={lang}-{pic}&amp;v={v}", html.escape(cap)
            caption = bidi_isolate(alt) if lang == "ur" else alt
            phone = " phone" if legends[pic].get("mobile") else ""
            return (
                f'<figure class="fig{phone}"><button type="button" data-zoom><img src="{src}" alt="{alt}" width="{w}" height="{h}" loading="lazy" decoding="async"></button>'
                f'<figcaption>{caption}</figcaption><ol class="legend">{legend_items(legends[pic], lang)}</ol></figure>'
            )

        chapters, topics = [], []
        heads = list(HEAD.finditer(text))
        places = outline(CLIENT / f"{LANG[lang]['client']}.pdf", len(heads))
        for k, m in enumerate(heads):
            tid, level = m[1], m[2]
            body = text[m.end() : heads[k + 1].start() if k + 1 < len(heads) else len(text)]
            # "(2.4)" means nothing here: a link shows the name of the topic it opens
            body = re.sub(r"\[[^\]]*\]\(#([\w-]+)\)", lambda r: f"[{titles[lang][r[1]]}](#{r[1]})", body)
            if level == "##":
                chapters.append({"id": tid, "title": titles[lang][tid]})
            if not re.sub(r"</?div[^>]*>", "", body).strip():
                continue  # a chapter without an introduction is only a heading in the list
            extra = config["topics"].get(tid)
            if extra is None:
                raise SystemExit(f"resources/help/map.json: topic {tid} is missing")
            other = titles["ur" if lang == "en" else "en"][tid]
            topics.append(
                {"id": tid, "chapter": chapters[-1]["id"], "title": titles[lang][tid], "words": f"{extra.get('words', '')} {other}".strip(), "page": places[k][0]}
                | {key: extra[key] for key in ("href", "can") if key in extra}
                | {"html": render(body, lang, figure)}
            )
        unknown = set(config["topics"]) - {t["id"] for t in topics}
        if unknown:
            raise SystemExit(f"resources/help/map.json: no such topic in the guide: {sorted(unknown)}")
        out = OUT / f"{lang}.json"
        out.write_text(json.dumps({"pages": config["pages"], "chapters": chapters, "topics": topics}, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
        print(f"wrote {out.relative_to(ROOT)}: {len(topics)} topics, {out.stat().st_size // 1024} KB")
    total = sum(f.stat().st_size for f in (OUT / "pictures").glob("*.webp"))
    print(f"{len(used)} pictures in each language, {total / 1048576:.1f} MB")


if __name__ == "__main__":
    main()
