/* Prexies Galleries: Photos panel on the gallery edit screen. */
/* global plupload */
(function () {
  const root = document.querySelector('[data-pxg]');
  const cfgEl = document.getElementById('pxg-config');
  if (!root || !cfgEl || typeof plupload === 'undefined') return;
  const cfg = JSON.parse(cfgEl.textContent);
  const $ = (s, c = root) => c.querySelector(s);

  const grid = $('[data-grid]');
  const state = { photos: cfg.photos, coverId: cfg.coverId, onlyUntagged: false };

  /* ---------- grid ---------- */
  function card(p) {
    const li = document.createElement('li');
    li.className = 'pxg-card' + (p.hidden ? ' is-hidden' : '') + (p.id === state.coverId ? ' is-cover' : '');
    li.dataset.id = p.id;
    li.innerHTML = `
      <div class="pxg-card__img">${p.thumb ? `<img src="${p.thumb}" alt="" loading="lazy">` : ''}
        ${p.id === state.coverId ? '<span class="pxg-badge">Cover</span>' : ''}
        ${p.hidden ? '<span class="pxg-badge pxg-badge--muted">Hidden</span>' : ''}</div>
      <div class="pxg-card__name" title="${esc(p.file)}">${esc(p.file)}</div>
      <label class="pxg-card__field"><span>Jersey #</span>
        <input type="text" inputmode="numeric" value="${p.jerseys.join(', ')}" placeholder="e.g. 13, 7" data-jerseys></label>
      <label class="pxg-card__field"><span>Type</span>
        <select data-type><option value="">—</option>${cfg.types.map((t) => `<option ${p.types[0] === t ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
      <div class="pxg-card__actions">
        <button type="button" class="button-link" data-do="cover" ${p.id === state.coverId ? 'disabled' : ''}>Make cover</button>
        <button type="button" class="button-link" data-do="${p.hidden ? 'show' : 'hide'}">${p.hidden ? 'Show' : 'Hide'}</button>
        <button type="button" class="button-link pxg-danger" data-do="delete">Delete</button>
      </div>`;
    return li;
  }
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  function render() {
    const list = state.onlyUntagged ? state.photos.filter((p) => !p.jerseys.length) : state.photos;
    grid.replaceChildren(...list.map(card));
    const untagged = state.photos.filter((p) => !p.jerseys.length).length;
    $('[data-count]').textContent = `${state.photos.length} photo${state.photos.length === 1 ? '' : 's'}` + (untagged ? ` · ${untagged} without a jersey number` : '');
  }

  function upsert(p) {
    const i = state.photos.findIndex((x) => x.id === p.id);
    if (i >= 0) state.photos[i] = p; else state.photos.push(p);
  }

  async function post(data) {
    const body = new FormData();
    Object.entries({ _ajax_nonce: cfg.nonce, ...data }).forEach(([k, v]) => body.append(k, v));
    const res = await fetch(cfg.ajax, { method: 'POST', body, credentials: 'same-origin' });
    const json = await res.json().catch(() => ({ success: false, data: { message: res.statusText } }));
    if (!json.success) throw new Error(json.data?.message || 'Request failed');
    return json.data;
  }

  grid.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-do]');
    if (!btn) return;
    const li = btn.closest('.pxg-card');
    const id = +li.dataset.id;
    const action = btn.dataset.do;
    if (action === 'delete' && !window.confirm('Delete this photo permanently? This removes the file and can\'t be undone.')) return;
    btn.disabled = true;
    try {
      const data = await post({ action: 'prexies_photo', do: action, id });
      if (data.deleted) state.photos = state.photos.filter((p) => p.id !== id);
      else { upsert(data); state.coverId = data.coverId; }
      render();
    } catch (err) { window.alert(err.message); btn.disabled = false; }
  });

  // Save jersey numbers / type when a field changes.
  grid.addEventListener('change', async (e) => {
    const li = e.target.closest('.pxg-card');
    if (!li || !e.target.matches('[data-jerseys], [data-type]')) return;
    li.classList.add('is-saving');
    try {
      const data = await post({
        action: 'prexies_photo', do: 'tags', id: li.dataset.id,
        jerseys: $('[data-jerseys]', li).value, type: $('[data-type]', li).value,
      });
      upsert(data);
      li.classList.remove('is-saving');
      li.classList.add('is-saved');
      setTimeout(() => li.classList.remove('is-saved'), 900);
      $('[data-jerseys]', li).value = data.jerseys.join(', ');
      if (state.onlyUntagged && data.jerseys.length) render();
      else $('[data-count]').textContent = `${state.photos.length} photos` + (state.photos.some((p) => !p.jerseys.length) ? ` · ${state.photos.filter((p) => !p.jerseys.length).length} without a jersey number` : '');
    } catch (err) { li.classList.remove('is-saving'); window.alert(err.message); }
  });

  $('[data-untagged]').addEventListener('change', (e) => { state.onlyUntagged = e.target.checked; render(); });

  /* ---------- uploader (chunked) ---------- */
  const progress = $('[data-progress]');
  const bar = $('[data-bar]');
  const text = $('[data-progress-text]');
  const errors = $('[data-errors]');
  const tally = { done: 0, dupes: 0, failed: 0 };

  const uploader = new plupload.Uploader({
    runtimes: 'html5',
    browse_button: $('[data-browse]'),
    drop_element: $('[data-drop]'),
    container: root,
    url: cfg.ajax,
    chunk_size: cfg.chunk,
    max_retries: 3,
    multi_selection: true,
    filters: { mime_types: [{ title: 'JPEG photos', extensions: 'jpg,jpeg' }], prevent_duplicates: true },
    multipart_params: { action: 'prexies_upload', _ajax_nonce: cfg.nonce, gallery_id: cfg.galleryId },
  });
  uploader.init();

  // Folder picker: add every JPEG in the chosen folder.
  const folderInput = $('[data-folder-input]');
  $('[data-folder]').addEventListener('click', () => folderInput.click());
  folderInput.addEventListener('change', () => {
    const files = [...folderInput.files].filter((f) => /\.jpe?g$/i.test(f.name));
    files.sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }));
    uploader.addFile(files);
    folderInput.value = '';
  });

  const drop = $('[data-drop]');
  ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, () => drop.classList.add('is-over')));
  ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, () => drop.classList.remove('is-over')));

  uploader.bind('FilesAdded', (up, files) => {
    // keep Lightroom's export order
    up.files.sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }));
    progress.hidden = false;
    window.onbeforeunload = () => 'Photos are still uploading.';
    up.start();
  });

  uploader.bind('UploadProgress', (up) => {
    const total = up.files.length;
    const finished = tally.done + tally.dupes + tally.failed;
    bar.style.width = `${up.total.percent}%`;
    text.textContent = `Uploading ${Math.min(finished + 1, total)} of ${total} · ${Math.round(up.total.bytesPerSec / 1048576 * 10) / 10} MB/s`;
  });

  uploader.bind('FileUploaded', (up, file, info) => {
    const r = parse(info.response);
    if (r && r.success && r.data && r.data.id) {
      if (r.data.duplicate) tally.dupes++; else tally.done++;
      if (!state.photos.some((p) => p.id === r.data.id)) state.photos.push(r.data);
      if (!state.coverId) state.coverId = r.data.id;
      render();
    } else {
      tally.failed++;
      addError(file.name, (r && r.data && r.data.message) || 'Upload failed');
    }
  });

  uploader.bind('Error', (up, err) => {
    tally.failed++;
    const r = parse(err.response);
    addError(err.file ? err.file.name : 'Upload', (r && r.data && r.data.message) || err.message);
  });

  uploader.bind('UploadComplete', () => {
    window.onbeforeunload = null;
    bar.style.width = '100%';
    text.textContent = `Done: ${tally.done} uploaded` + (tally.dupes ? `, ${tally.dupes} already in this gallery` : '') + (tally.failed ? `, ${tally.failed} failed (see below)` : '') + '.';
    tally.done = tally.dupes = tally.failed = 0;
    uploader.splice();
  });

  function addError(name, msg) {
    const li = document.createElement('li');
    li.textContent = `${name}: ${msg}`;
    errors.append(li);
  }
  function parse(s) { try { return JSON.parse(s); } catch { return null; } }

  render();
})();
