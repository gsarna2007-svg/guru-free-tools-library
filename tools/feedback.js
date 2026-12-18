/* gp-feedback: star rating + report button below every tool, prompt after
   download/process, aggregate counts only (no file content ever sent) */
(function(){
'use strict';
var slug=(location.pathname.match(/^\/tools\/([a-z0-9-]+)\/?$/)||[])[1]||(location.pathname==='/ls/'?'short-link':null);
if(!slug)return;
var DAY=86400000,lastEventAt=0,lastDownloadAt=0,promptShown=false,rated=false;
try{rated=Date.now()-(+localStorage.getItem('gp-rated-'+slug)||0)<30*DAY;}catch(e){}
function post(payload){
  payload.tool=slug;payload.hp='';
  return fetch('/tools/feedback.php',{method:'POST',credentials:'omit',keepalive:true,
    headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)})
    .then(function(r){return r.json();}).catch(function(){return null;});
}
function starsHTML(cls){var h='';for(var i=1;i<=5;i++)h+='<button type="button" class="'+cls+'" data-stars="'+i+'" aria-label="Rate '+i+' star'+(i>1?'s':'')+'">★</button>';return h;}
function paintStars(box,n){box.querySelectorAll('[data-stars]').forEach(function(b){b.classList.toggle('on',+b.dataset.stars<=n);});}
function wireStars(box,done){
  var chosen=0;
  box.querySelectorAll('[data-stars]').forEach(function(b){
    b.addEventListener('mouseenter',function(){paintStars(box,+b.dataset.stars);});
    b.addEventListener('focus',function(){paintStars(box,+b.dataset.stars);});
    b.addEventListener('click',function(){
      if(chosen)return;chosen=+b.dataset.stars;paintStars(box,chosen);
      box.querySelectorAll('[data-stars]').forEach(function(x){x.disabled=true;});
      try{localStorage.setItem('gp-rated-'+slug,String(Date.now()));}catch(e){}
      rated=true;
      post({type:'rating',stars:chosen}).then(function(res){done(chosen,res);});
    });
  });
  box.addEventListener('mouseleave',function(){paintStars(box,chosen);});
}
var card=null,avgEl=null;
function build(){
  if(document.querySelector('.gp-feedback'))return;
  card=document.createElement('section');
  card.className='gp-feedback';card.setAttribute('aria-label','Rate this tool or report a problem');
  card.innerHTML='<div class="gp-fb-main"><div><b>⭐ How was this tool?</b>'
    +'<p class="gp-fb-avg" role="status">Tap a star — it helps me make the tools better.</p></div>'
    +'<div class="gp-fb-stars" role="group" aria-label="Star rating">'+starsHTML('gp-fb-star')+'</div></div>'
    +'<div class="gp-fb-row"><button type="button" class="gp-fb-report-btn" aria-expanded="false">⚠️ Report a problem</button>'
    +'<span class="gp-fb-note">Only the star / report words are sent — never your files.</span></div>'
    +'<form class="gp-fb-form" hidden><label>What went wrong?'
    +'<select name="category"><option value="not-working">It did not work</option>'
    +'<option value="wrong-result">The result was wrong</option>'
    +'<option value="confusing">It was confusing</option>'
    +'<option value="slow">It was slow</option><option value="other">Something else</option></select></label>'
    +'<label>Tell me more (optional)<textarea name="message" maxlength="500" rows="3" placeholder="What happened? Please do not paste private file content."></textarea></label>'
    +'<div class="gp-fb-form-btns"><button type="submit" class="btn">Send report</button>'
    +'<button type="button" class="pill gp-fb-cancel">Cancel</button></div>'
    +'<p class="gp-fb-status" role="status"></p></form>';
  var bmc=document.querySelector('.gp-bmc-wrap'),footer=document.querySelector('footer');
  if(bmc&&bmc.parentNode)bmc.parentNode.insertBefore(card,bmc);
  else if(footer&&footer.parentNode)footer.parentNode.insertBefore(card,footer);
  else document.body.appendChild(card);
  avgEl=card.querySelector('.gp-fb-avg');
  wireStars(card.querySelector('.gp-fb-stars'),function(n,res){
    avgEl.textContent='Thanks for '+n+' star'+(n>1?'s':'')+'! ✓'
      +(res&&res.rating_avg?' Average so far: '+res.rating_avg+' ★ from '+res.rating_count+' rating'+(res.rating_count===1?'':'s')+'.':'');
  });
  if(rated)avgEl.textContent='Thanks — you rated this tool recently. You can rate again later.';
  else fetch('/tools/feedback.php?tool='+encodeURIComponent(slug),{credentials:'omit'})
    .then(function(r){return r.json();}).then(function(res){
      if(res&&res.rating_count)avgEl.textContent='Average '+res.rating_avg+' ★ from '+res.rating_count
        +' rating'+(res.rating_count===1?'':'s')+' — tap a star to add yours.';
    }).catch(function(){});
  var form=card.querySelector('.gp-fb-form'),toggle=card.querySelector('.gp-fb-report-btn'),
      status=card.querySelector('.gp-fb-status');
  toggle.addEventListener('click',function(){
    form.hidden=!form.hidden;toggle.setAttribute('aria-expanded',String(!form.hidden));
    if(!form.hidden)form.querySelector('select').focus();
  });
  card.querySelector('.gp-fb-cancel').addEventListener('click',function(){form.hidden=true;toggle.setAttribute('aria-expanded','false');});
  form.addEventListener('submit',function(ev){
    ev.preventDefault();
    var btn=form.querySelector('[type=submit]');btn.disabled=true;btn.textContent='Sending…';
    post({type:'report',category:form.category.value,message:form.message.value}).then(function(res){
      btn.disabled=false;btn.textContent='Send report';
      if(res&&res.ok){form.reset();form.hidden=true;toggle.setAttribute('aria-expanded','false');
        status.textContent='';avgEl.textContent='Report sent — thank you, I will look into it. ✓';}
      else status.textContent='Could not send — check your connection and try again.';
    });
  });
}
/* after-download / after-process prompt (once per visit, not if rated/dismissed lately) */
function maybePrompt(){
  if(promptShown||rated)return;
  try{if(Date.now()-(+localStorage.getItem('gp-rate-dismissed-'+slug)||0)<7*DAY)return;}catch(e){}
  promptShown=true;
  setTimeout(function(){
    if(rated||document.querySelector('.gp-rate-prompt'))return;
    var p=document.createElement('div');p.className='gp-rate-prompt';p.setAttribute('role','dialog');
    p.setAttribute('aria-label','Rate this tool');
    p.innerHTML='<b>Done ✓ Did it work well?</b><div class="gp-fb-stars">'+starsHTML('gp-fb-star')+'</div>'
      +'<button type="button" class="gp-rate-later">Not now</button>';
    document.body.appendChild(p);
    requestAnimationFrame(function(){p.classList.add('show');});
    function close(){p.classList.remove('show');setTimeout(function(){p.remove();},300);}
    wireStars(p.querySelector('.gp-fb-stars'),function(n){
      p.querySelector('b').textContent='Thanks for '+n+' star'+(n>1?'s':'')+'! ✓';
      setTimeout(close,1400);
    });
    p.querySelector('.gp-rate-later').addEventListener('click',function(){
      try{localStorage.setItem('gp-rate-dismissed-'+slug,String(Date.now()));}catch(e){}
      close();
    });
    setTimeout(function(){if(p.parentNode&&!rated)close();},25000);
  },900);
}
function countEvent(type){
  var now=Date.now();
  if(now-lastEventAt<2000)return; /* one count per action, no double-fire */
  lastEventAt=now;if(type==='download')lastDownloadAt=now;
  post({type:type});
  maybePrompt();
}
/* real downloads: programmatic blob/data anchors + download links */
var origClick=HTMLAnchorElement.prototype.click;
HTMLAnchorElement.prototype.click=function(){
  try{
    var href=this.getAttribute('href')||'';
    if(this.hasAttribute('download')||href.indexOf('blob:')===0||href.indexOf('data:')===0){
      if(!this.closest||!this.closest('.gp-feedback,.gp-example,.gp-bmc-wrap'))countEvent('download');
    }
  }catch(e){}
  return origClick.apply(this,arguments);
};
document.addEventListener('click',function(ev){
  var el=ev.target.closest?ev.target.closest('a,button'):null;
  if(!el||el.disabled)return;
  if(el.closest('.gp-feedback,.gp-example,.gp-bmc-wrap,.gp-rate-prompt'))return;
  if(el.id==='shareTool'||el.id==='themeToggle'||el.id==='gpExampleBtn'||el.id==='exampleBtn')return;
  var label=((el.textContent||'')+' '+(el.id||'')+' '+(el.className||'')).toLowerCase();
  if(el.tagName==='A'&&(el.hasAttribute('download')||/\.(pdf|png|jpe?g|webp|zip|txt|csv|xlsx|docx|pptx|mp3|wav|gif|svg|ics|vcf)(\?|$)/.test(el.getAttribute('href')||''))){
    countEvent('download');return;
  }
  if(/\b(download|save|export|copy|print)\b/.test(label)){
    /* wait: a real download anchor may fire right after; count once as download */
    setTimeout(function(){if(Date.now()-lastDownloadAt>1600)countEvent('process');},1600);
  }
},true);
var origPrint=window.print;
window.print=function(){countEvent('process');return origPrint.apply(window,arguments);};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',build);else build();
})();
