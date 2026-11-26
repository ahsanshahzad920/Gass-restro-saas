import { readFileSync, existsSync, readdirSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

// Gzipped weight of what each kind of page downloads. Fails when a budget is broken.
const manifest = JSON.parse(readFileSync('public/build/manifest.json'));
const weigh = (path) => gzipSync(readFileSync(path), { level: 9 }).length;
const built = (entry, seen = new Set()) => {
    const item = manifest[entry];
    if (!item || seen.has(entry)) return 0;
    seen.add(entry);
    return weigh(`public/build/${item.file}`) + (item.imports ?? []).reduce((sum, next) => sum + built(next, seen), 0);
};
const vendor = (...paths) => paths.filter(existsSync).reduce((sum, path) => sum + weigh(path), 0);
const filamentJs = ['filament/filament/app', 'filament/filament/echo', 'filament/support/support', 'filament/notifications/notifications', 'filament/actions/actions', 'filament/schemas/schemas', 'filament/tables/tables', 'filament/forms/forms']
    .filter((name) => !name.endsWith('echo')).map((name) => `public/js/${name}.js`);
const livewire = 'vendor/livewire/livewire/dist/livewire.min.js';

const rows = [
    ['Dashboard screens, CSS', built('resources/css/app.css'), 60],
    ['Dashboard screens, JS with Livewire', built('resources/js/dashboard.js') + vendor(livewire), 120],
    ['   of which ours', built('resources/js/dashboard.js'), 12],
    ['Charts, loaded when needed', built('resources/js/modules/chart.js'), 5],
    ['Public site and sign in, CSS', built('resources/css/app.css'), 30],
    ['Public menu, JS', built('resources/js/app.js') + 2048, 10],
    // Filament ships most of this itself. These ceilings only stop it growing unnoticed.
    ['Filament panels, CSS', built('resources/css/filament/theme.css'), 95],
    ['Filament panels, JS with Livewire', built('resources/js/dashboard.js') + vendor(livewire, ...filamentJs), 200],
];
let broken = 0;
for (const [name, bytes, budget] of rows) {
    const kb = bytes / 1024;
    const ok = bytes > 0 && kb <= budget;
    if (!ok) broken++;
    console.log(`${ok ? 'ok  ' : 'OVER'} ${name.padEnd(38)} ${kb.toFixed(1).padStart(7)} KB of ${budget}`);
}
process.exit(broken ? 1 : 0);
