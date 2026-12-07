/**
 * Install the plugin's PHP dependencies (the official Anthropic PHP SDK, used for jersey suggestions)
 * with Composer's Docker image, so no local PHP/Composer setup is needed.
 *
 *   npm run plugin:deps
 *
 * vendor/ is git-ignored; run this after cloning, and before zipping the plugin for a live site.
 */
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { join, dirname } from 'node:path';

const plugin = join(dirname(fileURLToPath(import.meta.url)), '..', 'wordpress', 'plugins', 'prexies-galleries');
const res = spawnSync(
  'docker',
  ['run', '--rm', '-v', `${plugin}:/app`, '-w', '/app', 'composer:2', 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--ignore-platform-reqs'],
  { stdio: 'inherit', env: { ...process.env, MSYS_NO_PATHCONV: '1' } },
);
process.exit(res.status ?? 1);
