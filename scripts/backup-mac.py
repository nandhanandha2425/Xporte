"""Authenticate an encrypted marketplace backup using the passphrase on standard input."""

import hashlib
import hmac
from pathlib import Path
import sys


def main() -> int:
    bundle = Path(sys.argv[1])
    passphrase = sys.stdin.buffer.read().rstrip(b"\n")
    if not passphrase:
        return 1

    with bundle.open("rb") as data:
        encryption_header = data.read(16)
        if len(encryption_header) != 16 or not encryption_header.startswith(b"Salted__"):
            return 1
        key = hashlib.pbkdf2_hmac(
            "sha256", passphrase, b"marketplace-backup-mac-v1:" + encryption_header, 600_000
        )
        mac = hmac.new(key, encryption_header, "sha256")
        while chunk := data.read(1024 * 1024):
            mac.update(chunk)

    if len(sys.argv) == 3:
        expected = Path(sys.argv[2]).read_text(encoding="ascii").strip()
        if not hmac.compare_digest(mac.hexdigest(), expected):
            print("Backup authentication failed.", file=sys.stderr)
            return 1
    else:
        print(mac.hexdigest())
    return 0


if __name__ == "__main__":
    sys.exit(main())
