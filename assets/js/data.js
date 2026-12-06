/**
 * Content data for the landing page.
 *
 * During development these are free-license Unsplash photos used as stand-ins.
 * When this moves to WordPress, this file becomes the output of a REST call or
 * a localized script (wp_localize_script / wp_add_inline_script), so keep the shape stable.
 */

const U = (id, w = 900, extra = '') =>
  `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=${w}&q=72${extra}`;

export const photo = U;

/* Photos used on the 3D "jumbotron" ring in the hero. */
export const heroPhotos = [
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

export const sports = [
  { name: 'Football',      season: 'Fall',   galleries: 38, img: '1760046994492-039d6663abaa' },
  { name: 'Basketball',    season: 'Winter', galleries: 41, img: '1579487685737-e435a87b2518' },
  { name: 'Volleyball',    season: 'Fall',   galleries: 22, img: '1547347298-4074fc3086f0' },
  { name: 'Soccer',        season: 'Fall',   galleries: 29, img: '1770237711452-037a780f2a87' },
  { name: 'Softball',      season: 'Spring', galleries: 18, img: '1774285712636-11b8e51d1287' },
  { name: 'Baseball',      season: 'Spring', galleries: 24, img: '1624375664562-fff61869fe8f' },
  { name: 'Track & Field', season: 'Spring', galleries: 15, img: '1726195221456-7e104a23bbff' },
  { name: 'Wrestling',     season: 'Winter', galleries: 12, img: '1770772670002-0f4247fd3000' },
  { name: 'Cheer & Dance', season: 'All Year', galleries: 27, img: '1786093471879-73ff8b4ba54c' },
];

export const galleries = [
  { title: 'Senior Night',        meta: 'Football · Varsity',      date: 'Oct 24, 2026', count: 412, img: '1763494392794-a07d77898569' },
  { title: 'Section Semifinal',   meta: 'Volleyball · Varsity',    date: 'Nov 02, 2026', count: 268, img: '1758119354171-f14f082c5e02' },
  { title: 'Homecoming Halftime', meta: 'Cheer & Dance',           date: 'Sep 26, 2026', count: 335, img: '1589748263853-21d0bd847017' },
  { title: 'Rivalry Week',        meta: 'Soccer · Girls Varsity',  date: 'Oct 08, 2026', count: 194, img: '1770237711807-10f1d12d0e9c' },
  { title: 'Tip-Off Classic',     meta: 'Basketball · Boys JV',    date: 'Dec 05, 2026', count: 221, img: '1770230512418-7aeb519dbe5d' },
  { title: 'Youth League Finals', meta: 'Softball · 12U',          date: 'Jun 14, 2026', count: 307, img: '1774285947015-885edb5e04a7' },
];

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
