<?php
/**
 * Kurage 被災者支援ナビ（khisai）
 *
 * 内閣府「被災者支援に関する各種制度の概要」（61ページのPDF）を、状況から引けるようにしたもの。
 * いまの状況（家が壊れた・当面のお金が要る・子どもの学校・税金や保険料・仕事や事業…）を選ぶと、
 * 使える制度の一覧を、PDF の本文のまま（支援の種類・内容・活用できる方・問い合わせ先・ページ）出す。
 *
 *   /                      状況を選ぶ（トップ）
 *   /check?s=キー,キー       選んだ状況の制度一覧
 *   /jokyo/{キー}           状況ごとのページ（22）
 *   /seido/{id}             制度ごとのページ（約100）
 *   /rissai                 罹災証明書と被害認定基準
 *   /madoguchi              相談窓口
 *   /chat (POST)            AIに聞く（答えの材料は制度の本文だけ。AIは言い換えるだけ）
 *   /api?s=  /about /llms.txt /robots.txt /sitemap.xml
 *
 * 守ること:
 *   - どの状況でどの制度が使えるかは、PDF の目次の対応表（scripts/situations.py）だけで決める
 *   - 制度の本文は書き換えない（scripts/extract.py が PDF の表のセルをそのまま入れる）
 *   - 対象になるかは断定しない。最後は市町村・問い合わせ先で確かめる前提
 * heteml: その階層の .htaccess に `AddHandler php-script .php`。PHP 8 だけで動く（DB も要らない）。
 */
declare(strict_types=1);
mb_internal_encoding('UTF-8');
@include_once __DIR__ . '/simpletrack.php';

$SITE = 'Kurage 被災者支援ナビ';
$DIR  = __DIR__ . '/khisai_data';
$LOGO = 'https://exbridge.jp/images/logo-mark-128.png';
$CFG  = [];
if (is_file(__DIR__ . '/khisai_config.php')) { $CFG = (array)(include __DIR__ . '/khisai_config.php'); }
$SELF = (string)($CFG['self'] ?? ($_SERVER['SCRIPT_NAME'] ?? '/khisai.php'));
$ORIGIN = (string)($CFG['origin'] ?? ('https://' . ($_SERVER['HTTP_HOST'] ?? 'kurage.exbridge.jp')));
$OGP  = (string)($CFG['ogp'] ?? ($ORIGIN . '/images/ogp/khisai.png'));
$PROMO = (bool)($CFG['promo'] ?? true);
const NOTE = 'このページは、内閣府（防災担当）「被災者支援に関する各種制度の概要」（令和8年6月1日現在）の内容を、状況から探せるように並べ直したものです。制度の本文はPDFのまま載せています。対象になるかどうかや、いまの受付状況は、お住まいの市町村や各制度の問い合わせ先で必ず確かめてください。';

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function u($p) { global $SELF; return $SELF . $p; }
function jfile($f) { global $DIR; $p = $DIR . '/' . $f; return is_file($p) ? (json_decode((string)file_get_contents($p), true) ?: []) : []; }

$PD = jfile('programs.json');
$P = []; foreach (($PD['programs'] ?? []) as $p) { $P[$p['id']] = $p; }
$SD = jfile('situations.json');
$SEC = $SD['sections'] ?? [];
$IMGT = $SD['image_tables'] ?? [];
$SIT = []; foreach ($SEC as $s) { foreach ($s['items'] as $it) { $it['section'] = $s['name']; $SIT[$it['key']] = $it; } }
if (!$P) { http_response_code(503); header('Content-Type: text/plain; charset=UTF-8'); echo 'データがありません。scripts/extract.py と scripts/situations.py を動かしてください。'; exit; }

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (strpos($path, $SELF) === 0) { $path = substr($path, strlen($SELF)); }
$path = '/' . trim(rawurldecode((string)$path), '/');
$path = $path === '/' ? '' : $path;
// /sitemaps/<製品>.xml（kurage_web/.htaccess の書き換え）で来たらサイトマップを返す。
// Google は「<製品>.php/sitemap.xml」の形を一度も取得しなかったため（2026-12-18）。
if (preg_match('#^/sitemaps/[a-z0-9]+\.xml$#', (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH))) { $path = '/sitemap.xml'; }

// ── 規則（PDF の本文に書いてあることだけを印にする） ──
function badges(array $p): array {
    $t = ($p['content'] ?? '') . ($p['who'] ?? '');
    $b = [];
    if (preg_match('/罹災証明|り災証明/u', $t)) $b[] = ['warn', '罹災証明書が関係（本文に記載）'];
    if (strpos($t, '災害救助法') !== false) $b[] = ['info', '災害救助法が適用された市町村'];
    if (preg_match('/所得制限|所得が一定|所得要件/u', $t)) $b[] = ['info', '所得の要件あり（本文に記載）'];
    if (($p['type'] ?? '') === 'gov') $b[] = ['gov', '自治体が行う事業（住民が申請するものではありません）'];
    return $b;
}
function short(string $s, int $n = 120): string { $s = str_replace("\n", ' ', $s); return mb_strlen($s) > $n ? mb_substr($s, 0, $n) . '…' : $s; }
function pick(array $keys): array {
    global $SIT, $P;
    $ids = []; $by = [];
    foreach ($keys as $k) { if (!isset($SIT[$k])) continue; foreach ($SIT[$k]['programs'] as $id) { if (!isset($ids[$id])) { $ids[$id] = true; $by[$k][] = $id; } } }
    return $by;
}

// ── 画面の部品 ──
function jsonld(array $a) { echo '<script type="application/ld+json">' . json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>'; }

function head_html(string $title, string $desc, string $canon, array $crumbs = [], array $faq = []) {
    global $SITE, $OGP, $ORIGIN, $SELF, $LOGO;
    $url = $ORIGIN . $SELF . $canon;
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . h($title) . '</title><meta name="description" content="' . h($desc) . '"><link rel="canonical" href="' . h($url) . '">';
    echo '<meta property="og:type" content="website"><meta property="og:site_name" content="' . h($SITE) . '"><meta property="og:title" content="' . h($title) . '">'
       . '<meta property="og:description" content="' . h($desc) . '"><meta property="og:url" content="' . h($url) . '"><meta property="og:image" content="' . h($OGP) . '">'
       . '<meta property="og:locale" content="ja_JP"><meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="' . h($OGP) . '">';
    echo '<link rel="icon" href="https://kurage.exbridge.jp/images/kurage-mascot-cutout-300.webp">';
    jsonld(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $SITE, 'url' => $ORIGIN . $SELF . '/']);
    if ($crumbs) {
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => $SITE, 'item' => $ORIGIN . $SELF . '/']];
        foreach ($crumbs as $i => $c) { $items[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $c[0], 'item' => $ORIGIN . $SELF . $c[1]]; }
        jsonld(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items]);
    }
    if ($faq) {
        jsonld(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
            return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]]; }, $faq)]);
    }
    echo '<style>'
       . ':root{--ink:#12202f;--mut:#5d6b7a;--teal:#0a9a8f;--teal-d:#087f76;--teal-l:#e6f4f2;--line:#dfe7ec;--bg:#f5f8fa;--amber:#b7791f;--amber-l:#fdf6e3;--gov:#eef2f6}'
       . '*{box-sizing:border-box}html{color-scheme:light}html,body{overflow-x:hidden;max-width:100%}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.85 "Noto Sans JP",system-ui,sans-serif}'
       . 'img,table{max-width:100%}a{color:var(--teal-d);overflow-wrap:anywhere}.wrap{width:min(960px,100% - 32px);margin:0 auto}'
       . 'header.top{background:#fff;border-bottom:1px solid var(--line)}header.top .wrap{display:flex;align-items:center;gap:12px;flex-wrap:wrap;min-height:58px}'
       . '.brand{display:flex;align-items:center;gap:8px;font-weight:800;color:var(--ink);text-decoration:none}.brand img{width:32px;height:32px;object-fit:contain}'
       . 'nav{display:flex;flex-wrap:wrap;gap:4px 14px}nav a{color:var(--mut);text-decoration:none;font-size:14px;font-weight:600}'
       . 'main{padding:20px 0 44px}h1{font-size:clamp(21px,4.2vw,30px);line-height:1.4;margin:0 0 10px;text-wrap:balance}h2{font-size:19px;margin:28px 0 10px;border-left:5px solid var(--teal);padding-left:10px}h3{font-size:16px;margin:0 0 4px}'
       . '.lead{margin:0 0 14px}.mut{color:var(--mut)}.crumb{font-size:13px;color:var(--mut);margin-bottom:8px}.crumb a{color:var(--mut)}'
       . '.panel{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px;margin:14px 0}'
       . '.hero{background:linear-gradient(135deg,#e6f4f2,#fff);border:1px solid #bfe3dd}'
       . '.btn{display:inline-block;background:var(--teal);color:#fff;border:0;border-radius:10px;padding:12px 20px;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}.btn.ghost{background:#fff;color:var(--teal-d);border:1px solid var(--line)}'
       . 'fieldset{border:0;margin:0 0 10px;padding:0}legend{font-weight:800;margin-bottom:6px}'
       . '.opts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:8px}'
       . '.opts label{display:flex;gap:8px;align-items:flex-start;background:#fff;border:1px solid var(--line);border-radius:10px;padding:9px 11px;cursor:pointer;font-size:15px;line-height:1.5}'
       . '.opts input{margin-top:4px;flex:none;width:18px;height:18px}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px;margin:10px 0}.card.gov{background:var(--gov)}'
       . '.card .meta{font-size:13px;color:var(--mut)}.card dl{margin:8px 0 0}.card dt{font-size:12.5px;font-weight:800;color:var(--mut);margin-top:8px}.card dd{margin:2px 0 0;white-space:pre-line;font-size:15px;overflow-wrap:anywhere}'
       . '.bd{display:inline-block;font-size:12px;font-weight:700;border-radius:999px;padding:2px 9px;margin:4px 6px 0 0}.bd.warn{background:var(--amber-l);color:#8a5a12;border:1px solid #efd9ad}.bd.info{background:var(--teal-l);color:var(--teal-d)}.bd.gov{background:#e8ecf1;color:#46566a}'
       . '.note{background:var(--amber-l);border-left:4px solid var(--amber);padding:10px 12px;border-radius:8px;font-size:14px;margin:10px 0}'
       . '.src{font-size:12.5px;color:var(--mut);overflow-wrap:anywhere}.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table.t{border-collapse:collapse;width:100%;font-size:14px}table.t td,table.t th{border:1px solid var(--line);padding:6px 8px;text-align:left;vertical-align:top;white-space:pre-line}'
       . '.chips{display:flex;flex-wrap:wrap;gap:8px}.chips a{display:inline-block;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 12px;text-decoration:none;font-size:14px;color:var(--ink)}'
       . '.chat{border:2px solid #bfe3dd}.chat .log{max-height:420px;overflow-y:auto;margin:8px 0}.chat .m{padding:8px 12px;border-radius:10px;margin:6px 0;white-space:pre-wrap;overflow-wrap:anywhere}.chat .u{background:#eef2f6;margin-left:15%}.chat .a{background:var(--teal-l);margin-right:10%}'
       . '.chat textarea{width:100%;min-height:62px;font:inherit;padding:10px;border:2px solid var(--line);border-radius:10px}'
       . 'footer{border-top:1px solid var(--line);background:#fff;padding:18px 0;font-size:13px;color:var(--mut)}'
       . '</style></head><body><header class="top"><div class="wrap"><a class="brand" href="' . h($SELF . '/') . '"><img src="' . h($LOGO) . '" width="32" height="32" alt="株式会社エクスブリッジ">' . h($SITE) . '</a><nav>';
    foreach (['/' => '状況から探す', '/rissai' => '罹災証明書', '/seido' => '制度の一覧', '/madoguchi' => '相談窓口', '/about' => 'このサイトについて'] as $p => $t) {
        echo '<a href="' . h(u($p)) . '">' . h($t) . '</a>';
    }
    echo '</nav></div></header><main><div class="wrap">';
    if ($crumbs) {
        echo '<div class="crumb"><a href="' . h(u('/')) . '">' . h($SITE) . '</a>';
        foreach ($crumbs as $c) echo ' / <a href="' . h(u($c[1])) . '">' . h($c[0]) . '</a>';
        echo '</div>';
    }
}

function foot_html() {
    global $PD, $PROMO;
    echo '<h2>出典と注意</h2><div class="panel src"><p>出典: ' . h($PD['source'] ?? '') . '（<a href="' . h($PD['source_url'] ?? '') . '">PDF</a>）。'
       . h($PD['license'] ?? '') . 'に基づき、表を並べ直して利用しています（加工あり）。</p><p>' . h(NOTE) . '</p></div>';
    if ($PROMO) echo '<div class="panel"><p><b>自治体・議員事務所・支援団体の方へ</b>　この仕組みは、市町村独自の支援制度を足して、地域版として自分たちのサイトに置けます。災害のたびに「どの支援が使えるか」を住民が自分で引ける形にします。</p>'
       . '<p><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=khisai">相談する（無料）</a></p></div>';
    echo '</div></main><footer><div class="wrap">Kurage 被災者支援ナビ（khisai）｜株式会社エクスブリッジ（名古屋）｜<a href="' . h(u('/about')) . '">このサイトについて</a>｜<a href="' . h(u('/llms.txt')) . '">llms.txt</a></div></footer>';
    // 再販パートナー募集の枠（中身は kurage_web/partner-bar.js）。当社の公開先でだけ読む（配布版を置いたサイトからは当社へ通信しない）
    if (($_SERVER['HTTP_HOST'] ?? '') === 'kurage.exbridge.jp') {
        // 店の商品ページへのリンクを HTML に直接（2026-11-01）。partner-bar.js は JS なので、ChatGPT や検索エンジンの巡回には見えない。
        // ChatGPT から人が来る kurage のシステムで、店にリンクしていなかったのはここだけだった
        echo '<div class="wrap" style="padding:0 0 18px;font-size:13px"><a href="https://kappstore.exbridge.jp/app.php?id=a2ddb1f2961a74d8#ref=khisai-foot">このシステムを自社のサイトに置く（Kurage App Store・税込110,000円）</a></div>';
        echo '<script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    }
    echo '</body></html>';
}

function pick_form(array $sel = []) {
    global $SEC;
    echo '<form class="panel hero" method="get" action="' . h(u('/check')) . '" id="pick">';
    foreach ($SEC as $s) {
        echo '<fieldset><legend>' . h($s['name']) . '</legend><div class="opts">';
        foreach ($s['items'] as $it) {
            echo '<label><input type="checkbox" name="s[]" value="' . h($it['key']) . '"' . (in_array($it['key'], $sel, true) ? ' checked' : '') . '>' . h($it['label']) . '</label>';
        }
        echo '</div></fieldset>';
    }
    echo '<button class="btn" type="submit">使える制度を見る</button> <span class="src">いくつ選んでもかまいません。</span></form>';
}

function chat_box(array $sel = [], string $ph = '') {
    echo '<div class="panel chat" id="chat"><h2 style="margin-top:0">AIに聞く</h2>'
       . '<p class="src">答えの材料は、このサイトに載せている制度の本文（内閣府のPDF）だけです。AIはそれを言い換えます。答えには、もとになったページ（p.）を付けます。</p>'
       . '<div class="log" id="chat-log" aria-live="polite"></div>'
       . '<textarea id="chat-msg" placeholder="' . h($ph ?: '例: 家が準半壊と言われた。修理に使える支援は？／屋根にブルーシートを張ってもらえる？') . '" aria-label="質問"></textarea>'
       . '<p style="margin:8px 0 0"><button class="btn" id="chat-send" type="button">聞く</button></p></div>';
    echo "<script>(function(){var s=document.getElementById('chat-send'),m=document.getElementById('chat-msg'),l=document.getElementById('chat-log'),sel=" . json_encode(array_values($sel)) . ";"
       . "function add(t,c){var d=document.createElement('div');d.className='m '+c;d.textContent=t;l.appendChild(d);l.scrollTop=l.scrollHeight;return d}"
       . "s.onclick=function(){var msg=m.value.trim();if(!msg){m.focus();return}var f=document.getElementById('pick');if(f){sel=[].map.call(f.querySelectorAll('input:checked'),function(x){return x.value})}"
       . "add(msg,'u');m.value='';var w=add('調べています…','a');s.disabled=true;"
       . "fetch('" . u('/chat') . "',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({msg:msg,s:sel})}).then(function(r){return r.json()}).then(function(j){w.textContent=j.answer||j.error||'答えを作れませんでした'}).catch(function(){w.textContent='通信に失敗しました。少し待ってからもう一度どうぞ'}).finally(function(){s.disabled=false})}})();</script>";
}

function table_html(array $rows) {
    echo '<div class="scroll-x"><table class="t">';
    foreach ($rows as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>' . h($c) . '</td>'; echo '</tr>'; }
    echo '</table></div>';
}

function card(array $p, bool $full = false) {
    global $IMGT, $PD;
    echo '<div class="card' . (($p['type'] ?? '') === 'gov' ? ' gov' : '') . '"><h3><a href="' . h(u('/seido/' . $p['id'])) . '">' . h($p['name']) . '</a></h3>'
       . '<div class="meta">' . h($p['kind'] ?? '') . (isset($p['kind']) ? '・' : '') . 'PDF p.' . h($p['page']) . '</div>';
    foreach (badges($p) as $b) echo '<span class="bd ' . h($b[0]) . '">' . h($b[1]) . '</span>';
    echo '<dl>';
    if (!empty($p['content'])) echo '<dt>制度の内容</dt><dd>' . h($full ? $p['content'] : short($p['content'], 160)) . '</dd>';
    if ($full && isset($IMGT[$p['id']])) {
        $it = $IMGT[$p['id']];
        echo '<dd><p class="src">' . h($it['caption']) . '</p><img src="' . h(u('/img/' . basename($it['image']))) . '" alt="' . h($p['name'] . 'の' . $it['caption']) . '" loading="lazy" style="width:100%;height:auto;border:1px solid var(--line);border-radius:8px">';
        echo '<p class="src">同じ表を文字にしたもの（PDFの画像から書き写し）</p>'; table_html($it['rows']); echo '</dd>';
    }
    if ($full && !empty($p['tables'])) { echo '<dd>'; foreach ($p['tables'] as $t) table_html($t); echo '</dd>'; }
    if (!empty($p['who'])) echo '<dt>活用できる方</dt><dd>' . h($full ? $p['who'] : short($p['who'], 140)) . '</dd>';
    if (!empty($p['contact'])) echo '<dt>お問い合わせ</dt><dd>' . h($p['contact']) . '</dd>';
    echo '</dl>';
    if (!$full) echo '<p style="margin:8px 0 0"><a href="' . h(u('/seido/' . $p['id'])) . '">全文を読む（p.' . h($p['page']) . '）</a></p>';
    echo '</div>';
}

function rissai_box() {
    echo '<div class="note"><b>まず罹災証明書を。</b> 住まいの支援の多くは、市町村が出す「罹災証明書」の被害の程度（全壊・大規模半壊・中規模半壊・半壊・準半壊など）で対象が決まります。'
       . '<a href="' . h(u('/rissai')) . '">罹災証明書と被害の程度の決め方</a></div>';
}

// ── AIチャット（gemma4・当社の中継。DeepSeek は使わない） ──
function ngrams(string $s): array { $s = preg_replace('/[\s、。・（）()「」]/u', '', $s); $g = []; $n = mb_strlen($s); for ($i = 0; $i < $n - 1; $i++) { $g[mb_substr($s, $i, 2)] = true; } return $g; }
function retrieve(string $msg, array $sel): array {
    global $P, $SIT;
    $score = [];
    foreach ($sel as $k) { if (isset($SIT[$k])) foreach ($SIT[$k]['programs'] as $id) { $score[$id] = ($score[$id] ?? 0) + 3; } }
    $q = ngrams($msg);
    foreach ($P as $id => $p) {
        $hit = 0; $name = ngrams($p['name']); $body = ngrams(($p['content'] ?? '') . ($p['who'] ?? ''));
        foreach ($q as $g => $_) { if (isset($name[$g])) $hit += 3; elseif (isset($body[$g])) $hit += 0.3; }
        if ($hit > 0) $score[$id] = ($score[$id] ?? 0) + $hit;
    }
    arsort($score);
    return array_slice(array_keys($score), 0, 6);
}
function ask_ai(string $facts, string $msg): ?string {
    global $CFG;
    $base = (string)($CFG['relay_base'] ?? ''); $token = (string)($CFG['relay_token'] ?? '');
    if ($base === '') return null;
    $sys = "あなたは市役所の被災者支援の窓口のように、支援制度をやさしく説明する係です。\n"
         . "答えに使ってよいのは【制度の本文】だけです。書いていない金額・要件・期限・手続きを作ってはいけません。\n"
         . "制度名を挙げるときは、必ず後ろに（p.ページ）を付けてください。\n"
         . "対象になるかを断定せず、最後はお住まいの市町村か、各制度のお問い合わせ先で確かめるよう一言添えてください。\n"
         . "質問に被害の程度（全壊・大規模半壊・中規模半壊・半壊・準半壊など）があるときは、その程度が制度の「活用できる方」か「内容」にはっきり書かれている制度だけを挙げてください。書かれていない制度は、対象として挙げてはいけません。\n"
         . "【制度の本文】に答えが無いときは、無いと正直に言ってください。日本語で、5〜8文で答えてください。";
    $body = json_encode(['model' => (string)($CFG['model'] ?? 'gemma4:12b-it-qat'), 'temperature' => 0.2, 'max_tokens' => 900, 'reasoning_effort' => 'none',
        'messages' => [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => "【制度の本文】\n{$facts}\n【質問】\n{$msg}"]]], JSON_UNESCAPED_UNICODE);
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 90, 'ignore_errors' => true,
        'header' => "Content-Type: application/json\r\n" . ($token !== '' ? "Authorization: Bearer {$token}\r\n" : ''), 'content' => $body]]);
    $res = @file_get_contents(rtrim($base, '/') . '/chat/completions', false, $ctx);
    if ($res === false) return null;
    $j = json_decode($res, true);
    return $j['choices'][0]['message']['content'] ?? null;
}

function sel_from_query(): array {
    $s = $_GET['s'] ?? [];
    if (is_string($s)) $s = explode(',', $s);
    global $SIT;
    return array_values(array_filter(array_map('strval', (array)$s), function ($k) use ($SIT) { return isset($SIT[$k]); }));
}

// ── robots / sitemap / llms / api / chat / img ──
if (preg_match('#^/img/([a-z0-9._-]+\.png)$#', $path, $m) && is_file($DIR . '/img/' . $m[1])) {
    header('Content-Type: image/png'); header('Cache-Control: public, max-age=604800'); readfile($DIR . '/img/' . $m[1]); exit;
}
if ($path === '/robots.txt') { header('Content-Type: text/plain; charset=UTF-8'); echo "User-agent: *\nAllow: /\nDisallow: " . u('/chat') . "\nSitemap: {$ORIGIN}{$SELF}/sitemap.xml\n"; exit; }
if ($path === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=UTF-8');
    $lm = date('Y-m-d', (int)@filemtime($DIR . '/programs.json'));
    $urls = ['/', '/seido', '/rissai', '/madoguchi', '/about'];
    foreach ($SIT as $k => $_) $urls[] = '/jokyo/' . $k;
    foreach ($P as $id => $p) if ($id !== 'rissai') $urls[] = '/seido/' . $id;
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($urls as $p) echo '<url><loc>' . h($ORIGIN . $SELF . $p) . '</loc><lastmod>' . $lm . '</lastmod></url>';
    echo '</urlset>'; exit;
}
if ($path === '/llms.txt') {
    header('Content-Type: text/plain; charset=UTF-8');
    echo "# Kurage 被災者支援ナビ（khisai）\n\n> 災害で被害を受けた人が使える国の支援制度（約" . count($P) . "件）を、いまの状況（家族の死亡・負傷、当面の生活資金、子どもの就学、税金・保険料、住まいの再建・修理、仕事・事業）から引けるようにしたものです。\n\n"
       . "- 出典: {$PD['source']}（{$PD['source_url']}）。{$PD['license']}。制度の本文はPDFのまま。\n"
       . "- 状況と制度の対応は、PDFの目次の対応表をそのまま使う。対象になるかは断定しない。\n"
       . "- 住まいの支援の多くは、市町村が出す罹災証明書の被害の程度（全壊・大規模半壊・中規模半壊・半壊・準半壊）で対象が決まる。\n\n## ページ\n";
    foreach ($SIT as $k => $it) echo "- {$it['label']}: {$ORIGIN}{$SELF}/jokyo/{$k}\n";
    echo "- 罹災証明書: {$ORIGIN}{$SELF}/rissai\n- 制度の一覧: {$ORIGIN}{$SELF}/seido\n- JSON: {$ORIGIN}{$SELF}/api?s=状況キー（カンマ区切り）\n";
    exit;
}
if ($path === '/api') {
    header('Content-Type: application/json; charset=UTF-8'); header('Access-Control-Allow-Origin: *');
    $sel = sel_from_query();
    if (!$sel) { http_response_code(400); echo json_encode(['error' => 's に状況のキーを入れてください', 'situations' => array_map(function ($it) { return $it['label']; }, $SIT)], JSON_UNESCAPED_UNICODE); exit; }
    $out = [];
    foreach (pick($sel) as $k => $ids) { foreach ($ids as $id) { $out[] = ['situation' => $SIT[$k]['label']] + $P[$id]; } }
    echo json_encode(['source' => $PD['source'], 'source_url' => $PD['source_url'], 'note' => NOTE, 'programs' => $out], JSON_UNESCAPED_UNICODE); exit;
}
if ($path === '/chat') {
    header('Content-Type: application/json; charset=UTF-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{"error":"POSTで送ってください"}'; exit; }
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $msg = mb_substr(trim((string)($in['msg'] ?? '')), 0, 300);
    $sel = array_values(array_filter(array_map('strval', (array)($in['s'] ?? [])), function ($k) use ($SIT) { return isset($SIT[$k]); }));
    if ($msg === '') { http_response_code(400); echo json_encode(['error' => '質問を入れてください'], JSON_UNESCAPED_UNICODE); exit; }
    $ip = preg_replace('/[^0-9a-f.:]/i', '', (string)($_SERVER['REMOTE_ADDR'] ?? '')); $rf = sys_get_temp_dir() . '/khisai_rate_' . md5($ip);
    $hits = array_filter(explode(',', (string)@file_get_contents($rf)), function ($t) { return (int)$t > time() - 600; });
    if (count($hits) >= 15) { http_response_code(429); echo json_encode(['error' => '短い時間に多くの質問がありました。10分ほど待ってからどうぞ'], JSON_UNESCAPED_UNICODE); exit; }
    $hits[] = time(); @file_put_contents($rf, implode(',', $hits));
    $ids = retrieve($msg, $sel);
    if (preg_match('/罹災|り災|全壊|半壊|準半壊|被害の程度/u', $msg)) array_unshift($ids, 'rissai');
    $facts = '';
    foreach (array_unique($ids) as $id) {
        $p = $P[$id] ?? null; if (!$p) continue;
        $facts .= "■{$p['name']}（p.{$p['page']}）\n" . (isset($p['kind']) ? "種類: {$p['kind']}\n" : '') . '内容: ' . mb_substr((string)($p['content'] ?? ''), 0, 700) . "\n"
               . (isset($IMGT[$id]) ? '支給額の表: ' . implode(' / ', array_map(function ($r) { return implode(' ', array_filter($r)); }, $IMGT[$id]['rows'])) . "\n" : '')
               . (isset($p['who']) ? '活用できる方: ' . mb_substr($p['who'], 0, 500) . "\n" : '') . (isset($p['contact']) ? "問い合わせ: {$p['contact']}\n" : '') . "\n";
    }
    // 被害の程度が質問にあれば、その語が本文に書かれている制度を規則で拾って先に示す（AIの判断に任せない）
    $lv = '';
    foreach (['大規模半壊', '中規模半壊', '準半壊', '一部損壊', '全壊', '半壊'] as $w) { if (mb_strpos($msg, $w) !== false) { $lv = $w; break; } }
    $rule = '';
    if ($lv !== '') {
        $re = $lv === '半壊' ? '/(?<!大規模|中規模|準)半壊/u' : '/' . preg_quote($lv, '/') . '/u';
        $hit = [];
        foreach ($P as $id => $p) { if ($id === 'rissai' || ($p['type'] ?? '') !== 'program') continue; if (preg_match($re, ($p['who'] ?? '') . ($p['content'] ?? '') . (isset($IMGT[$id]) ? json_encode($IMGT[$id]['rows'], JSON_UNESCAPED_UNICODE) : ''))) $hit[] = $p['name'] . '（p.' . $p['page'] . '）'; }
        $rule = $hit ? "制度の本文に「{$lv}」と書かれている制度: " . implode('、', $hit) . "\n\n" : "制度の本文に「{$lv}」と書かれている制度はありませんでした。\n\n";
    }
    $ans = $facts !== '' ? ask_ai($facts, $msg) : null;
    if ($ans !== null) $ans = $rule . $ans;
    if ($ans === null) {
        $names = array_map(function ($id) use ($P) { return isset($P[$id]) ? $P[$id]['name'] . '（p.' . $P[$id]['page'] . '）' : ''; }, $ids);
        $ans = $rule . ($names ? "関係しそうな制度: " . implode('、', array_filter($names)) . "\n（AIの説明はいまつながりません。各制度のページで本文を確かめてください。）" : '当てはまる制度を見つけられませんでした。状況を選んでから聞くと探しやすくなります。');
    }
    echo json_encode(['answer' => trim($ans) . "\n\n※ 対象になるかは、お住まいの市町村や各制度の問い合わせ先で必ず確かめてください。", 'programs' => array_values(array_unique($ids))], JSON_UNESCAPED_UNICODE); exit;
}

// ── ページ ──
if ($path === '') {
    $faq = [['被災したとき、どんな支援制度がありますか？', '国の制度だけで約80あり、家族の死亡・負傷、当面の生活資金、子どもの就学、税金や保険料の減免、住まいの再建や修理、仕事・事業の再建に分かれています。このサイトでいまの状況を選ぶと、使える制度だけを内閣府の資料の本文のまま一覧にします。'],
            ['住まいの支援を受けるには何が必要ですか？', '多くの制度は、市町村が交付する罹災証明書の被害の程度（全壊・大規模半壊・中規模半壊・半壊・準半壊など）で対象が決まります。まず市町村に罹災証明書を申請してください。'],
            ['ここに載っていない支援はありますか？', 'あります。このサイトは国の制度（内閣府の資料）をまとめたものです。都道府県や市町村が独自に行う支援、民間の支援は含みません。お住まいの市町村のサイトや窓口で確かめてください。']];
    head_html('被災者支援制度を状況から探す｜使える支援が一覧でわかる', '台風・大雨・地震で被災したとき、国の支援制度（約80）から、いまの状況（家が壊れた・生活資金・子どもの学校・税金や保険料・仕事）に合うものだけを内閣府の資料の本文のまま一覧にします。罹災証明書の見方と、AIへの質問も。', '/', [], $faq);
    echo '<h1>被災したとき、使える支援制度を状況から探す</h1><p class="lead">内閣府の「被災者支援に関する各種制度の概要」は61ページあります。いまの状況を選ぶと、使える制度だけを、資料の本文のまま並べます。</p>';
    rissai_box();
    pick_form();
    chat_box();
    echo '<h2>状況から探す</h2>';
    foreach ($SEC as $s) { echo '<h3 style="margin-top:14px">' . h($s['name']) . '</h3><div class="chips">'; foreach ($s['items'] as $it) echo '<a href="' . h(u('/jokyo/' . $it['key'])) . '">' . h($it['label']) . '</a>'; echo '</div>'; }
    echo '<h2>よくある質問</h2>'; foreach ($faq as $f) echo '<div class="panel"><h3>' . h($f[0]) . '</h3><p style="margin:0">' . h($f[1]) . '</p></div>';
    foot_html(); exit;
}

if ($path === '/check') {
    $sel = sel_from_query();
    if (!$sel) { header('Location: ' . u('/')); exit; }
    header('X-Robots-Tag: noindex');
    $by = pick($sel); $n = array_sum(array_map('count', $by));
    head_html('選んだ状況で使える支援制度（' . $n . '件）', '選んだ状況で使える国の被災者支援制度の一覧です。', '/', [['状況から探す', '/']]);
    echo '<h1>使える支援制度（' . $n . '件）</h1>';
    rissai_box();
    if (in_array('oukyu', $sel, true)) echo '<div class="note">応急修理は「都道府県等が、修理業者を通じて実施します」（p.29）。自分で先に業者に頼んだ場合について、政府は国会で「既に工事に取りかかっているけれどもまだ支払いに至っていない場合については、契約の変更等が可能であれば応急修理の対象として差し支えない」「既に工事が終了して料金を支払ってしまった場合」は対象にできない、と答えています（2019年11月28日 衆議院 災害対策特別委員会）。<b>業者に払う前に、市町村に相談してください。</b> <a href="https://kokkai.ndl.go.jp/txt/120004339X00420191128/77">会議録</a>・<a href="https://xb4g.com/giin/tracker/rissai-shomei?ref=khisai">国会での議論</a></div>';
    foreach ($by as $k => $ids) { echo '<h2>' . h($SIT[$k]['label']) . '</h2>'; foreach ($ids as $id) card($P[$id]); }
    chat_box($sel, '選んだ状況について質問（例: 準半壊だとどれが使える？ 締め切りは？）');
    echo '<h2>選び直す</h2>'; pick_form($sel);
    foot_html(); exit;
}

if (preg_match('#^/jokyo/([a-z-]+)$#', $path, $m) && isset($SIT[$m[1]])) {
    $it = $SIT[$m[1]]; $ids = $it['programs'];
    $names = array_map(function ($id) use ($P) { return $P[$id]['name']; }, $ids);
    $title = '被災後「' . $it['label'] . '」ときの支援制度';
    $desc = '被災して「' . $it['label'] . '」ときに使える国の支援制度' . count($ids) . '件（' . mb_substr(implode('、', $names), 0, 60) . '…）を、内閣府の資料の本文のまま。対象・問い合わせ先・ページつき。';
    $faq = [['「' . $it['label'] . '」ときに使える制度は？', implode('、', $names) . 'があります（内閣府「被災者支援に関する各種制度の概要」）。']];
    head_html($title, $desc, '/jokyo/' . $m[1], [[$it['section'], '/'], [$it['label'], '/jokyo/' . $m[1]]], $faq);
    echo '<h1>' . h($it['label']) . '</h1><p class="lead">被災して「' . h($it['label']) . '」とき、国の支援制度は' . count($ids) . '件あります。内閣府の資料の目次の対応表どおりに並べています。</p>';
    if ($it['section'] === '住まい') rissai_box();
    if ($m[1] === 'oukyu') echo '<div class="note">応急修理は「都道府県等が、修理業者を通じて実施します」（p.29）。自分で先に業者に頼んだ場合について、政府は国会で「既に工事に取りかかっているけれどもまだ支払いに至っていない場合については、契約の変更等が可能であれば応急修理の対象として差し支えない」「既に工事が終了して料金を支払ってしまった場合」は対象にできない、と答えています（2019年11月28日 衆議院 災害対策特別委員会）。<b>業者に払う前に、市町村に相談してください。</b> <a href="https://kokkai.ndl.go.jp/txt/120004339X00420191128/77">会議録</a>・<a href="https://xb4g.com/giin/tracker/rissai-shomei?ref=khisai">国会での議論</a></div>';
    foreach ($ids as $id) card($P[$id]);
    chat_box([$m[1]], '「' . $it['label'] . '」について質問');
    echo '<h2>ほかの状況</h2><div class="chips">'; foreach ($SIT as $k => $o) if ($k !== $m[1]) echo '<a href="' . h(u('/jokyo/' . $k)) . '">' . h($o['label']) . '</a>'; echo '</div>';
    foot_html(); exit;
}

if (preg_match('#^/seido/([a-z0-9-]+)$#', $path, $m) && isset($P[$m[1]]) && $m[1] !== 'rissai') {
    $p = $P[$m[1]];
    $in = []; foreach ($SIT as $k => $it) if (in_array($m[1], $it['programs'], true)) $in[$k] = $it;
    $desc = mb_substr(str_replace("\n", '', ($p['content'] ?? '') ), 0, 100);
    $faq = [];
    if (!empty($p['who'])) $faq[] = [$p['name'] . 'はだれが使えますか？', short($p['who'], 300)];
    if (!empty($p['contact'])) $faq[] = [$p['name'] . 'の問い合わせ先は？', $p['contact']];
    // 長い名前は、括弧の中の通称（「住宅の応急修理」など）のほうが検索される言い方なので、題名はそちらを使う
    $tname = $p['name'];
    if (mb_strlen($tname) > 22 && preg_match('/^(.+)（([^（）]{4,})）$/u', $tname, $mm)) $tname = $mm[2];
    head_html(mb_substr($tname, 0, 24) . '｜被災者支援制度', $desc, '/seido/' . $m[1], [['制度の一覧', '/seido'], [$p['name'], '/seido/' . $m[1]]], $faq);
    echo '<h1>' . h($p['name']) . '</h1>';
    if ($in) { echo '<p class="src">こんなときの制度: '; foreach ($in as $k => $it) echo '<a href="' . h(u('/jokyo/' . $k)) . '">' . h($it['label']) . '</a>　'; echo '</p>'; }
    card($p, true);
    echo '<p class="src">出典: ' . h($PD['source']) . ' p.' . h($p['page']) . '（<a href="' . h($PD['source_url']) . '#page=' . h($p['pdf_page']) . '">PDFの該当ページ</a>）</p>';
    if (preg_match('/罹災証明|り災証明/u', ($p['content'] ?? '') . ($p['who'] ?? ''))) rissai_box();
    chat_box(array_keys($in), $p['name'] . 'について質問（例: 自分は対象？ どこに申し込む？）');
    foot_html(); exit;
}

if ($path === '/seido') {
    head_html('被災者支援制度の一覧（約100件）｜内閣府の資料より', '内閣府「被災者支援に関する各種制度の概要」に載っている被災者支援の制度・事業・相談窓口の一覧です。制度ごとに、内容・活用できる方・問い合わせ先を資料の本文のまま載せています。', '/seido', [['制度の一覧', '/seido']]);
    echo '<h1>被災者支援制度の一覧</h1>';
    $grp = ['program' => '住民が使える制度', 'gov' => '自治体が行う事業', 'window' => '相談窓口'];
    foreach ($grp as $t => $label) {
        echo '<h2>' . h($label) . '</h2><div class="chips">';
        foreach ($P as $id => $p) if (($p['type'] ?? '') === $t) echo '<a href="' . h(u('/seido/' . $id)) . '">' . h($p['name']) . '</a>';
        echo '</div>';
    }
    foot_html(); exit;
}

if ($path === '/madoguchi') {
    head_html('被災者が使える相談窓口｜こころ・法律・お金・暮らし', '被災したときに使える国の相談窓口（こころの健康相談、法テラス、事業資金相談ダイヤル、人権相談、よりそいホットラインなど）を、内閣府の資料の本文のまま載せています。', '/madoguchi', [['相談窓口', '/madoguchi']]);
    echo '<h1>相談窓口</h1>';
    foreach ($P as $id => $p) if (($p['type'] ?? '') === 'window' || in_array($p['name'], ['よりそいホットライン', 'ＮＨＫふれあいセンター', '消費者ホットライン１８８'], true)) card($p);
    foot_html(); exit;
}

if ($path === '/rissai') {
    $r = $P['rissai'];
    $faq = [['罹災証明書とは？', short($r['content'], 300)], ['全壊・半壊・準半壊はどう決まりますか？', '内閣府の「災害の被害認定基準」で、住家の損壊した部分の床面積の割合や、損害割合（全壊は50％以上、大規模半壊は40％台、中規模半壊は30％台、半壊は20％台、準半壊は10％台）で決まります。']];
    head_html('罹災証明書とは｜全壊・半壊・準半壊の決まり方', '罹災証明書は、市町村が住家の被害を調べて交付する「災害による被害の程度を証明する書面」で、多くの被災者支援制度の判断に使われます。全壊・大規模半壊・中規模半壊・半壊・準半壊の認定基準を内閣府の資料のまま載せています。', '/rissai', [['罹災証明書', '/rissai']], $faq);
    echo '<h1>罹災証明書と、被害の程度の決まり方</h1><div class="panel"><p style="margin:0;white-space:pre-line">' . h($r['content']) . '</p><p class="src">出典: 内閣府「被災者支援に関する各種制度の概要」p.' . h($r['page']) . '</p></div>';
    foreach (($r['tables'] ?? []) as $t) table_html($t);
    echo '<h2>罹災証明書が関係する制度</h2>';
    foreach ($P as $id => $p) if ($id !== 'rissai' && preg_match('/罹災証明|り災証明/u', ($p['content'] ?? '') . ($p['who'] ?? ''))) card($p);
    foot_html(); exit;
}

if ($path === '/about') {
    head_html('このサイトについて｜Kurage 被災者支援ナビ', 'Kurage 被災者支援ナビは、内閣府の被災者支援制度の資料を状況から引けるようにしたものです。何をして何をしないか、データの出典と、AIの使い方を説明します。', '/about', [['このサイトについて', '/about']]);
    echo '<h1>このサイトについて</h1><div class="panel"><p>内閣府（防災担当）の「被災者支援に関する各種制度の概要」は61ページのPDFで、制度は約80、相談窓口も入れると約100あります。どれが自分に当てはまるかを読み取るのは大変です。このサイトは、資料の目次にある「状況→制度」の対応表を使って、いまの状況に合う制度だけを並べます。株式会社エクスブリッジ（名古屋）が作っています。</p>'
       . '<h3>しないこと</h3><ul><li>対象になる・ならないを断定しません</li><li>制度の本文を書き換えません（PDFの表のまま）</li><li>都道府県・市町村が独自に行う支援は含みません</li></ul>'
       . '<h3>AIについて</h3><p>AIは当社のサーバーで動くモデル（gemma4）で、外部のAIサービスには送りません。材料は制度の本文だけで、答えにはページを付けます。</p></div>';
    foot_html(); exit;
}

http_response_code(404);
head_html('ページが見つかりません', 'お探しのページは見つかりませんでした。', '/');
echo '<h1>ページが見つかりません</h1>'; pick_form(); foot_html();
