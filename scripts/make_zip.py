#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""配布ZIP（kappstore 同梱物）を作る。

  /usr/bin/python3 scripts/make_zip.py

同梱の LICENSE と README はこのプロジェクトのものを入れる（kminpaku で他製品の記述が残った前例）。
最後に中身を並べて、別製品の名前が混ざっていないか確かめられるように出す。
"""
from __future__ import annotations

import argparse
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
TOP = "kurage-hisai-shien-navi"


def main() -> int:
    data = ROOT / "php" / "khisai_data"
    files = [
        (ROOT / "LICENSE", "LICENSE"),
        (ROOT / "README.md", "README.md"),
        (ROOT / "php" / "khisai.php", "khisai.php"),
        (ROOT / "php" / "khisai_config.example.php", "khisai_config.example.php"),
        (data / ".htaccess", "khisai_data/.htaccess"),
        (data / "programs.json", "khisai_data/programs.json"),
        (data / "situations.json", "khisai_data/situations.json"),
        (data / "img" / "p02-seikatsusaiken.png", "khisai_data/img/p02-seikatsusaiken.png"),
        (ROOT / "outputs" / "khisai_1200x630.png", "images/ogp/khisai.png"),
        (ROOT / "data" / "kakusyuseido_tsuujou.pdf", "data/kakusyuseido_tsuujou.pdf"),
        (ROOT / "scripts" / "extract.py", "scripts/extract.py"),
        (ROOT / "scripts" / "situations.py", "scripts/situations.py"),
    ]
    missing = [str(s) for s, _ in files if not s.exists()]
    if missing:
        print("!! 無いファイル:", *missing, sep="\n  ", file=sys.stderr)
        return 1
    out = ROOT / "outputs" / f"{TOP}.zip"
    out.parent.mkdir(exist_ok=True)
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for src, name in files:
            z.write(src, f"{TOP}/{name}")
    print(f"→ {out}  {out.stat().st_size / 1e6:.1f}MB")
    with zipfile.ZipFile(out) as z:
        for n in z.namelist():
            print("   ", n)
    return 0


if __name__ == "__main__":
    sys.exit(main())
