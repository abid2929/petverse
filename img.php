<?php
/* PetVerse image speed-up: downloads a product photo from another website once, makes it small (WebP),
   keeps it in img/c/ and serves it fast with a 1-year browser cache. Only photos already used in this shop are allowed. */
declare(strict_types=1);
$u = (string)($_GET['u'] ?? '');
$w = (int)($_GET['w'] ?? 480); $w = $w <= 300 ? 300 : ($w <= 480 ? 480 : 800);
function go_original(string $u): void { header('Location: ' . $u, true, 302); header('Cache-Control: public, max-age=3600'); exit; }
if (!preg_match('~^https://[a-z0-9.\-]+/~i', $u) || strlen($u) > 600) { http_response_code(400); exit; }

$wm = (bool)preg_match('~^https://mikipetstore\.com/~i', $u);   // that shop prints its logo in the top-right corner: we clean it
$dir = __DIR__ . '/img/c'; $key = sha1($u) . '-' . $w . ($wm ? '-c2' : '');
foreach (['webp' => 'image/webp', 'jpg' => 'image/jpeg'] as $ext => $type) {
  $f = "$dir/$key.$ext";
  if (is_file($f)) {
    header('Content-Type: ' . $type); header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: ' . filesize($f)); readfile($f); exit;
  }
}

// only photos that the shop really uses (products, banners, categories, collections, homepage)
$ok = false; $esc = str_replace('/', '\/', $u);
foreach (['data/products.json', 'data/banners.json', 'data/categories.json', 'data/collections.json', 'index.html'] as $src) {
  $t = (string)@file_get_contents(__DIR__ . '/' . $src);
  if ($t !== '' && (strpos($t, $u) !== false || strpos($t, $esc) !== false || strpos($t, htmlspecialchars($u, ENT_QUOTES)) !== false)) { $ok = true; break; }
}
if (!$ok || !function_exists('imagecreatefromstring') || !function_exists('curl_init')) go_original($u);
$src = $u;   // arogga photos carry a watermark overlay instruction inside the URL: fetch the clean version
if (preg_match('~^https://cdn2\.arogga\.com/([A-Za-z0-9+/=_-]+)(.*)$~', $u, $m)) { $j = json_decode((string)base64_decode(strtr($m[1], '-_', '+/')), true);
  if (is_array($j) && isset($j['edits']['overlayWith'])) { unset($j['edits']['overlayWith']); $src = 'https://cdn2.arogga.com/' . rtrim(base64_encode((string)json_encode($j, JSON_UNESCAPED_SLASHES)), '=') . $m[2]; } }

$ch = curl_init($src);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
  CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0 (PetVerse image cache)', CURLOPT_MAXFILESIZE => 12000000]);
$raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
if (!is_string($raw) || $code !== 200 || strlen($raw) < 200) go_original($u);
$im = @imagecreatefromstring($raw); if (!$im) go_original($u);

if ($wm) { imagepalettetotruecolor($im); pv_unlogo($im); }
$sw = imagesx($im); $sh = imagesy($im); $s = min(1, $w / max($sw, $sh));
$nw = max(1, (int)round($sw * $s)); $nh = max(1, (int)round($sh * $s));
$out = imagecreatetruecolor($nw, $nh);
imagealphablending($out, false); imagesavealpha($out, true);
imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
if (!is_dir($dir)) @mkdir($dir, 0755, true);
$webp = function_exists('imagewebp');
$f = "$dir/$key." . ($webp ? 'webp' : 'jpg'); $tmp = $f . '.' . bin2hex(random_bytes(3));
if ($webp) $saved = @imagewebp($out, $tmp, 80);
else { $bg = imagecreatetruecolor($nw, $nh); imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255)); imagecopy($bg, $out, 0, 0, 0, 0, $nw, $nh); $saved = @imagejpeg($bg, $tmp, 82); }
if (!$saved || !@rename($tmp, $f)) { @unlink($tmp); go_original($u); }
header('Content-Type: ' . ($webp ? 'image/webp' : 'image/jpeg')); header('Cache-Control: public, max-age=31536000, immutable');
header('Content-Length: ' . filesize($f)); readfile($f);

/* Remove a small logo that floats in the top-right corner on a plain background.
   Only marks that do not touch the product (not connected to the left or bottom edge of the corner area) are painted over. */
function pv_unlogo($im): void {
  $W = imagesx($im); $H = imagesy($im); if ($W < 200 || $H < 200) return;
  $x0 = (int)($W * 0.62); $y1 = (int)($H * 0.26); $zw = $W - $x0; $zh = $y1;
  $c = imagecolorat($im, $W - 3, 2); $br = ($c >> 16) & 255; $bg = ($c >> 8) & 255; $bb = $c & 255;
  if ($br + $bg + $bb < 600) return;                       // corner is not a light background: leave it
  // step 3px for speed, mark "ink" cells
  $st = max(1, (int)floor($W / 400)); $gw = intdiv($zw, $st) + 1; $gh = intdiv($zh, $st) + 1; $ink = [];
  for ($gy = 0; $gy < $gh; $gy++) for ($gx = 0; $gx < $gw; $gx++) {
    $x = min($W - 1, $x0 + $gx * $st); $y = min($H - 1, $gy * $st); $p = imagecolorat($im, $x, $y);
    $d = abs((($p >> 16) & 255) - $br) + abs((($p >> 8) & 255) - $bg) + abs(($p & 255) - $bb);
    if ($d > 36) $ink[$gy * $gw + $gx] = 1;
  }
  // grow ink by 2 cells so letters of one logo join into one shape
  $grow = []; foreach ($ink as $k => $_) { $gx = $k % $gw; $gy = intdiv($k, $gw); for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) { $nx = $gx + $dx; $ny = $gy + $dy; if ($nx >= 0 && $ny >= 0 && $nx < $gw && $ny < $gh) $grow[$ny * $gw + $nx] = 1; } }
  $seen = []; $fill = imagecolorallocate($im, $br, $bg, $bb);
  foreach ($grow as $k => $_) {
    if (isset($seen[$k])) continue;
    $q = [$k]; $seen[$k] = 1; $cells = []; $edge = false; $minx = $gw; $maxx = 0; $miny = $gh; $maxy = 0;
    while ($q) { $v = array_pop($q); $cells[] = $v; $gx = $v % $gw; $gy = intdiv($v, $gw);
      if ($gx <= 1 || $gy >= $gh - 2) $edge = true;
      $minx = min($minx, $gx); $maxx = max($maxx, $gx); $miny = min($miny, $gy); $maxy = max($maxy, $gy);
      foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) { $nx = $gx + $dx; $ny = $gy + $dy; $n = $ny * $gw + $nx;
        if ($nx >= 0 && $ny >= 0 && $nx < $gw && $ny < $gh && isset($grow[$n]) && !isset($seen[$n])) { $seen[$n] = 1; $q[] = $n; } } }
    if ($edge) continue;                                     // touches the product side: keep
    if (($maxx - $minx) * ($maxy - $miny) > $gw * $gh * 0.6) continue;
    imagefilledrectangle($im, $x0 + $minx * $st, $miny * $st, min($W - 1, $x0 + ($maxx + 1) * $st), min($H - 1, ($maxy + 1) * $st), $fill);
  }
}
