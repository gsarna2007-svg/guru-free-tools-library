<?php
// Tool ratings, problem reports and download/process counts (2026-12-19).
// Aggregate only: star totals, report category/message the user typed, and
// download/process totals per tool. No file content, no raw IP address:
// anti-spam checks use one-way HMAC hashes (shared secret with usage.php).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$tools = ['qr','barcode-generator','resume-builder','background-remover','image-compressor','pdf-compressor','pdf-editor','sign-pdf','redact-pdf','redact-image','remove-pdf-password','protect-pdf','file-converter','unit-converter','pdf-merger','document-merger','zip-compressor','dinosaur-zip-compressor','pdf-to-image','image-to-pdf','pdf-to-word','word-to-pdf','image-converter','csv-json','jpg-to-png','png-to-jpg','webp-to-jpg','webp-to-png','jpg-to-webp','png-to-webp','heic-to-jpg','svg-to-png','crop-image','resize-image','rotate-image','flip-image','image-filters','image-color-changer','watermark-image','meme-generator','photo-collage','favicon-generator','passport-photo','split-pdf','rotate-pdf','ocr-pdf','pdf-to-excel','pdf-to-powerpoint','html-to-pdf','repair-pdf','compare-pdf','crop-pdf','add-page-numbers','watermark-pdf','invoice-generator','color-palette-generator','custom-font-generator','cover-letter-generator','offer-letter-generator','resignation-letter-generator','reference-letter-generator','sop-generator','leave-application','linkedin-headline-generator','gradient-generator','logo-maker','social-post-maker','wifi-qr-generator','vcard-qr-generator','whatsapp-link-generator','upi-qr-generator','url-encoder-decoder','password-generator','google-review-qr-generator','zip-extractor','archive-extractor','file-splitter','duplicate-file-finder','gpa-calculator','percentage-calculator','age-calculator','bmi-calculator','study-timer','typing-speed-test','audio-trimmer','audio-converter','voice-recorder','video-to-gif','video-to-mp3','video-thumbnail-extractor','word-counter','case-converter','remove-duplicate-lines','lorem-ipsum-generator','text-diff-checker','blur-face','exif-remover','metadata-viewer','pdf-to-text','timesheet-calculator','expense-tracker','meeting-notes-generator','business-card-maker','email-signature-generator','citation-generator','flashcard-maker','timetable-maker','excel-to-pdf','powerpoint-to-pdf','word-to-excel','word-to-text','excel-to-csv','csv-to-excel','emi-loan-calculator','qr-menu-maker','id-photo-maker','document-scanner','short-link'];
$categories = ['not-working','wrong-result','confusing','slow','other'];
$dir = dirname(__DIR__) . '/blog-admin/private';
$file = $dir . '/tool-feedback.json';
$secretFile = $dir . '/tool-usage-secret.php';

function gp_fb_load($file) {
  $data = ['tools'=>[], 'seen'=>[], 'rate'=>[]];
  if (is_file($file)) {
    $raw = @file_get_contents($file);
    $decoded = $raw ? json_decode($raw, true) : null;
    if (is_array($decoded)) $data = array_merge($data, $decoded);
  }
  if (!is_array($data['tools'])) $data['tools'] = [];
  if (!is_array($data['seen'])) $data['seen'] = [];
  if (!is_array($data['rate'])) $data['rate'] = [];
  return $data;
}
function &gp_fb_tool(&$data, $tool) {
  if (!isset($data['tools'][$tool]) || !is_array($data['tools'][$tool])) {
    $data['tools'][$tool] = ['rating_count'=>0,'rating_sum'=>0,'dist'=>[0,0,0,0,0],
      'downloads'=>0,'processes'=>0,'reports'=>[],'daily'=>[]];
  }
  $t = &$data['tools'][$tool];
  foreach (['rating_count','rating_sum','downloads','processes'] as $k) if (!isset($t[$k])) $t[$k] = 0;
  if (!isset($t['dist']) || !is_array($t['dist'])) $t['dist'] = [0,0,0,0,0];
  if (!isset($t['reports']) || !is_array($t['reports'])) $t['reports'] = [];
  if (!isset($t['daily']) || !is_array($t['daily'])) $t['daily'] = [];
  return $t;
}
function gp_fb_summary($t) {
  $count = (int)$t['rating_count'];
  return ['rating_count'=>$count,
    'rating_avg'=>$count ? round($t['rating_sum'] / $count, 1) : null,
    'downloads'=>(int)$t['downloads'],'processes'=>(int)$t['processes']];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $tool = (string)($_GET['tool'] ?? '');
  if (!in_array($tool, $tools, true)) { http_response_code(422); echo json_encode(['ok'=>false]); exit; }
  $data = gp_fb_load($file);
  $t = gp_fb_tool($data, $tool);
  echo json_encode(array_merge(['ok'=>true,'tool'=>$tool], gp_fb_summary($t)));
  exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false]); exit; }
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) { http_response_code(422); echo json_encode(['ok'=>false]); exit; }
if (!empty($body['hp'])) { echo json_encode(['ok'=>true]); exit; } // honeypot
$tool = (string)($body['tool'] ?? '');
$type = (string)($body['type'] ?? '');
if (!in_array($tool, $tools, true) || !in_array($type, ['rating','report','download','process'], true)) {
  http_response_code(422); echo json_encode(['ok'=>false]); exit;
}
if (!is_dir($dir)) @mkdir($dir, 0700, true);
$lock = @fopen($file . '.lock', 'c');
if ($lock) flock($lock, LOCK_EX);
try {
  if (!is_file($secretFile)) {
    $secret = bin2hex(random_bytes(32));
    @file_put_contents($secretFile, "<?php return " . var_export($secret, true) . ";\n", LOCK_EX);
    @chmod($secretFile, 0600);
  } else {
    $secret = include $secretFile;
    if (!is_string($secret) || strlen($secret) < 32) $secret = hash('sha256', $secretFile);
  }
  $data = gp_fb_load($file);
  $now = time();
  $today = gmdate('Y-m-d');
  $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  // Prune old hashes / rate windows so storage stays bounded.
  foreach ($data['seen'] as $k => $ts) if (!is_numeric($ts) || $ts < $now - 2592000) unset($data['seen'][$k]);
  if (count($data['seen']) > 30000) $data['seen'] = array_slice($data['seen'], -30000, null, true);
  foreach ($data['rate'] as $k => $hits) {
    $data['rate'][$k] = array_values(array_filter(is_array($hits) ? $hits : [], function($ts) use ($now) { return $ts > $now - 86400; }));
    if ($data['rate'][$k] === []) unset($data['rate'][$k]);
  }
  if (count($data['rate']) > 5000) $data['rate'] = array_slice($data['rate'], -5000, null, true);
  // Rate limits per hashed IP: ratings/reports are rare, downloads can repeat.
  $limit = $type === 'report' ? 5 : ($type === 'rating' ? 10 : 120);
  $rateKey = hash_hmac('sha256', 'fb-rate|' . $type . '|' . $ip, $secret);
  if (count($data['rate'][$rateKey] ?? []) >= $limit) {
    http_response_code(429);
    echo json_encode(['ok'=>false,'error'=>'Too many requests. Try again later.']);
    exit;
  }
  $t = &gp_fb_tool($data, $tool);
  if (!isset($t['daily'][$today])) $t['daily'][$today] = ['downloads'=>0,'processes'=>0,'ratings'=>0,'reports'=>0];
  foreach (array_keys($t['daily']) as $day) if ($day < gmdate('Y-m-d', $now - 7776000)) unset($t['daily'][$day]);
  $counted = true;
  if ($type === 'rating') {
    $stars = (int)($body['stars'] ?? 0);
    if ($stars < 1 || $stars > 5) { http_response_code(422); echo json_encode(['ok'=>false]); exit; }
    // One rating per person per tool in 30 days (hashed IP, no raw IP kept).
    $seenKey = hash_hmac('sha256', 'fb-rating|' . $tool . '|' . $ip, $secret);
    if (isset($data['seen'][$seenKey])) {
      $counted = false;
    } else {
      $data['seen'][$seenKey] = $now;
      $t['rating_count']++; $t['rating_sum'] += $stars; $t['dist'][$stars - 1]++;
      $t['daily'][$today]['ratings']++;
    }
  } elseif ($type === 'report') {
    $category = (string)($body['category'] ?? 'other');
    if (!in_array($category, $categories, true)) $category = 'other';
    $message = trim((string)($body['message'] ?? ''));
    $message = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $message);
    if (function_exists('mb_substr')) $message = mb_substr($message, 0, 500); else $message = substr($message, 0, 500);
    $t['reports'][] = ['t'=>$now,'category'=>$category,'message'=>$message];
    if (count($t['reports']) > 200) $t['reports'] = array_slice($t['reports'], -200);
    $t['daily'][$today]['reports']++;
  } elseif ($type === 'download') {
    $t['downloads']++; $t['daily'][$today]['downloads']++;
  } else {
    $t['processes']++; $t['daily'][$today]['processes']++;
  }
  if ($counted) $data['rate'][$rateKey][] = $now;
  @file_put_contents($file, json_encode($data), LOCK_EX);
  @chmod($file, 0600);
  echo json_encode(array_merge(['ok'=>true,'counted'=>$counted,'tool'=>$tool], gp_fb_summary($t)));
} finally {
  if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
}
