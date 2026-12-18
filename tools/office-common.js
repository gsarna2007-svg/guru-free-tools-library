/* Guru's free tools: shared Microsoft Office helpers. Everything runs in this browser tab. */
(function(){'use strict';
function baseName(n){return String(n||'document').replace(/\.[^.]+$/,'');}
function escHtml(s){return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
function escXml(s){return escHtml(s);}
async function inflateRaw(bytes){
  if(typeof DecompressionStream==='undefined')throw new Error('This browser is too old to open Office files here. Try a current Chrome, Edge, Firefox or Safari.');
  var stream=new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
  return new Uint8Array(await new Response(stream).arrayBuffer());
}
/* Minimal ZIP reader for .xlsx/.docx/.pptx (stored + deflate entries). */
async function unzip(file){
  var buf=new Uint8Array(await file.arrayBuffer());
  if(buf.length<22)throw new Error('That file looks empty or damaged.');
  var dv=new DataView(buf.buffer,buf.byteOffset,buf.byteLength),eocd=-1;
  for(var i=buf.length-22;i>=Math.max(0,buf.length-66000);i--){if(dv.getUint32(i,true)===0x06054b50){eocd=i;break;}}
  if(eocd<0)throw new Error('Could not open that file. Modern Office files (.xlsx, .docx, .pptx) work here — old .xls/.doc/.ppt files do not.');
  var count=dv.getUint16(eocd+10,true),off=dv.getUint32(eocd+16,true),entries={},order=[];
  if(count>5000)throw new Error('That file has too many parts to open safely here.');
  for(var n=0;n<count;n++){
    if(off+46>buf.length||dv.getUint32(off,true)!==0x02014b50)break;
    var method=dv.getUint16(off+10,true),csize=dv.getUint32(off+20,true),usize=dv.getUint32(off+24,true);
    var nlen=dv.getUint16(off+28,true),elen=dv.getUint16(off+30,true),clen=dv.getUint16(off+32,true);
    var lho=dv.getUint32(off+42,true);
    var name=new TextDecoder().decode(buf.subarray(off+46,off+46+nlen));
    entries[name]={method:method,csize:csize,usize:usize,lho:lho};order.push(name);
    off+=46+nlen+elen+clen;
  }
  async function read(name){
    var e=entries[name];if(!e)return null;
    if(e.usize>80*1024*1024)throw new Error('One part of that file is too large to open here.');
    var lnlen=dv.getUint16(e.lho+26,true),lelen=dv.getUint16(e.lho+28,true);
    var start=e.lho+30+lnlen+lelen,data=buf.subarray(start,start+e.csize);
    if(e.method===0)return new Uint8Array(data);
    if(e.method===8)return inflateRaw(data);
    throw new Error('That file uses a compression type this tool cannot open.');
  }
  return {names:order,has:function(n){return !!entries[n];},read:read,
    text:async function(n){var b=await read(n);return b?new TextDecoder().decode(b):null;}};
}
function xml(text){
  if(!text)return null;
  var doc=new DOMParser().parseFromString(text,'application/xml');
  if(doc.getElementsByTagName('parsererror').length)throw new Error('Part of that Office file could not be read. It may be damaged.');
  return doc;
}
function els(root,local){return Array.prototype.slice.call(root.getElementsByTagNameNS('*',local));}
function first(root,local){var a=els(root,local);return a.length?a[0]:null;}
function attr(el,name){return el?el.getAttribute(name):null;}
function relsMap(doc){
  var map={};if(!doc)return map;
  els(doc,'Relationship').forEach(function(r){map[r.getAttribute('Id')]={target:r.getAttribute('Target')||'',type:r.getAttribute('Type')||''};});
  return map;
}
function resolvePath(baseDir,target){
  if(!target)return '';
  if(target.charAt(0)==='/')return target.slice(1);
  var parts=(baseDir?baseDir.split('/') : []).concat(target.split('/'));
  var out=[];parts.forEach(function(p){if(p==='..')out.pop();else if(p&&p!=='.')out.push(p);});
  return out.join('/');
}
function colIndex(ref){
  var m=String(ref||'').match(/^([A-Z]+)/i);if(!m)return 0;
  var n=0;for(var i=0;i<m[1].length;i++)n=n*26+(m[1].toUpperCase().charCodeAt(i)-64);
  return n-1;
}
function colName(i){var s='',n=i+1;while(n>0){var m=(n-1)%26;s=String.fromCharCode(65+m)+s;n=Math.floor((n-1)/26);}return s;}
function fmtNum(v){
  if(!isFinite(v))return String(v);
  if(Math.abs(v)>=1e15||(v!==0&&Math.abs(v)<1e-9))return String(v);
  return String(Math.round(v*1e10)/1e10);
}
function excelDate(serial){
  var d=new Date(Date.UTC(1899,11,30)+serial*86400000);
  if(isNaN(d))return fmtNum(serial);
  var iso=d.toISOString();
  return serial%1?iso.slice(0,10)+' '+iso.slice(11,16):iso.slice(0,10);
}
async function parseXlsx(file){
  var zip=await unzip(file);
  var wb=xml(await zip.text('xl/workbook.xml'));
  if(!wb)throw new Error('That is not a modern Excel file (.xlsx). Old .xls files cannot be opened here.');
  var rels=relsMap(xml(await zip.text('xl/_rels/workbook.xml.rels')));
  var shared=[];
  var ss=xml(await zip.text('xl/sharedStrings.xml'));
  if(ss)els(ss,'si').forEach(function(si){shared.push(els(si,'t').map(function(t){return t.textContent;}).join(''));});
  /* date-style detection from styles.xml */
  var dateStyles={};
  var st=xml(await zip.text('xl/styles.xml'));
  if(st){
    var custom={};
    els(st,'numFmt').forEach(function(f){custom[f.getAttribute('numFmtId')]=f.getAttribute('formatCode')||'';});
    var builtinDate={14:1,15:1,16:1,17:1,18:1,19:1,20:1,21:1,22:1,27:1,28:1,29:1,30:1,31:1,32:1,33:1,34:1,35:1,36:1,45:1,46:1,47:1,50:1,57:1};
    var xfs=first(st,'cellXfs');
    if(xfs)els(xfs,'xf').forEach(function(xf,i){
      var id=xf.getAttribute('numFmtId');
      if(builtinDate[id])dateStyles[i]=1;
      else if(custom[id]&&/[ymdhHs]/.test(custom[id].replace(/"[^"]*"/g,''))&&!/0\.00%/.test(custom[id]))dateStyles[i]=1;
    });
  }
  var sheets=[];
  var sheetEls=els(wb,'sheet');
  for(var si=0;si<sheetEls.length;si++){
    var sh=sheetEls[si],name=sh.getAttribute('name')||('Sheet '+(si+1));
    var rid=sh.getAttribute('r:id')||sh.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
    var path=rels[rid]?resolvePath('xl',rels[rid].target):'xl/worksheets/sheet'+(si+1)+'.xml';
    var doc=xml(await zip.text(path));
    var rows=[];
    if(doc)els(doc,'row').forEach(function(rowEl){
      var rIdx=parseInt(rowEl.getAttribute('r'),10)-1;
      if(isNaN(rIdx)||rIdx<0)rIdx=rows.length;
      while(rows.length<=rIdx)rows.push([]);
      var row=rows[rIdx];
      els(rowEl,'c').forEach(function(c){
        var ci=colIndex(c.getAttribute('r'));
        var t=c.getAttribute('t'),vEl=first(c,'v'),val='';
        if(t==='s'&&vEl)val=shared[parseInt(vEl.textContent,10)]||'';
        else if(t==='inlineStr')val=els(c,'t').map(function(x){return x.textContent;}).join('');
        else if(t==='b'&&vEl)val=vEl.textContent==='1'?'TRUE':'FALSE';
        else if(vEl){
          val=vEl.textContent;
          var num=Number(val);
          if(val!==''&&isFinite(num)){
            var styleIdx=c.getAttribute('s');
            val=(styleIdx!==null&&dateStyles[styleIdx])?excelDate(num):fmtNum(num);
          }
        }
        while(row.length<=ci)row.push('');
        row[ci]=val;
      });
    });
    /* trim fully-empty trailing rows/cols */
    while(rows.length&&rows[rows.length-1].every(function(v){return v==='';}))rows.pop();
    var maxC=0;rows.forEach(function(r){for(var i=r.length-1;i>=0;i--)if(r[i]!==''){maxC=Math.max(maxC,i+1);break;}});
    rows=rows.map(function(r){var o=r.slice(0,maxC);while(o.length<maxC)o.push('');return o;});
    sheets.push({name:name,rows:rows});
  }
  if(!sheets.length)throw new Error('No sheets found in that Excel file.');
  return {sheets:sheets};
}
function detectDelimiter(text){
  var firstLine=String(text).split(/\r?\n/)[0]||'';
  var counts={',':0,';':0,'\t':0,'|':0},inQ=false;
  for(var i=0;i<firstLine.length;i++){var ch=firstLine[i];if(ch==='"')inQ=!inQ;else if(!inQ&&counts[ch]!==undefined)counts[ch]++;}
  var best=',',bestN=-1;Object.keys(counts).forEach(function(k){if(counts[k]>bestN){bestN=counts[k];best=k;}});
  return best;
}
function parseCsv(text,delim){
  text=String(text||'').replace(/^\ufeff/,'');
  if(!delim||delim==='auto')delim=detectDelimiter(text);
  var rows=[],row=[],cell='',inQ=false;
  for(var i=0;i<text.length;i++){
    var ch=text[i];
    if(inQ){
      if(ch==='"'){if(text[i+1]==='"'){cell+='"';i++;}else inQ=false;}
      else cell+=ch;
    }else if(ch==='"'&&cell==='')inQ=true;
    else if(ch===delim){row.push(cell);cell='';}
    else if(ch==='\n'||ch==='\r'){
      if(ch==='\r'&&text[i+1]==='\n')i++;
      row.push(cell);cell='';rows.push(row);row=[];
    }else cell+=ch;
  }
  if(cell!==''||row.length){row.push(cell);rows.push(row);}
  rows=rows.filter(function(r){return r.length>1||(r[0]||'').trim()!=='';});
  var maxC=0;rows.forEach(function(r){maxC=Math.max(maxC,r.length);});
  rows.forEach(function(r){while(r.length<maxC)r.push('');});
  return {rows:rows,delimiter:delim};
}
function toCsv(rows,delim){
  delim=delim||',';
  return rows.map(function(r){return r.map(function(v){
    v=String(v==null?'':v);
    return (v.indexOf(delim)>-1||/["\n\r]/.test(v))?'"'+v.replace(/"/g,'""')+'"':v;
  }).join(delim);}).join('\r\n');
}
function sheetXml(rows,opts){
  opts=opts||{};
  var maxC=0;rows.forEach(function(r){maxC=Math.max(maxC,r.length);});
  var widths=[];
  for(var c=0;c<maxC;c++){var w=10;rows.forEach(function(r){w=Math.max(w,Math.min(42,String(r[c]||'').length+2));});widths.push(w);}
  var out='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
  if(opts.freeze)out+='<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
  out+='<cols>'+widths.map(function(w,i){return '<col min="'+(i+1)+'" max="'+(i+1)+'" width="'+w+'" customWidth="1"/>';}).join('')+'</cols><sheetData>';
  rows.forEach(function(r,ri){
    out+='<row r="'+(ri+1)+'">';
    r.forEach(function(v,ci){
      v=String(v==null?'':v);if(v==='')return;
      var ref=colName(ci)+(ri+1),style=(opts.header&&ri===0)?' s="1"':'';
      var isNum=opts.detect&&/^-?(0|[1-9]\d*)(\.\d+)?([eE][+-]?\d+)?$/.test(v.trim());
      if(isNum)out+='<c r="'+ref+'"'+style+'><v>'+v.trim()+'</v></c>';
      else if(opts.detect&&/^(true|false)$/i.test(v.trim()))out+='<c r="'+ref+'"'+style+' t="b"><v>'+(/^true$/i.test(v.trim())?1:0)+'</v></c>';
      else out+='<c r="'+ref+'"'+style+' t="inlineStr"><is><t xml:space="preserve">'+escXml(v)+'</t></is></c>';
    });
    out+='</row>';
  });
  out+='</sheetData>';
  if(opts.header&&rows.length&&maxC)out+='<autoFilter ref="A1:'+colName(maxC-1)+rows.length+'"/>';
  return out+'</worksheet>';
}
function cleanSheetName(n,i){
  n=String(n||('Sheet '+(i+1))).replace(/[\\/?*\[\]:]/g,'-').slice(0,31).trim();
  return n||('Sheet '+(i+1));
}
function makeXlsx(sheets,opts){
  opts=opts||{};
  var enc=new TextEncoder(),files=[],seen={};
  sheets=sheets.map(function(s,i){var n=cleanSheetName(s.name,i);if(seen[n])n=(n.slice(0,27)+' '+(i+1));seen[n]=1;return {name:n,rows:s.rows};});
  var overrides=sheets.map(function(s,i){return '<Override PartName="/xl/worksheets/sheet'+(i+1)+'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';}).join('');
  files.push({name:'[Content_Types].xml',data:enc.encode('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'+overrides+'</Types>')});
  files.push({name:'_rels/.rels',data:enc.encode('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')});
  var sheetTags=sheets.map(function(s,i){return '<sheet name="'+escXml(s.name)+'" sheetId="'+(i+1)+'" r:id="rId'+(i+1)+'"/>';}).join('');
  files.push({name:'xl/workbook.xml',data:enc.encode('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'+sheetTags+'</sheets></workbook>')});
  var rels=sheets.map(function(s,i){return '<Relationship Id="rId'+(i+1)+'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'+(i+1)+'.xml"/>';}).join('')+'<Relationship Id="rId'+(sheets.length+1)+'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
  files.push({name:'xl/_rels/workbook.xml.rels',data:enc.encode('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'+rels+'</Relationships>')});
  files.push({name:'xl/styles.xml',data:enc.encode('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF6E1423"/><bgColor rgb="FF6E1423"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>')});
  sheets.forEach(function(s,i){files.push({name:'xl/worksheets/sheet'+(i+1)+'.xml',data:enc.encode(sheetXml(s.rows,opts))});});
  var blob=window.GPPdf.zipStore(files);
  return new Blob([blob],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
}
function paraText(p){
  var out='';
  Array.prototype.forEach.call(p.getElementsByTagNameNS('*','*'),function(el){
    var ln=el.localName;
    if(ln==='t')out+=el.textContent;
    else if(ln==='tab')out+='\t';
    else if(ln==='br'||ln==='cr')out+='\n';
  });
  return out;
}
async function parseDocx(file){
  var zip=await unzip(file);
  var doc=xml(await zip.text('word/document.xml'));
  if(!doc)throw new Error('That is not a modern Word file (.docx). Old .doc files cannot be opened here.');
  var body=first(doc,'body')||doc;
  var paragraphs=[],tables=[],blocks=[];
  Array.prototype.forEach.call(body.childNodes,function(node){
    if(node.nodeType!==1)return;
    if(node.localName==='p'){
      var t=paraText(node);
      var styleEl=first(node,'pStyle');
      paragraphs.push({text:t,style:styleEl?styleEl.getAttributeNS('*','val')||styleEl.getAttribute('w:val')||'':''});
      blocks.push({type:'p',text:t});
    }else if(node.localName==='tbl'){
      var rows=[];
      els(node,'tr').forEach(function(tr){
        var cells=[];
        Array.prototype.forEach.call(tr.childNodes,function(tc){
          if(tc.nodeType===1&&tc.localName==='tc'){
            cells.push(els(tc,'p').map(paraText).join('\n').trim());
          }
        });
        rows.push(cells);
      });
      tables.push(rows);blocks.push({type:'table',rows:rows});
    }
  });
  return {paragraphs:paragraphs,tables:tables,blocks:blocks};
}
async function parsePptx(file){
  var zip=await unzip(file);
  var pres=xml(await zip.text('ppt/presentation.xml'));
  if(!pres)throw new Error('That is not a modern PowerPoint file (.pptx). Old .ppt files cannot be opened here.');
  var rels=relsMap(xml(await zip.text('ppt/_rels/presentation.xml.rels')));
  var slidePaths=[];
  els(pres,'sldId').forEach(function(s){
    var rid=s.getAttribute('r:id')||s.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
    if(rels[rid])slidePaths.push(resolvePath('ppt',rels[rid].target));
  });
  if(!slidePaths.length)slidePaths=zip.names.filter(function(n){return /^ppt\/slides\/slide\d+\.xml$/.test(n);}).sort();
  var slides=[];
  for(var i=0;i<slidePaths.length;i++){
    var path=slidePaths[i],doc=xml(await zip.text(path));
    var paras=[];
    if(doc)els(doc,'p').forEach(function(p){
      var t=els(p,'t').map(function(x){return x.textContent;}).join('').trim();
      if(t)paras.push(t);
    });
    var dir=path.split('/').slice(0,-1).join('/');
    var srels=relsMap(xml(await zip.text(dir+'/_rels/'+path.split('/').pop()+'.rels')));
    var images=[];
    for(var rid in srels){
      if(/\/image$/.test(srels[rid].type)){
        var ip=resolvePath(dir,srels[rid].target);
        var bytes=await zip.read(ip);
        if(bytes)images.push({path:ip,ext:(ip.split('.').pop()||'').toLowerCase(),bytes:bytes});
      }
    }
    slides.push({title:paras[0]||('Slide '+(i+1)),paras:paras,images:images});
  }
  if(!slides.length)throw new Error('No slides found in that PowerPoint file.');
  return {slides:slides};
}
/* ---- PDF rendering (pdf-lib via GPPdf) ---- */
function pdfSafe(s){
  return String(s==null?'':s).replace(/[‘’]/g,"'").replace(/[“”]/g,'"').replace(/[–—]/g,'-').replace(/…/g,'...')
    .replace(/[^\x20-\x7E\xA0-\xFF\n\t]/g,'?');
}
function wrapText(text,font,size,maxW){
  var lines=[];
  String(text).split('\n').forEach(function(part){
    var words=part.split(/\s+/).filter(Boolean);
    if(!words.length){lines.push('');return;}
    var cur='';
    words.forEach(function(w){
      var trial=cur?cur+' '+w:w;
      if(font.widthOfTextAtSize(trial,size)<=maxW)cur=trial;
      else{
        if(cur)lines.push(cur);
        while(font.widthOfTextAtSize(w,size)>maxW&&w.length>1){
          var cut=w.length-1;
          while(cut>1&&font.widthOfTextAtSize(w.slice(0,cut),size)>maxW)cut--;
          lines.push(w.slice(0,cut));w=w.slice(cut);
        }
        cur=w;
      }
    });
    if(cur)lines.push(cur);
  });
  return lines;
}
async function makeTablePdf(sheets,opts){
  opts=opts||{};
  var PDFLib=await window.GPPdf.loadPdfLib();
  var doc=await PDFLib.PDFDocument.create();
  var font=await doc.embedFont(PDFLib.StandardFonts.Helvetica);
  var bold=await doc.embedFont(PDFLib.StandardFonts.HelveticaBold);
  var burg=PDFLib.rgb(0.43,0.08,0.14),ink=PDFLib.rgb(0.1,0.09,0.08),grey=PDFLib.rgb(0.45,0.42,0.42),lineC=PDFLib.rgb(0.85,0.8,0.78);
  sheets.forEach(function(sheet){
    var rows=sheet.rows,maxC=0;
    rows.forEach(function(r){maxC=Math.max(maxC,r.length);});
    if(!rows.length||!maxC){rows=[['(empty sheet)']];maxC=1;}
    var landscape=opts.orientation==='landscape'||(opts.orientation!=='portrait'&&maxC>6);
    var W=landscape?841.89:595.28,H=landscape?595.28:841.89,margin=36;
    var avail=W-margin*2;
    /* column widths by content, capped */
    var weights=[];
    for(var c=0;c<maxC;c++){
      var mx=6;rows.slice(0,200).forEach(function(r){mx=Math.max(mx,Math.min(38,String(r[c]||'').length));});
      weights.push(mx);
    }
    var totalW=weights.reduce(function(a,b){return a+b;},0);
    var colW=weights.map(function(w){return Math.max(34,avail*w/totalW);});
    var scale=avail/colW.reduce(function(a,b){return a+b;},0);
    colW=colW.map(function(w){return w*scale;});
    var size=maxC>10?7.5:(maxC>6?8.5:9.5),lh=size*1.35;
    var page=null,y=0;
    function newPage(first){
      page=doc.addPage([W,H]);y=H-margin;
      page.drawText(pdfSafe(sheet.name),{x:margin,y:y,size:14,font:bold,color:burg});y-=20;
      if(!first){page.drawText('(continued)',{x:margin,y:y,size:8,font:font,color:grey});y-=14;}
    }
    newPage(true);
    rows.forEach(function(r,ri){
      var cells=[];
      for(var c2=0;c2<maxC;c2++)cells.push(wrapText(pdfSafe(r[c2]||''),ri===0?bold:font,size,colW[c2]-8));
      var rowH=Math.max.apply(null,cells.map(function(l){return l.length;}))*lh+6;
      if(y-rowH<margin){newPage(false);}
      if(ri===0)page.drawRectangle({x:margin,y:y-rowH,width:avail,height:rowH,color:PDFLib.rgb(0.96,0.92,0.9)});
      var x=margin;
      cells.forEach(function(lines,ci){
        lines.forEach(function(ln,li){
          page.drawText(ln,{x:x+4,y:y-6-size-li*lh,size:size,font:ri===0?bold:font,color:ink});
        });
        page.drawLine({start:{x:x,y:y},end:{x:x,y:y-rowH},thickness:0.5,color:lineC});
        x+=colW[ci];
      });
      page.drawLine({start:{x:x,y:y},end:{x:x,y:y-rowH},thickness:0.5,color:lineC});
      page.drawLine({start:{x:margin,y:y-rowH},end:{x:margin+avail,y:y-rowH},thickness:0.5,color:lineC});
      y-=rowH;
    });
  });
  var bytes=await doc.save();
  return new Blob([bytes],{type:'application/pdf'});
}
async function makeSlidesPdf(slides,opts){
  opts=opts||{};
  var PDFLib=await window.GPPdf.loadPdfLib();
  var doc=await PDFLib.PDFDocument.create();
  var font=await doc.embedFont(PDFLib.StandardFonts.Helvetica);
  var bold=await doc.embedFont(PDFLib.StandardFonts.HelveticaBold);
  var burg=PDFLib.rgb(0.43,0.08,0.14),ink=PDFLib.rgb(0.1,0.09,0.08),grey=PDFLib.rgb(0.45,0.42,0.42);
  var W=841.89,H=473.56,margin=48,skipped=0;
  for(var i=0;i<slides.length;i++){
    var s=slides[i],page=doc.addPage([W,H]);
    page.drawRectangle({x:0,y:H-10,width:W,height:10,color:burg});
    var y=H-margin;
    var titleLines=wrapText(pdfSafe(s.title),bold,30,W-margin*2).slice(0,2);
    titleLines.forEach(function(ln){page.drawText(ln,{x:margin,y:y,size:30,font:bold,color:burg});y-=38;});
    y-=8;
    var body=s.paras.slice(1);
    var imgW=opts.images&&s.images.length?300:0;
    var textW=W-margin*2-(imgW?imgW+28:0);
    body.forEach(function(p){
      if(y<margin+24)return;
      wrapText(pdfSafe(p),font,16,textW).forEach(function(ln){
        if(y<margin+24)return;
        page.drawText(ln,{x:margin,y:y,size:16,font:font,color:ink});y-=23;
      });
      y-=7;
    });
    if(opts.images&&s.images.length){
      var img=s.images[0],emb=null;
      try{
        if(img.ext==='png')emb=await doc.embedPng(img.bytes);
        else if(img.ext==='jpg'||img.ext==='jpeg')emb=await doc.embedJpg(img.bytes);
      }catch(e){emb=null;}
      if(emb){
        var dims=emb.scaleToFit(imgW,H-margin*2-70);
        page.drawImage(emb,{x:W-margin-dims.width,y:H-margin-70-dims.height,width:dims.width,height:dims.height});
        if(s.images.length>1)page.drawText('+ '+(s.images.length-1)+' more image(s) on this slide',{x:W-margin-imgW,y:margin+8,size:9,font:font,color:grey});
      }else skipped++;
      s.images.slice(1).forEach(function(im){if(['png','jpg','jpeg'].indexOf(im.ext)<0)skipped++;});
    }
    page.drawText((i+1)+' / '+slides.length,{x:W-margin-52,y:22,size:10,font:font,color:grey});
  }
  var bytes=await doc.save();
  return {blob:new Blob([bytes],{type:'application/pdf'}),skippedImages:skipped};
}
function previewTable(rows,limit){
  limit=limit||8;
  if(!rows.length)return '<p>No rows found.</p>';
  var head=rows[0],body=rows.slice(1,limit);
  var html='<div style="overflow:auto;max-width:100%"><table class="gp-prev-table"><thead><tr>'+head.map(function(c){return '<th>'+escHtml(c)+'</th>';}).join('')+'</tr></thead><tbody>';
  body.forEach(function(r){html+='<tr>'+r.map(function(c){return '<td>'+escHtml(c)+'</td>';}).join('')+'</tr>';});
  html+='</tbody></table></div>';
  if(rows.length>limit)html+='<p class="gp-prev-note">Showing first '+limit+' of '+rows.length+' rows.</p>';
  return html;
}
window.GPOffice={baseName:baseName,escHtml:escHtml,unzip:unzip,parseXlsx:parseXlsx,parseCsv:parseCsv,toCsv:toCsv,
  makeXlsx:makeXlsx,parseDocx:parseDocx,parsePptx:parsePptx,makeTablePdf:makeTablePdf,makeSlidesPdf:makeSlidesPdf,previewTable:previewTable};
})();
