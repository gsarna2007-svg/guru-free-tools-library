<?php
// Resume Builder — optional Gemini AI proxy (example.com).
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
$TOOL_KEY = 'resume-builder';
$TOOL_LABEL = 'Resume Builder';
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
session_name('gp_rb');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/tools/resume-builder/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function issue_token(): string {
    $token = bin2hex(random_bytes(24));
    $_SESSION['rb_token_hash'] = hash('sha256', $token);
    $_SESSION['rb_token_time'] = time();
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
$stored = (string)($_SESSION['rb_token_hash'] ?? '');
$issued = (int)($_SESSION['rb_token_time'] ?? 0);
unset($_SESSION['rb_token_hash'], $_SESSION['rb_token_time']);
if ($stored === '' || !hash_equals($stored, hash('sha256', $token))) {
    out(['error' => 'Human check expired. Please try again.', 'token' => issue_token()], 422);
}
if (time() - $issued < 1) {
    out(['error' => 'That was very fast — please try again.', 'token' => issue_token()], 422);
}

if (!$enabled) {
    out([
        'enabled' => false,
        'error' => 'Gemini AI is not switched on yet. The on-device Suggest buttons still work.',
        'token' => issue_token(),
    ], 503);
}

// ---- Content only. Contact details are deliberately not accepted. ----
$c = is_array($in['content'] ?? null) ? $in['content'] : [];
function clip($v, int $max): string {
    $s = trim((string)$v);
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}
$content = [
    'target_title' => clip($c['target_title'] ?? '', 120),
    'region_style' => in_array($c['region_style'] ?? '', ['us', 'ca', 'eu', 'in'], true) ? $c['region_style'] : 'ca',
    'summary' => clip($c['summary'] ?? '', 1200),
    'skills' => clip($c['skills'] ?? '', 800),
    'languages' => clip($c['languages'] ?? '', 300),
    'extras' => clip($c['extras'] ?? '', 1000),
    'jobs' => [],
    'education' => [],
];
foreach (array_slice(is_array($c['jobs'] ?? null) ? $c['jobs'] : [], 0, 6) as $j) {
    if (!is_array($j)) continue;
    $content['jobs'][] = [
        'role' => clip($j['role'] ?? '', 120),
        'company' => clip($j['company'] ?? '', 120),
        'bullets' => clip($j['bullets'] ?? '', 1600),
    ];
}
foreach (array_slice(is_array($c['education'] ?? null) ? $c['education'] : [], 0, 4) as $e) {
    if (!is_array($e)) continue;
    $content['education'][] = [
        'program' => clip($e['program'] ?? '', 160),
        'school' => clip($e['school'] ?? '', 160),
    ];
}
$total = strlen(json_encode($content));
if ($total > 12000) out(['error' => 'Resume content is too long for one AI pass. Trim it a little.', 'token' => issue_token()], 413);
if ($content['summary'] === '' && $content['jobs'] === [] && $content['skills'] === '') {
    out(['error' => 'Add a summary, a job or some skills first, then ask AI to polish them.', 'token' => issue_token()], 422);
}

// ---- Rate limits (hashed IP only, no content stored) ----
// Each AI tool has its own counter: 3 successful tries per person
// (hashed IP) per tool in a rolling 24-hour window. Using Resume
// Builder does not use up Cover Letter or SOP tries. A separate
// 400/day global cap protects the shared Gemini free-tier quota.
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
// New format: {"tools":{"resume-builder":{"<ipHash>":[timestamps]}},"legacy":{...}}
// Old format was one shared map. Preserve old hits for the global cap
// only; they do not consume the new per-tool allowance.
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
    $wait = $retryAfter >= 3600
        ? 'about ' . (int)ceil($retryAfter / 3600) . ' hour' . ((int)ceil($retryAfter / 3600) === 1 ? '' : 's')
        : 'about ' . (int)ceil($retryAfter / 60) . ' minutes';
    header('Retry-After: ' . $retryAfter);
    out([
        'error' => "You've used all 3 free AI tries for $TOOL_LABEL in the last 24 hours. Please try again in $wait. The on-device Suggest buttons still work. Your 3 tries in each other AI tool are separate.",
        'limit' => $PER_PERSON_TOOL_24H,
        'used' => count($mine),
        'remaining' => 0,
        'retry_after_seconds' => $retryAfter,
        'token' => issue_token(),
    ], 429);
}
if ($globalToday >= $GLOBAL_DAY) {
    out(['error' => 'The shared free AI quota for today is used up. The on-device Suggest buttons still work. Please try AI again tomorrow.', 'token' => issue_token()], 429);
}

// ---- One Gemini request for the whole resume (saves credit) ----
$regionNames = ['us' => 'United States', 'ca' => 'Canada', 'eu' => 'Europe', 'in' => 'India'];
$prompt = "You are helping polish a resume for the {$regionNames[$content['region_style']]} job market. "
    . "Rewrite ONLY the wording of the content below. Rules: stay completely honest; do not invent employers, dates, qualifications, metrics, numbers or duties that are not already there; "
    . "keep every job in the same order with the same number of bullet points or fewer; use strong action verbs; keep it concise enough for one page; plain human language, no buzzword stuffing. "
    . "Return ONLY JSON with this shape: {\"summary\":\"...\",\"jobs\":[{\"bullets\":[\"...\",\"...\"]}],\"skills\":\"comma, separated, skills\"}. "
    . "If summary is empty, write a 2-sentence summary from the title and skills. Skills: tidy and de-duplicate, keep only skills supported by the content.\n\n"
    . "CONTENT JSON:\n" . json_encode($content, JSON_UNESCAPED_UNICODE);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($cfg['model']) . ':generateContent';
$payload = json_encode([
    'contents' => [['parts' => [['text' => $prompt]]]],
    'generationConfig' => [
        'temperature' => 0.4,
        'maxOutputTokens' => 1200,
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
    out(['error' => 'Free AI quota for today is used up. The on-device Suggest buttons still work.', 'token' => issue_token()], 429);
}
if ($status !== 200) {
    out(['error' => 'AI request failed. The on-device Suggest buttons still work.', 'token' => issue_token()], 502);
}

$data = json_decode((string)$resp, true);
$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
$result = json_decode((string)$text, true);
if (!is_array($result)) {
    out(['error' => 'AI reply could not be read. Try again.', 'token' => issue_token()], 502);
}

// Sanitise the model output before it reaches the page.
$clean = [
    'summary' => clip($result['summary'] ?? '', 1200),
    'skills' => clip($result['skills'] ?? '', 800),
    'jobs' => [],
];
foreach (array_slice(is_array($result['jobs'] ?? null) ? $result['jobs'] : [], 0, 6) as $j) {
    $bullets = [];
    foreach (array_slice(is_array($j['bullets'] ?? null) ? $j['bullets'] : [], 0, 8) as $b) {
        $b = clip($b, 300);
        if ($b !== '') $bullets[] = $b;
    }
    $clean['jobs'][] = ['bullets' => $bullets];
}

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
