(() => {
  'use strict';
  const endpoint = '../database/buyer-pr-attachments.php';
  function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function fileSize(value) {
    const bytes = Number(value);
    if (!Number.isFinite(bytes) || bytes < 0) return 'Size unavailable';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
  }
  function render(attachments) {
    const list = document.getElementById('buyer-pr-attachments-list');
    if (!list) return;
    const files = Array.isArray(attachments) ? attachments.filter(file => file && Number.isSafeInteger(Number(file.id)) && Number(file.id) > 0) : [];
    list.classList.add('upr-pr-attachment-list');
    const heading = list.closest('section')?.querySelector('h2');
    if (heading) {
      let count = heading.querySelector('.upr-pr-attachment-count');
      if (!count) { count = element('span', 'upr-pr-attachment-count'); heading.append(count); }
      count.textContent = ` (${files.length})`;
    }
    list.replaceChildren();
    if (!files.length) {
      list.append(element('p', 'upr-pr-attachment-empty', 'No attachments were added to this request.'));
      return;
    }
    for (const file of files) {
      const name = String(file.name || 'Attachment');
      const ext = (name.match(/\.([a-z0-9]+)$/i)?.[1] || '').toLowerCase();
      const mime = String(file.mime_type || '').toLowerCase().split(';')[0].trim();
      const isImage = (ext === 'png' && mime === 'image/png') || (['jpg','jpeg'].includes(ext) && mime === 'image/jpeg');
      const isPdf = ext === 'pdf' && mime === 'application/pdf';
      const url = `${endpoint}?id=${encodeURIComponent(Number(file.id))}`;
      const row = element('article', 'upr-pr-attachment-row');
      const visual = element('div', 'upr-pr-attachment-visual');
      const info = element('div', 'upr-pr-attachment-info');
      info.append(element('strong', '', name), element('small', '', `${ext ? ext.toUpperCase() : 'FILE'} · ${fileSize(file.file_size)}`));
      if (isImage) {
        const open = element('a', 'upr-pr-attachment-thumb');
        open.href = url; open.target = '_blank'; open.rel = 'noopener noreferrer';
        open.setAttribute('aria-label', `Open full image: ${name}`);
        const img = element('img'); img.alt = `Uploaded attachment: ${name}`;
        img.loading = 'lazy'; img.decoding = 'async';
        img.addEventListener('error', () => {
          visual.replaceChildren(element('span', 'upr-pr-attachment-icon', 'IMAGE'));
          info.append(element('small', 'upr-pr-attachment-warning', 'Preview unavailable. The file may be missing or access may have expired.'));
        }, { once: true });
        open.append(img); visual.append(open); img.src = url;
      } else {
        visual.append(element('span', 'upr-pr-attachment-icon', ext ? ext.toUpperCase().slice(0, 5) : 'FILE'));
      }
      const actions = element('div', 'upr-pr-attachment-actions');
      if (isImage || isPdf) {
        const view = element('a', 'upr-pr-attachment-button', isImage ? 'View image' : 'View PDF');
        view.href = url; view.target = '_blank'; view.rel = 'noopener noreferrer';
        view.setAttribute('aria-label', `View ${name}`); actions.append(view);
      }
      const download = element('a', 'upr-pr-attachment-button', 'Download');
      download.href = `${url}&download=1`; download.download = name; download.setAttribute('aria-label', `Download ${name}`);
      actions.append(download);
      row.append(visual, info, actions); list.append(row);
    }
  }
  document.addEventListener('DOMContentLoaded', async () => {
    const purpose = document.getElementById('prPurpose')?.closest('.purpose-panel');
    const pr = new URLSearchParams(location.search).get('pr');
    if (!purpose || !pr) return;
    const section = element('section', 'upr-pr-attachment-section');
    section.style.marginTop = '16px';
    section.append(element('h2', '', 'Uploaded Attachments'));
    const list = element('div', 'upr-pr-attachment-list');
    list.id = 'buyer-pr-attachments-list';
    list.setAttribute('aria-live', 'polite');
    list.append(element('p', 'upr-pr-attachment-empty', 'Loading attachments...'));
    section.append(list);
    purpose.insertAdjacentElement('afterend', section);
    try {
      const response = await fetch(`${endpoint}?pr_number=${encodeURIComponent(pr)}`, {credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
      const data = await response.json();
      if (!response.ok || !data.success || !Array.isArray(data.attachments)) throw new Error(data.message || 'Unable to load attachments.');
      render(data.attachments);
    } catch (error) {
      list.replaceChildren(element('p', 'upr-pr-attachment-empty', error.message || 'Unable to load attachments.'));
    }
  });
})();