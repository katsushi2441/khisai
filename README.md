# Kurage 被災者支援ナビ（khisai）

内閣府（防災担当）「被災者支援に関する各種制度の概要」（令和8年6月1日現在・61ページのPDF）を、いまの状況から引けるようにしたものです。

公開版: https://kurage.exbridge.jp/khisai.php/

- 状況（家族の死亡・負傷、当面の生活資金、子どもの就学、税金や保険料、住まいの再建・修理・移転、土砂の除去、仕事・事業）を選ぶと、使える制度だけを一覧にします。
- 状況と制度の対応は、PDF の目次の対応表だけで決めます（`scripts/situations.py`）。図の矢印は拡大して1本ずつ確かめました。
- 制度の本文は書き換えません。`scripts/extract.py` が PDF の表のセルをそのまま取り出します。画像になっている表（被災者生活再建支援金の支給額）は、画像と文字の両方を出します。
- AIチャットは、制度の本文だけを材料に言い換えます。質問に被害の程度（準半壊など）があれば、その語が本文に書かれている制度を規則で先に示します。
- 対象になるかは断定しません。都道府県・市町村の独自の支援は含みません。

## 作り直す

```sh
curl -o data/kakusyuseido_tsuujou.pdf https://www.bousai.go.jp/taisaku/hisaisyagyousei/pdf/kakusyuseido_tsuujou.pdf
<pdfplumber の入った python> scripts/extract.py     # → php/khisai_data/programs.json
/usr/bin/python3 scripts/situations.py              # → php/khisai_data/situations.json
```

置き方: `khisai.php` と `khisai_data/` を PHP 8 の動く場所に置く（DB 不要）。AIを使うなら `khisai_config.php` に OpenAI 互換の窓口を書く。

## 出典

内閣府（防災担当）「被災者支援に関する各種制度の概要」 https://www.bousai.go.jp/taisaku/hisaisyagyousei/pdf/kakusyuseido_tsuujou.pdf
（公共データ利用規約（第1.0版）。表を並べ直して利用しています）

株式会社エクスブリッジ（名古屋）
