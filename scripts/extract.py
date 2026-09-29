#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""内閣府「被災者支援に関する各種制度の概要」（PDF）から、制度ごとの表を機械的に取り出す。

  /home/kojima/work/kfacilities/.venv/bin/python scripts/extract.py   # pdfplumber が入っている venv で動かす

出力: php/khisai_data/programs.json
**本文は書き換えない。** 各欄は PDF の表のセルの文字をそのまま入れる（改行と空白だけ詰める）。
どの状況でどの制度が使えるかは、PDF の目次（p.3〜7 の対応表）を scripts/situations.py に書き写して使う。
取り直すとき: curl -o data/kakusyuseido_tsuujou.pdf https://www.bousai.go.jp/taisaku/hisaisyagyousei/pdf/kakusyuseido_tsuujou.pdf
"""
import json
import os
import re
import sys

import pdfplumber

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PDF = os.path.join(ROOT, "data", "kakusyuseido_tsuujou.pdf")
OUT = os.path.join(ROOT, "php", "khisai_data", "programs.json")
SRC_URL = "https://www.bousai.go.jp/taisaku/hisaisyagyousei/pdf/kakusyuseido_tsuujou.pdf"
FIELDS = {"制度の名称": "name", "支援の種類": "kind", "制度の内容": "content", "活用できる方": "who",
          "お問い合わせ": "contact", "問い合わせ先": "contact", "お問い合わせ先": "contact",
          "相談窓口名": "name", "相談内容、概要等": "content", "相談内容等": "content", "相談内容": "content",
          "対象者": "who", "支援の内容": "content", "連絡先": "contact", "受付時間": "hours"}


def clean(s):
    s = (s or "").replace("　", " ")
    s = re.sub(r"[ \t]+", " ", s)
    lines = [ln.strip() for ln in s.split("\n")]
    # ●・※・①…で始まる行だけ改行を残し、それ以外（PDF の折り返し）はつなぐ
    out = ""
    for ln in lines:
        if not ln:
            continue
        if out and re.match(r"^[●・※①-⑳（(〔【◆◇○■□]|^\d+[.．)）]", ln):
            out += "\n" + ln
        else:
            out += ln
    return out.strip()


def label_of(row):
    for c in row[:-1]:
        k = re.sub(r"\s+", "", c or "")
        if k.startswith("制度の内容"):   # 「制度の内容(独立行政法人住宅金融支援機構の場合)」
            return "content"
        if k in FIELDS:
            return FIELDS[k]
    return None


def is_head(tb):
    return any(label_of(r) == "name" for r in tb)


def cells(tb):
    """名前の無い表（貸付限度額・所得制限・金額の例など）は、セルをそのまま行ごとに持つ。空のセルは落とす。"""
    rows = []
    for r in tb:
        c = [clean(x) for x in r if x and x.strip()]
        if c:
            rows.append(c)
    return rows


def main():
    pdf = pdfplumber.open(PDF)
    progs, seen = [], {}
    for i, pg in enumerate(pdf.pages):
        text = pg.extract_text() or ""
        m = re.search(r"\n\s*[-－]?\s*(\d{1,2})\s*[-－]?\s*$", text)
        page = int(m.group(1)) if m else None
        if page is None or page < 1:
            continue   # 表紙・目次（目次の対応表は situations.py に書き写す）
        # （参考）罹災証明書 の節は制度ではない。見出しより下の表はこの節のものとして別に持つ
        ref_top = None
        hit = pg.search("（参考）罹災証明書")
        if hit:
            ref_top = hit[0]["top"]
            body = pg.within_bbox((0, ref_top, pg.width, pg.height)).extract_text() or ""
            para = body.split("■")[0].replace("（参考）罹災証明書", "")
            progs.append({"name": "罹災証明書", "type": "reference", "page": page, "pdf_page": i + 1,
                          "id": "rissai", "content": clean(para)})
        for t in pg.find_tables():
            tb = t.extract()
            if ref_top is not None and t.bbox[1] > ref_top:
                rows = cells(tb)
                if rows:
                    progs[-1] if progs[-1]["id"] == "rissai" else None
                    [p for p in progs if p["id"] == "rissai"][0].setdefault("tables", []).append(rows)
                continue
            if not is_head(tb):
                rows = cells(tb)
                # 見出しの切れ端だけの表（「制度の内容」「(独立行政法人」…）は捨てる
                if progs and rows and not all(len(r) == 1 and len(r[0]) <= 14 for r in rows):
                    progs[-1].setdefault("tables", []).append(rows)
                continue
            rec = {}
            for row in tb:
                key = label_of(row)
                val = next((c for c in reversed(row) if c and c.strip()), "")
                if key and val and label_of([val, ""]) is None and not re.sub(r"\s+", "", val).startswith("制度の内容"):
                    rec[key] = (rec[key] + "\n" if key in rec else "") + clean(val)
            if "name" not in rec:
                continue
            rec["name"] = re.sub(r"\s+", "", rec["name"])
            rec["page"] = page
            rec["pdf_page"] = i + 1
            rec["type"] = "window" if "kind" not in rec and "who" not in rec else "program"
            if re.fullmatch(r"[●]?(都道府県|市町村|地方公共団体|区市町村)([、・及びと]|都道府県|市町村|地方公共団体|等)*", re.sub(r"\s+", "", rec.get("who", ""))):
                rec["type"] = "gov"   # 自治体が使う事業（住民が申請するものではない）
            seen[rec["name"]] = seen.get(rec["name"], 0) + 1
            rec["id"] = "p%02d-%d" % (page, len([p for p in progs if p["page"] == page and p["id"] != "rissai"]) + 1)
            progs.append(rec)
    json.dump({"source": "内閣府（防災担当）「被災者支援に関する各種制度の概要」（令和8年6月1日現在）",
               "source_url": SRC_URL, "license": "公共データ利用規約（第1.0版）",
               "programs": progs}, open(OUT, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    print(len(progs), "件 →", OUT)
    dup = [k for k, v in seen.items() if v > 1]
    if dup:
        print("同名:", dup)
    for p in progs:
        miss = [k for k in ("kind", "content", "who", "contact") if k not in p] if p["type"] == "program" else []
        if p["type"] != "program":
            print("  ", p["type"], p["page"], p["name"][:30])
        if miss:
            print("  欄なし", p["page"], p["name"][:30], miss)


if __name__ == "__main__":
    sys.exit(main())
