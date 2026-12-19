"""Shrinks the guide screenshots in place: 256-colour palette PNG, no dithering (UI screenshots have few colours,
text stays sharp). Roughly 60 % smaller, so the repository and the printed PDF stay light.

    python3 scripts/guide/compress.py docs/screenshots/guide-en docs/screenshots/clean
"""

import sys
from pathlib import Path

from PIL import Image

saved = 0
for folder in sys.argv[1:]:
    for f in sorted(Path(folder).glob("*.png")):
        im = Image.open(f)
        if im.mode == "P":
            continue  # already done
        before = f.stat().st_size
        im.convert("RGB").quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(f, optimize=True)
        saved += before - f.stat().st_size
print(f"saved {saved // 1024} KB")
