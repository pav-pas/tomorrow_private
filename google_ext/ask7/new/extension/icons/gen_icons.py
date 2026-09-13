"""Generate GO icons for ask7."""
import struct
import zlib
from pathlib import Path

# Simple 5x7 bitmap font for G and O (columns, LSB top)
FONT = {
    "G": [
        0b01110,
        0b10001,
        0b10000,
        0b10111,
        0b10001,
        0b10001,
        0b01110,
    ],
    "O": [
        0b01110,
        0b10001,
        0b10001,
        0b10001,
        0b10001,
        0b10001,
        0b01110,
    ],
}


def chunk(tag: bytes, data: bytes) -> bytes:
    return struct.pack(">I", len(data)) + tag + data + struct.pack(">I", zlib.crc32(tag + data) & 0xFFFFFFFF)


def write_png(path: Path, size: int) -> None:
    bg = (32, 90, 180)
    fg = (255, 255, 255)
    rows = []
    scale = max(1, size // 16)
    # draw "GO" centered
    glyphs = ["G", "O"]
    glyph_w = 5
    glyph_h = 7
    gap = 1
    total_w = len(glyphs) * glyph_w + (len(glyphs) - 1) * gap
    pixel = max(1, size // (total_w + 4))
    ox = (size - total_w * pixel) // 2
    oy = (size - glyph_h * pixel) // 2

    grid = [[0] * size for _ in range(size)]
    xcursor = ox
    for ch in glyphs:
        bits = FONT[ch]
        for gy, rowbits in enumerate(bits):
            for gx in range(glyph_w):
                on = (rowbits >> (glyph_w - 1 - gx)) & 1
                if not on:
                    continue
                for dy in range(pixel):
                    for dx in range(pixel):
                        xx = xcursor + gx * pixel + dx
                        yy = oy + gy * pixel + dy
                        if 0 <= xx < size and 0 <= yy < size:
                            grid[yy][xx] = 1
        xcursor += (glyph_w + gap) * pixel

    for y in range(size):
        row = bytearray([0])
        for x in range(size):
            # rounded square bg
            m = max(1, size // 10)
            edge = x < m or y < m or x >= size - m or y >= size - m
            if edge:
                row += bytes([15, 17, 21])
            elif grid[y][x]:
                row += bytes(fg)
            else:
                row += bytes(bg)
        rows.append(bytes(row))

    raw = b"".join(rows)
    ihdr = struct.pack(">IIBBBBB", size, size, 8, 2, 0, 0, 0)
    png = b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", zlib.compress(raw, 9)) + chunk(b"IEND", b"")
    path.write_bytes(png)


out = Path(__file__).resolve().parent
for s in (16, 48, 128):
    write_png(out / f"icon{s}.png", s)
print("written", out)
