#!/usr/bin/env python3
"""Draws the five category cover scenes on the home page (demo art only), from the garment drawings in generate-images.py.

    python3 -I generate-categories.py OUTPUT_DIR      # writes SVG files; render with Chromium, convert to WebP

Each scene is original artwork drawn by this script: two or three pieces on a lit backdrop with a floor reflection and
film grain. No photographs, logos, text or people.
"""
import importlib.util
import sys
from pathlib import Path

here = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location("gi", here / "generate-images.py")
gi = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gi)
gi.frame = lambda bg, body, **kw: body  # the pieces without their backdrop

# name: local y of the piece's bottom edge (so it can stand on the floor)
BOTTOM = {
    "leather-biker-jacket": 700, "leather-trench-coat": 800, "merino-crew-sweater": 700, "cable-knit-cardigan": 705,
    "down-puffer-jacket": 690, "waterproof-rain-parka": 770, "linen-camp-shirt": 725, "block-print-cotton-dress": 795,
    "organic-cotton-romper": 655, "leather-handbag": 705, "canvas-backpack": 725,
}

SCENES = {
    "leather-garments": dict(top="#37241b", bottom="#5a3a28", glow="#e0a867", floor="#21150f", beam=.16,
                              items=[("leather-trench-coat", 400, .95), ("leather-biker-jacket", 790, 1.08)]),
    "knitwear": dict(top="#eef2f6", bottom="#c3cfdc", glow="#ffffff", floor="#aebccb", beam=.30,
                      items=[("cable-knit-cardigan", 780, 1.0), ("merino-crew-sweater", 420, 1.1)]),
    "outerwear": dict(top="#10213b", bottom="#27456f", glow="#7fb0ea", floor="#0b172a", beam=.18,
                       items=[("waterproof-rain-parka", 770, .98), ("down-puffer-jacket", 430, 1.1)]),
    "apparel": dict(top="#e9c7b5", bottom="#b66a50", glow="#fff0e2", floor="#8d4a37", beam=.26,
                     items=[("linen-camp-shirt", 270, .78), ("organic-cotton-romper", 925, 1.0), ("block-print-cotton-dress", 600, 1.0)]),
    "bags-accessories": dict(top="#2f3a2a", bottom="#566b49", glow="#e6dfb4", floor="#1c2418", beam=.18,
                              items=[("leather-handbag", 400, 1.15), ("canvas-backpack", 810, 1.12)]),
}

W = H = 1200
FLOOR = 950
SCALE = 1.2  # the pieces fill the frame, since tiles crop it


def scene(cfg):
    defs, drawn, reflect, shadows = [], [], [], []
    for i, (name, cx, s) in enumerate(cfg["items"]):
        body = gi.ITEMS[name]()
        defs.append(f'<g id="p{i}">{body}</g>')
        s = s * SCALE
        place = f"translate({cx} {FLOOR}) scale({s}) translate(-600 {-BOTTOM[name]})"
        shadows.append(f'<ellipse cx="{cx}" cy="{FLOOR + 6}" rx="{250 * s}" ry="{26 * s}" fill="#000" opacity=".38" filter="url(#soft)"/>')
        drawn.append(f'<use href="#p{i}" transform="{place}"/>')
        reflect.append(f'<use href="#p{i}" transform="translate(0 {2 * FLOOR}) scale(1 -1) translate({cx} {FLOOR}) scale({s}) translate(-600 {-BOTTOM[name]}) translate(0 0)" opacity=".5"/>')
    # draw the larger-scale (nearer) pieces last
    order = sorted(range(len(cfg["items"])), key=lambda k: cfg["items"][k][2] * (1 if cfg["items"][k][0] != "linen-camp-shirt" else .5))
    drawn = [drawn[k] for k in order]
    return f'''<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}">
<defs>
<linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{cfg['top']}"/><stop offset="1" stop-color="{cfg['bottom']}"/></linearGradient>
<radialGradient id="spot" cx=".5" cy=".42" r=".6"><stop offset="0" stop-color="{cfg['glow']}" stop-opacity=".55"/><stop offset=".6" stop-color="{cfg['glow']}" stop-opacity=".08"/><stop offset="1" stop-color="{cfg['glow']}" stop-opacity="0"/></radialGradient>
<linearGradient id="floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{gi.shade(cfg['floor'], .18)}"/><stop offset="1" stop-color="{cfg['floor']}"/></linearGradient>
<linearGradient id="fade" x1="0" y1="{FLOOR}" x2="0" y2="{FLOOR + 300}" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fff" stop-opacity=".9"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>
<mask id="reflectMask" maskUnits="userSpaceOnUse" x="0" y="{FLOOR}" width="{W}" height="{H - FLOOR}"><rect x="0" y="{FLOOR}" width="{W}" height="{H - FLOOR}" fill="url(#fade)"/></mask>
<linearGradient id="vig" x1="0" y1="0" x2="0" y2="1"><stop offset=".55" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".35"/></linearGradient>
<filter id="soft" x="-20%" y="-200%" width="140%" height="500%"><feGaussianBlur stdDeviation="14"/></filter>
<filter id="beamblur"><feGaussianBlur stdDeviation="22"/></filter>
<filter id="grain" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".85" numOctaves="2" seed="7" result="n"/><feColorMatrix type="matrix" values="0 0 0 0 .5  0 0 0 0 .5  0 0 0 0 .5  0 0 0 .9 0"/></filter>
{''.join(defs)}
</defs>
<rect width="{W}" height="{H}" fill="url(#bg)"/>
<rect width="{W}" height="{H}" fill="url(#spot)"/>
<g filter="url(#beamblur)" opacity="{cfg['beam']}"><polygon points="140,0 330,0 760,{FLOOR} 420,{FLOOR}" fill="#fff"/><polygon points="760,0 880,0 1130,{FLOOR} 960,{FLOOR}" fill="#fff"/></g>
<rect y="{FLOOR}" width="{W}" height="{H - FLOOR}" fill="url(#floor)"/>
<rect y="{FLOOR - 2}" width="{W}" height="3" fill="#fff" opacity=".22"/>
<g mask="url(#reflectMask)">{''.join(reflect)}</g>
{''.join(shadows)}
{''.join(drawn)}
<rect width="{W}" height="{H}" fill="url(#vig)"/>
<rect width="{W}" height="{H}" filter="url(#grain)" opacity=".07" style="mix-blend-mode:overlay"/>
</svg>'''


if __name__ == "__main__":
    out = Path(sys.argv[1])
    out.mkdir(parents=True, exist_ok=True)
    for name, cfg in SCENES.items():
        (out / f"{name}.svg").write_text(scene(cfg), encoding="utf-8")
    print(f"wrote {len(SCENES)} scenes to {out}")
