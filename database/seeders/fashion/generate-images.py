#!/usr/bin/env python3
"""Draws the minimal garment and bag illustrations used by FashionCatalogSeeder (demo data only).

    python3 -I generate-images.py OUTPUT_DIR      # writes SVG files; render them with Chromium and convert to JPEG

The images are original flat illustrations drawn by this script: no photographs, logos, text or people.
"""
import sys
from pathlib import Path

W, H = 1200, 900


def mirror(points):
    return [(W - x, y) for x, y in points]


def poly(points, fill, stroke="none", sw=0, extra=""):
    pts = " ".join(f"{x:g},{y:g}" for x, y in points)
    return f'<polygon points="{pts}" fill="{fill}" stroke="{stroke}" stroke-width="{sw}" stroke-linejoin="round" {extra}/>'


def path(d, fill="none", stroke="none", sw=0, extra=""):
    return f'<path d="{d}" fill="{fill}" stroke="{stroke}" stroke-width="{sw}" stroke-linecap="round" stroke-linejoin="round" {extra}/>'


def shade(hexcolor, amount):
    c = hexcolor.lstrip("#")
    r, g, b = (int(c[i:i + 2], 16) for i in (0, 2, 4))
    f = lambda v: max(0, min(255, int(v + amount * (255 - v if amount > 0 else v))))
    return "#%02x%02x%02x" % (f(r), f(g), f(b))


def frame(bg, body, shadow_y=790, shadow_w=330, s=1.3, cy=470):
    """The backdrop, a soft floor shadow and the item, scaled by s around its vertical centre cy."""
    return f'''<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}">
<defs>
<linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{shade(bg, .35)}"/><stop offset="1" stop-color="{shade(bg, -.08)}"/></linearGradient>
<radialGradient id="sh" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#000" stop-opacity=".22"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
</defs>
<rect width="{W}" height="{H}" fill="url(#bg)"/>
<g transform="translate(600 440) scale({s}) translate(-600 -{cy})">
<ellipse cx="600" cy="{shadow_y}" rx="{shadow_w}" ry="34" fill="url(#sh)"/>
{body}
</g>
</svg>'''


def top(color, bg, hem=700, sleeve=650, neck="crew", details="", hood=False, quilt=False, rib=False, trim="none"):
    """A front view of a jacket, coat, sweater or shirt: torso, two sleeves and a neckline."""
    dark, light = shade(color, -.18), shade(color, .14)
    torso = [(470, 255), (545, 228), (655, 228), (730, 255), (748, hem), (452, hem)]
    sleeve_l = [(470, 255), (420, 272), (380, 340), (345, 470), (322, sleeve), (398, sleeve + 16), (430, 505), (466, 410)]
    sleeve_r = mirror(sleeve_l)
    out = []
    out.append(poly(sleeve_l, dark))
    out.append(poly(sleeve_r, dark))
    out.append(poly(torso, color))
    out.append(path(f"M470 255 L452 {hem}", stroke=dark, sw=3, extra='opacity=".35"'))
    # highlights
    out.append(poly([(520, 260), (600, 262), (596, hem - 12), (500, hem - 8)], light, extra='opacity=".18"'))
    if rib:
        for x0, x1, y in ((452, 748, hem), ):
            out.append(f'<rect x="{x0 + 2}" y="{y - 40}" width="{x1 - x0 - 4}" height="44" rx="10" fill="{dark}"/>')
            for x in range(x0 + 16, x1 - 8, 16):
                out.append(path(f"M{x} {y - 36} L{x} {y + 2}", stroke=shade(color, -.3), sw=2, extra='opacity=".55"'))
        for cx in (360, 840):
            out.append(f'<rect x="{cx - 44}" y="{sleeve - 36}" width="88" height="44" rx="10" fill="{dark}" transform="rotate({-8 if cx < 600 else 8} {cx} {sleeve})"/>')
    if quilt:
        for y in range(300, hem - 20, 78):
            out.append(path(f"M{452 + (y - 255) * 0.04:g} {y} Q600 {y + 22} {748 - (y - 255) * 0.04:g} {y}", stroke=shade(color, -.35), sw=5, extra='opacity=".55"'))
            out.append(path(f"M{352 + 0.0 * y:g} {y + 30} L{398 + 0.0 * y:g} {y + 34}", stroke=shade(color, -.35), sw=4, extra='opacity=".4"'))
            out.append(path(f"M{802:g} {y + 34} L{848:g} {y + 30}", stroke=shade(color, -.35), sw=4, extra='opacity=".4"'))
    # neckline
    if neck == "crew":
        out.append(path("M545 228 Q600 292 655 228", fill=shade(color, -.28)))
        out.append(path("M545 228 Q600 292 655 228", stroke=dark, sw=14))
    elif neck == "v":
        out.append(poly([(545, 228), (600, 340), (655, 228)], shade(color, -.3)))
        out.append(path("M545 228 L600 340 L655 228", stroke=dark, sw=12))
    elif neck == "collar":
        out.append(poly([(545, 228), (600, 305), (580, 222)], light, extra='opacity=".95"'))
        out.append(poly([(655, 228), (600, 305), (620, 222)], light, extra='opacity=".95"'))
        out.append(path("M545 228 L600 305 L655 228", stroke=dark, sw=3, extra='opacity=".6"'))
    elif neck == "lapel":
        out.append(poly([(545, 228), (600, 330), (545, 430), (505, 322)], shade(color, -.1), shade(color, -.35), 3))
        out.append(poly([(655, 228), (600, 330), (655, 430), (695, 322)], shade(color, -.1), shade(color, -.35), 3))
        out.append(poly([(545, 228), (600, 300), (655, 228), (630, 215), (570, 215)], dark))
    elif neck == "funnel":
        out.append(f'<rect x="528" y="196" width="144" height="64" rx="26" fill="{dark}"/>')
        out.append(path("M540 232 L660 232", stroke=shade(color, -.4), sw=3, extra='opacity=".5"'))
    if hood:
        out.append(path("M500 250 Q470 140 600 130 Q730 140 700 250 Q600 300 500 250 Z", fill=dark))
        out.append(path("M530 236 Q600 168 670 236 Q600 292 530 236 Z", fill=shade(color, -.42)))
        out.append(path("M555 270 L548 360", stroke="#f3f0e8", sw=5))
        out.append(path("M645 270 L652 360", stroke="#f3f0e8", sw=5))
    out.append(details)
    return "\n".join(out)


def zipper(x=600, y0=300, y1=705, color="#c9a24a"):
    teeth = "".join(path(f"M{x - 5} {y} L{x + 5} {y}", stroke=color, sw=3) for y in range(y0, y1, 12))
    return path(f"M{x} {y0} L{x} {y1}", stroke=shade(color, -.3), sw=5) + teeth


def buttons(xs, ys, color="#e9e3d3", r=11):
    return "".join(f'<circle cx="{x}" cy="{y}" r="{r}" fill="{color}" stroke="{shade(color, -.35)}" stroke-width="2"/><circle cx="{x}" cy="{y}" r="3" fill="{shade(color, -.5)}"/>' for x in xs for y in ys)


def dress(color, bg, pattern=None):
    dark = shade(color, -.18)
    body = poly([(540, 250), (500, 262), (505, 330), (470, 790), (730, 790), (695, 330), (700, 262), (660, 250)], color)
    body += path("M540 250 Q600 330 660 250 L700 262 L695 330 Q600 360 505 330 L500 262 Z", fill=shade(color, -.08))
    body += path("M540 250 Q600 330 660 250", stroke=dark, sw=10)
    body += path("M505 330 Q600 372 695 330", stroke=dark, sw=6, extra='opacity=".6"')
    body += poly([(540, 250), (528, 168), (546, 166), (562, 250)], dark) + poly([(660, 250), (672, 168), (654, 166), (638, 250)], dark)
    body += path("M505 345 Q600 395 695 345 L690 372 Q600 420 510 372 Z", fill=dark, extra='opacity=".25"')
    for i, (x, y) in enumerate([(x, y) for y in range(420, 780, 46) for x in range(520, 690, 44)]):
        if pattern:
            ox = 22 if (y // 46) % 2 else 0
            px = x + ox
            span = 505 - (y - 330) * 0.07, 695 + (y - 330) * 0.07
            if span[0] + 14 < px < span[1] - 14:
                body += f'<circle cx="{px}" cy="{y}" r="6" fill="{pattern}" opacity=".85"/>'
    body += path("M470 790 Q600 810 730 790", stroke=dark, sw=6, extra='opacity=".5"')
    return body


def romper(color, bg):
    dark = shade(color, -.16)
    b = path("M515 300 L545 282 L655 282 L685 300 L708 520 Q712 610 688 650 L626 650 Q612 600 600 590 Q588 600 574 650 L512 650 Q488 610 492 520 Z", fill=color)
    b += poly([(515, 300), (460, 345), (470, 420), (508, 400), (505, 340)], dark) + poly([(685, 300), (740, 345), (730, 420), (692, 400), (695, 340)], dark)
    b += path("M545 280 Q600 340 655 280", fill=shade(color, -.3), extra='opacity=".7"') + path("M545 280 Q600 340 655 280", stroke=dark, sw=12)
    b += buttons([600], [470, 530, 590], "#fff6e2", 9)
    b += path("M600 360 L600 640", stroke=dark, sw=3, extra='opacity=".5"')
    b += path("M574 650 Q580 610 600 590 Q620 610 626 650", stroke=dark, sw=4, extra='opacity=".45"')
    for x, y in [(540, 360), (650, 380), (560, 430), (645, 450), (535, 520), (660, 540), (565, 600), (640, 610)]:
        b += f'<circle cx="{x}" cy="{y}" r="5" fill="#d9a35b" opacity=".75"/>'
    return b


def handbag(color, bg):
    dark, light = shade(color, -.22), shade(color, .16)
    b = path("M470 330 C470 190 730 190 730 330", stroke=dark, sw=26)
    b += path("M470 330 C470 205 730 205 730 330", stroke=shade(color, -.05), sw=14)
    b += poly([(400, 330), (800, 330), (840, 700), (360, 700)], color)
    b += poly([(400, 330), (800, 330), (815, 470), (385, 470)], shade(color, -.1))
    b += path("M385 470 Q600 540 815 470 L810 440 Q600 500 390 440 Z", fill=dark, extra='opacity=".5"')
    b += poly([(430, 345), (520, 345), (500, 690), (385, 690)], light, extra='opacity=".14"')
    b += f'<rect x="570" y="440" width="60" height="56" rx="8" fill="#d6b25e" stroke="#9b7d2c" stroke-width="3"/><circle cx="600" cy="468" r="7" fill="#9b7d2c"/>'
    b += path("M360 700 Q600 730 840 700", stroke=dark, sw=6, extra='opacity=".5"')
    for y in (360, 680):
        b += path(f"M420 {y} L780 {y}", stroke=shade(color, -.35), sw=2, extra='stroke-dasharray="9 8" opacity=".6"')
    return b


def backpack(color, bg):
    dark, light = shade(color, -.2), shade(color, .14)
    b = path("M520 250 C520 150 680 150 680 250", stroke=dark, sw=22)
    b += path("M430 330 Q430 245 600 245 Q770 245 770 330 L800 720 Q600 760 400 720 Z", fill=color)
    b += poly([(470, 470), (730, 470), (742, 690), (458, 690)], dark)
    b += path("M470 470 Q600 510 730 470", fill=shade(color, -.28), extra='opacity=".5"')
    b += f'<rect x="540" y="545" width="120" height="14" rx="7" fill="{shade(color, -.45)}"/>'
    b += path("M430 330 L400 720", stroke=shade(color, -.3), sw=4, extra='opacity=".6"') + path("M770 330 L800 720", stroke=shade(color, -.3), sw=4, extra='opacity=".6"')
    b += path("M470 340 Q600 380 730 340", stroke=dark, sw=5, extra='opacity=".7"')
    b += f'<rect x="548" y="372" width="104" height="64" rx="12" fill="{light}" opacity=".35"/>'
    b += path("M430 400 C360 470 360 620 410 700", stroke=dark, sw=22) + path("M770 400 C840 470 840 620 790 700", stroke=dark, sw=22)
    b += path("M590 252 L610 252", stroke="#d6b25e", sw=10)
    return b


def knit_pattern(color, hem=700):
    d = ""
    for x in (540, 600, 660):
        for y in range(330, hem - 60, 46):
            d += path(f"M{x - 14} {y} q14 -20 28 0 q-14 20 -28 40", stroke=shade(color, -.3), sw=4, extra='opacity=".6"')
    return d


def stripes(color):
    d = ""
    for x in range(480, 735, 36):
        d += path(f"M{x} 262 L{x + 4} 690", stroke=shade(color, -.14), sw=3, extra='opacity=".6"')
    return d


ITEMS = {
    "leather-biker-jacket": lambda: frame("#e4dcd0", top("#4b3023", "#e4dcd0", hem=690, neck="lapel", details=zipper(600, 335, 695) + path("M520 520 L585 500 M680 520 L615 500", stroke="#c9a24a", sw=5) + path("M370 580 L395 590", stroke="#c9a24a", sw=5))),
    "leather-trench-coat": lambda: frame("#dcd9d3", top("#2a2420", "#dcd9d3", hem=800, sleeve=660, neck="lapel", details=buttons([575, 625], [470, 540, 610], "#8a7452", 12) + f'<rect x="452" y="520" width="296" height="34" rx="6" fill="#201a17"/><rect x="580" y="514" width="40" height="46" rx="5" fill="none" stroke="#c9a24a" stroke-width="5"/>' + path("M452 540 L748 540", stroke="#3a312c", sw=2)), shadow_y=855, s=1.1, cy=520),
    "merino-crew-sweater": lambda: frame("#eae6de", top("#7b8fa1", "#eae6de", hem=690, neck="crew", rib=True, details=path("M470 330 L735 330", stroke="none"))),
    "cable-knit-cardigan": lambda: frame("#e6e1d8", top("#cdb99a", "#e6e1d8", hem=700, neck="v", rib=True, details=knit_pattern("#cdb99a") + path("M600 340 L600 660", stroke=shade("#cdb99a", -.25), sw=5) + buttons([600], [380, 450, 520, 590], "#7a5a3a", 11))),
    "down-puffer-jacket": lambda: frame("#dde2e8", top("#233f66", "#dde2e8", hem=680, neck="funnel", quilt=True, details=zipper(600, 262, 668, "#b7c3d4"))),
    "waterproof-rain-parka": lambda: frame("#e2e5dd", top("#c79a36", "#e2e5dd", hem=760, neck="funnel", hood=True, details=zipper(600, 300, 750, "#3d3a33") + path("M470 520 L735 520", stroke=shade("#c79a36", -.3), sw=4) + f'<rect x="480" y="560" width="92" height="86" rx="8" fill="none" stroke="{shade("#c79a36", -.3)}" stroke-width="4"/><rect x="628" y="560" width="92" height="86" rx="8" fill="none" stroke="{shade("#c79a36", -.3)}" stroke-width="4"/>'), shadow_y=830, s=1.15, cy=500),
    "linen-camp-shirt": lambda: frame("#eeebe4", top("#c9d5da", "#eeebe4", hem=720, sleeve=470, neck="collar", details=stripes("#c9d5da") + buttons([600], [350, 420, 490, 560, 630, 700], "#f4efe3", 9) + path("M600 305 L600 720", stroke=shade("#c9d5da", -.25), sw=3, extra='opacity=".7"'))),
    "block-print-cotton-dress": lambda: frame("#eee4d9", dress("#b4523b", "#eee4d9", pattern="#f1d9b4"), shadow_y=790, s=1.1, cy=520),
    "organic-cotton-romper": lambda: frame("#f0ebe1", romper("#f0d7a0", "#f0ebe1"), shadow_y=662, shadow_w=240, s=1.55, cy=470),
    "leather-handbag": lambda: frame("#e8e0d4", handbag("#8a4b2a", "#e8e0d4"), shadow_y=735, s=1.2, cy=450),
    "canvas-backpack": lambda: frame("#e4e2da", backpack("#68795a", "#e4e2da"), shadow_y=745, s=1.15, cy=440),
}

if __name__ == "__main__":
    out = Path(sys.argv[1])
    out.mkdir(parents=True, exist_ok=True)
    for name, build in ITEMS.items():
        (out / f"{name}.svg").write_text(build(), encoding="utf-8")
    print(f"wrote {len(ITEMS)} SVG files to {out}")
