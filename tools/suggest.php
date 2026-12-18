<?php
// "Suggest a tool" inbox (2026-12-19). Visitors suggest a new free tool;
// ideas land in the private admin Suggestions tab. Name/email are optional,
// or the visitor can send fully anonymously (name/email then ignored).
// Anti-spam: honeypot, minimum fill time, link limit, duplicate suppression
// and a hashed-IP rate limit (shared secret with usage.php). No raw IP kept.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405); echo json_encode(['ok'=>false]); exit;
}
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Something went wrong. Please try again.']); exit; }
if (!empty($body['hp'])) { echo json_encode(['ok'=>true]); exit; } // honeypot: pretend success
// Bots submit instantly; humans need a moment to type an idea.
$opened = (int)($body['opened'] ?? 0);
if ($opened <= 0 || time() - $opened < 2) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'That was very fast — give it a second and tap Send again.']);
  exit;
}
function gp_sg_clean($v, $max) {
  $v = trim((string)$v);
  $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
  if (function_exists('mb_substr')) $v = mb_substr($v, 0, $max); else $v = substr($v, 0, $max);
  return trim($v);
}
$anonymous = !empty($body['anonymous']);
$name  = $anonymous ? '' : gp_sg_clean($body['name'] ?? '', 80);
$email = $anonymous ? '' : gp_sg_clean($body['email'] ?? '', 120);
$idea  = gp_sg_clean($body['idea'] ?? '', 160);
$use   = gp_sg_clean($body['use_case'] ?? '', 1000);
$source = in_array(($body['source'] ?? ''), ['home','tools'], true) ? $body['source'] : 'tools';
if (mb_strlen($idea) < 3) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'Please name the tool idea in a few words.']); exit;
}
if (mb_strlen($use) < 10) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'Tell me a little about what you would use it for (one short sentence is fine).']); exit;
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'That email does not look right — fix it, or tick “Send anonymously”.']); exit;
}
if (preg_match_all('#https?://|www\.#i', $idea . ' ' . $use) > 2) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'Please keep links out of the suggestion — just describe the tool.']); exit;
}
$dir = dirname(__DIR__) . '/blog-admin/private';
$file = $dir . '/tool-suggestions.json';
$secretFile = $dir . '/tool-usage-secret.php';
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
  $data = ['items'=>[], 'rate'=>[], 'seen'=>[]];
  if (is_file($file)) {
    $decoded = json_decode((string)@file_get_contents($file), true);
    if (is_array($decoded)) $data = array_merge($data, $decoded);
  }
  foreach (['items','rate','seen'] as $k) if (!is_array($data[$k])) $data[$k] = [];
  $now = time();
  $ip = $_SERVER['REMOTE_ADDR'] ?? '';
  // Prune anti-spam hashes so storage stays bounded.
  foreach ($data['seen'] as $k => $ts) if (!is_numeric($ts) || $ts < $now - 2592000) unset($data['seen'][$k]);
  foreach ($data['rate'] as $k => $hits) {
    $data['rate'][$k] = array_values(array_filter(is_array($hits) ? $hits : [],
      function($ts) use ($now) { return $ts > $now - 86400; }));
    if ($data['rate'][$k] === []) unset($data['rate'][$k]);
  }
  if (count($data['rate']) > 5000) $data['rate'] = array_slice($data['rate'], -5000, null, true);
  // Max 5 suggestions per person (hashed IP) per day.
  $rateKey = hash_hmac('sha256', 'suggest-rate|' . $ip, $secret);
  if (count($data['rate'][$rateKey] ?? []) >= 5) {
    http_response_code(429);
    echo json_encode(['ok'=>false,'error'=>'That is plenty of ideas for today — thank you! Try again tomorrow.']);
    exit;
  }
  // Same idea + use case within 30 days counts once (CDN can rotate the
  // IP PHP sees, so dedupe on the words themselves, hashed).
  $seenKey = hash_hmac('sha256', 'suggest|' . mb_strtolower($idea) . '|' . mb_strtolower($use), $secret);
  if (isset($data['seen'][$seenKey])) {
    echo json_encode(['ok'=>true,'duplicate'=>true]); exit;
  }
  $data['seen'][$seenKey] = $now;
  $data['rate'][$rateKey][] = $now;
  $data['items'][] = [
    'id' => bin2hex(random_bytes(6)),
    't' => $now,
    'name' => $name,
    'email' => $email,
    'anonymous' => $anonymous,
    'idea' => $idea,
    'use_case' => $use,
    'source' => $source,
    'status' => 'new',
  ];
  if (count($data['items']) > 1000) $data['items'] = array_slice($data['items'], -1000);
  @file_put_contents($file, json_encode($data), LOCK_EX);
  @chmod($file, 0600);
  echo json_encode(['ok'=>true]);
} finally {
  if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
}
