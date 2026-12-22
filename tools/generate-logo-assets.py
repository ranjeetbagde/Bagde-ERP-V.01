#!/usr/bin/env python3
"""Generate logo.png (official, unchanged) and logo-sidebar.png (white stroke only)."""
from __future__ import annotations

import shutil
from pathlib import Path

from PIL import Image, ImageFilter

ROOT = Path(__file__).resolve().parent.parent
IMG = ROOT / "public" / "assets" / "images"
OFFICIAL = IMG / "bagde-logo-source.png"
LOGO = IMG / "logo.png"
SIDEBAR_STROKE_PX = 3


def dilate_alpha(alpha: Image.Image, radius: int) -> Image.Image:
    result = alpha
    for _ in range(radius):
        result = result.filter(ImageFilter.MaxFilter(3))
    return result


def add_white_stroke_only(img: Image.Image, stroke_px: int = SIDEBAR_STROKE_PX) -> Image.Image:
    """Add a subtle white outer stroke around the existing logo silhouette — no redraw."""
    if img.mode != "RGBA":
        img = img.convert("RGBA")

    pad = stroke_px + 2
    w, h = img.size
    canvas = Image.new("RGBA", (w + pad * 2, h + pad * 2), (0, 0, 0, 0))

    alpha = img.split()[3]
    dilated = dilate_alpha(alpha, stroke_px)
    white_ring = Image.new("RGBA", img.size, (255, 255, 255, 255))
    white_ring.putalpha(dilated)
    stroked = Image.alpha_composite(white_ring, img)

    canvas.paste(stroked, (pad, pad), stroked)
    bbox = canvas.getbbox()
    return canvas.crop(bbox) if bbox else canvas


def save_png(img: Image.Image, path: Path) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    img.save(path, "PNG", optimize=True)
    print(f"  wrote {path.relative_to(ROOT)} ({img.size[0]}x{img.size[1]})")


def write_svg(view_w: int, view_h: int, png_name: str, svg_name: str) -> None:
    svg = f"""<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
     viewBox="0 0 {view_w} {view_h}" width="{view_w}" height="{view_h}" role="img"
     aria-label="Bagde Building Material Supplier">
  <image xlink:href="{png_name}" x="0" y="0" width="{view_w}" height="{view_h}"
         preserveAspectRatio="xMidYMid meet"/>
</svg>
"""
    (IMG / svg_name).write_text(svg, encoding="utf-8")
    print(f"  wrote {(IMG / svg_name).relative_to(ROOT)}")


def main() -> None:
    if not OFFICIAL.exists():
        raise SystemExit(f"Missing official logo: {OFFICIAL}")

    official = Image.open(OFFICIAL)
    if official.mode != "RGBA":
        official = official.convert("RGBA")

    print("Using official logo:", OFFICIAL.name, official.size)

    # Primary logo — exact copy, no visual changes
    save_png(official, LOGO)
    shutil.copy2(LOGO, IMG / "bagde-logo.png")

    # Sidebar variant — same logo + white stroke only
    sidebar = add_white_stroke_only(official)
    save_png(sidebar, IMG / "logo-sidebar.png")

    vw, vh = official.size
    sw, sh = sidebar.size

    for scale, suffix in ((2, "@2x"), (4, "@4x")):
        scaled = official.resize((vw * scale, vh * scale), Image.Resampling.LANCZOS)
        save_png(scaled, IMG / f"logo{suffix}.png")
        save_png(scaled, IMG / f"bagde-logo{suffix}.png")

    sidebar.resize((sw * 2, sh * 2), Image.Resampling.LANCZOS).save(
        IMG / "logo-sidebar@2x.png", "PNG", optimize=True
    )
    print(f"  wrote logo-sidebar@2x.png")

    write_svg(vw, vh, "logo.png", "logo.svg")
    write_svg(vw, vh, "logo.png", "bagde-logo.svg")

    print("Done — logo.png is unchanged; logo-sidebar.png has white stroke only.")


if __name__ == "__main__":
    main()
