"""Shrinks the guide screenshots in place: 256-colour palette PNG, no dithering (UI screenshots have few colours,
text stays sharp). Roughly 60 % smaller, so the repository and the printed PDF stay light.

    python3 scripts/guide/compress.py docs/screenshots/guide-en docs/screenshots/guide-ur
"""

import sys
from multiprocessing import Pool
from pathlib import Path

from PIL import Image


def shrink(f: Path) -> int:
    im = Image.open(f)
    if im.mode == "P":
        return 0  # already done
    before = f.stat().st_size
    im.convert("RGB").quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(f, optimize=True)
    return before - f.stat().st_size


if __name__ == "__main__":
    with Pool() as pool:
        print(f"saved {sum(pool.map(shrink, [f for d in sys.argv[1:] for f in sorted(Path(d).glob('*.png'))])) // 1024} KB")
