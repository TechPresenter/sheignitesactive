// Builds the update package for the live site.   node tools/release.mjs
// Output: deploy/update (the files) and deploy/site-update.zip. Extract the zip over public_html.
// Never packed: config/config.php, the root .htaccess, storage/ and uploads/ (they belong to the server).
import { execFileSync } from 'node:child_process';
import { cpSync, mkdirSync, readdirSync, rmSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const out = join(root, 'deploy', 'update');
rmSync(out, { recursive: true, force: true });
mkdirSync(join(out, 'database'), { recursive: true });

execFileSync(process.execPath, [join(root, 'frontend/node_modules/vite/bin/vite.js'), 'build', '--outDir', join(out, 'dist'), '--emptyOutDir'], { cwd: join(root, 'frontend'), env: { ...process.env, VITE_BASE: '/' }, stdio: 'inherit' });
for (const dir of ['admin', 'api', 'includes', 'cron']) cpSync(join(root, dir), join(out, dir), { recursive: true });
for (const f of readdirSync(root)) if (f.endsWith('.php')) cpSync(join(root, f), join(out, f));
// The upgrade reads these on the server
for (const f of readdirSync(join(root, 'database'))) if (/^migrations_\d+\.sql$/.test(f) || f === 'pages_seed.php') cpSync(join(root, 'database', f), join(out, 'database', f));

const bad = [];
let n = 0;
const walk = (d) => readdirSync(d).forEach((f) => {
  const p = join(d, f);
  if (statSync(p).isDirectory()) { walk(p); return; }
  n++;
  if (/(^|[\\/])(config\.php|seed-admin\.php|\.env|app\.key)$|\.(log|bak)$/i.test(p)) bad.push(p);
});
walk(out);
if (bad.length) throw new Error('Must not be uploaded: ' + bad.join(', '));
const zip = join(root, 'deploy', 'site-update.zip');
rmSync(zip, { force: true });
execFileSync('C:/Windows/System32/tar.exe', ['-a', '-c', '-f', zip, ...readdirSync(out)], { cwd: out });
console.log(`${n} files, ${(statSync(zip).size / 1048576).toFixed(1)} MB -> deploy/site-update.zip`);
