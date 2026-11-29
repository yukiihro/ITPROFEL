(() => {
  'use strict';
  const clean = value => String(value ?? '').trim();
  function formatRecorded(value) {
    // Preserve the stored local wall-clock timestamp; no implicit timezone conversion.
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::\d{2})?$/.exec(clean(value));
    if (!m || +m[1] === 0 || +m[2] < 1 || +m[2] > 12 || +m[3] < 1 || +m[3] > 31 || +m[4] > 23 || +m[5] > 59) return 'Not recorded';
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    const h = Number(m[4]);
    return `${months[+m[2]-1]} ${+m[3]}, ${m[1]} · ${h%12 || 12}:${m[5]} ${h>=12?'PM':'AM'}`;
  }
  function decisionState(data) {
    const status = clean(data.status).toLowerCase();
    const expected = ['approved','issued','partial','received','closed'].includes(status) ? 'approved' : status==='rejected'?'rejected':null;
    const d = data.decision && data.decision.type === expected ? data.decision : null;
    return {status:expected==='approved'?'Approved':expected==='rejected'?'Rejected':status==='draft'?'Not submitted': ['submitted','pending','pending_approval'].includes(status)?'Pending Manager approval': 'Decision not recorded',
      label:expected==='approved'?'Approved by':expected==='rejected'?'Rejected by':'Decision by',
      person:d?clean(d.manager_name)||'Not recorded':expected?'Not recorded':'Not yet decided',
      date:d?formatRecorded(d.decided_at):expected?'Not recorded':'Not yet decided',
      remarks:d?clean(d.remarks)||'Not recorded':expected?'Not recorded':'Not yet decided'};
  }
  function element(tag, cls, text) {
    const node=document.createElement(tag); if(cls) node.className=cls; if(text!==undefined) node.textContent=text; return node;
  }
  function init() {
    const params=new URLSearchParams(location.search);
    const timeline=document.getElementById('approvalTimeline');
    const poDetails=document.querySelector('#poSheet .po-details');
    const type=timeline?'pr':poDetails?'po':null;
    if(!type || document.getElementById('uni-buyer-approval-info')) return;
    const number=clean(params.get(type==='pr'?'pr':'po_number'));
    if(!new RegExp('^'+type.toUpperCase()+'-[A-Za-z0-9-]{1,26}$').test(number)) return;
    const section=element('section','uni-buyer-approval-info'); section.id='uni-buyer-approval-info';
    section.setAttribute('aria-labelledby','uni-buyer-approval-heading');
    const header=element('div','uni-approval-heading');
    const title=element('h2','','Approval Information'); title.id='uni-buyer-approval-heading';
    const refresh=element('button','uni-approval-refresh','Refresh'); refresh.type='button';
    header.append(title,refresh); section.append(header);
    const message=element('div','uni-approval-message','Loading approval information…'); message.setAttribute('role','status'); section.append(message);
    const fields=element('dl','uni-approval-fields'); fields.hidden=true; section.append(fields);
    if(type==='pr') timeline.before(section); else poDetails.after(section);
    let busy=false;
    function render(data) {
      const state=decisionState(data);
      const list=[['Status',state.status],[state.label,state.person],['Decision date and time',state.date],[state.status==='Rejected'?'Rejection reason':'Remarks',state.remarks]];
      fields.replaceChildren();
      for(const [label,value] of list){
        const row=element('div','uni-approval-row');
        row.append(element('dt','',label),element('dd','',value)); fields.append(row);
      }
      if(type==='po' && data.decision && !clean(data.decision.remarks)) {
        fields.append(element('p','uni-approval-note','PO decision remarks are not recorded by the current approval workflow.'));
      }
      fields.hidden=false; message.hidden=true;
    }
    async function load() {
      if(busy)return; busy=true; refresh.disabled=true;
      try {
        const url='../database/get-buyer-approval-info.php?type='+encodeURIComponent(type)+'&number='+encodeURIComponent(number);
        const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
        const data=await response.json();
        if(!response.ok || !data.success || data.number!==number) throw new Error('Approval details unavailable.');
        render(data);
      } catch(error){
        fields.hidden=true; message.hidden=false; message.textContent='Unable to load approval details. Check your Buyer session and refresh.';
        console.warn('Buyer approval info:',error);
      } finally{busy=false;refresh.disabled=false;}
    }
    refresh.addEventListener('click',load); load();
    // Refresh only while the page is visible. No changes to the original tracking timer.
    if(type==='po') setInterval(()=>{if(!document.hidden)load();},20000);
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
