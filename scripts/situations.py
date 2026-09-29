#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""どの状況でどの制度が使えるか。PDF の目次（p.3〜7「〜から支援制度を探す」の対応表）を書き写したもの。

  /usr/bin/python3 scripts/situations.py   # → php/khisai_data/situations.json（制度名が programs.json に無ければ止まる）

**判定の規則はこれだけ。** 自分で足したり推し量ったりしない。PDF の図で矢印が複数の枠に伸びているもの
（住まいの「建て替え」「補修」など）は、2026-09-29 に図を拡大して矢印を1本ずつ読んで確かめた。
目次の文字だけを読むと、債務整理支援が「税金や保険料」の組に見えるが、図では「生活に困窮している」の組（p.4）。
被災者生活再建支援制度の支給額は PDF では画像の表なので、image_tables に書き写し、画像そのものも並べて出す。
"""
import json
import os
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DATA = os.path.join(ROOT, "php", "khisai_data")

JUKIN = ["災害復興住宅融資（建設）", "災害復興住宅融資（購入）", "災害復興住宅融資（補修）", "地すべり等関連住宅融資", "住宅金融支援機構融資の返済方法の変更"]
ENGO = ["生活福祉資金制度による貸付（福祉費（住宅補修費））", "母子父子寡婦福祉資金の住宅資金", "災害援護資金"]

SECTIONS = [
    {"key": "kurashi", "name": "くらし・お金", "toc": "経済・生活面の支援（p.3〜4）", "items": [
        {"key": "shibou", "label": "親や子ども等が死亡した", "programs": ["災害弔慰金"]},
        {"key": "shougai", "label": "負傷や疾病による障害が出た", "programs": ["災害障害見舞金"]},
        {"key": "seikatsu-shikin", "label": "当面の生活資金や生活再建の資金が必要", "programs": [
            "被災者生活再建支援制度", "災害援護資金", "生活福祉資金制度による貸付（緊急小口資金・福祉費（災害援護費））",
            "母子父子寡婦福祉資金貸付金", "恩給担保貸付"]},
        {"key": "kodomo", "label": "子どもの養育・就学を支援してほしい", "programs": [
            "教科書等の無償給与", "特別支援学校等への就学奨励事業", "小・中学生の就学援助措置", "私立学校授業料等減免事業",
            "高等学校等就学支援金等", "高校等で学び直す者に対する修学支援", "高校等専攻科の生徒への修学支援", "高校生等奨学給付金",
            "高等教育の修学支援新制度（家計が急変した学生）", "大学等授業料等減免措置", "国の教育ローン",
            "日本学生支援機構の貸与型奨学金（緊急採用・応急採用）", "JASSO災害支援金", "児童扶養手当等の特別措置"]},
        {"key": "zeikin", "label": "税金や保険料等の軽減や支払猶予等をしてほしい", "programs": [
            "地方税の特別措置", "国税の特別措置", "医療保険、介護保険の保険料・窓口負担の減免措置等", "国民年金保険料の免除等",
            "厚生年金保険料の納付の猶予", "確定拠出年金関係における掛金の納付期限の延長",
            "厚生年金基金及び国民年金基金の掛金等の納付期限の延長", "障害福祉サービス等の利用者負担金の減免",
            "公共料金・使用料等の特別措置", "ＮＨＫ受信料の免除", "大規模災害による旅券手数料の減免"]},
        {"key": "konkyu", "label": "生活に困窮している", "programs": [
            "被災者（個人・個人事業主）の債務整理支援", "生活困窮者自立支援制度", "生活保護"]},
        {"key": "rishoku-go", "label": "離職後の生活を支援してほしい", "programs": ["未払賃金立替払制度"]},
        {"key": "rishoku", "label": "離職時の生活を支援してほしい", "programs": ["雇用保険の失業等給付"]},
        {"key": "saishushoku", "label": "再就職を支援してほしい", "programs": ["ハロートレーニング（公的職業訓練）"]},
        {"key": "shushoku", "label": "就職活動を支援してほしい", "programs": ["職業転換給付金（求職活動支援費、移転費、訓練手当）の支給"]},
        {"key": "houteki", "label": "法的トラブルの解決方法を知りたい", "programs": [
            "法的トラブル等に関する情報提供", "弁護士費用の立替等に係る民事法律扶助制度"]},
    ]},
    {"key": "sumai", "name": "住まい", "toc": "住まいの確保・再建のための支援（p.5）", "items": [
        {"key": "tatekae", "label": "住まいを建て替え・取得したい", "programs": JUKIN + ["被災者（個人・個人事業主）の債務整理支援", "被災者生活再建支援制度"]},
        {"key": "hoshu", "label": "住まいを補修したい", "programs": JUKIN + ENGO + ["被災者生活再建支援制度"]},
        {"key": "takuchi", "label": "宅地を直したい", "programs": ["被災者生活再建支援制度"]},
        {"key": "minkan-chintai", "label": "民間賃貸住宅に移転したい", "programs": [
            "被災者生活再建支援制度", "セーフティネット登録住宅への入居・居住サポート住宅への入居"]},
        {"key": "kokyo-chintai", "label": "公共賃貸住宅に移転したい", "programs": [
            "公営住宅への入居", "特定優良賃貸住宅等への入居", "地域優良賃貸住宅への入居"]},
        {"key": "dosha", "label": "土砂等を除去したい", "programs": [
            "障害物の除去", "公共土木施設災害復旧事業", "堆積土砂排除事業", "災害等廃棄物処理事業"]},
        {"key": "oukyu", "label": "応急的に住宅を修理したい", "programs": [
            "住家の被害の拡大を防止するための緊急の修理（ブルーシートの展張等）", "日常生活に必要な最小限度の部分の修理（住宅の応急修理）"]},
        {"key": "taishin", "label": "住まいの再建にあたり、耐震化・省エネ化等を図りたい", "programs": [
            "リフォーム税制", "リフォーム融資（耐震改修工事）", "宅地防災工事資金融資", "住宅・建築物省エネ等改修推進事業"]},
    ]},
    {"key": "jigyo", "name": "仕事・事業", "toc": "中小企業・自営業への支援（p.6）", "items": [
        {"key": "noringyo", "label": "農林漁業の再建資金が必要（農林漁業者）", "programs": [
            "株式会社日本政策金融公庫、沖縄振興開発金融公庫による資金貸付"]},
        {"key": "chusho", "label": "中小企業事業の再建資金が必要（中小企業者）", "programs": [
            "小規模事業者経営改善資金（マル経融資）", "生活衛生改善貸付", "災害復旧貸付", "セーフティネット保証４号", "災害関係保証",
            "被災者（個人・個人事業主）の債務整理支援"]},
        {"key": "jigyo-saishushoku", "label": "（事業所として）再就職を支援したい", "programs": ["職場適応訓練費の支給"]},
    ]},
]

# PDF で画像になっている表の書き写し（画像と見比べて確かめた・2026-09-29）。画面には画像も並べて出す
IMAGE_TABLES = {
    "被災者生活再建支援制度": {
        "image": "img/p02-seikatsusaiken.png",
        "caption": "支給額（世帯人数が１人の場合は、各該当欄の金額が３／４になります。）",
        "rows": [["住宅の被害程度", "基礎支援金", "住宅の再建方法", "加算支援金", "計"],
                 ["①全壊（損害割合50%以上）・②解体・③長期避難", "100万円", "建設・購入", "200万円", "300万円"],
                 ["", "", "補修", "100万円", "200万円"],
                 ["", "", "賃借（公営住宅を除く）", "50万円", "150万円"],
                 ["④大規模半壊（損害割合40%台）", "50万円", "建設・購入", "200万円", "250万円"],
                 ["", "", "補修", "100万円", "150万円"],
                 ["", "", "賃借（公営住宅を除く）", "50万円", "100万円"],
                 ["⑤中規模半壊（損害割合30%台）", "－", "建設・購入", "100万円", "100万円"],
                 ["", "", "補修", "50万円", "50万円"],
                 ["", "", "賃借（公営住宅を除く）", "25万円", "25万円"]],
    },
}


def main():
    progs = json.load(open(os.path.join(DATA, "programs.json"), encoding="utf-8"))["programs"]
    names = {p["name"]: p["id"] for p in progs}
    bad = []
    out = {"sections": []}
    for sec in SECTIONS:
        s2 = {k: v for k, v in sec.items() if k != "items"}
        s2["items"] = []
        for it in sec["items"]:
            ids = []
            for n in it["programs"]:
                if n not in names:
                    bad.append(n)
                else:
                    ids.append(names[n])
            s2["items"].append({"key": it["key"], "label": it["label"], "programs": ids})
        out["sections"].append(s2)
    if bad:
        print("!! programs.json に無い制度名:", *bad, sep="\n  ")
        return 1
    it2 = {}
    for n, v in IMAGE_TABLES.items():
        it2[names[n]] = v
    out["image_tables"] = it2
    json.dump(out, open(os.path.join(DATA, "situations.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    used = {i for s in out["sections"] for it in s["items"] for i in it["programs"]}
    print("状況", sum(len(s["items"]) for s in out["sections"]), "／ 制度", len(used), "を対応づけ")
    rest = [p["name"] for p in progs if p["id"] not in used and p["type"] == "program"]
    print("目次の対応表に無い（一覧から探す側だけに出る）:", rest)
    return 0


if __name__ == "__main__":
    sys.exit(main())
