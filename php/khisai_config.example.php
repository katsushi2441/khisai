<?php
// khisai_config.php にコピーして使う。無くても動く（AIチャットは関係しそうな制度名だけを返す）。
return [
    // AIチャット: OpenAI 互換の窓口（Ollama なら http://<host>:11434/v1）。空ならAIを使わない
    'relay_base'  => '',
    'relay_token' => '',
    'model'       => 'gemma4:12b-it-qat',
    // 当社の案内（自治体・議員事務所向けの相談）をフッターに出さない
    'promo'       => false,
    // 公開URL（省略すると、アクセスされたホスト名とファイル名から作る）
    // 'origin' => 'https://example.lg.jp',
    // 'self'   => '/khisai.php',
    // 'ogp'    => 'https://example.lg.jp/images/ogp/khisai.png',
];
