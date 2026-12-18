<?php
// SOP Generator — optional Gemini AI proxy (example.com).
//
// Privacy by design:
// - The browser sends ONLY resume content (target title, summary, job
//   roles/companies/bullets, education, skills, languages). Name, email,
//   phone, city and website are never sent by the page and are stripped
//   here if a modified client sends them anyway.
// - Template choice and colour are never sent — they are applied locally,
//   so one AI request improves the words only and uses minimal credit.
// - Nothing from the request is stored on this server. Only a hashed-IP
//   rate-limit counter is kept (blog-admin/private/gemini-rate.json).
//
// To switch AI on, Gurkirat adds his free Gemini API key to
// blog-admin/private/gemini-config.php (web-denied folder) — see that
// file. Never put the key in this file, in JS, or in chat. Until then
// this endpoint reports enabled:false and the page keeps working with
// the on-device smart suggestions.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

$PRIVATE = dirname(__DIR__, 2) . '/blog-admin/private';
$RATE_FILE = $PRIVATE . '/gemini-rate.json';
$TOOL_KEY = 'sop-generator';
$TOOL_LABEL = 'SOP Generator';
$PER_PERSON_TOOL_24H = 3; // successful AI tries per hashed IP, per tool, rolling 24 hours
$GLOBAL_DAY = 400; // stay safely inside the Gemini free-tier daily quota

function out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function gemini_config(string $private): array {
    $key = getenv('GEMINI_API_KEY') ?: '';
    $model = getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash-lite';
    $file = $private . '/gemini-config.php';
    if (is_file($file)) {
        $cfg = include $file;
        if (is_array($cfg)) {
            if (!empty($cfg['api_key'])) $key = (string)$cfg['api_key'];
            if (!empty($cfg['model'])) $model = (string)$cfg['model'];
        }
    }
    // Only allow sane model ids so config typos cannot break the URL.
    if (!preg_match('/^[a-z0-9.\-]{3,60}$/i', $model)) $model = 'gemini-3.5-flash-lite';
    return ['key' => trim($key), 'model' => $model];
}

// Session holds the one-time human-check token (same pattern as /ls/).
session_name('gp_sop');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/tools/sop-generator/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function issue_token(): string {
    $token = bin2hex(random_bytes(24));
    $_SESSION['sop_token_hash'] = hash('sha256', $token);
    $_SESSION['sop_token_time'] = time();
    return $token;
}

$cfg = gemini_config($PRIVATE);
$enabled = $cfg['key'] !== '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    out([
        'enabled' => $enabled,
        'provider' => 'Google Gemini',
        'model' => $enabled ? $cfg['model'] : null,
        'limit' => $PER_PERSON_TOOL_24H,
        'limit_window_hours' => 24,
        'token' => issue_token(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 40000) out(['error' => 'Request too large.'], 413);
$in = json_decode($raw, true);
if (!is_array($in)) out(['error' => 'Bad request.'], 400);

// Honeypot: real visitors never fill this hidden field.
if (!empty($in['website2'])) out(['error' => 'Request blocked.'], 422);

// Explicit consent is required — the page explains Gemini before this.
if (($in['consent'] ?? false) !== true) {
    out(['error' => 'Please tick the Gemini consent box first.'], 422);
}

// One-time token + minimum page age (bot friction, like the shortener).
$token = (string)($in['token'] ?? '');
$stored = (string)($_SESSION['sop_token_hash'] ?? '');
$issued = (int)($_SESSION['sop_token_time'] ?? 0);
unset($_SESSION['sop_token_hash'], $_SESSION['sop_token_time']);
if ($stored === '' || !hash_equals($stored, hash('sha256', $token))) {
    out(['error' => 'Human check expired. Please try again.', 'token' => issue_token()], 422);
}
if (time() - $issued < 1) {
    out(['error' => 'That was very fast — please try again.', 'token' => issue_token()], 422);
}

if (!$enabled) {
    out([
        'enabled' => false,
        'error' => 'Gemini AI is not switched on yet. The on-device generator still works.',
        'token' => issue_token(),
    ], 503);
}

// ---- Content only. No name/contact details are accepted. ----
$c = is_array($in['content'] ?? null) ? $in['content'] : [];
function clip($v, int $max): string {
    $s = trim((string)$v);
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}
$content = [
    'purpose' => clip($c['purpose'] ?? '', 60),
    'country' => clip($c['country'] ?? '', 80),
    'program' => clip($c['program'] ?? '', 200),
    'background' => clip($c['background'] ?? '', 2000),
    'experience' => clip($c['experience'] ?? '', 2000),
    'why' => clip($c['why'] ?? '', 1500),
    'goals' => clip($c['goals'] ?? '', 1000),
    'words' => in_array((string)($c['words'] ?? ''), ['500','800','1000'], true) ? (string)$c['words'] : '800',
    'tone' => in_array($c['tone'] ?? '', ['Formal','Personal','Confident'], true) ? $c['tone'] : 'Formal',
];
if ($content['program'] === '' && $content['background'] === '' && $content['why'] === '') {
    out(['error' => 'Add the program and a little of your background first, then ask AI to write.', 'token' => issue_token()], 422);
}

// ---- Rate limits (hashed IP only, no content stored) ----
// Each AI tool has its own counter: 3 successful tries per person
// (hashed IP) per tool in a rolling 24-hour window. Using one AI
// tool does not use up tries in another. A separate 400/day global
// cap protects the shared Gemini free-tier quota.
$ipHash = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
$now = time();
$rate = [];
if (is_file($RATE_FILE)) {
    $decoded = json_decode((string)file_get_contents($RATE_FILE), true);
    if (is_array($decoded)) $rate = $decoded;
}
$cutoff = $now - 86400;
$cleanHits = static function ($hits) use ($cutoff): array {
    if (!is_array($hits)) return [];
    $hits = array_values(array_filter(array_map('intval', $hits), fn($t) => $t > $cutoff));
    sort($hits);
    return $hits;
};
$legacy = [];
$toolRates = [];
if (isset($rate['tools']) && is_array($rate['tools'])) {
    foreach ($rate['tools'] as $tool => $byIp) {
        if (!is_array($byIp)) continue;
        foreach ($byIp as $hash => $hits) {
            $hits = $cleanHits($hits);
            if ($hits !== []) $toolRates[(string)$tool][(string)$hash] = $hits;
        }
    }
    if (isset($rate['legacy']) && is_array($rate['legacy'])) {
        foreach ($rate['legacy'] as $hash => $hits) {
            $hits = $cleanHits($hits);
            if ($hits !== []) $legacy[(string)$hash] = $hits;
        }
    }
} else {
    foreach ($rate as $hash => $hits) {
        $hits = $cleanHits($hits);
        if ($hits !== []) $legacy[(string)$hash] = $hits;
    }
}
$mine = $toolRates[$TOOL_KEY][$ipHash] ?? [];
$globalToday = 0;
foreach ($legacy as $hits) $globalToday += count($hits);
foreach ($toolRates as $byIp) foreach ($byIp as $hits) $globalToday += count($hits);
if (count($mine) >= $PER_PERSON_TOOL_24H) {
    $retryAfter = max(60, ($mine[0] + 86400) - $now);
    $waitHours = (int)ceil($retryAfter / 3600);
    $wait = $retryAfter >= 3600
        ? 'about ' . $waitHours . ' hour' . ($waitHours === 1 ? '' : 's')
        : 'about ' . (int)ceil($retryAfter / 60) . ' minutes';
    header('Retry-After: ' . $retryAfter);
    out([
        'error' => "You've used all 3 free AI tries for $TOOL_LABEL in the last 24 hours. Please try again in $wait. The on-device generator still works. Your 3 tries in each other AI tool are separate.",
        'limit' => $PER_PERSON_TOOL_24H,
        'used' => count($mine),
        'remaining' => 0,
        'retry_after_seconds' => $retryAfter,
        'token' => issue_token(),
    ], 429);
}
if ($globalToday >= $GLOBAL_DAY) {
    out(['error' => 'The shared free AI quota for today is used up. The on-device generator still works. Please try AI again tomorrow.', 'token' => issue_token()], 429);
}

// ---- One Gemini request for the whole SOP (saves credit) ----
$prompt = "Write a Statement of Purpose of about {$content['words']} words, tone: {$content['tone']}. "
    . "Purpose: {$content['purpose']}. Rules: stay completely honest; use ONLY the facts below; do not invent grades, employers, dates, achievements, finances or family details that are not given; "
    . "first person, plain human language, no buzzword stuffing, no fake quotes; structure: opening purpose, background, experience, why this program/country, future goals, respectful closing. "
    . "Return ONLY JSON: {\"text\":\"full SOP with blank lines between paragraphs\"}.\n\n"
    . "FACTS JSON:\n" . json_encode($content, JSON_UNESCAPED_UNICODE);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($cfg['model']) . ':generateContent';
$payload = json_encode([
    'contents' => [['parts' => [['text' => $prompt]]]],
    'generationConfig' => [
        'temperature' => 0.5,
        'maxOutputTokens' => 1800,
        'responseMimeType' => 'application/json',
    ],
]);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-goog-api-key: ' . $cfg['key'],
    ],
]);
$resp = curl_exec($ch);
$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if ($resp === false || $status === 0) {
    out(['error' => 'AI service could not be reached. Try again in a minute.', 'token' => issue_token()], 502);
}
if ($status === 429) {
    out(['error' => 'Free AI quota for today is used up. The on-device generator still works.', 'token' => issue_token()], 429);
}
if ($status !== 200) {
    out(['error' => 'AI request failed. The on-device generator still works.', 'token' => issue_token()], 502);
}

$data = json_decode((string)$resp, true);
$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
$result = json_decode((string)$text, true);
if (!is_array($result) || trim((string)($result['text'] ?? '')) === '') {
    out(['error' => 'AI reply could not be read. Try again.', 'token' => issue_token()], 502);
}

$clean = ['text' => clip($result['text'], 9000)];

// Count this successful request against the limits.
$mine[] = $now;
$toolRates[$TOOL_KEY][$ipHash] = $mine;
@file_put_contents($RATE_FILE, json_encode(['tools' => $toolRates, 'legacy' => $legacy]), LOCK_EX);

out([
    'enabled' => true,
    'provider' => 'Google Gemini',
    'model' => $cfg['model'],
    'result' => $clean,
    'limit' => $PER_PERSON_TOOL_24H,
    'used' => count($mine),
    'remaining' => max(0, $PER_PERSON_TOOL_24H - count($mine)),
    'token' => issue_token(),
]);
