/**
 * Favorites and followed athletes, saved only in this browser (localStorage).
 * No accounts and nothing sent to the server.
 *
 *   favorite: { key: "<gallery-slug>:<n>", gallery, title, sport, date, n, file, jersey, img, pid, added }
 *   follow:   { key: "<sport-slug>:<jersey>", sport, sportName, jersey, since, seen }
 */

const FAV_KEY = 'lp:favorites:v1';
const FOLLOW_KEY = 'lp:follows:v1';
const EVENT = 'lp:saved';

function read(key) {
  try {
    const v = JSON.parse(localStorage.getItem(key) || '[]');
    return Array.isArray(v) ? v : [];
  } catch {
    return [];
  }
}
function write(key, list) {
  try {
    localStorage.setItem(key, JSON.stringify(list));
  } catch {
    /* storage full or blocked (private mode): favorites just won't persist */
  }
  window.dispatchEvent(new CustomEvent(EVENT));
}

export const favKey = (gallerySlug, n) => `${gallerySlug}:${n}`;

export const favorites = {
  all: () => read(FAV_KEY),
  has: (key) => read(FAV_KEY).some((f) => f.key === key),
  add(item) {
    const list = read(FAV_KEY).filter((f) => f.key !== item.key);
    list.unshift({ ...item, added: Date.now() });
    write(FAV_KEY, list.slice(0, 500));
  },
  remove(key) {
    write(FAV_KEY, read(FAV_KEY).filter((f) => f.key !== key));
  },
  /** Add or remove; returns true when it's now a favorite. */
  toggle(item) {
    if (this.has(item.key)) { this.remove(item.key); return false; }
    this.add(item);
    return true;
  },
  clear: () => write(FAV_KEY, []),
};

export const followKey = (sportSlug, jersey) => `${sportSlug}:${jersey}`;

export const follows = {
  all: () => read(FOLLOW_KEY),
  has: (key) => read(FOLLOW_KEY).some((f) => f.key === key),
  toggle({ sport, sportName, jersey }) {
    const key = followKey(sport, jersey);
    const list = read(FOLLOW_KEY);
    if (list.some((f) => f.key === key)) {
      write(FOLLOW_KEY, list.filter((f) => f.key !== key));
      return false;
    }
    list.push({ key, sport, sportName, jersey: String(jersey), since: Date.now(), seen: Date.now() });
    write(FOLLOW_KEY, list);
    return true;
  },
  remove: (key) => write(FOLLOW_KEY, read(FOLLOW_KEY).filter((f) => f.key !== key)),
  markSeen(key) {
    write(FOLLOW_KEY, read(FOLLOW_KEY).map((f) => (f.key === key ? { ...f, seen: Date.now() } : f)));
  },
};

/** Keep every [data-fav-count] badge (nav heart) in sync, across tabs too. */
export function initSavedBadge() {
  const update = () => {
    const n = favorites.all().length;
    document.querySelectorAll('[data-fav-count]').forEach((el) => {
      el.textContent = n > 99 ? '99+' : String(n);
      el.hidden = n === 0;
    });
  };
  window.addEventListener(EVENT, update);
  window.addEventListener('storage', (e) => { if (e.key === FAV_KEY || e.key === FOLLOW_KEY) update(); });
  update();
}

export const onSavedChange = (fn) => {
  window.addEventListener(EVENT, fn);
  window.addEventListener('storage', (e) => { if (e.key === FAV_KEY || e.key === FOLLOW_KEY) fn(); });
};
