/* Prexies Galleries: Photos panel on the gallery edit screen. */
/* global plupload */
(function () {
  const root = document.querySelector('[data-pxg]');
  const cfgEl = document.getElementById('pxg-config');
  if (!root || !cfgEl || typeof plupload === 'undefined') return;
  const cfg = JSON.parse(cfgEl.textContent);
  const $ = (s, c = root) => c.querySelector(s);

  const grid = $('[data-grid]');
  const state = { photos: cfg.photos, coverId: cfg.coverId, onlyUntagged: false, selected: new Set(), last: null };

  /* ---------- cover: keep the editor's "Cover photo" box in step ----------
     "Make cover" saves straight away, but the "Cover photo" box still holds the old image in a hidden
     field (_thumbnail_id), and Update would write it back. So every cover change here also updates that
     box (through WordPress's own featured-image code, which redraws it), and picking a cover in that
     box moves the badge here. The block-editor branch covers the post type ever gaining an editor. */
  const blockEditor = () => {
    const ed = window.wp && wp.data && wp.data.select && wp.data.select('core/editor');
    return ed && typeof ed.getEditedPostAttribute === 'function' ? ed : null;
  };
  const thumbField = () => document.getElementById('_thumbnail_id');
  function setCover(id) {
    if (id === undefined || id === null) return;
    state.coverId = id;
    const ed = blockEditor();
    if (ed && (ed.getEditedPostAttribute('featured_media') || 0) !== id) {
      wp.data.dispatch('core/editor').editPost({ featured_media: id });
    }
    const field = thumbField();
    if (field && +field.value !== (id || -1)) {
      field.value = id || -1; // enough on its own for Update to keep the new cover
      if (id && window.wp && wp.media && wp.media.featuredImage) wp.media.featuredImage.set(id); // redraws the box
    }
  }

  /* ---------- grid ---------- */
  function card(p) {
    const li = document.createElement('li');
    const sel = state.selected.has(p.id);
    li.className = 'pxg-card' + (p.hidden ? ' is-hidden' : '') + (p.id === state.coverId ? ' is-cover' : '') + (sel ? ' is-selected' : '');
    li.dataset.id = p.id;
    li.innerHTML = `
      <div class="pxg-card__img" data-pick>${p.thumb ? `<img src="${p.thumb}" alt="" loading="lazy">` : ''}
        <label class="pxg-card__check"><input type="checkbox" data-select ${sel ? 'checked' : ''} aria-label="Select ${esc(p.file)}"></label>
        ${p.id === state.coverId ? '<span class="pxg-badge">Cover</span>' : ''}
        ${p.hidden ? '<span class="pxg-badge pxg-badge--muted">Hidden</span>' : ''}
        ${p.hero ? '<span class="pxg-badge pxg-badge--hero" title="In the home page hero">Homepage</span>' : ''}
        ${cfg.downloads && cfg.downloads[p.id] ? `<span class="pxg-badge pxg-badge--dl" title="Downloads and crops">↓ ${cfg.downloads[p.id]}</span>` : ''}</div>
      <div class="pxg-card__name" title="${esc(p.file)}">${esc(p.file)}</div>
      ${p.suggest && p.suggest.length ? `<div class="pxg-suggest"><span title="Suggested by Claude">AI: ${p.suggest.map((n) => '#' + n).join(' ')}</span><button type="button" class="button-link" data-ai="accept">Accept</button><button type="button" class="button-link" data-ai="dismiss" aria-label="Dismiss suggestion">&times;</button></div>` : (p.ai === 'queued' ? '<div class="pxg-suggest pxg-suggest--muted">Reading numbers…</div>' : '')}
      <label class="pxg-card__field"><span>Jersey #</span>
        <input type="text" inputmode="numeric" value="${p.jerseys.join(', ')}" placeholder="e.g. 13, 7" data-jerseys></label>
      <label class="pxg-card__field"><span>Type</span>
        <select data-type><option value="">—</option>${cfg.types.map((t) => `<option ${p.types[0] === t ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
      <div class="pxg-card__actions">
        <button type="button" class="button-link" data-do="cover" ${p.id === state.coverId ? 'disabled' : ''}>Make cover</button>
        <button type="button" class="button-link" data-do="${p.hero ? 'hero_off' : 'hero_on'}">${p.hero ? 'Remove from homepage' : 'Add to homepage'}</button>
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
    renderBulk();
  }

  /* ---------- selection + bulk actions ---------- */
  const shown = () => (state.onlyUntagged ? state.photos.filter((p) => !p.jerseys.length) : state.photos);

  function renderBulk() {
    // drop selections for photos that no longer exist
    const ids = new Set(state.photos.map((p) => p.id));
    state.selected.forEach((id) => { if (!ids.has(id)) state.selected.delete(id); });
    const n = state.selected.size;
    $('[data-selected-count]').textContent = `${n} selected`;
    root.querySelectorAll('[data-bulk]').forEach((b) => { b.disabled = !n; });
    $('[data-bulk]').classList.toggle('has-selection', n > 0);
  }

  function toggle(id, on, range) {
    const list = shown().map((p) => p.id);
    if (range && state.last !== null && list.includes(state.last)) {
      const [a, b] = [list.indexOf(state.last), list.indexOf(id)].sort((x, y) => x - y);
      list.slice(a, b + 1).forEach((x) => state.selected.add(x));
    } else if (on) state.selected.add(id); else state.selected.delete(id);
    state.last = id;
    grid.querySelectorAll('.pxg-card').forEach((li) => {
      const sel = state.selected.has(+li.dataset.id);
      li.classList.toggle('is-selected', sel);
      li.querySelector('[data-select]').checked = sel;
    });
    renderBulk();
  }

  grid.addEventListener('click', (e) => {
    const pick = e.target.closest('[data-pick]');
    if (!pick) return;
    const id = +pick.closest('.pxg-card').dataset.id;
    if (e.target.matches('[data-select]')) { toggle(id, e.target.checked, e.shiftKey); return; }
    if (e.target.closest('.pxg-card__check')) return; // label click: the checkbox handles it
    toggle(id, !state.selected.has(id), e.shiftKey);
  });

  $('[data-select-all]').addEventListener('click', () => { shown().forEach((p) => state.selected.add(p.id)); render(); });
  $('[data-select-none]').addEventListener('click', () => { state.selected.clear(); state.last = null; render(); });

  $('[data-bulk]').addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-bulk]');
    if (!btn || !state.selected.size) return;
    const action = btn.dataset.bulk;
    const n = state.selected.size;
    if (action === 'delete' && !window.confirm(`Delete ${n} photo${n === 1 ? '' : 's'} permanently? This removes the files and can't be undone.`)) return;
    const data = action === 'ai_accept'
      ? { action: 'prexies_ai', gallery_id: cfg.galleryId, do: 'accept' }
      : { action: 'prexies_bulk', gallery_id: cfg.galleryId, do: action };
    if (action.endsWith('_jerseys')) data.jerseys = $('[data-bulk-jerseys]').value;
    if (action === 'set_type') data.type = $('[data-bulk-type]').value;
    root.classList.add('is-busy');
    try {
      const res = await post(data, [...state.selected]);
      res.photos.forEach(upsert);
      if (res.deleted && res.deleted.length) state.photos = state.photos.filter((p) => !res.deleted.includes(p.id));
      setCover(res.coverId);
      if (action === 'delete') state.selected.clear();
      render();
    } catch (err) { window.alert(err.message); }
    root.classList.remove('is-busy');
  });

  function upsert(p) {
    const i = state.photos.findIndex((x) => x.id === p.id);
    if (i >= 0) state.photos[i] = p; else state.photos.push(p);
  }

  async function post(data, ids = []) {
    const body = new FormData();
    Object.entries({ _ajax_nonce: cfg.nonce, ...data }).forEach(([k, v]) => body.append(k, v));
    ids.forEach((id) => body.append('ids[]', id));
    const res = await fetch(cfg.ajax, { method: 'POST', body, credentials: 'same-origin' });
    const json = await res.json().catch(() => ({ success: false, data: { message: res.statusText } }));
    if (!json.success) throw new Error(json.data?.message || 'Request failed');
    return json.data;
  }

  // Accept / dismiss one AI suggestion
  grid.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-ai]');
    if (!b) return;
    b.disabled = true;
    try {
      const res = await post({ action: 'prexies_ai', gallery_id: cfg.galleryId, do: b.dataset.ai }, [+b.closest('.pxg-card').dataset.id]);
      res.photos.forEach(upsert);
      render();
    } catch (err) { window.alert(err.message); b.disabled = false; }
  });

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
      else { upsert(data); setCover(data.coverId); }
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
      if (!state.coverId) setCover(r.data.id);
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

  /* ---------- AI jersey suggestions ---------- */
  const aiBar = $('[data-ai-bar]');
  root.querySelectorAll('[data-ai-only]').forEach((el) => { el.hidden = !cfg.ai; });
  if (!cfg.ai) {
    aiBar.querySelector('[data-ai-run]').disabled = true;
    $('[data-ai-status]').textContent = 'Jersey suggestions are off. Add PREXIES_ANTHROPIC_API_KEY to wp-config.php to turn them on.';
  }
  aiBar.querySelector('[data-ai-run]').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    const status = $('[data-ai-status]');
    btn.disabled = true;
    let read = 0;
    try {
      for (;;) {
        const res = await post({ action: 'prexies_ai', gallery_id: cfg.galleryId, do: 'run' });
        res.photos.forEach(upsert);
        read += res.photos.length;
        render();
        status.textContent = res.remaining ? `Read ${read} photos… ${res.remaining} to go` : `Done: read ${read} photo${read === 1 ? '' : 's'}. Review the suggestions below.`;
        if (res.errors && res.errors.length) status.textContent += ` (${res.errors.length} failed: ${res.errors[0]})`;
        if (!res.remaining || !res.photos.length) break;
      }
    } catch (err) { status.textContent = err.message; }
    btn.disabled = false;
  });

  render();

  // Cover picked in the editor's own "Cover photo" box: move the badge to match.
  const follow = (id) => {
    if (id > 0 && id !== state.coverId && state.photos.some((p) => p.id === id)) { state.coverId = id; render(); }
  };
  if (blockEditor() && wp.data.subscribe) wp.data.subscribe(() => follow(blockEditor().getEditedPostAttribute('featured_media') || 0));
  const box = document.getElementById('postimagediv');
  if (box) new MutationObserver(() => { const f = thumbField(); if (f) follow(+f.value); }).observe(box, { childList: true, subtree: true });
})();
