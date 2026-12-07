<?php
/* PetVerse storage helpers. Public data: data/*.json. Private data: data/private/*.php (JSON behind a PHP exit line, so it can never be read from the web). */
declare(strict_types=1);
if (!defined('PV_ROOT')) define('PV_ROOT', dirname(__DIR__));
const PV_PUBLIC = ['products', 'categories', 'collections', 'reviews', 'banners', 'site'];
const PV_PRIVATE = ['orders', 'bookings', 'users', 'secrets', 'rate', 'log', 'visits', 'pt_cache', 'push'];
const PV_GUARD = "<?php http_response_code(404); exit; ?>\n";

function pv_path(string $name): string {
  if (in_array($name, PV_PUBLIC, true)) return PV_ROOT . "/data/$name.json";
  if (in_array($name, PV_PRIVATE, true)) return PV_ROOT . "/data/private/$name.php";
  throw new RuntimeException('bad store');
}
function pv_read(string $name, $default = []) {
  $f = pv_path($name);
  if (!is_file($f) && in_array($name, PV_PUBLIC, true) && is_file(PV_ROOT . "/data/default/$name.json")) $f = PV_ROOT . "/data/default/$name.json";   // fresh install: shipped defaults
  if (!is_file($f)) return $default;
  $s = (string)file_get_contents($f);
  if (strpos($s, PV_GUARD) === 0) $s = substr($s, strlen(PV_GUARD));
  $d = json_decode($s, true);
  return $d === null ? $default : $d;
}
function pv_write(string $name, $data): void {
  $f = pv_path($name);
  if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true);
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | (in_array($name, PV_PUBLIC, true) ? JSON_PRETTY_PRINT : 0));
  if ($json === false) throw new RuntimeException('encode');
  $body = in_array($name, PV_PRIVATE, true) ? PV_GUARD . $json : $json;
  $tmp = $f . '.tmp' . bin2hex(random_bytes(3));
  file_put_contents($tmp, $body, LOCK_EX);
  rename($tmp, $f);
}
/* run fn(data) under an exclusive lock and save what it returns */
function pv_update(string $name, callable $fn, $default = []) {
  $lock = fopen(PV_ROOT . '/data/private/.lock-' . $name, 'c');
  flock($lock, LOCK_EX);
  try { $d = $fn(pv_read($name, $default)); pv_write($name, $d); return $d; }
  finally { flock($lock, LOCK_UN); fclose($lock); }
}
function pv_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }
function pv_phone(string $p): string { $d = preg_replace('/\D+/', '', $p); if (strpos($d, '880') === 0) $d = substr($d, 2); return $d; }
function pv_booking_clean(array $b): array {   // one service booking (grooming, vaccine, vet...)
  $c = fn($k, $n) => trim(mb_substr((string)($b[$k] ?? ''), 0, $n));
  $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['date'] ?? '')) ? (string)$b['date'] : '';
  return ['name' => $c('name', 80), 'phone' => pv_phone((string)($b['phone'] ?? '')), 'pet' => $c('pet', 40), 'service' => $c('service', 80),
    'date' => $date, 'time' => $c('time', 40), 'area' => $c('area', 200), 'note' => $c('note', 600)];
}
function pv_valid_phone(string $p): bool { return (bool)preg_match('/^01[3-9]\d{8}$/', $p); }
function pv_all_products(): array {
  $out = [];
  foreach (pv_read('products') as $k => $list) if (is_array($list)) foreach ($list as $j => $x) {
    $id = (string)($x['id'] ?? ($k . $j)); $x['id'] = $id; $x['_k'] = $k; $out[$id] = $x;
  }
  return $out;
}
function pv_http(string $url, array $opt = []): array {
  $ch = curl_init($url);
  $h = $opt['headers'] ?? [];
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $opt['timeout'] ?? 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => $h]);
  if (isset($opt['post'])) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $opt['post']); }
  $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  return ['code' => $code, 'body' => (string)$body, 'err' => $err];
}
/* SMS through any Bangladesh SMS gateway: the URL template uses {number} and {message} */
function pv_sms(string $number, string $msg): array {
  $sec = pv_read('secrets'); $tpl = (string)($sec['sms_url'] ?? '');
  if ($tpl === '' || !preg_match('~^https?://~', $tpl)) return ['ok' => false, 'msg' => 'SMS gateway not set'];
  $num = pv_phone($number); if (strlen($num) === 11) $num = '88' . $num;
  $url = str_replace(['{number}', '{message}'], [rawurlencode($num), rawurlencode($msg)], $tpl);
  $r = pv_http($url, ['timeout' => 12]);
  return ['ok' => $r['code'] >= 200 && $r['code'] < 300, 'msg' => substr($r['body'] ?: $r['err'], 0, 200)];
}
/* Telegram alert to the owner's phone (bot token + chat id in secrets) */
function pv_tg(string $text, string $photo = ''): array {
  $s = pv_read('secrets'); $tok = trim((string)($s['tg_token'] ?? '')); $chat = trim((string)($s['tg_chat'] ?? ''));
  if ($tok === '' || $chat === '') return ['ok' => false, 'msg' => 'Telegram not set'];
  $api = 'https://api.telegram.org/bot' . $tok . '/';
  if ($photo !== '') {
    $r = pv_http($api . 'sendPhoto', ['post' => ['chat_id' => $chat, 'photo' => $photo, 'caption' => mb_substr($text, 0, 1000), 'parse_mode' => 'HTML'], 'timeout' => 10]);
    if ($r['code'] === 200) return ['ok' => true, 'msg' => 'sent'];
  }
  $r = pv_http($api . 'sendMessage', ['post' => ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true'], 'timeout' => 10]);
  $j = json_decode($r['body'], true);
  return ['ok' => $r['code'] === 200, 'msg' => $r['code'] === 200 ? 'sent' : (string)($j['description'] ?? ($r['err'] ?: 'Telegram error ' . $r['code']))];
}
function pv_site_url(): string {
  $h = preg_replace('/[^a-z0-9.\-:]/i', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
  $dir = preg_replace('~/admin$~', '', $dir);
  return ($https ? 'https://' : 'http://') . $h . $dir . '/';
}
function pv_img_url(string $i, string $r = ''): string {
  if (preg_match('~^https?://~', $r)) return $r;
  if ($i === '') return '';
  if (preg_match('~^https?://~', $i)) return $i;
  return pv_site_url() . 'img/' . ltrim($i, '/');
}
function pv_tg_order(array $o): void {
  $h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES);
  $lines = array_map(fn($i) => '• ' . $h($i['n']) . ($i['v'] ? ' (' . $h($i['v']) . ')' : '') . ' × ' . $i['q'] . ' = ৳' . ($i['p'] * $i['q']), $o['items']);
  $t = "🛒 <b>নতুন অর্ডার {$o['no']}</b>\n" . implode("\n", $lines) .
    (!empty($o['disc']) ? "\nছাড়: −৳{$o['disc']}" : '') . "\nডেলিভারি: ৳{$o['ship']}\n<b>মোট: ৳{$o['total']}</b> (" . strtoupper($o['pay']) . ")\n\n👤 " . $h($o['name']) . "\n📞 {$o['phone']}\n📍 " . $h($o['address']) . ($o['note'] ? "\n📝 " . $h($o['note']) : '');
  $first = $o['items'][0] ?? []; $all = pv_all_products(); $x = $all[$first['id'] ?? ''] ?? [];
  pv_tg($t, pv_img_url((string)($x['i'] ?? ''), (string)($x['r'] ?? '')));
}
/* Web push to the admin app on the owner's phone (no payload: the app asks the server what is new) */
function pv_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function pv_push_keys(): array {
  $P = pv_read('push');
  if (empty($P['priv']) || empty($P['pub'])) {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$k) return [];
    openssl_pkey_export($k, $pem); $d = openssl_pkey_get_details($k);
    $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $P['priv'] = $pem; $P['pub'] = pv_b64u($pub); $P['subs'] = $P['subs'] ?? [];
    pv_write('push', $P);
  }
  return $P;
}
function pv_der2raw(string $der): string {   // ECDSA DER signature -> 64 byte r||s
  $o = 3; $lr = ord($der[$o]); $r = substr($der, $o + 1, $lr); $o += 1 + $lr + 1; $ls = ord($der[$o]); $s = substr($der, $o + 1, $ls);
  return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
}
function pv_push_all(): void {
  $P = pv_push_keys(); if (empty($P['subs'])) return;
  $key = openssl_pkey_get_private($P['priv']); $dead = [];
  foreach ($P['subs'] as $i => $sub) {
    $ep = (string)($sub['endpoint'] ?? ''); $u = parse_url($ep); if (empty($u['host'])) { $dead[] = $i; continue; }
    $h = pv_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $c = pv_b64u(json_encode(['aud' => $u['scheme'] . '://' . $u['host'], 'exp' => time() + 43200, 'sub' => 'mailto:admin@' . preg_replace('/^www\./', '', (string)($_SERVER['HTTP_HOST'] ?? 'petversebd.com'))]));
    openssl_sign("$h.$c", $sig, $key, OPENSSL_ALGO_SHA256);
    $jwt = "$h.$c." . pv_b64u(pv_der2raw($sig));
    $r = pv_http($ep, ['post' => '', 'timeout' => 8, 'headers' => ['TTL: 86400', 'Urgency: high', 'Content-Length: 0', 'Authorization: vapid t=' . $jwt . ', k=' . $P['pub']]]);
    if (in_array($r['code'], [404, 410], true)) $dead[] = $i;
  }
  if ($dead) pv_update('push', function ($Q) use ($dead) { foreach ($dead as $i) unset($Q['subs'][$i]); $Q['subs'] = array_values($Q['subs'] ?? []); return $Q; });
}
/* Meta Conversions API (server side) */
function pv_capi(string $event, array $order): void {
  $site = pv_read('site'); $sec = pv_read('secrets');
  $pid = preg_replace('/\D/', '', (string)($site['pixel']['id'] ?? '')); $tok = (string)($sec['capi_token'] ?? '');
  if ($pid === '' || $tok === '') return;
  $ph = pv_phone((string)($order['phone'] ?? '')); if (strlen($ph) === 11) $ph = '88' . $ph;
  $ev = ['event_name' => $event, 'event_time' => time(), 'action_source' => 'website', 'event_id' => (string)($order['no'] ?? uniqid()),
    'event_source_url' => (isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] . '/' : ''),
    'user_data' => array_filter(['ph' => [hash('sha256', $ph)], 'client_ip_address' => pv_ip(), 'client_user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
      'fbp' => $_COOKIE['_fbp'] ?? null, 'fbc' => $_COOKIE['_fbc'] ?? null, 'fn' => [hash('sha256', mb_strtolower(trim(explode(' ', (string)($order['name'] ?? ''))[0])))], 'country' => [hash('sha256', 'bd')]]),
    'custom_data' => ['currency' => 'BDT', 'value' => (float)($order['total'] ?? 0), 'content_type' => 'product',
      'contents' => array_map(fn($i) => ['id' => (string)$i['id'], 'quantity' => (int)$i['q'], 'item_price' => (float)$i['p']], $order['items'] ?? [])]];
  $payload = ['data' => [$ev], 'access_token' => $tok];
  if (!empty($sec['capi_test'])) $payload['test_event_code'] = (string)$sec['capi_test'];
  $r = pv_http("https://graph.facebook.com/v19.0/$pid/events", ['post' => json_encode($payload), 'headers' => ['Content-Type: application/json'], 'timeout' => 8]);
  pv_update('log', function ($l) use ($event, $r) { $l['capi'][] = ['t' => time(), 'e' => $event, 'code' => $r['code']]; $l['capi'] = array_slice($l['capi'], -200); return $l; });
}
