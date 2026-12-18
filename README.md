# Guru's 118 Free Tools Library

**118 free tools that run in your browser — no sign-up, no uploads, no tracking of your files.**

Live site: https://gurkirat.pro/tools/ · Built by [Gurkirat Singh Sarna](https://gurkirat.pro) ("Guru")

This repository contains the complete source of the tools library from gurkirat.pro, shared so anyone can use it, learn from it, self-host it, or build their own version. It deliberately does **not** contain the personal parts of that site (resume/job pages, blog posts, admin credentials, API keys, or private data).

> Personal links in the code (domain, email, Buy Me a Coffee) have been replaced with placeholders (`example.com`, `you@example.com`, `YOUR_USERNAME`). Search-and-replace them with your own before deploying — see [Self-hosting](#self-hosting).

## Why this exists

Most "free online tools" upload your files to a server, watermark the result, or hide the real feature behind a paywall. This library takes the opposite approach:

- **Files never leave the device.** PDF, image, ZIP, audio and video processing happens in the browser tab with JavaScript/WebAssembly.
- **One tool = one page.** Each tool has its own SEO-friendly URL (e.g. `/tools/pdf-compressor/`) instead of one giant app, so people find exactly what they searched for.
- **Every tool has an example.** A "Try with example" button loads a made-up sample file so visitors can see it work before trusting it with their own file.
- **Mobile first.** Big tap targets, 16px inputs (no iOS auto-zoom), no horizontal scrolling, works in portrait.
- **Honest limits.** If a tool can't do something in a browser (e.g. open RAR files, crack a PDF password), the page says so plainly instead of faking it.

## The tools (118)

### ✨ Create — codes, documents, careers, design, office
QR Generator · Barcode Generator · WiFi QR · vCard QR · WhatsApp Link · UPI QR · Google Review QR · QR Menu Maker · Short Link (`/ls/`) · URL Encoder/Decoder · Password Generator · Resume Builder ✨AI · Cover Letter Generator ✨AI · SOP Generator ✨AI · Offer Letter · Resignation Letter · Reference Letter · Leave Application · LinkedIn Headline Generator · Invoice Generator (Canada/US/India/Europe tax: GST/HST, CGST+SGST, IGST, VAT; A4/A5/thermal-receipt formats) · Color Palette Generator · Custom Font Generator · Gradient Generator · Logo Maker · Social Post Maker · Timesheet Calculator · Expense Tracker · Meeting Notes · Business Card Maker · Email Signature Generator

### 📄 PDF tools
PDF Compressor · PDF Editor · PDF Merger · Document Merger · Split PDF · Rotate PDF · Crop PDF · Repair PDF · Compare PDF · Add Page Numbers · Watermark PDF · Sign PDF · Redact PDF (rasterizes so covered text is really gone) · Protect PDF (AES-256) · Remove PDF Password (only with the password you already know) · OCR PDF & Image · Document Scanner 📱 (camera + corner-drag perspective straightening) · PDF to Text

### 🖼️ Image tools
Background Remover ✨AI (on-device) · Blur Face · Redact Image · EXIF/Metadata Remover · Metadata Viewer · Image Compressor · Image Color Changer · Crop / Resize / Rotate / Flip Image · Image Filters · Watermark Image · Meme Generator · Photo Collage · Favicon Generator · Passport Photo · ID Photo Maker · JPG/PNG/WebP/HEIC/SVG converters (separate page each)

### 🔄 Convert
File Converter (all-in-one) · PDF to Image · Image to PDF · PDF to Word · Word to PDF · PDF to Excel · PDF to PowerPoint · Excel to PDF · Excel to CSV · CSV to Excel · PowerPoint to PDF · Word to Excel · Word to Text · HTML to PDF · Image Converter · CSV ⇄ JSON · Unit & Currency Converter

### 🗜️ Files & ZIP
Elephant Zip Compressor (files → ZIP, maximum compression) · Dinosaur Zip Compressor (existing ZIP → smaller ZIP, junk removal) · ZIP Extractor · Archive Extractor (ZIP/TAR/TAR.GZ/GZ) · File Splitter & Joiner · Duplicate File Finder (SHA-256)

### 📝 Text tools
Word Counter · Case Converter · Remove Duplicate Lines · Lorem Ipsum Generator · Text Diff Checker

### 🧮 Calculators & student
GPA Calculator · Percentage Calculator · Age Calculator · BMI Calculator · EMI Loan Calculator · Study Timer (Pomodoro) · Typing Speed Test · Citation Generator (APA/MLA/Chicago) · Flashcard Maker · Timetable Maker (.ics export)

### 🎧 Audio & video
Audio Trimmer · Audio Converter · Voice Recorder · Video to GIF · Video Thumbnail Extractor · Video to MP3 (MP4/MOV/WebM → MP3/WAV)

## How it works (the methods)

Full detail in [docs/METHODS.md](docs/METHODS.md). The short version:

| Layer | Method |
|---|---|
| Pages | Plain HTML/CSS/JavaScript, one folder per tool, shared `tools/tools.css` + `tools/tools.js`. No framework, no build step. |
| File processing | Browser APIs: Canvas, File/Blob, WebAudio, MediaRecorder, `getUserMedia` (scanner/recorder), Compression Streams, WebCrypto (SHA-256, secure random passwords). |
| PDF | PDF.js (`pdf.min.mjs`) for reading/rendering, pdf-lib for writing; a crypto build for AES password protect/remove. Lazy-loaded only when a tool needs them. |
| Office formats | A hand-written OOXML reader/writer (`tools/office-common.js`) parses XLSX/DOCX/PPTX as ZIP+XML in the browser — no server, no heavy library. |
| ZIP | Hand-written ZIP reader/writer with CRC32; tries deflate-raw and gzip payloads per file and keeps the smaller one. |
| QR/barcodes | Local QR encoder (`tools/qrcode.js`), no external QR service. |
| Background removal | ONNX Runtime Web (WASM) running two small Apache-2.0 models on-device: U²-Net small (general) and MODNet quantized (people). Lazy-loaded on first tap, then browser-cached. |
| OCR / face blur | Browser built-in on-device `TextDetector` / `FaceDetector` where available (Chrome/Edge), with honest manual fallbacks. |
| Optional AI writing | Resume/Cover Letter/SOP can call Google Gemini through a small PHP proxy — only after an explicit consent checkbox, contact details stripped client- and server-side, **3 tries per person per tool per 24 hours**, API key kept server-side in a web-denied config file (never in this repo). Every AI tool also works fully on-device with the AI switched off. |
| Tiny PHP backend | Usage ranking, star ratings + problem reports, tool suggestions, short links, AI proxy. JSON files in a web-denied private folder; people identified only by one-way hashed IP for rate limits; no file content, no raw IPs, no accounts. |
| Discovery/SEO | Categorized hub with subcategories, synonym-aware search with suggestions, per-tool OG banners/meta/schema, sitemap, `llms.txt`, and a blog post per tool with tutorial steps and use cases. |
| Performance | Brotli, long cache headers for heavy lazy assets, `content-visibility` for below-fold cards, compressed example images, models/libraries loaded only on tap. |

## Repository layout

```
tools/
  index.html            hub: categories, subcategories, search
  tools.css / tools.js  shared design, example cards, coffee button, feedback loader
  feedback.js/.php      star ratings, report button, download/process counting
  suggest.js/.php       "Suggest a tool" form
  usage.php             privacy-friendly usage ranking (aggregate counts)
  qrcode.js             local QR encoder
  pdf-common.js         shared PDF helpers
  office-common.js      XLSX/DOCX/PPTX/CSV reader+writer
  pdf.min.mjs, pdf-lib*.min.js, lame.min.js   vendored libraries (see licences)
  examples/             sample files for "Try with example" (text samples in repo)
  <tool-slug>/index.html   one folder per tool (117)
ls/index.php            public link shortener (example.com/ls/<name>)
docs/METHODS.md         architecture and methods in detail
docs/ADDING-A-TOOL.md   checklist for adding a new tool the same way
BINARY-ASSETS.md        binary files not carried in this snapshot, and where to get them
```

## Self-hosting

Requirements: any static host for the tools themselves; PHP 8+ only if you want the optional backend pieces (ratings, suggestions, short links, AI proxy).

1. Copy `tools/` (and `ls/` if you want the shortener) to your web root.
2. Replace placeholders: `example.com` → your domain, `you@example.com` → your email, `buymeacoffee.com/YOUR_USERNAME` → your tip link (or remove the coffee buttons).
3. Add the binary assets listed in [BINARY-ASSETS.md](BINARY-ASSETS.md) (background-remover models/WASM, PDF fonts, example media).
4. For the PHP pieces, create a **web-denied** `blog-admin/private/` folder next to `tools/` (deny via `.htaccess`/server config) — the PHP files store their JSON there and create it with restrictive permissions where the host allows. Verify it returns 403 from the web before going live.
5. Optional Gemini AI: create `blog-admin/private/gemini-config.php` returning your key/model (format documented in `tools/resume-builder/ai.php`). Never commit that file — it's in `.gitignore`.
6. Serve over HTTPS (camera/mic/clipboard APIs require it) with Brotli/gzip and long cache headers for `.wasm/.onnx/.mjs` assets.

No database, no build step, no npm install.

## Adding a tool

See [docs/ADDING-A-TOOL.md](docs/ADDING-A-TOOL.md) — the same checklist used for all 118 tools (page, hub card, example, OG banner, blog post, sitemap, privacy note, mobile check).

## Privacy & security model

- Tool inputs are processed on-device; the only network calls are the aggregate counters, ratings/reports/suggestions you choose to submit, optional consented Gemini writing, and currency reference rates.
- Rate limits and dedupe use one-way hashed IPs; raw IPs and file contents are never stored.
- Short links: http/https only, no private/localhost targets, reserved names blocked, honeypot + self-hosted "I'm not a robot" checkbox, per-IP rate limits.
- AI: consent first, minimum fields, no contact details, 3 tries/tool/day, clear disclosure that free-tier Gemini content may be reviewed by Google.

## Licence

MIT — see [LICENSE](LICENSE). Use it, fork it, ship your own library; attribution appreciated.

Third-party components keep their own licences (PDF.js and pdf-lib: MIT; ONNX Runtime: MIT; U²-Net/MODNet models: Apache-2.0; lamejs: LGPL; Liberation fonts: SIL OFL). See `tools/THIRD-PARTY-PDF-CRYPTO.txt` and the notices in vendored files, and keep those notices when redistributing.

## Contributing

Issues and pull requests welcome — especially new tool ideas (there's even a "Suggest a tool" button on the live site), mobile fixes, and translations. Please keep the rules that make the library what it is: on-device processing, an example, honest limits, mobile-first, and no tracking.
