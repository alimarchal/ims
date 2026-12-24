"""Draws the pictures of the demo institute: a simple logo and flat portraits that show no real person.

    python3 scripts/guide/demo_pictures.py /some/folder      # logo.png, signature.png, male-1.jpg ... female-8.jpg
"""

import random
import sys
from pathlib import Path

from PIL import Image, ImageDraw

OUT = Path(sys.argv[1])
OUT.mkdir(parents=True, exist_ok=True)
S = 3  # drawn larger, then reduced: smooth edges
SKIN = ["#e8b98f", "#d9a27a", "#c68b61", "#f0c8a2"]
HAIR = ["#1f1a17", "#2d211b", "#3b2a20"]
WALL = ["#dbe7f5", "#e6eef0", "#e9e6f3", "#eaf1e4"]
CLOTH = ["#1d4e89", "#3c6e57", "#7a3b4c", "#4b4a6b", "#8a6d3b", "#2f5d73", "#6b4e71", "#455a64"]


def portrait(kind: str, i: int) -> Image.Image:
    rnd = random.Random(f"{kind}{i}")
    im = Image.new("RGB", (450 * S, 600 * S), WALL[i % 4])
    d = ImageDraw.Draw(im)

    def oval(cx, cy, rx, ry, fill, **kw):
        d.ellipse([(cx - rx) * S, (cy - ry) * S, (cx + rx) * S, (cy + ry) * S], fill=fill, **kw)

    skin, hair, cloth = SKIN[i % 4], HAIR[i % 3], CLOTH[i % 8]
    face = 82 + rnd.randint(-4, 6)
    if kind == "female":
        scarf = CLOTH[(i + 3) % 8]
        oval(225, 265, face + 42, 158, scarf)
        d.rounded_rectangle([110 * S, 300 * S, 340 * S, 520 * S], 90 * S, fill=scarf)
    d.rounded_rectangle([60 * S, 450 * S, 390 * S, 760 * S], 110 * S, fill=cloth)
    d.rounded_rectangle([190 * S, 350 * S, 260 * S, 480 * S], 30 * S, fill=skin)
    if kind == "male":
        d.polygon([(178 * S, 452 * S), (225 * S, 520 * S), (272 * S, 452 * S), (225 * S, 470 * S)], fill="#f5f5f5")
        oval(225 - face, 268, 14, 24, skin)
        oval(225 + face, 268, 14, 24, skin)
        oval(225, 205, face + 8, 85, hair)
    else:
        d.polygon([(120 * S, 430 * S), (225 * S, 560 * S), (330 * S, 430 * S), (225 * S, 455 * S)], fill=CLOTH[(i + 3) % 8])
    oval(225, 268, face, 112, skin)
    # hair line
    d.pieslice([(225 - face) * S, 156 * S, (225 + face) * S, 300 * S], 200 + rnd.randint(-6, 6), 340 + rnd.randint(-6, 6), fill=hair)
    for x in (190, 260):
        oval(x, 268, 11, 7, "#ffffff")
        oval(x, 268, 6, 6.5, "#2b1d14")
        d.arc([(x - 19) * S, 238 * S, (x + 19) * S, 262 * S], 200, 340, fill=hair, width=6 * S)
    d.line([(225 * S, 275 * S), (219 * S, 305 * S), (230 * S, 307 * S)], fill="#a8744f", width=3 * S, joint="curve")
    d.arc([197 * S, 305 * S, 253 * S, 342 * S], 25, 155, fill="#a24f45", width=5 * S)
    if kind == "male" and i % 3 == 0:
        d.arc([(225 - face + 6) * S, 200 * S, (225 + face - 6) * S, 380 * S], 20, 160, fill=hair, width=13 * S)
    if i % 4 == 1:
        for x in (190, 260):
            d.ellipse([(x - 25) * S, 250 * S, (x + 25) * S, 290 * S], outline="#333333", width=4 * S)
        d.line([215 * S, 268 * S, 235 * S, 268 * S], fill="#333333", width=4 * S)
    return im.resize((450, 600), Image.Resampling.LANCZOS)


for kind in ("male", "female"):
    for i in range(8):
        portrait(kind, i).save(OUT / f"{kind}-{i + 1}.jpg", quality=88)

def save(im: Image.Image, size: tuple[int, int], name: str) -> None:
    im = im.resize(size, Image.Resampling.LANCZOS)
    white = Image.new("RGBA", size, (255, 255, 255, 0))  # hidden pixels stay white: certificates (PDF/A) print without transparency
    white.paste(im, (0, 0), im)
    white.putalpha(im.getchannel("A"))
    white.save(OUT / name)


# logo: an open book under a rising star, on a shield
im = Image.new("RGBA", (512 * S, 512 * S), (0, 0, 0, 0))
d = ImageDraw.Draw(im)
p = lambda *xy: [(x * S, y * S) for x, y in xy]
d.polygon(p((256, 16), (466, 76), (466, 270), (430, 380), (256, 496), (82, 380), (46, 270), (46, 76)), fill="#12406e")
d.polygon(p((256, 44), (440, 97), (440, 266), (407, 364), (256, 464), (105, 364), (72, 266), (72, 97)), fill="#ffffff")
d.polygon(p((256, 60), (424, 109), (424, 262), (394, 354), (256, 446), (118, 354), (88, 262), (88, 109)), fill="#12406e")
d.polygon(p((256, 268), (140, 236), (140, 340), (256, 376)), fill="#ffffff")
d.polygon(p((256, 268), (372, 236), (372, 340), (256, 376)), fill="#d8e6f4")
d.line(p((256, 268), (256, 376)), fill="#12406e", width=6 * S)
d.polygon(p((256, 106), (272, 158), (326, 158), (282, 190), (299, 242), (256, 210), (213, 242), (230, 190), (186, 158), (240, 158)), fill="#f2b632")
save(im, (512, 512), "logo.png")

# a scribble as signature
im = Image.new("RGBA", (600 * S, 200 * S), (0, 0, 0, 0))
d = ImageDraw.Draw(im)
d.line(p((40, 130), (90, 50), (105, 145), (150, 70), (165, 140), (210, 95), (235, 135), (290, 80), (300, 140), (380, 100), (560, 90)), fill="#1b2a5c", width=7 * S, joint="curve")
d.line(p((60, 165), (480, 150)), fill="#1b2a5c", width=5 * S)
save(im, (600, 200), "signature.png")
