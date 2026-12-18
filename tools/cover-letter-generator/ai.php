<?php
// Cover Letter Generator — optional Gemini AI proxy (example.com).
//
// Privacy by design:
// - The browser sends ONLY letter content (purpose, tone, organisation,
//   target, background, skills, motivation, key facts). Name, email,
//   phone and city are never sent by the page and are not accepted here.
// - Template choice and colour are never sent — applied locally.
// - Nothing from the request is stored. Only the shared hashed-IP
//   rate-limit counter (blog-admin/private/gemini-rate.json), same
//   limits as the Resume Builder, inside the free-tier quota.
// - The key lives in blog-admin/private/gemini-config.php (web-denied),
//   set in Admin → AI. Never put the key here, in JS, or in chat.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

$PRIVATE = dirname(__DIR__, 2) . '/blog-admin/private';
$RATE_FILE = $PRIVATE . '/gemini-rate.json';
$TOOL_KEY = 'cover-letter-generator';
$TOOL_LABEL = 'Cover Letter Generator';
$PER_PERSON_TOOL_24H = 3; // successful AI tries per hashed IP, per tool, rolling 24 hours
$GLOBAL_DAY = 400;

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
    if (!preg_match('/^[a-z0-9.\-]{3,60}$/i', $model)) $model = 'gemini-3.5-flash-lite';
    return ['key' => trim($key), 'model' => $model];
}

session_name('gp_cl');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/tools/cover-letter-generator/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function issue_token(): string {
    $token = bin2hex(random_bytes(24));
    $_SESSION['cl_token_hash'] = hash('sha256', $token);
    $_SESSION['cl_token_time'] = time();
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
if ($raw === false || strlen($raw) > 30000) out(['error' => 'Request too large.'], 413);
$in = json_decode($raw, true);
if (!is_array($in)) out(['error' => 'Bad request.'], 400);
if (!empty($in['website2'])) out(['error' => 'Request blocked.'], 422);
if (($in['consent'] ?? false) !== true) {
    out(['error' => 'Please tick the Gemini consent box first.'], 422);
}

$token = (string)($in['token'] ?? '');
$stored = (string)($_SESSION['cl_token_hash'] ?? '');
$issued = (int)($_SESSION['cl_token_time'] ?? 0);
unset($_SESSION['cl_token_hash'], $_SESSION['cl_token_time']);
if ($stored === '' || !hash_equals($stored, hash('sha256', $token))) {
    out(['error' => 'Human check expired. Please try again.', 'token' => issue_token()], 422);
}
if (time() - $issued < 1) {
    out(['error' => 'That was very fast — please try again.', 'token' => issue_token()], 422);
}
if (!$enabled) {
    out([
        'enabled' => false,
        'error' => 'Gemini AI is not switched on yet. The on-device letter writer still works.',
        'token' => issue_token(),
    ], 503);
}

$c = is_array($in['content'] ?? null) ? $in['content'] : [];
function clip($v, int $max): string {
    $s = trim((string)$v);
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}
$purposes = [
    'job' => 'a job application cover letter',
    'internship' => 'an internship application cover letter',
    'visa-visitor' => 'a cover letter supporting a visitor visa application',
    'visa-student' => 'a cover letter supporting a student visa / study permit application',
    'visa-work' => 'a cover letter supporting a work visa / work permit application',
    'university' => 'a cover letter for university or college admission',
    'scholarship' => 'a cover letter for a scholarship application',
    'rental' => 'a cover letter for a rental application',
    'sponsorship' => 'a sponsorship request letter',
    'other' => 'a cover letter',
];
$purposeKey = array_key_exists($c['purpose'] ?? '', $purposes) ? $c['purpose'] : 'other';
$content = [
    'purpose' => $purposeKey,
    'tone' => in_array($c['tone'] ?? '', ['warm', 'formal', 'confident', 'short'], true) ? $c['tone'] : 'warm',
    'organisation' => clip($c['organisation'] ?? '', 160),
    'target' => clip($c['target'] ?? '', 160),
    'background' => clip($c['background'] ?? '', 2000),
    'skills' => clip($c['skills'] ?? '', 800),
    'motivation' => clip($c['motivation'] ?? '', 1600),
    'facts' => clip($c['facts'] ?? '', 1600),
];
if (strlen(json_encode($content)) > 9000) {
    out(['error' => 'Letter details are too long for one AI pass. Trim them a little.', 'token' => issue_token()], 413);
}
if ($content['background'] === '' && $content['motivation'] === '' && $content['skills'] === '') {
    out(['error' => 'Add your background, skills or motivation first, then ask AI to write it.', 'token' => issue_token()], 422);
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
        'error' => "You've used all 3 free AI tries for $TOOL_LABEL in the last 24 hours. Please try again in $wait. The on-device letter writer still works. Your 3 tries in each other AI tool are separate.",
        'limit' => $PER_PERSON_TOOL_24H,
        'used' => count($mine),
        'remaining' => 0,
        'retry_after_seconds' => $retryAfter,
        'token' => issue_token(),
    ], 429);
}
if ($globalToday >= $GLOBAL_DAY) {
    out(['error' => 'The shared free AI quota for today is used up. The on-device letter writer still works. Please try AI again tomorrow.', 'token' => issue_token()], 429);
}

$prompt = 'Write ' . $purposes[$purposeKey] . ' in a ' . $content['tone'] . ' tone, using ONLY the facts below. '
    . 'Rules: stay completely honest; do not invent employers, dates, qualifications, funds, travel history, family ties, metrics or any fact not provided; '
    . 'for visa letters, state only the provided facts plainly and never promise outcomes or add legal claims; '
    . 'plain human language, no buzzword stuffing; 3 to 5 short paragraphs; start with a suitable greeting (Dear Hiring Manager / Dear Sir or Madam / To whom it may concern as fits); '
    . 'do not include the writer\'s name, address, date, subject line or sign-off — the page adds those. '
    . 'Return ONLY JSON: {"body":"greeting\\n\\nparagraph..."} with blank lines between paragraphs.'
    . "\n\nDETAILS JSON:\n" . json_encode($content, JSON_UNESCAPED_UNICODE);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($cfg['model']) . ':generateContent';
$payload = json_encode([
    'contents' => [['parts' => [['text' => $prompt]]]],
    'generationConfig' => [
        'temperature' => 0.4,
        'maxOutputTokens' => 1000,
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
    out(['error' => 'Free AI quota for today is used up. The on-device letter writer still works.', 'token' => issue_token()], 429);
}
if ($status !== 200) {
    out(['error' => 'AI request failed. The on-device letter writer still works.', 'token' => issue_token()], 502);
}

$data = json_decode((string)$resp, true);
$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
$result = json_decode((string)$text, true);
if (!is_array($result) || trim((string)($result['body'] ?? '')) === '') {
    out(['error' => 'AI reply could not be read. Try again.', 'token' => issue_token()], 502);
}

$mine[] = $now;
$toolRates[$TOOL_KEY][$ipHash] = $mine;
@file_put_contents($RATE_FILE, json_encode(['tools' => $toolRates, 'legacy' => $legacy]), LOCK_EX);

out([
    'enabled' => true,
    'provider' => 'Google Gemini',
    'model' => $cfg['model'],
    'result' => ['body' => clip($result['body'], 6000)],
    'limit' => $PER_PERSON_TOOL_24H,
    'used' => count($mine),
    'remaining' => max(0, $PER_PERSON_TOOL_24H - count($mine)),
    'token' => issue_token(),
]);
