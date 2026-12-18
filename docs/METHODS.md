# Methods — how Guru's Free Tools Library was built

This document explains the methods behind the library so other people can reuse them. It describes the live site (https://gurkirat.pro/tools/) as of December 2026: 118 tools, built iteratively tool-by-tool, each shipped with a hub card, an example, and a blog post.

## 1. Product rules (decided first, applied everywhere)

1. **On-device by default.** If a browser can do it, the file never leaves the tab. This is both the privacy story and the cost story (no processing servers).
2. **Separate page per tool.** One URL per search intent (`/tools/heic-to-jpg/`, `/tools/pdf-to-excel/`, …) plus all-in-one tools for people who don't know the exact name. Separate pages rank for separate searches.
3. **Categorized + subcategorized hub** with synonym-aware search ("unlock PDF" → Remove PDF Password, "shrink" → compressors), category pills, and search suggestions.
4. **An example on every tool.** Shared injector in `tools.js` adds an example card under the drop zone; "Try with example" loads a made-up sample through the real file input, so the demo exercises the real code path.
5. **Mobile first.** 44px+ tap targets, 16px inputs (prevents iOS focus zoom), stacking layouts, no horizontal scroll, portrait-optimized camera tools. Document Scanner carries a "📱 Best on mobile" badge, like the "✨ AI" badge on AI tools.
6. **Honest limits on the page.** RAR/7z refused with a pointer to free desktop tools; PDF password removal only with a password the user knows; redaction that truly rasterizes; invoice tax maths labelled "not tax advice".
7. **Ratings + reports under every tool**, with a gentle prompt after a download finishes; results feed an admin analytics page (charts for downloads/processes/ratings/categories).
8. **A blog post per tool/update** with step-by-step tutorial, best use cases, quick tips, and 3 images — the SEO engine.

## 2. Front-end architecture

- **No framework, no build step.** Each tool is `tools/<slug>/index.html` with inline JS; shared `tools/tools.css` (design system: burgundy `#6E1423` on ivory `#FAF7F2`, dark mode, liquid-glass touches) and `tools/tools.js` (example cards, round coffee button, usage ping, feedback loader, flag Easter egg).
- **Lazy loading heavy code.** PDF.js, pdf-lib, lamejs, ONNX Runtime and models load only when the user taps the action that needs them, then stay browser-cached (long `Cache-Control` + `stale-while-revalidate`).
- **Performance:** Brotli compression, `content-visibility:auto` below the fold (the hub paints 118 cards), compressed/resized example images, throttled animations, reduced-motion support. Homepage/hub transfer sizes are tens of KB.
- **Accessibility:** keyboard paths (e.g. scanner corner handles with arrow keys), focus rings, aria labels on icon buttons, screen-reader announcements for Easter eggs.

## 3. Browser APIs used

Canvas 2D (image edit/collage/meme/scanner warp), File/Blob + drag-drop + paste, WebAudio (trimmer, recorder playback, game/tool sounds), MediaRecorder (voice recorder), `getUserMedia` with graceful fallbacks (document scanner: rear camera on phone, webcam on PC, photo-picker fallback when permission is denied — with specific error messages for blocked/busy/no camera), Compression Streams (`deflate-raw`, `gzip`) for ZIP, WebCrypto (`crypto.getRandomValues` with rejection sampling for passwords; SHA-256 for duplicate finding), Clipboard API with fallbacks, Web Share API, `FaceDetector`/`TextDetector` (on-device, Chrome/Edge) with manual fallbacks, localStorage for drafts/decks/timetables (disclosed, clearable).

Perspective correction in the Document Scanner is a true homography warp: four draggable corner handles define the paper quad, and the image is resampled flat before enhancement (adaptive-threshold black & white so shadows stay white).

## 4. File-format methods

- **PDF read/render:** PDF.js. **PDF write:** pdf-lib. **PDF passwords:** a pdf-lib crypto build (AES-256/128 protect; remove only with correct password, output verified unencrypted).
- **Office (XLSX/DOCX/PPTX):** hand-written OOXML handling in `office-common.js` — unzip (own ZIP reader), parse XML, shared strings, date serials; XLSX writer with styles/freeze panes/filters. Values-only honesty: no charts/exact styling.
- **ZIP:** own reader/writer, CRC32 verification, UTF-8 names, duplicate handling. Elephant (files→ZIP) tries deflate-raw vs gzip payload per file and keeps the smaller; Dinosaur (ZIP→smaller ZIP) recompresses and strips junk (`__MACOSX`, `.DS_Store`, …), never making a file bigger.
- **QR:** local encoder (`qrcode.js`) with logo overlay + high error correction, styles (square/rounded/dots), PNG/JPEG/PDF export. Payload builders for WiFi (`WIFI:`), vCard 3.0, WhatsApp (`wa.me`), UPI (`upi://pay`), Google review links, menus.
- **Images:** Canvas re-encode with EXIF orientation handling; own JPEG/PNG/WebP metadata parser for the EXIF viewer/remover (cleaned files re-parsed to prove GPS/EXIF is gone).
- **Audio:** WebAudio decode → trim/fade → WAV writer or lamejs MP3 encode. **Video:** `<video>` + canvas frame capture; own GIF89a encoder for Video to GIF.

## 5. On-device AI (Background Remover)

Two small Apache-2.0 models, self-hosted, run with ONNX Runtime Web (WASM, single-threaded, lazy-loaded, progress shown): U²-Net small `u2netp.onnx` (~4.6 MB, general objects/pets/products) and MODNet quantized (~6.6 MB, people/hair edges). Chosen over heavier AGPL options for licence + download size. Photo never leaves the tab; edge-clean slider + background colour/transparent export. Small-model limits stated on the page.

## 6. Optional cloud AI (Gemini) — consent and limits

Resume Builder, Cover Letter and SOP generators work fully on-device; an optional Gemini polish/write step exists behind:

- an explicit consent checkbox and plain disclosure (free-tier Google use/human review, 18+, not for EEA/Switzerland/UK on the free tier),
- minimum-fields payloads (name/email/phone/city/template/colour/QR never sent; stripped again server-side),
- a PHP proxy holding the API key in a web-denied config file (never in the repo or the page),
- one-time session token + honeypot + rate limits: **3 successful tries per person per tool per rolling 24 hours** (separate counters per tool), plus a global daily cap to protect the free quota,
- honest-no-invention prompting and review-then-apply UI.

An AI blog calendar reuses the same server-side key to draft scheduled tutorial posts (max 3/week, runs to a set end date, topics auto-regenerated if none are added for a few days, images only from the site's own library or properly licensed files with attribution — never hotlinked).

## 7. Tiny PHP backend (no database)

JSON files in a web-denied `private/` folder, restrictive permissions, atomic-ish writes with locking:

- `usage.php` — aggregate per-tool counts for the homepage "top 5" ranking; daily HMAC of IP + on-device once-a-day guard; no cookies/accounts/raw IPs.
- `feedback.php` — star ratings (1 per person/tool/30 days), problem reports (capped, categorized), download/process counts; admin analytics with CSS/SVG charts (line, stacked bars, donuts, category pie) — no chart library.
- `suggest.php` — tool suggestions with optional name/email or explicit anonymous mode; honeypot, minimum fill time, link cap, hashed-IP rate limit, duplicate suppression.
- `ls/index.php` — short links ` /ls/<slug>`: first-come names, taken names never reusable, http/https only, no localhost/private targets, reserved/badword lists, click counts, self-hosted "I'm not a robot" checkbox (one-time hashed session token + timing checks) instead of Google reCAPTCHA.
- AI proxies (`tools/*/ai.php`) as above.

Security headers via `.htaccess`: HSTS, CSP (enforcing frame/object/base rules + report-only full policy), COOP, Permissions-Policy, nosniff, `Options -Indexes`, sensitive-file blocks, TRACE/TRACK/CONNECT blocked, private folder web-denied, rate limits on every public endpoint.

## 8. SEO / discovery method

Per-tool title/description/canonical/OG/Twitter/schema, 1200×630 share banners, sitemap with image entries, `llms.txt` for AI crawlers, robots rules that index tools but not private paths, IndexNow pings, internal linking (hub ⇄ tools ⇄ blog), and a tutorial blog post per tool. Homepage shows a dynamic tool count ("118 tools, heading to 150+") and the top-5 most-used tools as widgets.

## 9. Deployment method

Static files + PHP on shared hosting (Hostinger). Deploys upload only changed files via the host's TUS API to the one domain's `public_html`, then verify live URLs return 200 and match source byte-for-byte; a full backup zip (secrets/private excluded) is refreshed after major changes. The same files deploy unchanged to any static+PHP host.

## 10. Binary assets

This repo snapshot carries UTF-8 text only. To run everything you also need (see BINARY-ASSETS.md): ONNX models + ONNX Runtime WASM (background remover), PDF standard fonts, and example media. Download models/runtime from their upstream projects (U²-Net, MODNet, ONNX Runtime — Apache-2.0/MIT) and place them at the paths the code expects (`tools/background-remover/vendor/`, `tools/standard_fonts/`, `tools/examples/`), or copy them from the live site.
