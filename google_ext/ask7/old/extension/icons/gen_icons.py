"""Generate simple PNG icons for ask7 (no external deps)."""
import struct
import zlib
from pathlib import Path


def chunk(tag: bytes, data: bytes) -> bytes:
    return struct.pack(">I", len(data)) + tag + data + struct.pack(">I", zlib.crc32(tag + data) & 0xFFFFFFFF)


def write_png(path: Path, size: int, rgb=(91, 141, 239)) -> None:
    r, g, b = rgb
    # Solid background + white circle-ish center via simple pattern: dark blue square with light "A"
    rows = []
    for y in range(size):
        row = bytearray([0])  # filter none
        for x in range(size):
            # rounded-ish square fill
            margin = max(1, size // 16)
            if x < margin or y < margin or x >= size - margin or y >= size - margin:
                row += bytes([15, 17, 21])
            else:
                # draw a simple "7" in white
                px, py = x / size, y / size
                on = False
                # top bar
                if 0.28 <= py <= 0.38 and 0.30 <= px <= 0.72:
                    on = True
                # diagonal stem
                if 0.35 <= py <= 0.78:
                    cx = 0.62 - (py - 0.35) * 0.45
                    if abs(px - cx) <= 0.07:
                        on = True
                if on:
                    row += bytes([255, 255, 255])
                else:
                    row += bytes([r, g, b])
        rows.append(bytes(row))
    raw = b"".join(rows)
    ihdr = struct.pack(">IIBBBBB", size, size, 8, 2, 0, 0, 0)
    png = b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", zlib.compress(raw, 9)) + chunk(b"IEND", b"")
    path.write_bytes(png)


out = Path(__file__).resolve().parent
for s in (16, 48, 128):
    write_png(out / f"icon{s}.png", s)
print("ok", out)
