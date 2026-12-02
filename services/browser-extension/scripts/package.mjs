// Builds dist/canvascue-extension-<version>.zip for the Chrome Web Store / Firefox Add-ons.
// Only runtime files are included (no tests or scripts). Uses the system `zip` tool.
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, rmSync } from 'node:fs';

const root = new URL('../', import.meta.url).pathname;
const { version } = JSON.parse(readFileSync(root + 'manifest.json', 'utf8'));
const out = `dist/canvascue-extension-${version}.zip`;
mkdirSync(root + 'dist', { recursive: true });
rmSync(root + out, { force: true });
execFileSync('zip', ['-qrX', out, 'manifest.json', 'src', 'icons', 'README.md', '-x', '*.DS_Store'], { cwd: root, stdio: 'inherit' });
console.log(`Packaged ${out}`);
