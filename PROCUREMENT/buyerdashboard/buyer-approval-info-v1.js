(() => {
  'use strict';
  const clean = value => String(value ?? '').trim();
  function recordedDate(value) {
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::\d{2})?$/.exec(clean(value));
    if (!m || +m[1] === 0 || +m[2] < 1 || +m[2] > 12 || +m[3] < 1 || +m[3] > 31 || +m[4] > 23 || +m[5] > 59) return '';
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    const h = +m[4];
    return `${months[+m[2]-1]} ${+m[3]}, ${m[1]} at ${h%12 || 12}:${m[5]} ${h>=12?'PM':'AM'}`;
  }
  function decisionText(data) {
    const status = clean(data.status).toLowerCase();
    const expected = ['approved','issued','partial','received','closed'].includes(status) ? 'approved' : status === 'rejected' ? 'rejected' : null;
    if (!expected) return [];
    const d = data.decision && data.decision.type === expected ? data.decision : null;
    const label = expected === 'approved' ? 'Approved' : 'Rejected';
    const name = clean(d?.manager_name);
    const date = recordedDate(d?.decided_at);
    const remarks = clean(d?.remarks);
    return [name ? `${label} by ${name}` : `${label} · Approver not recorded`, date || 'Decision time not recorded', ...(remarks ? [`${expected === 'rejected' ? 'Rejection reason' : 'Remarks'}: ${remarks}`] : [])];
  }
  function init() {
    // PR uses its existing authenticated PR response and timeline. PO uses the existing approval API.
    const steps = document.getElementById('trackingSteps');
    const number = clean(new URLSearchParams(location.search).get('po_number'));
    if (!steps || !/^PO-[A-Za-z0-9-]{1,26}$/.test(number) || document.getElementById('uni-po-decision-detail')) return;
    const note = document.createElement('p');
    note.id = 'uni-po-decision-detail';
    note.className = 'uni-po-decision-detail';
    note.setAttribute('aria-live','polite');
    note.hidden = true;
    steps.after(note);
    let busy = false;
    async function load() {
      if (busy) return;
      busy = true;
      try {
        const response = await fetch('../database/get-buyer-approval-info.php?type=po&number='+encodeURIComponent(number), {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
        const data = await response.json();
        if (!response.ok || !data.success || data.number !== number) throw new Error('Approval details unavailable');
        const lines = decisionText(data);
        note.textContent = lines.join(' · ');
        note.hidden = !lines.length;
      } catch (error) {
        note.textContent = 'Approval details unavailable. Refresh the page to retry.';
        note.hidden = false;
        console.warn('Buyer PO approval:', error);
      } finally { busy = false; }
    }
    load();
    setInterval(()=>{if(!document.hidden) load();},20000);
    document.addEventListener('visibilitychange',()=>{if(!document.hidden) load();});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init); else init();
})();
