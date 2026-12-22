"""Google Play refuses 64-bit libraries that are not made for memory pages of 16 KB. Reads them in an .aab or .apk."""
import struct
import sys
import zipfile

bad = 0
with zipfile.ZipFile(sys.argv[1]) as app:
    for name in app.namelist():
        if not name.endswith('.so') or not ('arm64-v8a' in name or 'x86_64' in name):
            continue
        data = app.read(name)
        start, = struct.unpack_from('<Q', data, 32)
        size, count = struct.unpack_from('<HH', data, 54)
        parts = [struct.unpack_from('<IIQQQQQQ', data, start + i * size) for i in range(count)]
        smallest = min(part[7] for part in parts if part[0] == 1)
        bad += smallest < 16384
        print('ok   ' if smallest >= 16384 else 'WRONG', smallest, name)
sys.exit(bad > 0)
