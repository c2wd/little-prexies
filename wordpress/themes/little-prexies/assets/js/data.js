/**
 * Site data.
 *
 * On the WordPress theme, window.PREXIES (printed by the theme from the Prexies Galleries plugin)
 * provides real sports, galleries and photos. On the static GitHub Pages build it's absent, and
 * the free-license Unsplash stand-ins below are used. Both have the same shapes.
 */

const WP = globalThis.PREXIES && !globalThis.PREXIES.missingPlugin ? globalThis.PREXIES : null;
export const isWP = !!WP;

const U = (id, w = 900, extra = '') =>
  `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=${w}&q=72${extra}`;

/* A 1×1 dark pixel for missing images (e.g. a sport with no galleries yet). */
const BLANK = 'data:image/gif;base64,R0lGODlhAQABAIAAAAsLDAAAACH5BAAAAAAALAAAAAABAAEAAAICRAEAOw==';

/**
 * URL for a photo at roughly width w.
 * ref is an Unsplash ID (static build) or a WordPress image ref { grid, view, full } (720 / 1800 / original).
 */
export const photo = (ref, w = 900, extra = '') => {
  if (!ref) return BLANK;
  if (typeof ref === 'object') return w <= 760 ? ref.grid : w <= 1900 ? ref.view : ref.full;
  return U(ref, w, extra);
};

/* Page URLs. */
export const urls = WP ? WP.urls : {
  home: 'index.html', sports: 'sports.html', galleries: 'galleries.html', search: 'search.html',
  contact: 'contact.html', downloads: 'downloads.html', how: 'how-it-works.html', favorites: 'favorites.html',
};
/* Search query parameter: WordPress uses ?s=, the static search page ?q=. */
export const searchParam = WP ? 's' : 'q';
export const restBase = WP ? WP.rest : null;
export const siteStats = WP ? WP.stats : null;

/** Add/replace a query parameter on a URL that may or may not already have a query string. */
export function withParam(url, key, value) {
  const u = new URL(url, location.href);
  u.searchParams.set(key, value);
  return u.origin === location.origin ? u.pathname + u.search + u.hash : u.href;
}

/* Photos on the hero's sphere wall. */
const staticHero = [
  '1760046994492-039d6663abaa',
  '1786093471879-73ff8b4ba54c',
  '1579487685737-e435a87b2518',
  '1774285712636-11b8e51d1287',
  '1770237711452-037a780f2a87',
  '1758119354171-f14f082c5e02',
  '1624375664562-fff61869fe8f',
  '1726195221456-7e104a23bbff',
  '1763494392794-a07d77898569',
  '1770772670002-0f4247fd3000',
  '1519766304817-4f37bda74a26',
  '1589748263853-21d0bd847017',
  '1774285947015-885edb5e04a7',
  '1770237711807-10f1d12d0e9c',
];
/* WordPress: the photos picked for the homepage (or the latest covers). The ring needs at least
   6 different tiles, so a short list is repeated; the stand-ins are only used when the site has no photos yet. */
const wpHero = (WP && WP.heroPhotos) || [];
export const heroPhotos = wpHero.length
  ? Array.from({ length: Math.max(6, wpHero.length) }, (_, i) => wpHero[i % wpHero.length])
  : staticHero;

const staticSports = [
  { slug: 'football', name: 'Football',      season: 'Fall',   galleries: 38, img: '1760046994492-039d6663abaa' },
  { slug: 'basketball', name: 'Basketball',    season: 'Winter', galleries: 41, img: '1579487685737-e435a87b2518' },
  { slug: 'volleyball', name: 'Volleyball',    season: 'Fall',   galleries: 22, img: '1547347298-4074fc3086f0' },
  { slug: 'soccer', name: 'Soccer',        season: 'Fall',   galleries: 29, img: '1770237711452-037a780f2a87' },
  { slug: 'softball', name: 'Softball',      season: 'Spring', galleries: 18, img: '1774285712636-11b8e51d1287' },
  { slug: 'baseball', name: 'Baseball',      season: 'Spring', galleries: 24, img: '1624375664562-fff61869fe8f' },
  { slug: 'track-and-field', name: 'Track & Field', season: 'Spring', galleries: 15, img: '1726195221456-7e104a23bbff' },
  { slug: 'wrestling', name: 'Wrestling',     season: 'Winter', galleries: 12, img: '1770772670002-0f4247fd3000' },
  { slug: 'cheer-and-dance', name: 'Cheer & Dance', season: 'All Year', galleries: 27, img: '1786093471879-73ff8b4ba54c' },
];
export const sports = WP ? WP.sports : staticSports;

/* Featured galleries. The first six appear in the landing-page reel; every sport has one. */
const featured = [
  { slug: 'senior-night',        title: 'Senior Night',        sport: 'Football',      level: 'Varsity',       meta: 'Football · Varsity',     date: 'Oct 24, 2026', count: 412, venue: 'Home Stadium',        img: '1763494392794-a07d77898569' },
  { slug: 'section-semifinal',   title: 'Section Semifinal',   sport: 'Volleyball',    level: 'Varsity',       meta: 'Volleyball · Varsity',   date: 'Nov 02, 2026', count: 268, venue: 'Main Gym',            img: '1758119354171-f14f082c5e02' },
  { slug: 'homecoming-halftime', title: 'Homecoming Halftime', sport: 'Cheer & Dance', level: 'Varsity',       meta: 'Cheer & Dance',          date: 'Sep 26, 2026', count: 335, venue: 'Home Stadium',        img: '1589748263853-21d0bd847017' },
  { slug: 'rivalry-week',        title: 'Rivalry Week',        sport: 'Soccer',        level: 'Girls Varsity', meta: 'Soccer · Girls Varsity', date: 'Oct 08, 2026', count: 194, venue: 'North Field',         img: '1770237711807-10f1d12d0e9c' },
  { slug: 'tip-off-classic',     title: 'Tip-Off Classic',     sport: 'Basketball',    level: 'Boys JV',       meta: 'Basketball · Boys JV',   date: 'Dec 05, 2026', count: 221, venue: 'Main Gym',            img: '1770230512418-7aeb519dbe5d' },
  { slug: 'section-championship', title: 'Section Championship', sport: 'Softball',    level: 'Varsity',       meta: 'Softball · Varsity',     date: 'May 30, 2026', count: 307, venue: 'Home Field',      img: '1774285947015-885edb5e04a7' },
  { slug: 'opening-day',         title: 'Opening Day',         sport: 'Baseball',      level: 'Varsity',       meta: 'Baseball · Varsity',     date: 'Mar 28, 2026', count: 246, venue: 'Diamond 1',           img: '1624375664562-fff61869fe8f' },
  { slug: 'spring-invitational', title: 'Spring Invitational', sport: 'Track & Field', level: 'Varsity',       meta: 'Track & Field · Varsity', date: 'Apr 18, 2026', count: 389, venue: 'Home Stadium',       img: '1726195221456-7e104a23bbff' },
  { slug: 'duals-night',         title: 'Duals Night',         sport: 'Wrestling',     level: 'Varsity',       meta: 'Wrestling · Varsity',    date: 'Jan 15, 2026', count: 172, venue: 'Aux Gym',             img: '1770772670002-0f4247fd3000' },
];

export const galleryUrl = (g) => (WP ? g.url : `gallery.html?g=${g.slug}`);
export const findGallery = (slug) => galleries.find((g) => g.slug === slug) || galleries[0];
export const sportUrl = (s) => `${urls.sports}#${s.slug}`;
export const findSport = (name) => sports.find((s) => s.name === name) || { slug: '', name };
/** The gallery this page shows: WordPress tells us; the static build uses ?g=. */
export const currentGallerySlug = () => (WP ? WP.current : new URLSearchParams(location.search).get('g'));

/* Stand-in photo pools per sport (Unsplash IDs). */
const pools = {
  'Football': ['1763494392794-a07d77898569', '1760046994492-039d6663abaa', '1611000273610-f4fb9c7fd0be', '1485313260896-6e6edf486858', '1663563624897-de8972d7ce93', '1527702596665-c7c5426d6fde', '1663565197860-eee65f0b3f3c', '1764535916300-478c4ce52be2', '1572208688162-51fb77c32b45', '1537882111161-c3379a777c8b', '1760046997065-25e4d6352bc8', '1488474739786-757973c2dff6', '1544765773-a8dce1f272f6', '1761258772385-66e51635cf84'],
  'Basketball': ['1579487685737-e435a87b2518', '1505666287802-931dc83948e9', '1519766304817-4f37bda74a26', '1581390720106-b267ca740f83', '1580692475446-c2fabbbbf835', '1770230511907-c43e39266af3', '1770230512418-7aeb519dbe5d', '1585072064782-205b7be47bc3', '1649030703030-3302bcf4f3b0', '1540712260984-d701320a8909'],
  'Volleyball': ['1547347298-4074fc3086f0', '1758119354171-f14f082c5e02', '1686753767715-37cb0c34212c', '1686753767822-6a6116f86bd2', '1686753767832-d81967959e89', '1506654833131-476b712ef2d8', '1686753767462-0bf1172e0a58', '1686753767679-1e83dc1fdf75'],
  'Soccer': ['1770237711452-037a780f2a87', '1770237711807-10f1d12d0e9c', '1770237710456-51eca2e720ee', '1622659097972-68f1d8c1829f', '1622659097509-4d56de14539e', '1600077063877-22118d6290eb', '1544333323-ec9ed3218dd1', '1524015368236-bbf6f72545b6', '1551280857-2b9bbe52acf4', '1630552227424-81c9e52d7c83'],
  'Softball': ['1774285712636-11b8e51d1287', '1774285712704-a0033f95950f', '1774748648820-f6b9184a34f9', '1774285947015-885edb5e04a7', '1529768167801-9173d94c2a42', '1573352362077-dd9ed1670845', '1651329006282-d20e78a0216e', '1554591203-d6433caa8495'],
  'Baseball': ['1624375664562-fff61869fe8f', '1770668952034-43b606a342c3', '1776184046370-1b38b855040c', '1775436558791-43527af4f498', '1525571296628-8c2ee4e47321', '1770668951936-3bf67d737ec0', '1521941651707-748bdbae77e9', '1623947454404-c5efce008360', '1529768167801-9173d94c2a42'],
  'Track & Field': ['1726195221456-7e104a23bbff', '1547941126-3d5322b218b0', '1502904550040-7534597429ae', '1746698100169-a8e3fc9cd123', '1474546652694-a33dd8161d66', '1461897104016-0b3b00cc81ee', '1457470572216-1240fac24b37', '1549896869-ca27eeffe4fb'],
  'Wrestling': ['1770772670002-0f4247fd3000', '1541337082051-5959dbb57d5d', '1542468019-550cb643a5e3', '1533777528790-c6996cffa35e'],
  'Cheer & Dance': ['1786093471879-73ff8b4ba54c', '1589748263853-21d0bd847017', '1589748239338-afe695e833d3', '1705592341761-fdca5d1b7f2e', '1579488026639-1cad40ff2d47', '1734495394772-88be596b825a', '1537030870458-da79c9c4a534'],
};

/* Stand-in schedule: five more galleries per sport so the sports index has something to list. */
const opponents = ['Ridgeview', 'Lakeside', 'Valley', 'Northgate', 'Hillcrest', 'Riverside', 'Westfield', 'Oak Hill'];
const seasonMonths = { Fall: ['Sep', 'Oct', 'Nov'], Winter: ['Dec', 'Jan', 'Feb'], Spring: ['Mar', 'Apr', 'May'], 'All Year': ['Sep', 'Jan', 'Apr'] };
const extraTitles = {
  'Cheer & Dance': ['Competition Day', 'Pep Rally', 'Team Portraits', 'Showcase Night', 'Regionals'],
  'Track & Field': ['Dual Meet vs. {o}', 'Relays at {o}', 'Team Portraits', 'Conference Championships', 'Distance Night'],
  'Wrestling': ['Dual vs. {o}', 'Holiday Tournament', 'Team Portraits', 'Sectionals', 'Senior Night'],
};
const defaultTitles = ['vs. {o}', 'at {o}', 'Team & Individual Portraits', 'Playoffs: Round 1', 'Freshman vs. {o}'];
const levels = ['Varsity', 'JV', 'Varsity', 'Varsity', 'Varsity'];

function extraGalleries() {
  const out = [];
  staticSports.forEach((s, si) => {
    const pool = pools[s.name];
    (extraTitles[s.name] || defaultTitles).forEach((t, k) => {
      const o = opponents[(si * 3 + (k === 4 ? 2 : k)) % opponents.length];
      const title = t.replace('{o}', o);
      const level = t.startsWith('Freshman') ? 'Freshman' : levels[k];
      const months = seasonMonths[s.season];
      out.push({
        slug: `${s.slug}-${title.toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9]+/g, '-').replace(/-$/, '')}`,
        title, sport: s.name, level, meta: `${s.name} · ${level}`,
        date: `${months[(k + 1) % 3]} ${String(3 + ((si * 7 + k * 5) % 25)).padStart(2, '0')}, 2026`,
        count: 90 + ((si * 37 + k * 61) % 280),
        venue: t.startsWith('at') || t.includes(' at ') ? `${o} HS` : ['Home Stadium', 'Main Gym', 'North Field', 'Community Park'][k % 4],
        img: pool[(k + 1) % pool.length],
      });
    });
  });
  return out;
}

export const galleries = WP ? WP.galleries : [...featured, ...extraGalleries()];

/* Photo types: on WordPress, the list under Media → Photo Types */
export const photoTags = WP && Array.isArray(WP.types) ? WP.types : ['Action', 'Sideline', 'Team', 'Portraits'];

/**
 * Deterministic stand-in gallery: `count` photos cycling through the sport's pool,
 * with realistic filenames, a tag and a jersey number to search by.
 * In WordPress this becomes the attachment list for the gallery post.
 */
export function buildGallery(g) {
  if (WP) return (WP.photos && WP.photos[g.slug]) || [];
  const pool = pools[g.sport] || pools.Football;
  let seed = [...g.slug].reduce((a, c) => a + c.charCodeAt(0), 0);
  const rand = () => ((seed = (seed * 9301 + 49297) % 233280) / 233280);
  const short = g.title.replace(/[^A-Za-z ]/g, '');
  const startNo = 180 + Math.floor(rand() * 400);
  return Array.from({ length: g.count }, (_, i) => {
    const id = pool[(i + Math.floor(i / pool.length)) % pool.length];
    const landscape = rand() < 0.28;
    const n = String(i + 1).padStart(3, '0');
    return {
      id,
      n,
      file: `${n}, ${short}_LP_${String(startNo + i * 3).padStart(4, '0')}.jpg`,
      w: landscape ? 6000 : 4000,
      h: landscape ? 4000 : 6000,
      tag: photoTags[rand() < 0.55 ? 0 : Math.floor(rand() * photoTags.length)],
      jersey: String(1 + Math.floor(rand() * 34)),
    };
  });
}

/* Social crop presets (mirrors the crop tool in the gallery app). w/h = aspect. */
export const cropPresets = [
  { label: 'Original',          w: 2,  h: 3 },
  { label: 'Instagram Portrait', w: 4,  h: 5 },
  { label: 'Instagram Square',  w: 1,  h: 1 },
  { label: 'Instagram Story',   w: 9,  h: 16 },
  { label: 'Facebook Cover',    w: 205, h: 78 },
  { label: 'X / Twitter Card',  w: 16, h: 9 },
];

export const downloadSizes = [
  { label: 'S',        px: '600 px',   note: 'Texts & quick shares' },
  { label: 'M',        px: '1200 px',  note: 'Social posts' },
  { label: 'L',        px: '2400 px',  note: '8×10 prints' },
  { label: 'XL',       px: '4800 px',  note: 'Posters & banners' },
  { label: 'Original', px: '4000×6000', note: 'Full-resolution file' },
];

/* Full social-size list used by the gallery crop tool (output px). */
export const socialSizes = [
  { label: 'Instagram Profile',   w: 320,  h: 320 },
  { label: 'Instagram Square',    w: 1080, h: 1080 },
  { label: 'Instagram Landscape', w: 1080, h: 566 },
  { label: 'Instagram Portrait',  w: 1080, h: 1350 },
  { label: 'Instagram Story',     w: 1080, h: 1920 },
  { label: 'Facebook Cover',      w: 820,  h: 312 },
  { label: 'Facebook Profile',    w: 170,  h: 170 },
  { label: 'X/Twitter Cover',     w: 1500, h: 500 },
  { label: 'X/Twitter Landscape', w: 1600, h: 900 },
  { label: 'X/Twitter Portrait',  w: 1080, h: 1350 },
  { label: 'X/Twitter Square',    w: 1080, h: 1080 },
  { label: 'X/Twitter Profile',   w: 400,  h: 400 },
  { label: 'X/Twitter In-stream', w: 1600, h: 900 },
  { label: 'X/Twitter Card',      w: 1200, h: 628 },
  { label: 'Social',              w: 1200, h: 630 },
];

/* Download formats (long edge in px; null = original). */
export const downloadFormats = [
  { label: 'Original file',        long: null, original: true, key: 'original' },
  { label: 'JPEG - original size', long: null, key: 'full' },
  { label: 'JPEG - XL (4800 px)',  long: 4800, key: 'XL' },
  { label: 'JPEG - L (2400 px)',   long: 2400, key: 'L' },
  { label: 'JPEG - M (1200 px)',   long: 1200, key: 'M' },
  { label: 'JPEG - S (600 px)',    long: 600, key: 'S' },
];
