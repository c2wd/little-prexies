import { sports, restBase } from './data.js';
import { gsap, ScrollTrigger, $, $$, reduced, lenis, heroIn, reveals, bootChrome } from './common.js';

const form = $('[data-cform]');
const topics = ['general', 'removal', 'game', 'downloads'];

/* ---------- topic: chips, extra fields, URL ---------- */
function setTopic(topic, { scroll = false } = {}) {
  if (!topics.includes(topic)) topic = 'general';
  const radio = form.querySelector(`input[name="topic"][value="${topic}"]`);
  radio.checked = true;
  $$('[data-extra]', form).forEach((row) => {
    const show = row.dataset.extra.split(' ').includes(topic);
    if (show === !row.hidden) return;
    row.hidden = !show;
    if (show && !reduced) gsap.from(row.children, { autoAlpha: 0, y: 20, duration: 0.6, ease: 'expo.out', stagger: 0.06 });
  });
  // the gallery field is required only for removals
  $('#c-gallery').required = topic === 'removal';
  const msg = $('#c-msg');
  msg.placeholder = ' ';
  const url = new URL(location.href);
  if (topic === 'general') url.searchParams.delete('topic'); else url.searchParams.set('topic', topic);
  history.replaceState(null, '', url);
  ScrollTrigger.refresh();
  if (scroll) {
    const target = $('#message');
    if (lenis) lenis.scrollTo(target, { offset: -90, duration: 1.2 }); else target.scrollIntoView();
    setTimeout(() => $('#c-name').focus({ preventScroll: true }), reduced ? 0 : 900);
  }
}

function topicEvents() {
  $$('input[name="topic"]', form).forEach((r) => r.addEventListener('change', () => setTopic(r.value)));
  $$('[data-route]').forEach((b) => b.addEventListener('click', () => setTopic(b.dataset.route, { scroll: true })));
  $('[data-sport-select]').insertAdjacentHTML('beforeend', sports.map((s) => `<option>${s.name}</option>`).join(''));
}

/* ---------- validation ---------- */
const emailOK = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);

function check(el) {
  const field = el.closest('.cfield');
  if (!field) return true;
  let ok = el.checkValidity();
  if (el.type === 'email' && el.value) ok = ok && emailOK(el.value.trim());
  if (el.required && !el.value.trim()) ok = false;
  field.classList.toggle('is-invalid', !ok);
  el.setAttribute('aria-invalid', String(!ok));
  return ok;
}

function formEvents() {
  const fields = $$('input:not([type="radio"]), select, textarea', form);
  fields.forEach((el) => {
    const err = form.querySelector(`[data-err-for="${el.name}"]`);
    if (err) { err.id = `err-${el.name}`; el.setAttribute('aria-describedby', err.id); }
    el.addEventListener('blur', () => { if (el.value || el.closest('.cfield').classList.contains('is-invalid')) check(el); });
    el.addEventListener('input', () => { if (el.closest('.cfield').classList.contains('is-invalid')) check(el); });
    el.addEventListener('change', () => check(el));
  });

  const msg = $('#c-msg');
  const count = $('[data-count]');
  msg.addEventListener('input', () => { count.textContent = `${msg.value.length} / 2000`; });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const visible = fields.filter((el) => !el.closest('[hidden]'));
    const bad = visible.filter((el) => !check(el));
    if (bad.length) {
      bad[0].focus();
      if (!reduced) gsap.fromTo(bad.map((el) => el.closest('.cfield')), { x: -8 }, { x: 0, duration: 0.5, ease: 'elastic.out(1, 0.3)' });
      return;
    }
    const send = $('.cform__send', form);
    const errorEl = $('[data-form-error]', form);
    errorEl.hidden = true;
    send.classList.add('is-busy');
    $('span', send).textContent = 'Sending…';

    // Static build: no backend, show the preview confirmation.
    if (!restBase) { setTimeout(() => showDone(), 700); return; }

    // WordPress: the plugin stores the request and emails the photographer.
    const payload = Object.fromEntries(new FormData(form));
    fetch(`${restBase}contact`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
      .then(async (res) => {
        const json = await res.json().catch(() => ({}));
        if (res.ok) { showDone(); return; }
        const fieldErrors = (json.data && json.data.fields) || {};
        Object.entries(fieldErrors).forEach(([name, msg]) => {
          const el = form.querySelector(`[name="${name}"]`);
          const field = el && el.closest('.cfield');
          if (!field) return;
          field.classList.add('is-invalid');
          const err = field.querySelector('.cfield__err');
          if (err) err.textContent = msg;
        });
        throw new Error(json.message || 'Could not send your message. Please try again.');
      })
      .catch((err) => {
        send.classList.remove('is-busy');
        $('span', send).textContent = 'Send message';
        errorEl.textContent = err.message === 'Failed to fetch' ? 'Could not reach the site. Check your connection and try again.' : err.message;
        errorEl.hidden = false;
      });
  });

  $('[data-again]').addEventListener('click', () => {
    form.reset();
    $$('.cfield', form).forEach((f) => f.classList.remove('is-invalid'));
    count.textContent = '0 / 2000';
    const done = $('[data-done]');
    gsap.to(done, { autoAlpha: 0, duration: reduced ? 0 : 0.4, onComplete: () => { done.hidden = true; gsap.set(done, { clearProps: 'all' }); } });
    setTopic('general');
  });
}

function showDone() {
  const send = $('.cform__send', form);
  send.classList.remove('is-busy');
  $('span', send).textContent = 'Send message';
  const first = $('#c-name').value.trim().split(/\s+/)[0];
  $('[data-done-name]').textContent = first ? `, ${first}` : '';
  $('[data-done-email]').textContent = $('#c-email').value.trim();
  const done = $('[data-done]');
  $('[data-preview-note]', done).hidden = !!restBase;
  done.hidden = false;
  if (reduced) return;
  gsap.timeline()
    .from(done, { autoAlpha: 0, duration: 0.4 })
    .from('.cform__check', { rotate: -90, scale: 0.4, duration: 1, ease: 'expo.out' }, 0)
    .from(done.querySelectorAll('h2, p, .btn'), { y: 30, autoAlpha: 0, duration: 0.8, ease: 'expo.out', stagger: 0.07 }, 0.15);
}

/* ---------- boot ---------- */
bootChrome();
topicEvents();
formEvents();
const initial = new URLSearchParams(location.search).get('topic');
setTopic(initial || 'general');
await (document.fonts ? document.fonts.ready : Promise.resolve());
heroIn();
reveals();
if (initial && location.hash === '#message') {
  ScrollTrigger.refresh();
  const target = $('#message');
  if (lenis) lenis.scrollTo(target, { offset: -90, immediate: true }); else target.scrollIntoView();
}
