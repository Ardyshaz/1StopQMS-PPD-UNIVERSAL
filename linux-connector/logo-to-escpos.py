#!/usr/bin/env python3
"""Convert a PNG/JPEG logo (file path or base64 data URL on stdin) to ESC/POS GS v 0 raster bytes."""
import base64
import io
import sys
from PIL import Image, ImageOps


def load_image(source: str) -> Image.Image:
    if source == "--stdin":
        raw = sys.stdin.read().strip()
        if "," in raw:
            raw = raw.split(",", 1)[1]
        data = base64.b64decode(raw)
        return Image.open(io.BytesIO(data))
    return Image.open(source)


def to_escpos_raster(img: Image.Image, target_width: int) -> bytes:
    # Composite transparency onto pure white background
    rgba = img.convert("RGBA")
    bg = Image.new("RGBA", rgba.size, (255, 255, 255, 255))
    composed = Image.alpha_composite(bg, rgba).convert("L")

    # Resize preserving aspect ratio
    target_width = max(32, min(576, target_width))
    w, h = composed.size
    if w <= 0 or h <= 0:
        return b""
    new_h = max(8, int(round(h * (target_width / float(w)))))
    resized = composed.resize((target_width, new_h), Image.Resampling.LANCZOS)

    # Auto-contrast and crisp 1-bit monochrome (black = 1, white = 0 for ESC/POS)
    enhanced = ImageOps.autocontrast(resized, cutoff=2)
    bw = enhanced.convert("1")  # Floyd-Steinberg dithering for crisp crest details

    width_bytes = (target_width + 7) // 8
    pixels = bw.load()
    raster = bytearray(width_bytes * new_h)

    for y in range(new_h):
        row_offset = y * width_bytes
        for x in range(target_width):
            # In Pillow mode '1', 0 is black, 255 is white
            if pixels[x, y] == 0:
                raster[row_offset + (x >> 3)] |= (0x80 >> (x & 7))

    xL = width_bytes & 0xFF
    xH = (width_bytes >> 8) & 0xFF
    yL = new_h & 0xFF
    yH = (new_h >> 8) & 0xFF
    header = bytes([0x1D, 0x76, 0x30, 0x00, xL, xH, yL, yH])
    return header + bytes(raster) + b"\n"


def main() -> None:
    if len(sys.argv) < 3:
        sys.exit(1)
    source = sys.argv[1]
    target_width = int(sys.argv[2])
    img = load_image(source)
    out = to_escpos_raster(img, target_width)
    sys.stdout.buffer.write(out)


if __name__ == "__main__":
    main()
