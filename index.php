<?php
/* PetVerse homepage: serves index.html with the SEO, Facebook Pixel and Google Analytics settings from the admin panel. */
// first install / missing file: copy the shipped default data (live data in data/*.json is never overwritten by a new zip)
foreach ((array)@glob(__DIR__ . '/data/default/*.json') as $df) { $lf = __DIR__ . '/data/' . basename((string)$df); if (!is_file($lf)) @copy((string)$df, $lf); }
$html = (string)@file_get_contents(__DIR__ . '/index.html');
$site = json_decode((string)@file_get_contents(__DIR__ . '/data/site.json'), true);
$base = (((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http') . '://' . preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
$html = str_replace(['<link rel="canonical" href="./">', 'content="img/', '"image":"img/'], ['<link rel="canonical" href="' . $base . '"><meta property="og:url" content="' . $base . '">', 'content="' . $base . 'img/', '"image":"' . $base . 'img/'], $html);
if (!is_array($site)) $site = [];
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$seo = $site['seo'] ?? [];
// old built-in SEO text (not typed by the owner) -> use the newer built-in text
$OLD = ["PetVerse Pet Shop in Bashundhara & Baridhara, Dhaka | Cat Food, Vet & Grooming", "PetVerse pet shop in Bashundhara R/A, Dhaka. Cat food, dog food, litter and accessories with fast home delivery to Bashundhara, Baridhara, Gulshan and Badda. Vaccination, grooming and home vet service. Call 01880972500.", "pet shop Bashundhara, pet shop Baridhara, cat food Bashundhara, vet service Bashundhara, pet grooming Baridhara, home vet service Dhaka, cat food Dhaka, pet shop Dhaka, PetVerse"];
if (($seo['title'] ?? '') === $OLD[0]) $seo['title'] = "PetVerse Pet Shop in Bashundhara, Baridhara, Badda & Rampura, Dhaka | Cat Food, Vet & Grooming";
if (($seo['desc'] ?? '') === $OLD[1]) $seo['desc'] = "PetVerse pet shop in Bashundhara R/A, Dhaka. Cat food, dog food, litter and accessories with fast home delivery to Bashundhara, Baridhara, Badda, Rampura, Gulshan and all Dhaka. Vaccination, grooming and home vet service in Dhaka. Call 01880972500.";
if (($seo['keys'] ?? '') === $OLD[2]) $seo['keys'] = "pet shop Bashundhara, pet shop Baridhara, pet shop Badda, pet shop Rampura, cat food Bashundhara, cat food Badda, cat food Rampura, vet service Bashundhara, home vet service Dhaka, pet grooming Baridhara, pet vaccination Dhaka, cat food Dhaka, pet shop Dhaka, PetVerse";
 $px = trim((string)($site['pixel']['id'] ?? '')); $ga = trim((string)($seo['ga'] ?? ''));
if (!empty($seo['title'])) $html = preg_replace('~<title>.*?</title>~s', '<title>' . $h($seo['title']) . '</title>', $html, 1);
if (!empty($seo['desc'])) $html = preg_replace('~<meta property="og:description" content="[^"]*">~', '<meta property="og:description" content="' . $h($seo['desc']) . '">', $html, 1);
if (!empty($seo['desc'])) $html = preg_replace('~<meta name="description" content="[^"]*">~', '<meta name="description" content="' . $h($seo['desc']) . '">', $html, 1);
$loc = false; foreach ((array)@glob(__DIR__ . '/img/p/*') as $lf) if (strpos(basename((string)$lf), 'up-') !== 0) { $loc = true; break; }   // photos copied to this server
$add = '<script>window.PV_SSR=1' . ($loc ? ';window.PV_LOC=1' : '') . '</script>';
if (!empty($seo['keys'])) $add .= '<meta name="keywords" content="' . $h($seo['keys']) . '">';
if (!empty($seo['gsv'])) $add .= '<meta name="google-site-verification" content="' . $h(preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$seo['gsv'])) . '">';
if (!empty($seo['fbv'])) $add .= '<meta name="facebook-domain-verification" content="' . $h(preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$seo['fbv'])) . '">';
if (preg_match('/^\d{6,20}$/', $px)) $add .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','$px');fbq('track','PageView');</script>";
if (preg_match('/^G-[A-Z0-9]{4,15}$/i', $ga)) $add .= "<script async src=\"https://www.googletagmanager.com/gtag/js?id=$ga\"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','$ga');</script>";
$pos = stripos($html, '</head>');
echo $pos === false ? $html : substr($html, 0, $pos) . $add . substr($html, $pos);
