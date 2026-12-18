# Adding a tool — the checklist

Every tool in the library was added with the same checklist. Follow it and your tool will look, rank, and behave like the other 118.

## 1. Build the tool page
- [ ] `tools/<slug>/index.html` — one folder, descriptive slug (`heic-to-jpg`, not `converter2`).
- [ ] Shared `../tools.css` + `../tools.js`; burgundy app icon beside the title (aligned via the shared heading rule); ✨ AI badge if it uses AI, 📱 badge if it's best on mobile.
- [ ] Works fully on-device if at all possible; heavy libraries lazy-loaded on tap.
- [ ] Filled example on open **or** a "Try with example" card (register it in the `tools.js` example map + add `tools/examples/example-<slug>.jpg` and any sample input file).
- [ ] Honest limits written on the page in plain words.
- [ ] Privacy line: what stays on the device, and any exception (AI consent, rates fetch) stated exactly.
- [ ] Buy Me a Coffee: big yellow button at the bottom + small round button top-right (tools only, link only, no external script).
- [ ] Mobile: 360px no horizontal scroll, 44px+ targets, 16px inputs, stacking button rows, dark + light checked.

## 2. Wire it into the library
- [ ] Hub card in `tools/index.html` under the right category **and subcategory**, with scene SVG, search keywords/synonyms, and updated counts.
- [ ] `tools/usage.php` allowlist entry (so usage ranking counts it).
- [ ] Homepage top-5 ranking pool entry.
- [ ] Ratings/report card comes free via `feedback.js` — confirm it appears and the after-download prompt fires.
- [ ] OG banner `assets/og-<slug>.jpg` (1200×630) + OG/Twitter/schema meta on the page.

## 3. Publish and document
- [ ] Blog post: what it does, step-by-step tutorial, best use cases, quick tips, 3 images, link to the tool.
- [ ] Sitemap + `llms.txt` + blog noscript list updated; IndexNow ping if you use it.
- [ ] Privacy/Terms updated if the tool adds a permission (camera/mic), storage (localStorage), or external call.
- [ ] If it uses cloud AI: consent checkbox, minimum fields, server-side key, per-person daily limit, disclosure — copy the Resume Builder pattern.

## 4. Verify before calling it done
- [ ] JS syntax checked; core maths/payload unit-tested where feasible.
- [ ] Deployed files verified live (HTTP 200, matches source); hard-refresh to beat CDN cache.
- [ ] Tested on a real phone: example flow, one real file, download, dark mode.
- [ ] Backup refreshed (secrets/private excluded).
