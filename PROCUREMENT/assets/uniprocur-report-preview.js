"use strict";
(() => {
  const enc = new TextEncoder();
  const mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
  const xml = v => String(v ?? '').replace(/[\x00-\x08\x0b\x0c\x0e-\x1f\ufffe\uffff]/g,'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&apos;'}[c]));
  const col = n => { let s=''; for(n++;n;n=Math.floor((n-1)/26)) s=String.fromCharCode(65+(n-1)%26)+s; return s; };
  const crcTable = Array.from({length:256},(_,i)=>{for(let j=0;j<8;j++)i=(i&1)?(0xedb88320^(i>>>1)):(i>>>1);return i>>>0;});
  function crc(bytes){let n=0xffffffff;for(const b of bytes)n=(n>>>8)^crcTable[(n^b)&255];return (n^0xffffffff)>>>0;}
  function zip(files){
    const parts=[],central=[];let offset=0,cdSize=0;
    for(const [name,content] of Object.entries(files)){
      const nm=enc.encode(name),data=enc.encode(content),sum=crc(data);
      const h=new Uint8Array(30+nm.length),v=new DataView(h.buffer);
      v.setUint32(0,0x04034b50,true);v.setUint16(4,20,true);v.setUint16(12,33,true);v.setUint32(14,sum,true);v.setUint32(18,data.length,true);v.setUint32(22,data.length,true);v.setUint16(26,nm.length,true);h.set(nm,30);
      const c=new Uint8Array(46+nm.length),w=new DataView(c.buffer);
      w.setUint32(0,0x02014b50,true);w.setUint16(4,20,true);w.setUint16(6,20,true);w.setUint16(14,33,true);w.setUint32(16,sum,true);w.setUint32(20,data.length,true);w.setUint32(24,data.length,true);w.setUint16(28,nm.length,true);w.setUint32(42,offset,true);c.set(nm,46);
      parts.push(h,data);central.push(c);offset+=h.length+data.length;cdSize+=c.length;
    }
    const end=new Uint8Array(22),v=new DataView(end.buffer);v.setUint32(0,0x06054b50,true);v.setUint16(8,central.length,true);v.setUint16(10,central.length,true);v.setUint32(12,cdSize,true);v.setUint32(16,offset,true);
    return new Blob([...parts,...central,end],{type:mime});
  }
  function workbook(rows){
    const ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main',rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships',pkg='http://schemas.openxmlformats.org/package/2006/relationships';
    const header=(i)=>i===0||(i>0&&!rows[i-1].length&&rows[i].length>0);
    const width=Math.max(1,...rows.map(r=>r.length));
    const sheet=rows.map((r,i)=>`<row r="${i+1}">${r.map((value,j)=>{let ref=col(j)+(i+1),style=header(i)?1:0;return typeof value==='number'&&Number.isFinite(value)?`<c r="${ref}" s="${style}"><v>${value}</v></c>`:`<c r="${ref}" s="${style}" t="inlineStr"><is><t xml:space="preserve">${xml(value)}</t></is></c>`;}).join('')}</row>`).join('');
    return zip({
      '[Content_Types].xml':'<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
      '_rels/.rels':`<Relationships xmlns="${pkg}"><Relationship Id="rId1" Type="${rel}/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
      'xl/workbook.xml':`<workbook xmlns="${ns}" xmlns:r="${rel}"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>`,
      'xl/_rels/workbook.xml.rels':`<Relationships xmlns="${pkg}"><Relationship Id="rId1" Type="${rel}/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="${rel}/styles" Target="styles.xml"/></Relationships>`,
      'xl/styles.xml':`<styleSheet xmlns="${ns}"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF9B1717"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>`,
      'xl/worksheets/sheet1.xml':`<worksheet xmlns="${ns}"><cols>${Array.from({length:width},(_,i)=>`<col min="${i+1}" max="${i+1}" width="${Math.min(75,Math.max(16,...rows.map(r=>String(r[i]??'').length+2)))}" customWidth="1"/>`).join('')}</cols><sheetData>${sheet}</sheetData></worksheet>`
    });
  }
  const styles=`.uni-rp-paper{font:13px/1.45 Arial,sans-serif;color:#181818;background:#fff;padding:28px;box-sizing:border-box}.uni-rp-brand{color:#a61010;font-weight:800;font-size:24px;border-bottom:2px solid #a61010;padding-bottom:8px}.uni-rp-paper h1{font-size:20px;margin:18px 0 6px;text-align:center}.uni-rp-meta{color:#555;font-size:12px;text-align:center;margin:4px 0 18px}.uni-rp-paper table{border-collapse:collapse;width:100%;margin:12px 0 20px;table-layout:auto;font-size:12px}.uni-rp-paper th,.uni-rp-paper td{border:1px solid #ddd;padding:7px 9px;text-align:left;overflow-wrap:anywhere;vertical-align:top;white-space:pre-wrap}.uni-rp-paper th{background:#9b1717;color:white;font-weight:bold}.uni-rp-paper tbody tr:nth-child(even){background:#f6f6f6}.uni-rp-foot{margin-top:25px;border-top:1px solid #ccc;padding-top:10px;color:#555;font-size:11px}.uni-rp-dialog{border:0;border-radius:14px;padding:0;width:min(1000px,94vw);max-width:94vw;max-height:90vh;box-shadow:0 10px 60px #0006;color:#171717;background:white}.uni-rp-dialog::backdrop{background:#0009}.uni-rp-bar{display:flex;align-items:center;gap:10px;padding:14px 20px;border-bottom:1px solid #ddd;position:sticky;top:0;background:white;z-index:1;flex-wrap:wrap}.uni-rp-bar strong{margin-right:auto}.uni-rp-bar button{font:inherit;border:1px solid #aaa;background:white;color:#111;border-radius:7px;padding:9px 14px;cursor:pointer}.uni-rp-bar button:last-child{background:#111;color:white}.uni-rp-scroll{overflow:auto;max-height:72vh}.uni-rp-paper .uni-rp-number{text-align:right;font-variant-numeric:tabular-nums}@page{size:A4 landscape;margin:12mm}@media print{body{margin:0}.uni-rp-paper{padding:0}thead{display:table-header-group}tr{break-inside:avoid}.uni-rp-paper th{print-color-adjust:exact;-webkit-print-color-adjust:exact}}`;
  function node(doc,tag,txt,cls){const el=doc.createElement(tag);if(txt!==undefined)el.textContent=String(txt);if(cls)el.className=cls;return el;}
  function render(doc,report){
    const paper=node(doc,'article',undefined,'uni-rp-paper');
    paper.append(node(doc,'div','UniProcur | Quick Step ERP System','uni-rp-brand'),node(doc,'h1',report.title),node(doc,'div',`Procurement Department · Prepared by: ${report.preparedBy} · Generated: ${report.generated}`,'uni-rp-meta'));
    let group=[];const groups=[];for(const row of report.rows){if(!row.length){if(group.length)groups.push(group);group=[];}else group.push(row);}if(group.length)groups.push(group);
    for(const rows of groups){const t=node(doc,'table'),head=node(doc,'thead'),body=node(doc,'tbody'),width=Math.max(...rows.map(r=>r.length));
      rows.forEach((r,i)=>{const tr=node(doc,'tr');r.forEach((v,j)=>{const val=typeof v==='number'?v.toLocaleString('en-PH',{maximumFractionDigits:2}):String(v??'');const cell=node(doc,i===0?'th':'td',val,typeof v==='number'?'uni-rp-number':'');if(j===r.length-1&&r.length<width)cell.colSpan=width-r.length+1;tr.append(cell);});(i===0?head:body).append(tr);});t.append(head,body);paper.append(t);}
    paper.append(node(doc,'footer','System-generated report · UniProcur · For review','uni-rp-foot'));return paper;
  }
  function print(report){const win=window.open('','_blank');if(!win){alert('Allow pop-ups to print or save the report as PDF.');return;}const d=win.document;d.title=report.title;d.head.append(node(d,'style',styles));d.body.replaceChildren(render(d,report));win.focus();win.print();}
  function open({title,preparedBy,rows,kind,filename}){
    if(!Array.isArray(rows)||!rows.length)throw new Error('No report data available.');
    const generated=new Intl.DateTimeFormat('en-PH',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Manila'}).format(new Date());
    const report={title,preparedBy:preparedBy||'Not recorded',generated,rows:rows.map(r=>r.slice())};
    const dlg=node(document,'dialog',undefined,'uni-rp-dialog'),style=node(document,'style',styles),bar=node(document,'div',undefined,'uni-rp-bar'),scroll=node(document,'div',undefined,'uni-rp-scroll');
    dlg.setAttribute('aria-label',`${title} preview`);const close=node(document,'button','Close'),save=node(document,'button',kind==='pdf'?'Print / Save as PDF':'Download Excel (.xlsx)');close.type=save.type='button';
    bar.append(node(document,'strong',kind==='both'?'Purchase Order report preview':kind==='xlsx'?'Excel report preview':'PDF report preview'),close);if(kind==='both'){const pdf=node(document,'button','Print / Save as PDF');pdf.type='button';pdf.addEventListener('click',()=>print(report));bar.append(pdf);}bar.append(save);scroll.append(render(document,report));dlg.append(style,bar,scroll);document.body.append(dlg);
    close.addEventListener('click',()=>dlg.close());dlg.addEventListener('close',()=>dlg.remove(),{once:true});
    save.addEventListener('click',()=>{if(kind==='pdf'){print(report);return;}try{const blob=workbook([[title],['Prepared by',report.preparedBy],['Generated (Asia/Manila)',generated],[],...report.rows]);const url=URL.createObjectURL(blob),a=node(document,'a');a.href=url;a.download=filename+'.xlsx';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);}catch(e){alert('Unable to export workbook: '+e.message);}});
    dlg.showModal();
  }
  window.UniReportPreview={open,workbook};
})();
