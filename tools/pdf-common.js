/* Guru's free tools: shared PDF helpers. Everything runs in this browser tab. */
(function(){'use strict';
var libPromise=null,jsPromise=null;
function loadPdfLib(){
  if(window.PDFLib)return Promise.resolve(window.PDFLib);
  if(!libPromise)libPromise=new Promise(function(res,rej){
    var s=document.createElement('script');s.src='/tools/pdf-lib.min.js?v=20261218a';
    s.onload=function(){res(window.PDFLib);};
    s.onerror=function(){libPromise=null;rej(new Error('Could not load the PDF engine. Check your connection and try again.'));};
    document.head.appendChild(s);
  });
  return libPromise;
}
function loadPdfJs(){
  if(!jsPromise)jsPromise=import('/tools/pdf.min.mjs?v=20261219a').then(function(m){
    m.GlobalWorkerOptions.workerSrc='/tools/pdf.worker.min.mjs?v=20261219a';return m;
  }).catch(function(e){jsPromise=null;throw new Error('Could not load the PDF reader. Check your connection and try again.');});
  return jsPromise;
}
function downloadBlob(blob,name){
  var a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download=name;
  document.body.appendChild(a);a.click();a.remove();
  setTimeout(function(){URL.revokeObjectURL(a.href);},4000);
}
function cleanName(v,fallback,ext){
  v=String(v||'').trim().replace(/[\\/:*?"<>|]+/g,'-').replace(/\.[a-z0-9]+$/i,'');
  return (v||fallback)+ext;
}
function baseName(name){return String(name||'document').replace(/\.[^.]+$/,'');}
/* "1-3, 5, 8-10" -> [[0,1,2],[4],[7,8,9]] (0-based groups) */
function parseRangeGroups(str,total){
  var groups=[];
  String(str||'').split(',').forEach(function(part){
    part=part.trim();if(!part)return;
    var m=part.match(/^(\d+)\s*-\s*(\d+)$/),one=part.match(/^(\d+)$/);
    if(m){
      var a=parseInt(m[1],10),b=parseInt(m[2],10);
      if(a>b){var t=a;a=b;b=t;}
      a=Math.max(1,a);b=Math.min(total,b);
      var g=[];for(var i=a;i<=b;i++)g.push(i-1);
      if(g.length)groups.push(g);
    }else if(one){
      var n=parseInt(one[1],10);
      if(n>=1&&n<=total)groups.push([n-1]);
    }else throw new Error('I could not read "'+part+'". Use pages like 1-3, 5, 8-10.');
  });
  if(!groups.length)throw new Error('Type at least one page, like 1-3, 5.');
  return groups;
}
function parsePageList(str,total){
  var seen={},out=[];
  parseRangeGroups(str,total).forEach(function(g){g.forEach(function(i){if(!seen[i]){seen[i]=1;out.push(i);}});});
  return out.sort(function(a,b){return a-b;});
}
var crcTable=null;
function crc32(bytes){
  if(!crcTable){crcTable=[];for(var n=0;n<256;n++){var c=n;for(var k=0;k<8;k++)c=c&1?0xEDB88320^(c>>>1):c>>>1;crcTable[n]=c>>>0;}}
  var crc=0xFFFFFFFF;
  for(var i=0;i<bytes.length;i++)crc=crcTable[(crc^bytes[i])&0xFF]^(crc>>>8);
  return (crc^0xFFFFFFFF)>>>0;
}
/* Store-only ZIP (no compression): files=[{name,data:Uint8Array}] */
function zipStore(files){
  var enc=new TextEncoder(),chunks=[],central=[],offset=0;
  function u16(v){return [v&255,(v>>8)&255];}
  function u32(v){return [v&255,(v>>8)&255,(v>>16)&255,(v>>24)&255];}
  files.forEach(function(f){
    var name=enc.encode(f.name),data=f.data,crc=crc32(data);
    var local=new Uint8Array([].concat(u32(0x04034b50),u16(20),u16(0x0800),u16(0),u16(0),u16(0x21),u32(crc),u32(data.length),u32(data.length),u16(name.length),u16(0)));
    chunks.push(local,name,data);
    var cen=new Uint8Array([].concat(u32(0x02014b50),u16(20),u16(20),u16(0x0800),u16(0),u16(0),u16(0x21),u32(crc),u32(data.length),u32(data.length),u16(name.length),u16(0),u16(0),u16(0),u16(0),u32(0),u32(offset)));
    central.push(cen,name);
    offset+=local.length+name.length+data.length;
  });
  var cenSize=central.reduce(function(a,c){return a+c.length;},0);
  var end=new Uint8Array([].concat(u32(0x06054b50),u16(0),u16(0),u16(files.length),u16(files.length),u32(cenSize),u32(offset),u16(0)));
  return new Blob(chunks.concat(central,[end]),{type:'application/zip'});
}
function escXml(s){return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
function wireDrop(drop,input,onFiles){
  drop.addEventListener('click',function(){input.click();});
  drop.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();input.click();}});
  ['dragover','dragenter'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.add('over');});});
  ['dragleave','drop'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.remove('over');});});
  drop.addEventListener('drop',function(e){onFiles(e.dataTransfer.files);});
  input.addEventListener('change',function(){onFiles(input.files);input.value='';});
}
function isPdf(f){return /\.pdf$/i.test(f.name)||f.type==='application/pdf';}
async function openPdfLib(file){
  var PDFLib=await loadPdfLib();
  try{return await PDFLib.PDFDocument.load(new Uint8Array(await file.arrayBuffer()),{updateFields:false});}
  catch(e){
    if(/encrypt/i.test(String(e&&e.message)))throw new Error('"'+file.name+'" is password-protected. Remove its password first, then try again.');
    throw new Error('Could not open "'+file.name+'". It may be damaged — try the Repair PDF tool.');
  }
}
async function openPdfJs(file){
  var pdfjs=await loadPdfJs();
  try{return await pdfjs.getDocument({data:new Uint8Array(await file.arrayBuffer()),standardFontDataUrl:'/tools/standard_fonts/'}).promise;}
  catch(e){
    if(e&&e.name==='PasswordException')throw new Error('"'+file.name+'" is password-protected. Remove its password first, then try again.');
    throw new Error('Could not open "'+file.name+'". It may be damaged — try the Repair PDF tool.');
  }
}
async function renderPage(doc,pageNum,scale){
  var page=await doc.getPage(pageNum);
  var vp=page.getViewport({scale:scale||1.6});
  var canvas=document.createElement('canvas');
  canvas.width=Math.max(1,Math.round(vp.width));canvas.height=Math.max(1,Math.round(vp.height));
  var ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);
  await page.render({canvasContext:ctx,viewport:vp}).promise;
  return canvas;
}
/* Text with positions, grouped into lines. Returns [{page,lines:[{y,items:[{x,w,text}]}],text}] */
async function extractText(file,onProgress){
  var doc=await openPdfJs(file),pages=[];
  for(var p=1;p<=doc.numPages;p++){
    var page=await doc.getPage(p);
    var tc=await page.getTextContent();
    var items=tc.items.filter(function(it){return it.str&&it.str.trim();}).map(function(it){
      return {x:it.transform[4],y:it.transform[5],w:it.width||0,h:Math.abs(it.transform[3])||10,text:it.str};
    });
    items.sort(function(a,b){return b.y-a.y||a.x-b.x;});
    var lines=[];
    items.forEach(function(it){
      var line=null;
      for(var i=lines.length-1;i>=0;i--){if(Math.abs(lines[i].y-it.y)<=Math.max(3,it.h*0.45)){line=lines[i];break;}}
      if(!line){line={y:it.y,items:[]};lines.push(line);}
      line.items.push(it);
    });
    lines.sort(function(a,b){return b.y-a.y;});
    lines.forEach(function(l){l.items.sort(function(a,b){return a.x-b.x;});});
    var text=lines.map(function(l){
      var s='';
      l.items.forEach(function(it,i){
        if(i>0){var prev=l.items[i-1];if(it.x-(prev.x+prev.w)>it.h*0.35&&!/\s$/.test(s))s+=' ';}
        s+=it.text;
      });
      return s.trim();
    }).filter(Boolean).join('\n');
    pages.push({page:p,lines:lines,text:text});
    if(onProgress)onProgress(p,doc.numPages);
  }
  return pages;
}
function hexToRgb(hex){
  var m=String(hex||'#6E1423').match(/^#?([0-9a-f]{6})$/i);
  if(!m)return {r:0.43,g:0.08,b:0.14};
  var n=parseInt(m[1],16);
  return {r:((n>>16)&255)/255,g:((n>>8)&255)/255,b:(n&255)/255};
}
window.GPPdf={loadPdfLib:loadPdfLib,loadPdfJs:loadPdfJs,downloadBlob:downloadBlob,cleanName:cleanName,baseName:baseName,
  parseRangeGroups:parseRangeGroups,parsePageList:parsePageList,crc32:crc32,zipStore:zipStore,escXml:escXml,
  wireDrop:wireDrop,isPdf:isPdf,openPdfLib:openPdfLib,openPdfJs:openPdfJs,renderPage:renderPage,extractText:extractText,hexToRgb:hexToRgb};
})();
