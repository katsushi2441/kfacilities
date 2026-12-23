<?php
// Kurage 施設検索 (kfacilities) — kurage.exbridge.jp 上の公開入口。
// 検索アプリ（uvicorn）への透過プロキシ。UI は相対パスなので
// /kfacilities.php/ (末尾スラッシュ) を起点に PATH_INFO で中継する。
// バックエンド URL は同ディレクトリの kfacilities_config.php で定義する（リポジトリには含めない）
//   <?php define('KFACILITIES_BACKEND', 'http://あなたのサーバー:8000');
$__cfg = __DIR__ . '/kfacilities_config.php';
if (is_file($__cfg)) { require_once $__cfg; }
$BACKEND = defined('KFACILITIES_BACKEND') ? KFACILITIES_BACKEND : 'http://127.0.0.1:8000';

if (!isset($_SERVER['PATH_INFO']) || $_SERVER['PATH_INFO'] === '') {
    if (substr($_SERVER['REQUEST_URI'], -1) !== '/' && strpos($_SERVER['REQUEST_URI'], '?') === false) {
        header('Location: /kfacilities.php/', true, 302); exit;
    }
}
$path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '/';
$qs = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';

$ch = curl_init($BACKEND . $path . $qs);
// 受けたホスト名をそのまま渡す（当社の計測を出すかどうかを、アプリ側がこれで決める）
$__host = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
$headers = array('X-Forwarded-Proto: https', 'X-Forwarded-Host: ' . $__host);
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) { $headers[] = 'X-Forwarded-For: ' . $_SERVER['HTTP_X_FORWARDED_FOR']; }
elseif (!empty($_SERVER['REMOTE_ADDR'])) { $headers[] = 'X-Forwarded-For: ' . $_SERVER['REMOTE_ADDR']; }
if (!empty($_SERVER['HTTP_USER_AGENT'])) { $headers[] = 'User-Agent: ' . $_SERVER['HTTP_USER_AGENT']; }
curl_setopt_array($ch, array(
    CURLOPT_CUSTOMREQUEST => $_SERVER['REQUEST_METHOD'],
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
    CURLOPT_HTTPHEADER => $headers, CURLOPT_ENCODING => '',
    CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false,
));
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents('php://input'));
}
$res = curl_exec($ch);
if ($res === false) { http_response_code(502); header('Content-Type: text/plain; charset=utf-8');
    echo 'Kurage 施設検索のバックエンドに接続できません'; exit; }
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);
http_response_code($status);
foreach (explode("\r\n", substr($res, 0, $hsize)) as $h) {
    if (stripos($h, 'Content-Type:') === 0 || stripos($h, 'Cache-Control:') === 0) { header($h); }
}
$body = substr($res, $hsize);
// 当社の計測（simpletrack）と再販パートナー募集の枠は、当社の公開先（kurage.exbridge.jp）の HTML にだけ差し込む。
// 配布版を置いたサイトからは当社へ通信しない
if (stripos($ctype, 'text/html') !== false && ($_SERVER['HTTP_HOST'] ?? '') === 'kurage.exbridge.jp') {
    $tag = '<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);document.head.appendChild(s)})();</script>';
    // 再販パートナー募集の枠（中身は kurage_web/partner-bar.js。kurage.exbridge.jp 以外では何も出さない）
    $tag .= '<script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    $body = str_replace('</head>', $tag . '</head>', $body);
    // 関連する記事（バイブコーディング的仕事ブログ）。AI が引用するこのページからブログへ内部リンク（2026-11-04・当社の公開先だけ）
    if (($_SERVER['HTTP_HOST'] ?? '') === 'kurage.exbridge.jp' && @include_once __DIR__ . '/vibeblog_related.php') { $body = str_replace('</body>', vb_related(['施設', '公開データ', '名古屋市', 'PDF', '予約'], 'kfacilities') . '</body>', $body); }
}
echo $body;
