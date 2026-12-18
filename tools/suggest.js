/* Suggest a tool (2026-12-19): shared button + form for homepage and tools hub.
   Name/email optional, or send anonymously. Ideas go to the admin Suggestions tab. */
(function(){
  'use strict';
  if (window.__gpSuggest) return; window.__gpSuggest = true;
  var openedAt = 0, lastFocus = null;

  var css = '.gp-suggest-btn{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;max-width:100%;min-height:52px;padding:12px 22px;border-radius:999px;border:1.5px solid rgba(255,248,243,.72);background:linear-gradient(145deg,rgba(142,29,48,.96),rgba(74,14,24,.96));color:#FFF8F3;font:inherit;font-weight:850;font-size:.98rem;line-height:1.15;text-align:center;cursor:pointer;text-decoration:none;box-shadow:0 12px 28px rgba(110,20,35,.28),inset 0 1px 0 rgba(255,255,255,.34);backdrop-filter:blur(12px) saturate(160%);-webkit-backdrop-filter:blur(12px) saturate(160%);transition:transform .15s ease,box-shadow .15s ease,filter .15s ease}.gp-suggest-btn:hover{filter:brightness(1.08);transform:translateY(-1px);box-shadow:0 16px 32px rgba(110,20,35,.32),inset 0 1px 0 rgba(255,255,255,.4)}.gp-suggest-btn:active{transform:scale(.98)}.gp-suggest-btn:focus-visible{outline:3px solid rgba(110,20,35,.45);outline-offset:3px}[data-theme="dark"] .gp-suggest-btn{border-color:rgba(255,248,243,.5);color:#FFF8F3}@media(max-width:560px){.gp-suggest-btn{width:100%}}@media(prefers-reduced-motion:reduce){.gp-suggest-btn{transition:none}.gp-suggest-btn:hover,.gp-suggest-btn:active{transform:none}}'
  + '.gp-sg-back{position:fixed;inset:0;z-index:9990;background:rgba(20,12,14,.55);backdrop-filter:blur(3px);-webkit-backdrop-filter:blur(3px);display:flex;align-items:flex-end;justify-content:center;padding:14px}'
  + '.gp-sg-back[hidden]{display:none!important}'
  + '@media(min-width:640px){.gp-sg-back{align-items:center}}'
  + '.gp-sg-card{background:#FAF7F2;color:#1A1714;width:100%;max-width:520px;max-height:92dvh;overflow:auto;border-radius:24px;border:1.5px solid #E3DAD0;padding:22px;box-shadow:0 24px 60px rgba(20,12,14,.35);box-sizing:border-box}'
  + '[data-theme="dark"] .gp-sg-card{background:#221A1C;color:#FFF9F3;border-color:#3A2C30}'
  + '.gp-sg-card h2{margin:0 40px 4px 0;font-size:1.35rem;letter-spacing:-.02em}'
  + '.gp-sg-sub{margin:0 0 6px;color:#463F45;line-height:1.5;font-size:.95rem}'
  + '[data-theme="dark"] .gp-sg-sub{color:#D8CCC4}'
  + '.gp-sg-x{float:right;width:44px;height:44px;border:0;border-radius:50%;background:transparent;color:inherit;font-size:1.4rem;cursor:pointer;line-height:1}'
  + '.gp-sg-card label{display:block;font-weight:800;font-size:.92rem;margin:14px 0 6px}'
  + '.gp-sg-card label small{font-weight:600;color:#463F45}'
  + '[data-theme="dark"] .gp-sg-card label small{color:#D8CCC4}'
  + '.gp-sg-card input[type=text],.gp-sg-card input[type=email],.gp-sg-card textarea{width:100%;box-sizing:border-box;min-height:50px;padding:12px 14px;border:1.5px solid #D8CBBB;border-radius:14px;background:#fff;color:#1A1714;font:inherit;font-size:16px}'
  + '.gp-sg-card textarea{min-height:96px;resize:vertical;line-height:1.45}'
  + '[data-theme="dark"] .gp-sg-card input[type=text],[data-theme="dark"] .gp-sg-card input[type=email],[data-theme="dark"] .gp-sg-card textarea{background:#2A2024;color:#FFF9F3;border-color:#5A454E}'
  + '.gp-sg-card input:focus,.gp-sg-card textarea:focus{outline:3px solid rgba(110,20,35,.35);border-color:#6E1423}'
  + '.gp-sg-card input:disabled{opacity:.45}'
  + '.gp-sg-anon{display:flex;gap:11px;align-items:flex-start;margin-top:16px;padding:13px 14px;border:1.5px dashed #D8CBBB;border-radius:14px;cursor:pointer;font-weight:700}'
  + '.gp-sg-anon input{width:24px;height:24px;flex:none;accent-color:#6E1423;margin:0}'
  + '.gp-sg-anon small{display:block;font-weight:600;color:#463F45;margin-top:2px}'
  + '[data-theme="dark"] .gp-sg-anon small{color:#D8CCC4}'
  + '.gp-sg-hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;opacity:0}'
  + '.gp-sg-send{width:100%;min-height:54px;margin-top:18px;border:0;border-radius:999px;background:linear-gradient(145deg,#6E1423,#4A0E18);color:#FFF8F3;font:inherit;font-weight:900;font-size:1.02rem;cursor:pointer}'
  + '.gp-sg-send:disabled{opacity:.6;cursor:wait}'
  + '.gp-sg-note{margin:12px 0 0;font-size:.84rem;line-height:1.5;color:#463F45;text-align:center}'
  + '[data-theme="dark"] .gp-sg-note{color:#D8CCC4}'
  + '.gp-sg-msg{margin-top:14px;padding:13px 15px;border-radius:14px;font-weight:700;line-height:1.45;display:none}'
  + '.gp-sg-msg.ok{display:block;background:#e9f5e9;color:#1d5c1d;border:1px solid #9fc79f}'
  + '.gp-sg-msg.err{display:block;background:#fdf0f0;color:#7c1d1d;border:1px solid #e0b4b4}'
  + '@media(prefers-reduced-motion:reduce){.gp-suggest-btn{transition:none}.gp-suggest-btn:hover{transform:none}}';

  function ensureStyle(){
    if (document.getElementById('gp-suggest-css')) return;
    var style = document.createElement('style');
    style.id = 'gp-suggest-css'; style.textContent = css;
    document.head.appendChild(style);
  }
  ensureStyle();

  function build(){
    ensureStyle();
    var back = document.createElement('div');
    back.className = 'gp-sg-back'; back.id = 'gpSuggestBack'; back.hidden = true;
    back.innerHTML =
      '<div class="gp-sg-card" role="dialog" aria-modal="true" aria-labelledby="gpSgTitle">'
      + '<button class="gp-sg-x" type="button" id="gpSgClose" aria-label="Close">×</button>'
      + '<h2 id="gpSgTitle">💡 Suggest a tool</h2>'
      + '<p class="gp-sg-sub">Missing a tool? Tell me what to build next — good ideas become real free tools here.</p>'
      + '<form id="gpSgForm" novalidate>'
      + '<label for="gpSgIdea">Tool idea</label>'
      + '<input type="text" id="gpSgIdea" maxlength="160" required autocomplete="off" placeholder="e.g. Salary calculator, French phrase helper…">'
      + '<label for="gpSgUse">What would you use it for?</label>'
      + '<textarea id="gpSgUse" maxlength="1000" required placeholder="e.g. I start a part-time job soon and want to know my take-home pay after tax in New Brunswick."></textarea>'
      + '<label class="gp-sg-anon" for="gpSgAnon"><input type="checkbox" id="gpSgAnon"><span>Send anonymously<small>No name, no email — just the idea. I cannot reply, but I will still read it.</small></span></label>'
      + '<label for="gpSgName">Your name <small>(optional)</small></label>'
      + '<input type="text" id="gpSgName" maxlength="80" autocomplete="name" placeholder="So I know who to thank">'
      + '<label for="gpSgEmail">Your email <small>(optional — only if you want a reply when it is built)</small></label>'
      + '<input type="email" id="gpSgEmail" maxlength="120" autocomplete="email" inputmode="email" placeholder="you@example.com">'
      + '<input class="gp-sg-hp" type="text" id="gpSgHp" tabindex="-1" autocomplete="off" aria-hidden="true">'
      + '<div class="gp-sg-msg" id="gpSgMsg" role="status" aria-live="polite"></div>'
      + '<button class="gp-sg-send" type="submit" id="gpSgSend">Send suggestion →</button>'
      + '<p class="gp-sg-note">Your suggestion goes to my private admin inbox. Name and email are only used to reply about this idea — never sold, never added to the newsletter. <a href="/privacy/">Privacy</a></p>'
      + '</form></div>';
    document.body.appendChild(back);

    var form = back.querySelector('#gpSgForm');
    var anon = back.querySelector('#gpSgAnon');
    var name = back.querySelector('#gpSgName');
    var email = back.querySelector('#gpSgEmail');
    var msg = back.querySelector('#gpSgMsg');
    var send = back.querySelector('#gpSgSend');

    function close(){
      back.hidden = true;
      document.body.style.overflow = '';
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    back.querySelector('#gpSgClose').addEventListener('click', close);
    back.addEventListener('click', function(e){ if (e.target === back) close(); });
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape' && !back.hidden) close();
    });
    anon.addEventListener('change', function(){
      name.disabled = email.disabled = anon.checked;
      if (anon.checked) { name.value = ''; email.value = ''; }
    });
    form.addEventListener('submit', function(e){
      e.preventDefault();
      var idea = back.querySelector('#gpSgIdea').value.trim();
      var use = back.querySelector('#gpSgUse').value.trim();
      function show(kind, text){ msg.className = 'gp-sg-msg ' + kind; msg.textContent = text; }
      if (idea.length < 3) { show('err', 'Please name the tool idea in a few words.'); back.querySelector('#gpSgIdea').focus(); return; }
      if (use.length < 10) { show('err', 'Tell me a little about what you would use it for — one short sentence is fine.'); back.querySelector('#gpSgUse').focus(); return; }
      if (!anon.checked && email.value.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
        show('err', 'That email does not look right — fix it, or tick “Send anonymously”.'); email.focus(); return;
      }
      send.disabled = true; send.textContent = 'Sending…';
      fetch('/tools/suggest.php', {
        method: 'POST', credentials: 'omit',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          idea: idea, use_case: use, anonymous: anon.checked,
          name: anon.checked ? '' : name.value.trim(),
          email: anon.checked ? '' : email.value.trim(),
          source: back.getAttribute('data-source') || 'tools',
          opened: openedAt, hp: back.querySelector('#gpSgHp').value
        })
      }).then(function(r){ return r.json().catch(function(){ return {}; }).then(function(d){ return {status: r.status, d: d}; }); })
      .then(function(res){
        send.disabled = false; send.textContent = 'Send suggestion →';
        if (res.d && res.d.ok) {
          show('ok', res.d.duplicate
            ? 'This idea is already in my inbox — thank you! 🙏'
            : 'Thank you! Your idea is in my inbox. If it gets built, it will appear in the free tool library. 🙏');
          form.reset(); name.disabled = email.disabled = false;
          openedAt = Math.floor(Date.now() / 1000);
        } else {
          show('err', (res.d && res.d.error) || 'Something went wrong. Please try again in a moment.');
        }
      }).catch(function(){
        send.disabled = false; send.textContent = 'Send suggestion →';
        show('err', 'No connection right now. Please try again in a moment.');
      });
    });
    return back;
  }

  var back = null;
  function open(source, trigger){
    if (!back) back = build();
    lastFocus = trigger || document.activeElement;
    back.setAttribute('data-source', source || 'tools');
    openedAt = Math.floor(Date.now() / 1000);
    back.hidden = false;
    document.body.style.overflow = 'hidden';
    var idea = back.querySelector('#gpSgIdea');
    setTimeout(function(){ idea.focus(); }, 60);
  }
  document.addEventListener('click', function(e){
    var btn = e.target.closest ? e.target.closest('[data-suggest-tool]') : null;
    if (!btn) return;
    e.preventDefault();
    open(btn.getAttribute('data-suggest-tool') || 'tools', btn);
  });
  // Deep link: /tools/#suggest or /#suggest opens the form.
  if (location.hash === '#suggest') {
    open(location.pathname.indexOf('/tools') === 0 ? 'tools' : 'home', null);
  }
})();
