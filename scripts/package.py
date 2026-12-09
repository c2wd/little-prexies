"""Zip the theme and plugin for upload in WP admin: dist/little-prexies.zip, dist/prexies-galleries.zip.

Run `npm run theme` and `npm run plugin:deps` first (or use `npm run package`, which does all three).
"""
import os
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DIST = os.path.join(ROOT, 'dist')
SKIP = {'desktop.ini', '.DS_Store', 'Thumbs.db'}
TARGETS = [
    ('wordpress/themes', 'little-prexies'),
    ('wordpress/plugins', 'prexies-galleries'),
]


def build(parent: str, name: str) -> str:
    base = os.path.join(ROOT, parent)
    out = os.path.join(DIST, name + '.zip')
    if os.path.exists(out):
        os.remove(out)
    with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for folder, dirs, files in os.walk(os.path.join(base, name)):
            dirs.sort()
            for f in sorted(files):
                if f in SKIP:
                    continue
                path = os.path.join(folder, f)
                # forward slashes, top folder = the theme/plugin slug, as WordPress expects
                z.write(path, os.path.relpath(path, base).replace(os.sep, '/'))
    return out


def main() -> None:
    os.makedirs(DIST, exist_ok=True)
    if not os.path.isfile(os.path.join(ROOT, 'wordpress/plugins/prexies-galleries/vendor/autoload.php')):
        sys.exit('Plugin vendor/ is missing: run `npm run plugin:deps` first.')
    for parent, name in TARGETS:
        out = build(parent, name)
        with zipfile.ZipFile(out) as z:
            bad = z.testzip()
            if bad:
                sys.exit(f'{out}: corrupt entry {bad}')
            print(f'{os.path.relpath(out, ROOT)}  {os.path.getsize(out) / 1e6:.1f} MB  {len(z.namelist())} files')


if __name__ == '__main__':
    main()
