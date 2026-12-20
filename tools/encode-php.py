#!/usr/bin/env python3
"""کدگذاری فایل‌های مهم PHP افزونه برای بسته نهایی.

چرا این ابزار؟
فایل‌های اصلی افزونه در مخزن خوانا می‌مانند تا توسعه و نگهداری ساده باشد؛
هنگام ساخت بسته (build.sh و بیلد گیت‌هاب) یک کپی موقت ساخته می‌شود و
فایل‌های مهم داخل بسته کدگذاری می‌شوند تا کد قابل استفاده مجدد نباشد.

چه چیزهایی کدگذاری نمی‌شوند؟
- saiteban.php (فایل اصلی؛ هدر افزونه و Loader لایسنس راست‌چین باید خوانا بماند)
- RTL_License_9aa903b443b18662.php (فایل لایسنس راست‌چین؛ باید دست‌نخورده و کدگذاری‌نشده بماند)
- includes/sb-loader.php (بارگذار کدها)
- uninstall.php و فایل‌های index.php

روش کار:
خروجی هر فایل یک stub کوتاه است که داده را با کلید خودش باز می‌کند و با
saiteban_run_encoded() در includes/sb-loader.php اجرا می‌کند. کد داخل فایل
با gzinflate فشرده و با کلید SHA-256 خودش پوشانده می‌شود.

اجرا:
  python3 tools/encode-php.py <plugin-dir>
  python3 tools/encode-php.py <plugin-dir> --php /path/to/php   # بررسی نحوی خروجی
"""

from __future__ import annotations

import argparse
import base64
import hashlib
import os
import re
import secrets
import shutil
import struct
import subprocess
import sys
import tempfile
import zlib

# مسیرهای نسبی که کدگذاری می‌شوند.
ENCODE_DIRS = ("includes", "admin", "modules")

# فایل‌هایی که هرگز کدگذاری نمی‌شوند.
SKIP_FILES = {
    "saiteban.php",
    "uninstall.php",
    "includes/sb-loader.php",
}

# فایل‌های کوچک‌تر از این مقدار (بایت) ارزش کدگذاری ندارند.
MIN_SIZE = 1200


def find_targets(plugin_dir: str) -> list[str]:
    targets = []
    for root, dirs, files in os.walk(plugin_dir):
        dirs[:] = sorted(d for d in dirs if d not in (".git", "node_modules"))
        for name in sorted(files):
            if not name.endswith(".php") or name == "index.php":
                continue
            full = os.path.join(root, name)
            rel = os.path.relpath(full, plugin_dir).replace(os.sep, "/")
            if rel in SKIP_FILES or rel.startswith("apk/"):
                continue
            top = rel.split("/", 1)[0]
            if top not in ENCODE_DIRS:
                continue
            if os.path.getsize(full) < MIN_SIZE:
                continue
            targets.append(rel)
    return targets


def xor_bytes(data: bytes, stream: bytes) -> bytes:
    return bytes(a ^ b for a, b in zip(data, stream))


CLASS_DECL_RE = re.compile(rb"(?m)^[ \t]*(?:final[ \t]+|abstract[ \t]+)?class[ \t]+\w+")


def rewrite_magic(payload: bytes, rel: str) -> bytes:
    """__CLASS__ داخل eval خالی برمی‌گردد؛ آن را به self::class تبدیل می‌کند.

    فقط در فایل‌هایی که اعلان کلاس دارند و همه کاربردها بعد از اعلان کلاس است.
    """
    if b"__CLASS__" not in payload:
        return payload

    decl = CLASS_DECL_RE.search(payload)
    if not decl:
        raise ValueError("فایل از __CLASS__ خارج از کلاس استفاده می‌کند: " + rel)

    first = payload.find(b"__CLASS__")
    if first < decl.end():
        raise ValueError("__CLASS__ پیش از اعلان کلاس آمده است: " + rel)

    for name in (b"__FUNCTION__", b"__METHOD__", b"__TRAIT__", b"__NAMESPACE__"):
        if name in payload:
            raise ValueError("فایل از " + name.decode() + " استفاده می‌کند و کدگذاری نمی‌شود: " + rel)

    return payload.replace(b"__CLASS__", b"self::class")


def encode_source(payload: bytes) -> tuple[str, str]:
    """payload (بدون <?php) را کدگذاری می‌کند و (blob, key) را برمی‌گرداند."""
    deflater = zlib.compressobj(level=9, method=zlib.DEFLATED, wbits=-15)
    compressed = deflater.compress(payload) + deflater.flush()

    key = secrets.token_hex(16)
    iv = secrets.token_bytes(16)

    stream = bytearray()
    counter = 0
    while len(stream) < len(compressed):
        stream.extend(hashlib.sha256(key.encode("ascii") + iv + struct.pack(">I", counter)).digest())
        counter += 1

    body = xor_bytes(compressed, bytes(stream[: len(compressed)]))
    raw = b"z" + iv + body
    encoded = base64.urlsafe_b64encode(raw).decode("ascii")
    return encoded, key


def make_stub(blob: str, key: str) -> bytes:
    return (
        "<?php\n"
        "if ( ! defined( 'ABSPATH' ) ) {\n"
        "\texit;\n"
        "}\n"
        "return eval( saiteban_unpack( '%s', '%s' ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged\n"
        % (blob, key)
    ).encode("utf-8")


def lint_payload(php: str, payload: bytes) -> tuple[bool, str]:
    fd, path = tempfile.mkstemp(suffix=".php", prefix="sb-lint-")
    try:
        with os.fdopen(fd, "wb") as fh:
            fh.write(b"<?php" + payload)
        proc = subprocess.run(
            [php, "-n", "-d", "error_reporting=E_ALL", "-l", path],
            capture_output=True,
            text=True,
            timeout=30,
        )
        return proc.returncode == 0, (proc.stdout + proc.stderr).strip()
    finally:
        try:
            os.remove(path)
        except OSError:
            pass


def main() -> int:
    parser = argparse.ArgumentParser(description="کدگذاری فایل‌های PHP افزونه سایت‌بان")
    parser.add_argument("plugin_dir", help="پوشه افزونه (مثلاً plugin/saiteban)")
    parser.add_argument("--php", default=os.environ.get("PHP_BIN") or shutil.which("php"),
                        help="مسیر باینری PHP برای بررسی نحوی (اختیاری)")
    parser.add_argument("--allow-magic", action="store_true",
                        help="اجازه کدگذاری فایل‌هایی که __FILE__ یا __DIR__ دارند")
    args = parser.parse_args()

    plugin_dir = os.path.abspath(args.plugin_dir)
    if not os.path.isdir(plugin_dir):
        print("پوشه افزونه پیدا نشد:", plugin_dir, file=sys.stderr)
        return 1

    targets = find_targets(plugin_dir)
    if not targets:
        print("هیچ فایلی برای کدگذاری پیدا نشد.")
        return 0

    # فایل‌های دارای __FILE__/__DIR__ داخل eval مسیر درستی ندارند؛ به‌صورت پیش‌فرض رد می‌شوند.
    if not args.allow_magic:
        for rel in targets:
            source = open(os.path.join(plugin_dir, rel), "rb").read()
            if b"__FILE__" in source or b"__DIR__" in source:
                print("خطا: فایل از __FILE__ یا __DIR__ استفاده می‌کند و کدگذاری نمی‌شود:", rel,
                      file=sys.stderr)
                return 1

    php = args.php
    if php and not os.path.exists(php):
        php = shutil.which(php) or None

    done = 0
    total_src = 0
    total_out = 0

    for rel in targets:
        path = os.path.join(plugin_dir, rel)
        source = open(path, "rb").read()
        total_src += len(source)

        if source.startswith(b"\xef\xbb\xbf"):
            source = source[3:]

        if not source.startswith(b"<?php"):
            print("خطا: فایل با <?php شروع نمی‌شود:", rel, file=sys.stderr)
            return 1

        payload = source[5:]

        if b"__halt_compiler" in payload or b"strict_types" in payload:
            print("خطا: فایل از __halt_compiler یا strict_types استفاده می‌کند:", rel, file=sys.stderr)
            return 1

        try:
            payload = rewrite_magic(payload, rel)
        except ValueError as err:
            print("خطا:", err, file=sys.stderr)
            return 1

        if php:
            ok, output = lint_payload(php, payload)
            if not ok:
                print("خطای نحوی PHP در کد اصلی %s:\n%s" % (rel, output), file=sys.stderr)
                return 1

        blob, key = encode_source(payload)
        stub = make_stub(blob, key)

        # بررسی رفت‌وبرگشت: داده بازشده باید دقیقاً همان کد اصلی باشد.
        raw = base64.urlsafe_b64decode(blob)
        if raw[0:1] != b"z":
            print("خطا: سربرگ داده کدگذاری‌شده درست نیست:", rel, file=sys.stderr)
            return 1
        iv = raw[1:17]
        body = raw[17:]
        stream = bytearray()
        counter = 0
        while len(stream) < len(body):
            stream.extend(hashlib.sha256(key.encode("ascii") + iv + struct.pack(">I", counter)).digest())
            counter += 1
        restored_compressed = xor_bytes(body, bytes(stream[: len(body)]))
        restored = zlib.decompress(restored_compressed, -15)
        if restored != payload:
            print("خطا: بررسی رفت‌وبرگشت ناموفق بود:", rel, file=sys.stderr)
            return 1

        with open(path, "wb") as fh:
            fh.write(stub)

        done += 1
        total_out += len(stub)

    print("کدگذاری انجام شد: %d فایل (حجم خروجی %d بایت)." % (done, total_out))
    return 0


if __name__ == "__main__":
    sys.exit(main())
