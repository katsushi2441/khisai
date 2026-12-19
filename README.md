# Kurage 被災者支援ナビ（khisai）

内閣府（防災担当）「被災者支援に関する各種制度の概要」（令和8年6月1日現在・61ページのPDF）を、いまの状況から引けるようにしたものです。

公開版: https://kurage.exbridge.jp/khisai.php/

- 状況（家族の死亡・負傷、当面の生活資金、子どもの就学、税金や保険料、住まいの再建・修理・移転、土砂の除去、仕事・事業）を選ぶと、使える制度だけを一覧にします。
- 状況と制度の対応は、PDF の目次の対応表だけで決めます（`scripts/situations.py`）。図の矢印は拡大して1本ずつ確かめました。
- 制度の本文は書き換えません。`scripts/extract.py` が PDF の表のセルをそのまま取り出します。画像になっている表（被災者生活再建支援金の支給額）は、画像と文字の両方を出します。
- AIチャットは、制度の本文だけを材料に言い換えます。質問に被害の程度（準半壊など）があれば、その語が本文に書かれている制度を規則で先に示します。
- 対象になるかは断定しません。都道府県・市町村の独自の支援は含みません。

## 動かす

抽出済みのデータ（`php/khisai_data/`）と原典のPDF（`data/`）はリポジトリに入っているので、取得してすぐに動かせます。PHP 8（CLIでの確認は 8.1）・DB 不要です。

```sh
cd php
cp khisai_config.example.php khisai_config.php   # AIを使うときだけ。無くても制度の一覧は動く
php -S 127.0.0.1:8080                            # 手元で試す（番号は例）
# ブラウザで http://127.0.0.1:8080/khisai.php/ を開く
curl 'http://127.0.0.1:8080/khisai.php/api?s=tatekae'   # 状況キーで制度をJSONで引く
```

- AIチャット（`/khisai.php/chat` に POST）を使うときは、`khisai_config.php` の `relay_base` に OpenAI 互換の窓口を `/v1` まで書きます（Ollama なら `http://localhost:11434/v1`）。キーが要る窓口なら `relay_token` に入れると `Authorization: Bearer` で送ります。`relay_base` が空なら、AIを使わず関係しそうな制度名だけを返します。
- 状況キーの一覧は `php/khisai_data/situations.json` の `sections[].items[].key` です。
- 「家が全壊した」のように被害の程度を書いた質問では、その語が本文にある制度を規則で先に示します。

## 作り直す

PDF の版が変わったときだけ必要です。pdfplumber は仮想環境に入れます（2026年12月19日に Python 3.11・pdfplumber 0.11 で、同梱のデータと同じものが作り直せることを確かめました）。

```sh
curl -o data/kakusyuseido_tsuujou.pdf https://www.bousai.go.jp/taisaku/hisaisyagyousei/pdf/kakusyuseido_tsuujou.pdf
python3 -m venv .venv && .venv/bin/pip install pdfplumber
.venv/bin/python scripts/extract.py      # → php/khisai_data/programs.json
python3 scripts/situations.py             # → php/khisai_data/situations.json（標準ライブラリだけ）
```

置き方: `khisai.php` と `khisai_data/` を PHP 8 の動く場所に置く（DB 不要）。AIを使うなら `khisai_config.php` に OpenAI 互換の窓口を書く。

## 出典

内閣府（防災担当）「被災者支援に関する各種制度の概要」 https://www.bousai.go.jp/taisaku/hisaisyagyousei/pdf/kakusyuseido_tsuujou.pdf
（公共データ利用規約（第1.0版）。表を並べ直して利用しています）

株式会社エクスブリッジ（名古屋）
