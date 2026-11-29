(() => {
  'use strict';
  const endpoint = '../database/get-supplier-recommendations.php';
  const el = (tag, cls, value) => { const n = document.createElement(tag); if (cls) n.className = cls; if (value !== undefined) n.textContent = value; return n; };
  const money = new Intl.NumberFormat('en-PH', {style:'currency',currency:'PHP'});
  const date = value => { const s = String(value || ''); if (!/^\d{4}-\d{2}-\d{2}$/.test(s)) return 'Not recorded'; const d = new Date(s+'T00:00:00Z'); return Number.isNaN(d.getTime())?'Not recorded':d.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric',timeZone:'UTC'}); };
  const fullFit = s => s.coverage==='full' && s.deadline_fit==='fits';
  function status(s) {
    if (fullFit(s)) return ['Estimated deadline fit','fit'];
    if (s.coverage==='variant_review') return ['Variant confirmation needed','review'];
    if (s.coverage==='partial') return ['Partial catalog match','review'];
    if (s.deadline_fit==='late') return ['Estimated delivery after deadline','late'];
    return ['Deadline fit unverified','review'];
  }
  function render(out, data) {
    out.replaceChildren();
    const suppliers = Array.isArray(data.suppliers)?data.suppliers:[];
    out.append(el('p','upr-sr-note',`Required by: ${date(data.required_date)} | Assumed order date: ${date(data.start_date)}`));
    if (Number.isInteger(data.days_available)) out.append(el('p','upr-sr-note',data.days_available<0?'Deadline already passed before the assumed order date.':`${data.days_available} calendar day(s) available from the assumed order date.`));
    if (!suppliers.some(fullFit)) out.append(el('p','upr-sr-alert','No supplier has a complete exact catalog match with a recorded lead time that fits this deadline. Review alternatives or verify the delivery date with suppliers.'));
    const list=el('div','upr-sr-compact-list');
    for (const s of suppliers) {
      const row=el('details','upr-sr-result upr-sr-compact');
      const summary=el('summary','upr-sr-summary');
      const [label,kind]=status(s);
      const name=el('div','upr-sr-name');
      name.append(el('strong','',String(s.name||'Supplier')),el('span','upr-sr-tag upr-sr-'+kind,label));
      const eta=el('div','upr-sr-eta');
      eta.append(el('strong','',s.lead_time_days===null?'Lead time unknown':`${s.lead_time_days} days`),el('small','',`Arrival: ${date(s.estimated_arrival)}`));
      summary.append(name,eta,el('span','upr-sr-expand','⌄'));row.append(summary);
      const detail=el('div','upr-sr-lines');
      detail.append(el('p','upr-sr-note',`${s.exact_count}/${s.line_count} exact item matches${s.variant_count?` · ${s.variant_count} variant(s) require confirmation`:''}`),el('p','upr-sr-note',`Catalog subtotal: ${s.catalog_subtotal===null?'Not confirmed':money.format(s.catalog_subtotal)} (excludes taxes and other charges)`));
      const ul=el('ul','');for(const i of s.items||[]){const label=i.match==='exact'?'Exact match':i.match==='alias'?`Variant: ${i.catalog_name} (confirm first)`:i.issue||'No match';ul.append(el('li','',`${i.name} — ${i.qty} ${i.unit}: ${label}${i.unit_price!==null?` · ${money.format(i.unit_price)} / unit`:''}`));}detail.append(ul);row.append(detail);list.append(row);
    }
    out.append(list);
    if (!suppliers.length) out.append(el('p','upr-sr-note','No matching active supplier catalog entries were found.'));
    if(data.unmatched_suppliers>0) out.append(el('p','upr-sr-note',`${data.unmatched_suppliers} active supplier(s) with no matching catalog items omitted.`));
  }
  function mount(host, getRequest, onData) {
    const panel=el('section','upr-sr-panel');panel.setAttribute('aria-label','Supplier recommendations');
    const heading=el('div','upr-sr-head');const button=el('button','upr-sr-button','Check suppliers');button.type='button';
    heading.append(el('h3','','Supplier Recommendations'),button);
    const out=el('div','upr-sr-output');out.setAttribute('aria-live','polite');
    panel.append(heading,el('p','upr-sr-note','Advisory only: based on active catalog items and recorded supplier lead times (calendar days). Stock and delivery are not confirmed. RFQ, Finance and Manager approval can delay ordering.'),out);host.append(panel);
    let version=0;
    function reset(){version++;button.disabled=false;button.textContent='Check suppliers';out.replaceChildren(el('p','upr-sr-note','Check supplier matches for the current request and date.'));}
    reset();
    button.addEventListener('click',async()=>{const id=++version;button.disabled=true;button.textContent='Checking…';out.replaceChildren(el('p','upr-sr-note','Loading current supplier catalog…'));
      try {const req=getRequest();const response=await fetch(req.url,{...req.options,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json',...(req.options?.headers||{})}});const data=await response.json();if(id!==version||!panel.isConnected)return;if(!response.ok||!data.success)throw new Error(data.message||'Unable to check suppliers.');render(out,data);if(onData)onData(data);}
      catch(error){if(id===version&&panel.isConnected)out.replaceChildren(el('p','upr-sr-alert',error.message||'Unable to check suppliers.'));}
      finally{if(id===version){button.disabled=false;button.textContent='Refresh recommendations';}}
    });return {reset, load:()=>button.click()};
  }
  window.UniProcurSupplierRecommendations={mountMaterial(host,req){const raw=String(req.expected_receive_date||'').trim();const deadline=/^\d{4}-\d{2}-\d{2}$/.test(raw)&&raw!=='0000-00-00'?raw:String(req.pr_required_date||'');return mount(host,()=>({url:endpoint,options:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({required_date:deadline,items:(req.items||[]).map(i=>({item_name:i.item_name,unit:i.unit,qty:i.quantity}))})}}));}};
  document.addEventListener('DOMContentLoaded',()=>{
    const section=document.querySelector('.card-suppliers');const pr=new URLSearchParams(location.search).get('pr_number');if(!section||!pr)return;
    const grid=section.querySelector('.suppliers-grid');const host=el('div','upr-sr-rfq-host');if(grid)grid.before(host);else section.append(host);
    const quoteDate=document.getElementById('submissionDate');
    const cards=Array.from(section.querySelectorAll('.supplier-selection-card'));
    const key=value=>String(value||'').toLowerCase().replace(/[^a-z0-9]+/g,'');
    function applyProfiles(profiles) {
      for(const card of cards){
        const name=key(card.querySelector('.supplier-card-body h3')?.textContent);
        const matches=profiles.filter(p=>key(p.name)===name);
        const p=matches.length===1?matches[0]:null;
        const m=card.querySelectorAll('.metrics-row .metric strong');
        if(m[0])m[0].textContent=p&&p.rating!==null?`★ ${Number(p.rating).toFixed(1)}`:'Not recorded';
        if(m[1])m[1].textContent=p&&p.lead_time_days!==null?`${p.lead_time_days} days`:'Not recorded';
        if(m[2])m[2].textContent=p&&p.payment_terms?String(p.payment_terms):'Not recorded';
      }
    }
    applyProfiles([]);
    const mounted=mount(host,()=>{const params=new URLSearchParams({pr_number:pr});if(quoteDate?.value)params.set('quotation_date',quoteDate.value);return {url:`${endpoint}?${params}`,options:{method:'GET'}};},data=>applyProfiles(Array.isArray(data.supplier_profiles)?data.supplier_profiles:[]));
    mounted.load();
    if(quoteDate)quoteDate.addEventListener('change',()=>{mounted.reset();mounted.load();});
  });
})();