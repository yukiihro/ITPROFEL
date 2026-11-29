"use strict";
(() => {
  const params = new URLSearchParams(location.search);
  const from = params.get('date_from') || '', to = params.get('date_to') || '';
  const active = Boolean(from && to);
  const page = location.pathname.split('/').pop();
  const singleYear = ['manager-dashboard.html','manager-reports.html'].includes(page);
  function add(q) { if (active) { q.set('date_from',from); q.set('date_to',to); } return q; }
  function api(path) { const q=add(new URLSearchParams()); return path+(q.toString()?'?'+q.toString():''); }
  function description() { return active ? from+(from===to?'':' to '+to) : ''; }
  window.UniManagerPeriod = {active,from,to,add,api,description};
  const node = (tag,text,cls) => { const e=document.createElement(tag); if(text!==undefined)e.textContent=text; if(cls)e.className=cls; return e; };
  function navigate(a,b,mode) {
    const url=new URL(location.href);
    ['date_from','date_to','date_mode'].forEach(k=>url.searchParams.delete(k));
    if(a&&b){url.searchParams.set('date_from',a);url.searchParams.set('date_to',b);url.searchParams.set('date_mode',mode);}
    if(url.href!==location.href) location.assign(url.href);
  }
  document.addEventListener('DOMContentLoaded',()=>{
    const cfg={
      'manager-purchase-requests.html':['filterButton','filterMenu','PR creation date.'],
      'manager-purchase-orders.html':['poFilterButton','poFilterMenu','PO order date (creation date if missing).'],
      'manager-reports.html':['filterButton','filterPopup','PR creation and PO order dates. Registered suppliers remain overall.'],
      'manager-audit-trail.html':['auditFilterButton','auditFilterMenu','Activity date. Today / This week can further narrow results. Summary tiles remain overall.']
    }[page];
    const dashboard=page==='manager-dashboard.html', reports=page==='manager-reports.html';
    if(!dashboard&&!cfg)return;
    const css=node('style');css.textContent=`
      .uni-period-toolbar{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:12px 0 18px;color:#fff;font-size:13px}
      .uni-period-holder{position:relative;display:inline-flex}
      .uni-period-trigger{display:inline-flex;align-items:center;gap:9px;min-height:44px;padding:10px 22px;background:#fff;color:#161616;border:1px solid #ddd;border-radius:12px;font:inherit;font-size:15px;cursor:pointer;box-shadow:0 2px 5px #0002}
      .uni-period-menu{position:absolute;top:calc(100% + 8px);left:0;z-index:1000;background:#fff;color:#171717;border:1px solid #ddd;border-radius:12px;box-shadow:0 12px 24px #0003;padding:16px}
      .uni-period-menu[hidden]{display:none!important}
      .uni-period-host{box-sizing:border-box;width:min(320px,calc(100vw - 32px))!important;max-height:min(72vh,620px);overflow-y:auto;overscroll-behavior:contain}
      .uni-period-fields{color:#222;background:#fff;display:flex;flex-direction:column;gap:12px;box-sizing:border-box;width:100%;text-align:left;font-size:13px;line-height:1.4}
      .uni-period-fields.uni-period-divided{margin-top:12px;padding-top:14px;border-top:1px solid #e5e5e5}
      .uni-period-fields strong{font-size:13px;color:#222}
      .uni-period-fields label{display:flex;flex-direction:column;gap:6px;margin:0;font-size:13px;font-weight:500;color:#222;min-width:0}
      .uni-period-fields select,.uni-period-fields input{box-sizing:border-box;width:100%;min-width:0;min-height:38px;padding:8px 10px;background:#fff;color:#222;border:1px solid #ccc;border-radius:6px;font:inherit}
      .uni-period-actions{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
      .uni-period-actions button{min-height:36px;border-radius:7px;border:1px solid #bbb;padding:7px 12px;background:#fff;color:#222;font:inherit;cursor:pointer}
      .uni-period-actions .uni-period-apply{background:#111;color:#fff;border-color:#111}
      .uni-period-fields small{font-size:11px;line-height:1.5;color:#666;display:block}
      .uni-period-error{color:#b91c1c!important}
      .uni-period-active-dot{display:inline-block;width:7px;height:7px;background:#b91c1c;border-radius:50%;flex:none;margin-left:5px}
      .uni-period-fields [hidden],.uni-period-legacy-hidden{display:none!important}
      @media print{.uni-period-toolbar,.uni-period-fields{display:none!important}}
    `;document.head.append(css);
    let trigger, menu, holder;
    if(dashboard){
      const anchor=document.querySelector('.manager-kpis');if(!anchor)return;
      const toolbar=node('div',undefined,'uni-period-toolbar');
      holder=node('div',undefined,'uni-period-holder');
      trigger=node('button','Filter','uni-period-trigger');trigger.type='button';
      const glyph=node('span','', 'uni-period-icon');glyph.setAttribute('aria-hidden','true');
      const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('width','18');svg.setAttribute('height','18');svg.setAttribute('fill','none');svg.setAttribute('stroke','currentColor');svg.setAttribute('stroke-width','1.6');const path=document.createElementNS(svg.namespaceURI,'path');path.setAttribute('d','M3 4h18l-7 8v6l-4 2v-8z');svg.append(path);glyph.append(svg);trigger.prepend(glyph);
      menu=node('div',undefined,'uni-period-menu');menu.id='uniPeriodMenu';menu.hidden=true;trigger.setAttribute('aria-expanded','false');trigger.setAttribute('aria-controls',menu.id);
      const toggle=on=>{menu.hidden=!on;trigger.setAttribute('aria-expanded',String(on));};
      trigger.addEventListener('click',()=>toggle(menu.hidden));document.addEventListener('click',e=>{if(!holder.contains(e.target))toggle(false);});
      document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!menu.hidden){toggle(false);trigger.focus();}});
      holder.append(trigger,menu);toolbar.append(holder,node('span',active?description():'Default period'));anchor.before(toolbar);
    }else{
      trigger=document.getElementById(cfg[0]);menu=document.getElementById(cfg[1]);if(!trigger||!menu)return;
    }
    menu.classList.add('uni-period-host');
    if(active){const dot=node('span',undefined,'uni-period-active-dot');dot.setAttribute('aria-hidden','true');trigger.append(dot);trigger.title='Date filter: '+description();trigger.setAttribute('aria-label','Filter; selected dates '+description());}
    const fields=node('div',undefined,'uni-period-fields'+(dashboard?'':' uni-period-divided'));
    fields.append(node('strong','Date / Month'));
    const field=(label,el)=>{const l=node('label');l.append(node('span',label),el);fields.append(l);return l;};
    const mode=node('select');
    for(const [v,t] of [['all','Default period'],['date','Specific date'],['month','Month and year'],['range','Date range']]){const o=node('option',t);o.value=v;mode.append(o);}
    mode.value=active?(['date','month','range'].includes(params.get('date_mode'))?params.get('date_mode'):'range'):'all';field('Filter by',mode);
    const a=node('input');a.type='date';a.min='2000-01-01';a.max='2100-12-31';a.value=from;const af=field('From / Date',a);
    const b=node('input');b.type='date';b.min=a.min;b.max=a.max;b.value=to;const bf=field('To (inclusive)',b);
    const m=node('input');m.type='month';m.min='2000-01';m.max='2100-12';m.value=from.slice(0,7);const mf=field('Month and year',m);
    const message=node('small');message.setAttribute('aria-live','polite');fields.append(message);
    const actions=node('div',undefined,'uni-period-actions');
    const reset=node('button',dashboard?'Reset':'Reset dates');reset.type='button';
    const apply=node('button',dashboard?'Apply':'Apply dates','uni-period-apply');apply.type='button';actions.append(reset,apply);fields.append(actions);
    // Existing Report year/quarter controls remain usable when no custom dates are applied.
    // The legacy form must not contain another form.
    const legacy = reports?Array.from(menu.children):[];
    function visibility(){af.hidden=!['date','range'].includes(mode.value);bf.hidden=mode.value!=='range';mf.hidden=mode.value!=='month';
      if(reports)legacy.forEach(el=>el.classList.toggle('uni-period-legacy-hidden',active||mode.value!=='all'));
    }
    const basis=dashboard?'PR creation, PO order date and earliest eligible invoice creation. Registered suppliers remain overall.':cfg[2];
    function normalMessage(){message.classList.remove('uni-period-error');message.textContent=(active?'Showing: '+description()+'. ':'Default period. ')+basis+(singleYear?' Dates must be within one calendar year.':'');}
    function error(t){message.classList.add('uni-period-error');message.textContent=t;}
    function applyDates(){let x='',y='';
      if(mode.value==='date')x=y=a.value;
      else if(mode.value==='range'){x=a.value;y=b.value;}
      else if(mode.value==='month'){const [yr,mo]=m.value.split('-').map(Number);if(!yr||!mo){error('Choose a month and year.');return;}x=m.value+'-01';y=m.value+'-'+String(new Date(Date.UTC(yr,mo,0)).getUTCDate()).padStart(2,'0');}
      if(mode.value!=='all'&&(!x||!y||x>y||x<'2000-01-01'||y>'2100-12-31')){error('Choose valid dates in chronological order (2000–2100).');return;}
      if(singleYear&&x&&x.slice(0,4)!==y.slice(0,4)){error('Choose a range within a single calendar year for this chart.');return;}
      navigate(x,y,mode.value);
    }
    mode.addEventListener('change',()=>{visibility();normalMessage();});
    apply.addEventListener('click',applyDates);
    reset.addEventListener('click',()=>{if(active)navigate('','','all');else{mode.value='all';a.value=b.value=m.value='';visibility();normalMessage();}});
    fields.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('input')){e.preventDefault();applyDates();}});
    if(reports)menu.addEventListener('submit',e=>{if(active||mode.value!=='all'){e.preventDefault();e.stopImmediatePropagation();applyDates();}},true);
    menu.append(fields);visibility();normalMessage();
    if(active&&dashboard){const k=document.getElementById('requestsThisMonth')?.closest('.manager-kpi');if(k){const h=k.querySelector('.kpi-title'),s=k.querySelector('small');if(h)h.textContent='Requests in Period';if(s)s.textContent='Created in selected dates';}}
  });
})();
