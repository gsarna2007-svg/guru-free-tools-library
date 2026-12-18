/* Guru's free tool library shared: theme, flag, share */
(function(){
'use strict';
try{var t=localStorage.getItem("gurkirat-theme");if(t!=="dark"&&t!=="light"){var m=document.cookie.match(/(?:^|; )gurkirat-theme=(dark|light)/);t=m?m[1]:(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light");}document.documentElement.dataset.theme=t;document.documentElement.style.colorScheme=t;}catch(e){document.documentElement.dataset.theme="light";}
var tg=document.getElementById("themeToggle");
if(tg)tg.addEventListener("click",function(){var n=document.documentElement.dataset.theme==="dark"?"light":"dark";document.documentElement.dataset.theme=n;document.documentElement.style.colorScheme=n;try{localStorage.setItem("gurkirat-theme",n);document.cookie="gurkirat-theme="+n+";path=/;max-age=31536000;SameSite=Lax";}catch(e){}});
fetch('/site.json?v='+Date.now(),{cache:'no-store'}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(s){
  if(!s)return;var code=String(s.country_code||'CA').toLowerCase();if(!/^[a-z]{2}$/.test(code))code='ca';
  var src=s.country_flag_img||('/assets/flags/'+code+'.svg');
  document.querySelectorAll('[data-gp-flag]').forEach(function(el){var img=el.querySelector('img');if(img&&img.getAttribute('src')!==src)img.src=src;var tt='Currently in '+(s.country_name||s.country_code||'');el.title=tt;el.setAttribute('aria-label',tt);});
}).catch(function(){});
var sh=document.getElementById("shareTool");
if(sh)sh.addEventListener("click",function(){
  var data={title:document.title,text:document.querySelector('meta[name="description"]')?document.querySelector('meta[name="description"]').content:'',url:location.href};
  if(navigator.share){navigator.share(data).catch(function(){});}
  else if(navigator.clipboard){navigator.clipboard.writeText(location.href).then(function(){sh.textContent="Link copied ✓";setTimeout(function(){sh.textContent="Share";},2200);}).catch(function(){});}
});
/* gp-tool-usage: anonymous aggregate count, once per tool/day server-side; no cookie/content */
try{var gpTool=(location.pathname.match(/^\/tools\/([a-z0-9-]+)\/?$/)||[])[1];if(gpTool&&gpTool!=='index'){var gpDay=new Date().toISOString().slice(0,10),gpKey='gp-tool-used-'+gpTool;if(localStorage.getItem(gpKey)!==gpDay){localStorage.setItem(gpKey,gpDay);fetch('/tools/usage.php',{method:'POST',credentials:'omit',keepalive:true,headers:{'Content-Type':'application/json'},body:JSON.stringify({tool:gpTool})}).catch(function(){});}}}catch(e){}
window.GPTools={fmtBytes:function(n){if(n<1024)return n+" B";if(n<1048576)return (n/1024).toFixed(1)+" KB";return (n/1048576).toFixed(2)+" MB";}};
})();

/* gp-example: visual example + one-tap sample file on every tool (2026-12-19) */
(function(){
'use strict';
var slug=(location.pathname.match(/^\/tools\/([a-z0-9-]+)\/?$/)||[])[1];
if(!slug||slug==='resume-builder')return; /* resume builder already opens with a filled example */
var E='/tools/examples/';
var PDF={files:['example.pdf'],img:'example-photo.jpg',what:'a 3-page example PDF'};
var MAP={
 'pdf-compressor':PDF,'pdf-editor':PDF,'pdf-to-image':PDF,'pdf-to-word':PDF,'protect-pdf':PDF,
 'sign-pdf':PDF,'redact-pdf':PDF,'file-converter':PDF,
 'pdf-merger':{files:['example.pdf','example-2.pdf'],img:'example-photo.jpg',what:'two example PDFs to merge'},
 'document-merger':{files:['example.pdf','example.md'],img:'example-photo.jpg',what:'an example PDF + document to merge'},
 'remove-pdf-password':{files:['example-protected.pdf'],img:'example-photo.jpg',what:'a locked example PDF',note:'Its password is guru123 — type that in, tick the box, and unlock it.'},
 'image-compressor':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo'},
 'background-remover':{files:['example-person.png'],img:'example-person.png',what:'an example person photo'},
 'redact-image':{files:['example-id.jpg'],img:'example-id.jpg',what:'an example ID card image'},
 'image-converter':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo'},
 'image-to-pdf':{files:['example-photo.jpg','example-person.png'],img:'example-photo.jpg',what:'two example images'},
 'jpg-to-png':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example JPG'},
 'jpg-to-webp':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example JPG'},
 'png-to-jpg':{files:['example-photo.png'],img:'example-photo.png',what:'an example PNG'},
 'png-to-webp':{files:['example-photo.png'],img:'example-photo.png',what:'an example PNG'},
 'webp-to-jpg':{files:['example-photo.webp'],img:'example-photo.jpg',what:'an example WebP'},
 'webp-to-png':{files:['example-photo.webp'],img:'example-photo.jpg',what:'an example WebP'},
 'svg-to-png':{files:['example.svg'],img:'example-photo.jpg',what:'an example SVG'},
 'heic-to-jpg':{files:[],img:'example-photo.jpg',what:'',note:'HEIC photos come from iPhones, so there is no sample file to load here — pick any HEIC photo from your phone and it converts the same way. The picture shows the kind of photo it makes into a JPG.'},
 'word-to-pdf':{files:['example.md'],img:'example-photo.jpg',what:'an example document'},
 'csv-json':{files:['example.csv'],img:'example-photo.jpg',what:'an example CSV file'},
 'zip-compressor':{files:['example.txt','example.csv','example.md'],img:'example-photo.jpg',what:'three example files to zip'},
 'dinosaur-zip-compressor':{files:['example.zip'],img:'example-photo.jpg',what:'an example ZIP (with junk files inside to stomp out)'},
 'crop-image':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo to crop'},
 'resize-image':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo to resize'},
 'rotate-image':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo to rotate'},
 'flip-image':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo to flip'},
 'image-filters':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo for filters'},
 'image-color-changer':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo to recolour'},
 'watermark-image':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo to watermark'},
 'meme-generator':{files:['example-photo.jpg'],img:'example-photo.jpg',what:'an example photo for a meme'},
 'photo-collage':{files:['example-photo.jpg','example-person.png'],img:'example-photo.jpg',what:'two example photos for a collage'},
 'favicon-generator':{files:['example-photo.png'],img:'example-photo.png',what:'an example image for a favicon'},
 'passport-photo':{files:['example-person.png'],img:'example-person.png',what:'an example person photo'},
 'split-pdf':PDF,'rotate-pdf':PDF,'crop-pdf':PDF,'ocr-pdf':PDF,'pdf-to-excel':PDF,'pdf-to-powerpoint':PDF,'repair-pdf':PDF,'watermark-pdf':PDF,'add-page-numbers':PDF,
 'compare-pdf':{files:['example.pdf','example-2.pdf'],img:'example-photo.jpg',what:'two example PDFs to compare'},
 'html-to-pdf':{files:['example.html'],img:'example-photo.jpg',what:'an example HTML page'},
 'invoice-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-invoice.jpg',what:'a filled example invoice'},
 'color-palette-generator':{fill:function(){var t=document.getElementById('baseHex');if(t){t.value='#6E1423';t.dispatchEvent(new Event('change',{bubbles:true}));}},img:'example-palette.jpg',what:'an example burgundy palette'},
 'cover-letter-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-letter.jpg',what:'a filled example letter'},
 'offer-letter-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-letter.jpg',what:'a filled example letter'},
 'resignation-letter-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-letter.jpg',what:'a filled example letter'},
 'reference-letter-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-letter.jpg',what:'a filled example letter'},
 'sop-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-sop-generator.jpg',what:'a filled example SOP'},
 'leave-application':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-leave-application.jpg',what:'a filled example leave application'},
 'linkedin-headline-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-linkedin-headline-generator.jpg',what:'example headline ideas'},
 'qr':{fill:function(){var t=document.getElementById('qrText');if(t){t.value='https://example.com/tools/';t.dispatchEvent(new Event('input',{bubbles:true}));}},img:'example-photo.jpg',what:'an example link'},
 'barcode-generator':{fill:function(){var t=document.getElementById('bcText');if(t){t.value='GURU-2026';t.dispatchEvent(new Event('input',{bubbles:true}));}},img:'example-photo.jpg',what:'an example code'},
 'gradient-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-gradient-generator.jpg',what:'an example burgundy gradient'},
 'logo-maker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-logo-maker.jpg',what:'a filled example logo'},
 'social-post-maker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-social-post-maker.jpg',what:'a filled example social post'},
 'custom-font-generator':{fill:function(){var t=document.getElementById('fontText');if(t){t.value='Hello from Guru';t.dispatchEvent(new Event('input',{bubbles:true}));}},img:'example-photo.jpg',what:'example text'},
 'wifi-qr-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-wifi-qr-generator.jpg',what:'a filled example'},
 'vcard-qr-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-vcard-qr-generator.jpg',what:'a filled example'},
 'whatsapp-link-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-whatsapp-link-generator.jpg',what:'a filled example'},
 'upi-qr-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-upi-qr-generator.jpg',what:'a filled example'},
 'url-encoder-decoder':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-url-encoder-decoder.jpg',what:'a filled example'},
 'password-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-password-generator.jpg',what:'a filled example'},
 'google-review-qr-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-google-review-qr-generator.jpg',what:'a filled example'},
 'zip-extractor':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-zip-extractor.jpg',what:'a filled example'},
 'archive-extractor':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-archive-extractor.jpg',what:'a filled example'},
 'file-splitter':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-file-splitter.jpg',what:'a filled example'},
 'duplicate-file-finder':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-duplicate-file-finder.jpg',what:'a filled example'},
 'emi-loan-calculator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-emi-loan-calculator.jpg',what:'a filled example'},
 'qr-menu-maker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-qr-menu-maker.jpg',what:'a filled example'},
 'id-photo-maker':{files:['example-person.png'],img:'example-person.png',what:'an example person photo'},
 'document-scanner':{files:['example-document-scanner.jpg'],img:'example-document-scanner.jpg',what:'an example document photographed at an angle',note:'Drag the four dots onto its corners, keep Black & white, then download the PDF.'},
 'gpa-calculator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-gpa-calculator.jpg',what:'a filled example'},
 'percentage-calculator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-percentage-calculator.jpg',what:'a filled example'},
 'age-calculator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-age-calculator.jpg',what:'a filled example'},
 'bmi-calculator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-bmi-calculator.jpg',what:'a filled example'},
 'study-timer':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-study-timer.jpg',what:'a filled example'},
 'typing-speed-test':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-typing-speed-test.jpg',what:'a filled example'},
 'audio-trimmer':{files:['example-audio.mp3'],img:'example-audio-trimmer.jpg',what:'an example tune to trim'},
 'audio-converter':{files:['example-audio.mp3'],img:'example-audio-converter.jpg',what:'an example MP3 to convert'},
 'voice-recorder':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-voice-recorder.jpg',what:'an example recording'},
 'video-to-gif':{files:['example-video.mp4'],img:'example-video-to-gif.jpg',what:'an example video to turn into a GIF'},
 'video-to-mp3':{files:['example-video.mp4'],img:'example-video-to-mp3.jpg',what:'an example video to extract MP3 audio from'},
 'video-thumbnail-extractor':{files:['example-video.mp4'],img:'example-video-thumbnail-extractor.jpg',what:'an example video for thumbnails'},
 'word-counter':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-word-counter.jpg',what:'a filled example'},
 'case-converter':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-case-converter.jpg',what:'a filled example'},
 'remove-duplicate-lines':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-remove-duplicate-lines.jpg',what:'a filled example'},
 'lorem-ipsum-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-lorem-ipsum-generator.jpg',what:'a filled example'},
 'text-diff-checker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-text-diff-checker.jpg',what:'a filled example'},
 'blur-face':{files:['example-person.png'],img:'example-blur-face.jpg',what:'an example person photo'},
 'exif-remover':{files:['example-exif.jpg'],img:'example-exif-remover.jpg',what:'an example photo with made-up GPS data inside',note:'The sample carries fake camera and GPS data so you can watch it get removed.'},
 'metadata-viewer':{files:['example-exif.jpg'],img:'example-metadata-viewer.jpg',what:'an example photo with made-up GPS data inside',note:'The sample carries fake camera and GPS data so you can see what metadata looks like.'},
 'pdf-to-text':{files:['example.pdf'],img:'example-pdf-to-text.jpg',what:'a 3-page example PDF'},
 'timesheet-calculator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-timesheet-calculator.jpg',what:'a filled example'},
 'expense-tracker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-expense-tracker.jpg',what:'a filled example'},
 'meeting-notes-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-meeting-notes-generator.jpg',what:'a filled example'},
 'business-card-maker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-business-card-maker.jpg',what:'a filled example'},
 'email-signature-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-email-signature-generator.jpg',what:'a filled example'},
 'citation-generator':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-citation-generator.jpg',what:'a filled example citation'},
 'flashcard-maker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-flashcard-maker.jpg',what:'an example French flashcard deck'},
 'timetable-maker':{fill:function(){var b=document.getElementById('exampleBtn');if(b)b.click();},img:'example-timetable-maker.jpg',what:'a filled example timetable'},
 'excel-to-pdf':{files:['example.xlsx'],img:'example-excel-to-pdf.jpg',what:'an example Excel file with two sheets'},
 'powerpoint-to-pdf':{files:['example.pptx'],img:'example-powerpoint-to-pdf.jpg',what:'an example PowerPoint with two slides'},
 'word-to-excel':{files:['example.docx'],img:'example-word-to-excel.jpg',what:'an example Word document with a table'},
 'word-to-text':{files:['example.docx'],img:'example-word-to-text.jpg',what:'an example Word document with a table'},
 'excel-to-csv':{files:['example.xlsx'],img:'example-excel-to-csv.jpg',what:'an example Excel file with two sheets'},
 'csv-to-excel':{files:['example.csv'],img:'example-csv-to-excel.jpg',what:'an example CSV file'},
 'unit-converter':{fill:function(){var t=document.getElementById('amount');if(t){t.value='100';t.dispatchEvent(new Event('input',{bubbles:true}));}},img:'example-photo.jpg',what:'an example amount'}
};
var cfg=MAP[slug];
if(!cfg){ /* future tools: guess from the file input */
  var fi=document.querySelector('input[type=file]');
  if(!fi)return;
  var acc=(fi.getAttribute('accept')||'').toLowerCase();
  if(acc.indexOf('pdf')>-1)cfg=PDF;
  else if(acc.indexOf('zip')>-1)cfg=MAP['dinosaur-zip-compressor'];
  else if(acc.indexOf('csv')>-1)cfg=MAP['csv-json'];
  else if(acc.indexOf('image')>-1||acc.indexOf('png')>-1||acc.indexOf('jpg')>-1)cfg=MAP['image-compressor'];
  else cfg={files:['example.txt'],img:'example-photo.jpg',what:'an example file'};
}
function build(){
  if(document.querySelector('.gp-example'))return;
  var drop=document.querySelector('#drop,.drop,#pdfDrop,#imgDrop,#bgDrop');
  var anchor=drop||document.getElementById('work')||document.querySelector('.sub');
  if(!anchor)return;
  var card=document.createElement('div');card.className='gp-example';
  var canTry=cfg.fill||(cfg.files&&cfg.files.length);
  card.innerHTML='<img src="'+E+cfg.img+'" alt="Example for this tool" loading="lazy" width="336" height="224">'
    +'<div class="gp-example-txt"><b>👀 See an example first</b>'
    +'<p>'+(canTry?('No file handy? Load '+cfg.what+' and try every button safely — it is made up, nothing of yours is touched.'):'This is the kind of result this tool makes.')
    +(cfg.note?' '+cfg.note:'')+'</p>'
    +(canTry?'<div class="gp-example-btns"><button type="button" class="btn" id="gpExampleBtn">Try with example</button></div><div class="gp-example-note" id="gpExampleNote" role="status"></div>':'')
    +'</div>';
  if(drop&&drop.parentNode)drop.parentNode.insertBefore(card,drop.nextSibling);
  else anchor.parentNode.insertBefore(card,anchor);
  var btn=card.querySelector('#gpExampleBtn');if(!btn)return;
  btn.addEventListener('click',function(){
    var note=card.querySelector('#gpExampleNote');
    if(cfg.fill){cfg.fill();note.textContent='Example loaded above — now change it to yours.';window.scrollTo({top:0,behavior:'smooth'});return;}
    btn.disabled=true;btn.textContent='Loading example…';
    Promise.all(cfg.files.map(function(name){
      return fetch(E+name).then(function(r){if(!r.ok)throw new Error(name);return r.blob();})
        .then(function(b){return new File([b],name,{type:b.type||'application/octet-stream'});});
    })).then(function(files){
      var input=document.querySelector('input[type=file]:not(#sigFile):not(#qrLogo)');
      if(!input)throw new Error('no input');
      var dt=new DataTransfer();files.forEach(function(f){dt.items.add(f);});
      input.files=dt.files;
      input.dispatchEvent(new Event('input',{bubbles:true}));
      input.dispatchEvent(new Event('change',{bubbles:true}));
      btn.disabled=false;btn.textContent='Try with example again';
      note.textContent='Example loaded — scroll down and press the main button. Your own files work exactly the same.';
      var work=document.getElementById('work')||drop;
      if(work)setTimeout(function(){work.scrollIntoView({behavior:'smooth',block:'start'});},350);
    }).catch(function(){
      btn.disabled=false;btn.textContent='Try with example';
      note.textContent='Example could not load — check your connection and tap again.';
    });
  });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',build);else build();
})();

/* gp-bmc-mini: small round Buy Me a Coffee button, top-right of the tool title; tools pages only, link only */
(function(){
'use strict';
function add(){
  if(!/^\/tools\/[^/]+\/?$/.test(location.pathname))return;
  var h1=document.querySelector('h1');
  if(!h1||h1.querySelector('.gp-bmc-mini'))return;
  var a=document.createElement('a');
  a.className='gp-bmc-mini';
  a.href='https://www.buymeacoffee.com/YOUR_USERNAME';
  a.target='_blank';a.rel='noopener noreferrer';
  a.title='Buy me a coffee';
  a.setAttribute('aria-label','Buy me a coffee (opens in a new tab)');
  a.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><path d="M7 2v2M11 2v2M15 2v2"/></svg>';
  h1.classList.add('gp-bmc-title-row');
  h1.appendChild(a);
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',add);else add();
})();

/* gp-flag-egg-loader: header flag burst Easter egg */
(function(){if(window.__gpFlagEgg||document.querySelector('script[src*="flag-easter-egg.js"]'))return;var s=document.createElement('script');s.src='/assets/flag-easter-egg.js?v=20261219b';s.defer=true;document.head.appendChild(s);})();

/* gp-feedback-loader: rating stars + report + download counts */
(function(){if(!/^\/tools\/[^/]+\/?$/.test(location.pathname)||document.querySelector('script[src*="feedback.js"]'))return;var s=document.createElement('script');s.src='/tools/feedback.js?v=20261219a';s.defer=true;document.head.appendChild(s);})();
