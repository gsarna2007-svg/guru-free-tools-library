<?php
// example.com/ls — "Short link with Gurkirat", a small public link shortener.
//   GET  /ls/            -> the tool page
//   GET  /ls/<slug>      -> 302 redirect to the saved URL (404 page if unknown)
//   POST /ls/  {action:"check", slug}        -> {ok, available}
//   POST /ls/  {action:"create", url, slug}  -> {ok, slug, short} or an error
// Links live in blog-admin/private/short-links.json (web-denied folder, same
// pattern as game scores). No account, no email. Abuse guards: self-hosted
// "I'm not a robot" checkbox (one-time server token in the session, minimum
// page/check timing, interaction signal, no Google/reCAPTCHA keys), http/https
// only, no credentials/localhost/private IPs, no shortening example.com/ls
// itself, reserved + profane-ish slug blocklist, honeypot, per-IP rate limit,
// total link cap. Slugs are case-insensitive and can never be reused.
declare(strict_types=1);

$FILE  = dirname(__DIR__) . '/blog-admin/private/short-links.json';
$BASE  = 'https://example.com/ls/';
$RESERVED = ['ls','admin','blog-admin','api','login','logout','setup','security',
    'newsletter','games','blog','about','terms','privacy','resume','resumes',
    'assets','uploads','gurkirat','guru','official','support','help','www',
    'mail','ftp','cpanel','webmail','index','home','root','null','undefined',
    '7043202027','gas-station','retail','cafe','marketing','accounting','tech',
    'customer-service','warehouse','sales'];
$BADWORDS = ['fuck','shit','bitch','porn','sex','xxx','nude','casino','viagra',
    'free-money','scam','phishing','login-verify','verify-account','password-reset'];

function ls_load(string $file): array {
    if (!is_file($file)) return ['links' => [], 'hits' => []];
    $d = json_decode((string)file_get_contents($file), true);
    if (!is_array($d)) return ['links' => [], 'hits' => []];
    return ['links' => is_array($d['links'] ?? null) ? $d['links'] : [],
            'hits'  => is_array($d['hits'] ?? null) ? $d['hits'] : []];
}
function ls_save(string $file, array $data): void {
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($data), LOCK_EX);
    rename($tmp, $file);
}
function ls_slug_error(string $slug, array $reserved, array $bad): ?string {
    if (!preg_match('/^[a-z0-9][a-z0-9_-]{2,39}$/', $slug)) {
        return 'Use 3–40 characters: letters, numbers, - or _. Start with a letter or number.';
    }
    if (in_array($slug, $reserved, true)) return 'That name is reserved. Try another one.';
    foreach ($bad as $w) { if (strpos($slug, $w) !== false) return 'That name is not allowed. Try another one.'; }
    return null;
}
function ls_url_error(string $url): ?string {
    if (strlen($url) > 2048) return 'That link is too long.';
    if (preg_match('/[\s<>"\']/', $url)) return 'That does not look like a valid link.';
    $p = parse_url($url);
    if (!$p || !isset($p['scheme'], $p['host'])) return 'Paste a full link, starting with https://';
    $scheme = strtolower($p['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') return 'Only http:// and https:// links can be shortened.';
    if (isset($p['user']) || isset($p['pass'])) return 'Links with a username or password in them are not allowed.';
    $host = strtolower($p['host']);
    if ($host === 'localhost' || substr($host, -6) === '.local' || strpos($host, '.') === false) {
        return 'That host cannot be shortened.';
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return 'Private or local addresses cannot be shortened.';
        }
    }
    if (($host === 'example.com' || $host === 'www.example.com')
        && preg_match('#^/ls(/|$)#', $p['path'] ?? '/')) {
        return 'You cannot shorten a example.com/ls link itself.';
    }
    return null;
}
function ls_json(array $out, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    echo json_encode($out);
    exit;
}

function ls_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['lifetime' => 0, 'path' => '/ls/', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax']);
    session_name('gp_ls');
    session_start();
}
function ls_captcha_new(): string {
    ls_session();
    $token = bin2hex(random_bytes(32));
    $_SESSION['ls_captcha'] = ['hash' => hash('sha256', 'gurkirat-ls-captcha:' . $token),
        'issued' => microtime(true), 'exp' => time() + 600];
    return $token;
}
function ls_captcha_ok(array $in): bool {
    ls_session();
    $c = $_SESSION['ls_captcha'] ?? null;
    if (!is_array($c) || ($c['exp'] ?? 0) < time()) return false;
    $token = (string)($in['captcha_token'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    if (!hash_equals((string)($c['hash'] ?? ''), hash('sha256', 'gurkirat-ls-captcha:' . $token))) return false;
    // A matching token is one-time only, even if the timing checks below fail.
    unset($_SESSION['ls_captcha']);
    if (($in['captcha_checked'] ?? null) !== true && ($in['captcha_checked'] ?? null) !== 1) return false;
    $age = microtime(true) - (float)($c['issued'] ?? 0);
    if ($age < 1.2 || $age > 600) return false;
    $elapsed = filter_var($in['captcha_elapsed_ms'] ?? null, FILTER_VALIDATE_INT);
    $dwell = filter_var($in['captcha_dwell_ms'] ?? null, FILTER_VALIDATE_INT);
    $interactions = filter_var($in['captcha_interactions'] ?? null, FILTER_VALIDATE_INT);
    if ($elapsed === false || $elapsed < 1200 || $elapsed > 600000) return false;
    if ($dwell === false || $dwell < 500 || $dwell > 600000) return false;
    if ($interactions === false || $interactions < 1 || $interactions > 10000) return false;
    return true;
}

// ---------- API ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) ls_json(['ok' => false, 'error' => 'Bad request.'], 400);
    $action = (string)($in['action'] ?? '');
    $slug = strtolower(trim((string)($in['slug'] ?? '')));

    if ($action === 'check') {
        $err = ls_slug_error($slug, $RESERVED, $BADWORDS);
        if ($err) ls_json(['ok' => true, 'available' => false, 'error' => $err]);
        $data = ls_load($FILE);
        ls_json(['ok' => true, 'available' => !isset($data['links'][$slug])]);
    }

    if ($action === 'captcha_refresh') {
        ls_json(['ok' => true, 'captcha_token' => ls_captcha_new()]);
    }

    if ($action === 'create') {
        if (!empty($in['website'])) ls_json(['ok' => false, 'error' => 'Nope.'], 422); // honeypot
        if (!ls_captcha_ok($in)) {
            ls_json(['ok' => false, 'captcha_token' => ls_captcha_new(),
                'error' => 'Human check failed — tick the box again and try again.'], 422);
        }
        $url = trim((string)($in['url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://#i', $url) && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) $url = 'https://' . $url;
        $err = ls_slug_error($slug, $RESERVED, $BADWORDS) ?? ls_url_error($url);
        if ($err) ls_json(['ok' => false, 'captcha_token' => ls_captcha_new(), 'error' => $err], 422);

        // Rate limit: 5 creates per IP per hour, 20 per day. IPs stored hashed.
        $ipKey = hash('sha256', 'gurkirat-ls:' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $now = time();
        $data = ls_load($FILE);
        $hits = array_values(array_filter($data['hits'][$ipKey] ?? [], fn($t) => $t > $now - 86400));
        $hour = count(array_filter($hits, fn($t) => $t > $now - 3600));
        if ($hour >= 5 || count($hits) >= 20) {
            ls_json(['ok' => false, 'captcha_token' => ls_captcha_new(), 'error' => 'Slow down a little — too many links created. Try again later.'], 429);
        }
        if (isset($data['links'][$slug])) {
            ls_json(['ok' => false, 'taken' => true, 'captcha_token' => ls_captcha_new(), 'error' => 'That name is already taken. Try another one.'], 409);
        }
        if (count($data['links']) >= 10000) {
            ls_json(['ok' => false, 'captcha_token' => ls_captcha_new(), 'error' => 'The shortener is full right now.'], 507);
        }
        $data['links'][$slug] = ['url' => $url, 'created_at' => gmdate('c'), 'clicks' => 0];
        $hits[] = $now;
        $data['hits'][$ipKey] = $hits;
        // Keep the rate-limit map bounded.
        if (count($data['hits']) > 2000) {
            foreach ($data['hits'] as $k => $v) {
                $data['hits'][$k] = array_values(array_filter($v, fn($t) => $t > $now - 86400));
                if (!$data['hits'][$k]) unset($data['hits'][$k]);
            }
        }
        ls_save($FILE, $data);
        ls_json(['ok' => true, 'slug' => $slug, 'short' => $BASE . $slug, 'url' => $url, 'captcha_token' => ls_captcha_new()]);
    }

    ls_json(['ok' => false, 'error' => 'Unknown action.'], 400);
}

// ---------- Redirect ----------
$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
if ($slug !== '') {
    $data = ls_load($FILE);
    $link = $data['links'][$slug] ?? null;
    if ($link && !ls_url_error((string)$link['url'])) {
        $data['links'][$slug]['clicks'] = (int)($link['clicks'] ?? 0) + 1;
        ls_save($FILE, $data);
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        header('Location: ' . $link['url'], true, 302);
        exit;
    }
    http_response_code(404);
    header('X-Robots-Tag: noindex, nofollow');
    $notFound = $slug;
} else {
    $notFound = null;
}
header('Cache-Control: no-store');
$captchaToken = ls_captcha_new();
?>
<!doctype html>
<html lang="en-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Short link with Gurkirat · example.com</title>
<meta name="description" content="Make a short link like example.com/ls/your-name. Free, no sign-up. Pick your own name — if it is taken, pick another.">
<meta name="author" content="Gurkiratsingh Sarna">
<link rel="canonical" href="https://example.com/ls/">
<meta property="og:type" content="website">
<meta property="og:site_name" content="example.com">
<meta property="og:title" content="Short link with Gurkirat">
<meta property="og:description" content="Make a short link like example.com/ls/your-name. Free, no sign-up.">
<meta property="og:url" content="https://example.com/ls/">
<meta property="og:image" content="https://example.com/assets/og-banner.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:alt" content="example.com">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="Short link with Gurkirat">
<meta name="twitter:description" content="Make a short link like example.com/ls/your-name. Free, no sign-up.">
<meta name="twitter:image" content="https://example.com/assets/og-banner.jpg">
<link rel="icon" href="/favicon.ico">
<script>(function(){try{var t=localStorage.getItem('gp-theme');if(!t){var m=document.cookie.match(/(?:^|; )gp-theme=(dark|light)/);t=m?m[1]:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')}document.documentElement.dataset.theme=t}catch(e){}})();</script>
<style>
:root{--paper:#FAF7F2;--surface:#fff;--ink:#1A1714;--muted:#463F45;--burg:#6E1423;--burg2:#4A0E18;--cream:#FFF8F3;--line:#E3DAD0;--tint:#EFE7DD;--good:#1E7A46;--bad:#B3261E}
:root[data-theme="dark"]{--paper:#120E10;--surface:#221A1C;--ink:#F7F1EC;--muted:#D8CCC4;--line:#3A2C30;--tint:#2A2024;--good:#5BC98A;--bad:#F2B8B5}
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--paper);color:var(--ink);min-height:100vh}
a{color:var(--burg)}:root[data-theme="dark"] a{color:#F0C9CE}
.wrap{max-width:760px;margin:0 auto;padding:14px max(16px,env(safe-area-inset-right)) 48px max(16px,env(safe-area-inset-left))}
.top{display:flex;align-items:center;gap:8px;padding:10px 4px;flex-wrap:wrap}
.wordmark{font-weight:800;font-size:1.25rem;text-decoration:none;color:var(--ink);letter-spacing:-.02em}
.wordmark b{color:var(--burg)}:root[data-theme="dark"] .wordmark b{color:#F0C9CE}
.gp-country-flag{display:inline-flex;align-items:center;margin-left:2px;flex:none}
.gp-country-flag img{width:22px;height:auto;display:block;border-radius:3px;box-shadow:0 0 0 1px rgba(0,0,0,.14),0 1px 3px rgba(0,0,0,.18)}
.top .sp{flex:1}
.pill{display:inline-flex;align-items:center;gap:6px;min-height:44px;padding:8px 16px;border-radius:999px;border:1.5px solid var(--line);background:var(--surface);color:var(--ink);text-decoration:none;font-weight:600;font-size:.95rem;cursor:pointer}
.pill:hover{border-color:var(--burg)}
h1{font-size:clamp(2rem,7vw,3.2rem);margin:.25em 0 .1em;letter-spacing:-.03em;line-height:1.05}
h1 .accent{color:var(--burg)}:root[data-theme="dark"] h1 .accent{color:#F0C9CE}
.sub{color:var(--muted);font-size:1.05rem;margin:0 0 22px;line-height:1.55;max-width:58ch}
.card{background:var(--surface);border:1.5px solid var(--line);border-radius:28px;padding:24px;box-shadow:0 18px 44px rgba(26,23,20,.08)}
label{display:block;font-weight:700;margin:0 0 8px}
label small{color:var(--muted);font-weight:500}
input[type=url],input[type=text]{width:100%;min-height:54px;border-radius:16px;border:1.5px solid var(--line);background:var(--paper);color:var(--ink);padding:12px 16px;font-size:16px}
input:focus{outline:2px solid var(--burg);outline-offset:1px;border-color:var(--burg)}
.slugrow{display:flex;align-items:stretch;gap:0;margin-top:18px}
.slugrow .prefix{display:flex;align-items:center;padding:0 6px 0 16px;border:1.5px solid var(--line);border-right:0;border-radius:16px 0 0 16px;background:var(--tint);color:var(--muted);font-weight:600;white-space:nowrap}
.slugrow input{border-radius:0 16px 16px 0}
.hint{min-height:1.5em;margin:8px 2px 0;font-size:.95rem;font-weight:600;color:var(--muted)}
.hint.good{color:var(--good)}.hint.bad{color:var(--bad)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:54px;padding:12px 30px;border-radius:999px;border:0;background:var(--burg);color:var(--cream);font-size:1.05rem;font-weight:700;cursor:pointer;text-decoration:none;box-shadow:0 8px 22px rgba(110,20,35,.30);width:100%;margin-top:14px}
.btn:hover{background:var(--burg2)}.btn:active{transform:scale(.99)}
.btn[disabled]{opacity:.55;cursor:wait}
.btn.ghost{background:var(--surface);color:var(--ink);border:1.5px solid var(--line);box-shadow:none;width:auto;margin-top:0;min-height:48px;padding:10px 22px}
.result{margin-top:20px;border:1.5px solid var(--good);border-radius:20px;padding:18px;background:var(--tint)}
.result[hidden]{display:none}
.result p{margin:0 0 6px;color:var(--muted)}
.result .short{font-size:1.25rem;font-weight:800;word-break:break-all}
.row{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
.robot{display:flex;align-items:center;gap:14px;width:min(100%,340px);min-height:78px;margin-top:18px;padding:12px 16px;border:1.5px solid var(--line);border-radius:8px;background:var(--surface);box-shadow:0 2px 8px rgba(26,23,20,.08);cursor:pointer;user-select:none;-webkit-user-select:none}
.robot:hover{border-color:var(--burg)}
.robot .boxwrap{position:relative;width:30px;height:30px;flex:none;display:grid;place-items:center}
.robot input[type=checkbox]{appearance:none;-webkit-appearance:none;width:28px;height:28px;margin:0;border:2px solid var(--muted);border-radius:3px;background:var(--surface);cursor:pointer;position:relative;flex:none}
.robot input[type=checkbox]:focus-visible{outline:2px solid var(--burg);outline-offset:3px}
.robot input[type=checkbox]:checked{border-color:var(--good)}
.robot input[type=checkbox]:checked::after{content:"✓";position:absolute;inset:0;display:grid;place-items:center;color:var(--good);font-size:25px;font-weight:800;line-height:1}
.robot.busy input[type=checkbox]{opacity:0}
.robot.busy .boxwrap::after{content:"";position:absolute;width:26px;height:26px;border-radius:50%;border:3px solid var(--line);border-top-color:var(--burg);animation:robot-spin .7s linear infinite}
@keyframes robot-spin{to{transform:rotate(360deg)}}
@media(prefers-reduced-motion:reduce){.robot.busy .boxwrap::after{animation-duration:1.6s}}
.robot .robot-text{font-size:1rem;font-weight:500;color:var(--ink);line-height:1.3}
.robot .robot-brand{margin-left:auto;text-align:center;color:var(--muted);flex:none;line-height:1.25}
.robot .robot-brand .shield{display:block;font-size:1.55rem;color:var(--burg);line-height:1}
:root[data-theme="dark"] .robot .robot-brand .shield{color:#F0C9CE}
.robot .robot-brand small{display:block;font-size:.68rem;font-weight:600}
.robot .robot-brand .links{font-size:.62rem}
.robot .robot-brand .links a{color:var(--muted);text-decoration:none}
.robot .robot-brand .links a:hover{text-decoration:underline}
.fine{color:var(--muted);font-size:.92rem;line-height:1.55;margin-top:18px}
.notfound{border:1.5px solid var(--bad);border-radius:20px;padding:16px 18px;margin-bottom:20px;background:var(--surface)}
.notfound p{margin:0;line-height:1.5}
footer{color:var(--muted);font-size:.9rem;margin-top:34px;display:flex;flex-wrap:wrap;gap:6px 16px}
footer a{min-height:44px;display:inline-flex;align-items:center}
.hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}

/* gp-ls-audit: coffee buttons + example, same as every tool */
h1{position:relative;padding-right:66px}
.gp-bmc-mini{position:absolute;right:2px;top:50%;transform:translateY(-50%);width:48px;height:48px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#FFDD00;color:#111;border:2px solid #111;box-shadow:0 4px 0 #111,0 10px 22px rgba(26,23,20,.18);text-decoration:none;transition:background .18s ease,color .18s ease,transform .18s ease,box-shadow .18s ease;-webkit-tap-highlight-color:transparent}
.gp-bmc-mini svg{width:24px;height:24px;flex:none;transition:transform .18s ease}
.gp-bmc-mini:hover,.gp-bmc-mini:focus-visible{background:var(--burg);color:var(--cream);transform:translateY(-50%) scale(1.08) rotate(-4deg);box-shadow:0 6px 0 #111,0 14px 28px rgba(110,20,35,.35)}
.gp-bmc-mini:hover svg,.gp-bmc-mini:focus-visible svg{transform:rotate(6deg)}
.gp-bmc-mini:active{transform:translateY(-46%) scale(.96);box-shadow:0 2px 0 #111}
.gp-bmc-mini:focus-visible{outline:3px solid rgba(110,20,35,.55);outline-offset:3px}
.gp-bmc-mini::after{content:"Buy me a coffee";position:absolute;right:calc(100% + 10px);top:50%;transform:translateY(-50%) translateX(4px);background:#111;color:#FFF8F3;font-size:.8rem;font-weight:700;line-height:1;padding:8px 12px;border-radius:999px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .18s ease,transform .18s ease}
.gp-bmc-mini:hover::after,.gp-bmc-mini:focus-visible::after{opacity:1;transform:translateY(-50%) translateX(0)}
.gp-example{margin:0 0 18px;padding:16px;border:1.5px solid var(--line);border-radius:22px;background:var(--tint);display:flex;gap:16px;align-items:center}
.gp-example img{width:168px;max-width:42%;aspect-ratio:3/2;object-fit:cover;border-radius:14px;border:1.5px solid var(--line);flex:none;background:#fff}
.gp-example-txt{min-width:0;flex:1}.gp-example-txt b{display:block;margin-bottom:4px}.gp-example-txt p{margin:0 0 12px;color:var(--muted);line-height:1.5;font-size:.95rem}
.gp-example .btn{width:auto;margin-top:0;min-height:48px}
.gp-bmc-wrap{margin:38px auto 4px;padding:28px 20px 30px;text-align:center;background:var(--surface);border:1.5px solid var(--line);border-radius:28px;box-shadow:0 14px 36px rgba(26,23,20,.07)}
.gp-bmc-title{margin:0 0 6px;font-size:1.35rem;font-weight:850;letter-spacing:-.02em}
.gp-bmc-sub{margin:0 auto 18px;max-width:52ch;color:var(--muted);line-height:1.55}
.gp-bmc{display:inline-flex;align-items:center;justify-content:center;gap:11px;width:min(100%,340px);min-height:62px;padding:15px 30px;border-radius:16px;background:#FFDD00;color:#111!important;border:2px solid #111;text-decoration:none;font-weight:850;font-size:1.12rem;box-shadow:0 7px 0 #111,0 14px 28px rgba(26,23,20,.16);transition:transform .16s ease,box-shadow .16s ease,background .16s ease}
.gp-bmc svg{width:27px;height:27px;flex:none}
.gp-bmc:hover{background:#FFE94D;transform:translateY(-2px);box-shadow:0 9px 0 #111,0 18px 32px rgba(26,23,20,.18)}
.gp-bmc:focus-visible{outline:3px solid rgba(110,20,35,.55);outline-offset:4px}
.slugrow input{min-width:0;flex:1}.slugrow .prefix{flex:none}
@media(max-width:560px){h1{padding-right:58px}.gp-bmc-mini{width:44px;height:44px;right:0}.gp-bmc-mini svg{width:22px;height:22px}.gp-bmc-mini::after{display:none}.gp-example{flex-direction:column;align-items:stretch;padding:14px}.gp-example img{width:100%;max-width:100%;aspect-ratio:16/9}.gp-example .btn{width:100%}.gp-bmc-wrap{padding:24px 16px 26px}.gp-bmc{width:100%;min-height:60px;font-size:1.05rem}.pill{padding:8px 11px;font-size:.88rem}}
@media(prefers-reduced-motion:reduce){.gp-bmc-mini,.gp-bmc-mini svg,.gp-bmc-mini::after,.gp-bmc{transition:none}.gp-bmc:hover{transform:none}}
@media print{.gp-bmc-mini,.gp-bmc-wrap,.gp-example{display:none!important}h1{padding-right:0}}
@media(max-width:520px){.card{padding:20px 16px}.slugrow .prefix{padding-left:12px;font-size:.92rem}h1{font-size:clamp(1.9rem,10vw,2.6rem)}}

/* gp-feedback: rating stars + report, below every tool */
.gp-feedback{margin:34px auto 4px;padding:24px 20px;background:var(--surface);border:1.5px solid var(--line);border-radius:28px;box-shadow:0 14px 36px rgba(26,23,20,.07)}
.gp-fb-main{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.gp-fb-main b{font-size:1.1rem}
.gp-fb-avg{margin:4px 0 0;color:var(--muted)}
.gp-fb-stars{display:flex;gap:2px}
.gp-fb-star{width:48px;height:48px;border:0;background:none;cursor:pointer;font-size:34px;line-height:1;color:var(--line);padding:0;transition:transform .15s,color .15s}
.gp-fb-star:hover{transform:scale(1.15)}
.gp-fb-star.on{color:#E8A020}
.gp-fb-star:disabled{cursor:default}
.gp-fb-row{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:14px}
.gp-fb-report-btn{min-height:44px;padding:9px 18px;border-radius:999px;border:1.5px solid var(--line);background:var(--paper);color:var(--ink);font:inherit;font-weight:600;cursor:pointer}
.gp-fb-report-btn:hover{border-color:var(--burg)}
.gp-fb-note{color:var(--muted);font-size:.9rem}
.gp-fb-form{margin-top:16px;display:grid;gap:12px}
.gp-fb-form[hidden]{display:none}
.gp-fb-form label{display:grid;gap:6px;font-weight:600}
.gp-fb-form select,.gp-fb-form textarea{width:100%;min-height:48px;padding:12px 14px;border:1.5px solid var(--line);border-radius:14px;font:inherit;font-size:16px;background:var(--paper);color:var(--ink)}
.gp-fb-form-btns{display:flex;gap:10px;flex-wrap:wrap}
.gp-fb-status{margin:0;color:var(--burg);font-weight:600}
:root[data-theme="dark"] .gp-fb-status{color:#F0C9CE}
.gp-rate-prompt{position:fixed;left:50%;bottom:calc(16px + env(safe-area-inset-bottom));transform:translate(-50%,140%);z-index:9997;width:min(430px,calc(100vw - 24px));background:var(--surface);color:var(--ink);border:1.5px solid var(--line);border-radius:24px;box-shadow:0 22px 54px rgba(26,23,20,.28);padding:16px 18px;text-align:center;transition:transform .3s ease}
.gp-rate-prompt.show{transform:translate(-50%,0)}
.gp-rate-prompt .gp-fb-stars{justify-content:center;margin:6px 0 2px}
.gp-rate-later{min-height:44px;border:0;background:none;color:var(--muted);font:inherit;font-weight:600;cursor:pointer;padding:8px 16px}
@media(max-width:560px){.gp-feedback{padding:20px 16px}.gp-fb-main{flex-direction:column;align-items:flex-start}.gp-fb-star{width:52px;height:52px;font-size:38px}.gp-fb-form-btns .btn,.gp-fb-form-btns .pill{flex:1;justify-content:center}}
@media print{.gp-feedback,.gp-rate-prompt{display:none!important}}
@media(prefers-reduced-motion:reduce){.gp-rate-prompt,.gp-fb-star{transition:none}}
</style>
</head>
<body>
<div class="wrap">
  <header class="top">
    <a class="wordmark" href="/">gurkirat<b>.pro</b></a><span class="gp-country-flag" data-gp-flag role="img" aria-label="Currently in Canada" title="Currently in Canada"><img src="/assets/flags/ca.svg" alt="" width="22" height="15" loading="eager" decoding="async"></span>
    <span class="sp"></span>
    <button class="pill" id="themeToggle" type="button" aria-label="Toggle dark mode">◐ Theme</button>
    <a class="pill" href="/tools/">Tools</a>
    <a class="pill" href="/games/">Games</a>
    <a class="pill" href="/">Home</a>
  </header>

  <h1>Short link <span class="accent">with Gurkirat.</span><a class="gp-bmc-mini" href="https://www.buymeacoffee.com/YOUR_USERNAME" target="_blank" rel="noopener noreferrer" title="Buy me a coffee" aria-label="Buy me a coffee (opens in a new tab)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><path d="M7 2v2M11 2v2M15 2v2"/></svg></a></h1>
  <p class="sub">Paste a long link, pick your own name, and share <b>example.com/ls/your-name</b> instead. Free, no sign-up. Names are first come, first served — if yours is taken, pick another.</p>

  <?php if ($notFound !== null): ?>
  <div class="notfound" role="alert">
    <p><b>example.com/ls/<?= htmlspecialchars($notFound, ENT_QUOTES, 'UTF-8') ?></b> does not exist (yet). Check the spelling — or make it yours below.</p>
  </div>
  <?php endif; ?>

  <div class="gp-example"><img src="/tools/examples/example-photo.jpg" alt="Example for the short link tool" loading="lazy" width="336" height="224"><div class="gp-example-txt"><b>👀 See an example first</b><p>A long link like <b>example.com/tools/resume-builder/</b> can become <b>example.com/ls/resume</b>. Tap below to fill the form with that example — nothing is created until you tick the human check and press the big button, and the name may already be taken.</p><button type="button" class="btn" id="lsExampleBtn">Try with example</button></div></div>

  <form class="card" id="lsForm" novalidate>
    <label for="lsUrl">Long link</label>
    <input type="url" id="lsUrl" name="url" placeholder="https://example.com/a/very/long/link" autocomplete="url" inputmode="url" required>
    <div class="slugrow">
      <span class="prefix" aria-hidden="true">example.com/ls/</span>
      <input type="text" id="lsSlug" name="slug" placeholder="your-name" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="40" aria-label="Short name after example.com/ls/" required>
    </div>
    <p class="hint" id="lsHint" role="status" aria-live="polite"></p>
    <label class="robot" id="lsRobot" for="lsCaptcha">
      <span class="boxwrap"><input type="checkbox" id="lsCaptcha" name="captcha" autocomplete="off" aria-describedby="lsRobotStatus"></span>
      <span class="robot-text">I'm not a robot</span>
      <span class="robot-brand" aria-hidden="true"><span class="shield">⛨</span><small>example.com</small><small class="links">human check</small></span>
    </label>
    <p class="hint" id="lsRobotStatus" role="status" aria-live="polite"></p>
    <input class="hp" type="text" name="website" id="lsHp" tabindex="-1" autocomplete="off" aria-hidden="true">
    <button class="btn" type="submit" id="lsBtn">Make my short link</button>
    <div class="result" id="lsResult" hidden>
      <p>Done — your short link is:</p>
      <a class="short" id="lsShort" href="#" target="_blank" rel="noopener"></a>
      <div class="row">
        <button class="btn ghost" type="button" id="lsCopy">Copy link</button>
        <button class="btn ghost" type="button" id="lsShare">Share</button>
      </div>
    </div>
    <p class="fine"><b>Your data is safe:</b> the destination link and name you choose are saved only so your short link can redirect, plus a click count and a hashed anti-spam check. They will never be sold or shared for marketing. Short links are public, so please only shorten links you would happily share in public.</p>
    <p class="fine">Please only shorten links you would happily share in public — no spam, scams or anything illegal. Links that break the <a href="/terms/">Terms</a> can be removed. Short links are public: anyone who has the name can open it, so do not use this for private documents.</p>
  </form>

  <section class="gp-bmc-wrap" aria-label="Support Guru's free tools"><p class="gp-bmc-title">Found this tool useful?</p><p class="gp-bmc-sub">Every tool here is free, with no sign-up. If a short link saved you some typing, a coffee helps me keep building more.</p><a class="gp-bmc" href="https://www.buymeacoffee.com/YOUR_USERNAME" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><path d="M7 2v2M11 2v2M15 2v2"/></svg><span>Buy me a coffee</span></a></section>

  <footer>
    <a href="/">Home</a><a href="/tools/">Tools</a><a href="/about/">About</a><a href="/blog/">Blog</a><a href="/games/">Games</a><a href="/terms/">Terms</a><a href="/privacy/">Privacy</a>
  </footer>
</div>
<script>
(function(){
  var themeBtn=document.getElementById('themeToggle');
  themeBtn.addEventListener('click',function(){
    var next=document.documentElement.dataset.theme==='dark'?'light':'dark';
    document.documentElement.dataset.theme=next;
    try{localStorage.setItem('gp-theme',next)}catch(e){}
    document.cookie='gp-theme='+next+';path=/;max-age=31536000;SameSite=Lax';
  });

  var slugEl=document.getElementById('lsSlug'),urlEl=document.getElementById('lsUrl'),
      hint=document.getElementById('lsHint'),form=document.getElementById('lsForm'),
      btn=document.getElementById('lsBtn'),result=document.getElementById('lsResult'),
      shortEl=document.getElementById('lsShort'),timer=null,seq=0;
  <?php if ($notFound !== null): ?>
  slugEl.value=<?= json_encode($notFound) ?>;
  <?php endif; ?>

  var exBtn=document.getElementById('lsExampleBtn');
  if(exBtn)exBtn.addEventListener('click',function(){urlEl.value='https://example.com/tools/resume-builder/';slugEl.value='resume';urlEl.dispatchEvent(new Event('input',{bubbles:true}));slugEl.dispatchEvent(new Event('input',{bubbles:true}));document.getElementById('lsForm').scrollIntoView({behavior:'smooth',block:'start'});});
  var captchaEl=document.getElementById('lsCaptcha'),robotEl=document.getElementById('lsRobot'),
      robotStatus=document.getElementById('lsRobotStatus'),
      captchaToken=<?= json_encode($captchaToken) ?>,captchaVerified=false,
      captchaBusy=false,captchaStartedAt=0,pageStartedAt=performance.now(),
      interactions=0,lastMoveAt=0;
  function noteInteraction(){if(interactions<10000)interactions++;}
  document.addEventListener('pointerdown',noteInteraction,true);
  document.addEventListener('keydown',noteInteraction,true);
  document.addEventListener('touchstart',noteInteraction,{capture:true,passive:true});
  document.addEventListener('pointermove',function(){
    var now=performance.now();
    if(now-lastMoveAt>250){lastMoveAt=now;noteInteraction();}
  },{passive:true});
  function resetCaptcha(token){
    if(token)captchaToken=token;
    captchaVerified=false;captchaBusy=false;captchaStartedAt=0;
    captchaEl.checked=false;captchaEl.disabled=false;
    robotEl.classList.remove('busy');robotStatus.textContent='';robotStatus.className='hint';
  }
  captchaEl.addEventListener('change',function(){
    if(captchaBusy)return;
    if(!captchaEl.checked){captchaVerified=false;captchaStartedAt=0;robotStatus.textContent='';return;}
    captchaBusy=true;captchaStartedAt=performance.now();
    captchaEl.checked=false;captchaEl.disabled=true;robotEl.classList.add('busy');
    robotStatus.textContent='Checking…';robotStatus.className='hint';
    setTimeout(function(){
      captchaBusy=false;captchaVerified=true;
      captchaEl.disabled=false;captchaEl.checked=true;robotEl.classList.remove('busy');
      robotStatus.textContent='✓ Verified';robotStatus.className='hint good';
    },750);
  });

  function setHint(text,cls){hint.textContent=text||'';hint.className='hint'+(cls?' '+cls:'');}
  function cleanSlug(){return slugEl.value.trim().toLowerCase();}
  function check(){
    var slug=cleanSlug(),mine=++seq;
    if(!slug){setHint('');return;}
    if(!/^[a-z0-9][a-z0-9_-]{2,39}$/.test(slug)){
      setHint('Use 3–40 characters: letters, numbers, - or _.','bad');return;
    }
    setHint('Checking…');
    fetch('/ls/',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({action:'check',slug:slug})})
    .then(function(r){return r.json()})
    .then(function(d){
      if(mine!==seq||cleanSlug()!==slug)return;
      if(d.available)setHint('✓ example.com/ls/'+slug+' is available','good');
      else setHint(d.error||('✗ example.com/ls/'+slug+' is already taken'),'bad');
    })
    .catch(function(){if(mine===seq)setHint('');});
  }
  slugEl.addEventListener('input',function(){
    result.hidden=true;
    clearTimeout(timer);timer=setTimeout(check,350);
  });
  if(slugEl.value)check();

  form.addEventListener('submit',function(ev){
    ev.preventDefault();
    var slug=cleanSlug(),url=urlEl.value.trim();
    if(!url){setHint('Paste the long link first.','bad');urlEl.focus();return;}
    if(!slug){setHint('Pick a name for your short link.','bad');slugEl.focus();return;}
    if(captchaBusy||!captchaVerified||!captchaEl.checked){
      setHint('Tick “I\'m not a robot” first.','bad');
      captchaEl.focus();return;}
    btn.disabled=true;btn.textContent='Making it…';
    var now=performance.now();
    fetch('/ls/',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({action:'create',url:url,slug:slug,
        captcha_token:captchaToken,captcha_checked:true,
        captcha_elapsed_ms:Math.round(now-pageStartedAt),
        captcha_dwell_ms:Math.round(now-captchaStartedAt),
        captcha_interactions:interactions,
        website:document.getElementById('lsHp').value})})
    .then(function(r){return r.json().then(function(d){return{status:r.status,d:d}})})
    .then(function(res){
      btn.disabled=false;btn.textContent='Make my short link';
      if(res.d.captcha_token)resetCaptcha(res.d.captcha_token);
      if(res.d.ok){
        shortEl.textContent=res.d.short;shortEl.href=res.d.short;
        result.hidden=false;setHint('✓ Saved. It works right now.','good');
        result.scrollIntoView({behavior:'smooth',block:'nearest'});
      }else{
        result.hidden=true;
        setHint(res.d.error||'Something went wrong. Try again.','bad');
      }
    })
    .catch(function(){
      btn.disabled=false;btn.textContent='Make my short link';
      setHint('Network problem. Tick the box again and try again.','bad');
      fetch('/ls/',{method:'POST',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({action:'captcha_refresh'})})
      .then(function(r){return r.json()})
      .then(function(d){resetCaptcha(d.captcha_token||null);})
      .catch(function(){resetCaptcha(null);});
    });
  });

  document.getElementById('lsCopy').addEventListener('click',function(){
    var link=shortEl.href,me=this;
    function done(){me.textContent='Copied ✓';setTimeout(function(){me.textContent='Copy link'},2000);}
    if(navigator.clipboard&&navigator.clipboard.writeText){
      navigator.clipboard.writeText(link).then(done).catch(function(){fallback();});
    }else fallback();
    function fallback(){
      var ta=document.createElement('textarea');ta.value=link;document.body.appendChild(ta);
      ta.select();try{document.execCommand('copy')}catch(e){}ta.remove();done();
    }
  });
  document.getElementById('lsShare').addEventListener('click',function(){
    var link=shortEl.href;
    if(navigator.share){
      navigator.share({title:'Short link with Gurkirat',url:link}).catch(function(){});
    }else{
      document.getElementById('lsCopy').click();
    }
  });
})();
</script>
<script id="gp-flag-live">(function(){fetch('/site.json?v='+Date.now(),{cache:'no-store'}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(s){if(!s)return;var code=String(s.country_code||'CA').toLowerCase();if(!/^[a-z]{2}$/.test(code))code='ca';var src=s.country_flag_img||('/assets/flags/'+code+'.svg');document.querySelectorAll('[data-gp-flag]').forEach(function(el){var img=el.querySelector('img');if(!img){img=document.createElement('img');img.alt='';img.width=22;img.height=15;el.textContent='';el.appendChild(img)}if(img.getAttribute('src')!==src)img.src=src;var t='Currently in '+(s.country_name||s.country_code||'');el.title=t;el.setAttribute('aria-label',t)});}).catch(function(){});})();</script>
<script>/* gp-tool-usage */try{var d=new Date().toISOString().slice(0,10);if(localStorage.getItem('gp-tool-used-short-link')!==d){localStorage.setItem('gp-tool-used-short-link',d);fetch('/tools/usage.php',{method:'POST',credentials:'omit',keepalive:true,headers:{'Content-Type':'application/json'},body:JSON.stringify({tool:'short-link'})}).catch(function(){});}}catch(e){}</script>
<script src="/assets/flag-easter-egg.js?v=20261219b" defer></script>
<script src="/tools/feedback.js?v=20261219a" defer></script>
</body>
</html>
