<?php
// Privacy-friendly aggregate tool counter: counts only, no cookies/accounts/content.
// A one-way daily hash prevents refresh spam; raw IP addresses are never stored.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$tools = ['qr','barcode-generator','resume-builder','background-remover','image-compressor','pdf-compressor','pdf-editor','sign-pdf','redact-pdf','redact-image','remove-pdf-password','protect-pdf','file-converter','unit-converter','pdf-merger','document-merger','zip-compressor','dinosaur-zip-compressor','pdf-to-image','image-to-pdf','pdf-to-word','word-to-pdf','image-converter','csv-json','jpg-to-png','png-to-jpg','webp-to-jpg','webp-to-png','jpg-to-webp','png-to-webp','heic-to-jpg','svg-to-png','crop-image','resize-image','rotate-image','flip-image','image-filters','image-color-changer','watermark-image','meme-generator','photo-collage','favicon-generator','passport-photo','split-pdf','rotate-pdf','ocr-pdf','pdf-to-excel','pdf-to-powerpoint','html-to-pdf','repair-pdf','compare-pdf','crop-pdf','add-page-numbers','watermark-pdf','invoice-generator','color-palette-generator','custom-font-generator','cover-letter-generator','offer-letter-generator','resignation-letter-generator','reference-letter-generator','sop-generator','leave-application','linkedin-headline-generator','gradient-generator','logo-maker','social-post-maker','wifi-qr-generator','vcard-qr-generator','whatsapp-link-generator','upi-qr-generator','url-encoder-decoder','password-generator','google-review-qr-generator','zip-extractor','archive-extractor','file-splitter','duplicate-file-finder','gpa-calculator','percentage-calculator','age-calculator','bmi-calculator','study-timer','typing-speed-test','audio-trimmer','audio-converter','voice-recorder','video-to-gif','video-to-mp3','video-thumbnail-extractor','word-counter','case-converter','remove-duplicate-lines','lorem-ipsum-generator','text-diff-checker','blur-face','exif-remover','metadata-viewer','pdf-to-text','timesheet-calculator','expense-tracker','meeting-notes-generator','business-card-maker','email-signature-generator','citation-generator','flashcard-maker','timetable-maker','excel-to-pdf','powerpoint-to-pdf','word-to-excel','word-to-text','excel-to-csv','csv-to-excel','emi-loan-calculator','qr-menu-maker','id-photo-maker','document-scanner','short-link'];
$dir = dirname(__DIR__) . '/blog-admin/private';
$file = $dir . '/tool-usage.json';
$secretFile = $dir . '/tool-usage-secret.php';
function gp_usage_load($file, $tools) {
  $data = ['counts'=>[], 'seen'=>[]];
  if (is_file($file)) {
    $raw = @file_get_contents($file);
    $decoded = $raw ? json_decode($raw, true) : null;
    if (is_array($decoded)) $data = array_merge($data, $decoded);
  }
  foreach ($tools as $tool) if (!isset($data['counts'][$tool])) $data['counts'][$tool] = 0;
  if (!is_array($data['seen'])) $data['seen'] = [];
  return $data;
}
function gp_usage_rank($counts) {
  $rank = [];
  foreach ($counts as $tool => $count) $rank[] = ['tool'=>$tool, 'uses'=>(int)$count];
  usort($rank, function($a,$b){ return $b['uses'] <=> $a['uses']; });
  return $rank;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $data = gp_usage_load($file, $tools);
  echo json_encode(['ok'=>true,'tool_count'=>count($tools),'ranking'=>gp_usage_rank($data['counts'])]);
  exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false]); exit; }
$body = json_decode(file_get_contents('php://input'), true);
$tool = is_array($body) && isset($body['tool']) ? (string)$body['tool'] : '';
if (!in_array($tool, $tools, true)) { http_response_code(422); echo json_encode(['ok'=>false]); exit; }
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
  $data = gp_usage_load($file, $tools);
  $today = gmdate('Y-m-d');
  foreach (array_keys($data['seen']) as $day) if ($day < gmdate('Y-m-d', time()-86400)) unset($data['seen'][$day]);
  $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  // Rate limit: max 180 pings/hour per hashed IP (normal use is 1/tool/day).
  $now = time();
  if (!isset($data['rate']) || !is_array($data['rate'])) $data['rate'] = [];
  foreach ($data['rate'] as $k => $hits) {
    $data['rate'][$k] = array_values(array_filter(is_array($hits) ? $hits : [], function($t) use ($now) { return $t > $now - 3600; }));
    if ($data['rate'][$k] === []) unset($data['rate'][$k]);
  }
  $rateKey = hash_hmac('sha256', 'rate|' . $ip, $secret);
  if (count($data['rate'][$rateKey] ?? []) >= 180) {
    http_response_code(429);
    echo json_encode(['ok'=>false,'error'=>'Too many requests. Try again later.']);
    exit;
  }
  $data['rate'][$rateKey][] = $now;
  if (count($data['rate']) > 5000) $data['rate'] = array_slice($data['rate'], -5000, null, true);
  $visitor = hash_hmac('sha256', $today . '|' . $tool . '|' . $ip, $secret);
  $counted = false;
  if (!isset($data['seen'][$today][$visitor])) {
    $data['seen'][$today][$visitor] = 1;
    $data['counts'][$tool]++;
    $counted = true;
    // Bound storage if abused; aggregate counts remain.
    if (count($data['seen'][$today]) > 20000) $data['seen'][$today] = array_slice($data['seen'][$today], -20000, null, true);
  }
  @file_put_contents($file, json_encode($data), LOCK_EX);
  @chmod($file, 0600);
  echo json_encode(['ok'=>true,'counted'=>$counted,'tool_count'=>count($tools),'ranking'=>gp_usage_rank($data['counts'])]);
} finally {
  if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
}
