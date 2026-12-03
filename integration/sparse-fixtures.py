"""Create and verify sparse fixtures without requiring wide integers in PHP."""
from pathlib import Path
import sys

mode, root = sys.argv[1:]
directory = Path(root)
sizes = {"signed.bin": (1 << 31) + 17, "unsigned.bin": (1 << 32) + 17}
for name, size in sizes.items():
    path = directory / name
    markers = {0: b"HEAD", 32: b"RANGE", (1 << 31) - 8: b"NEAR", size - 8: b"REALTAIL"}
    if mode == "create":
        with path.open("wb") as stream:
            stream.truncate(size)
            for offset, marker in markers.items():
                stream.seek(offset)
                stream.write(marker)
    elif mode == "verify":
        if path.stat().st_size != size:
            raise RuntimeError(f"{name}: file length changed")
        with path.open("rb") as stream:
            for offset, marker in markers.items():
                stream.seek(offset)
                if stream.read(len(marker)) != marker:
                    raise RuntimeError(f"{name}: data changed at {offset}")
    else:
        raise ValueError(f"Unknown mode: {mode}")
    print(f"{mode}: {name}, {size} bytes, markers preserved")
