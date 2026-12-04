// OP-02 — every package in package-lock.json (including optional platform binaries) uses an allowed licence
// (docs/plan.md §2.4). A package passes when its SPDX expression is satisfied by the allowlist, or when it is listed
// below as an explicit, documented exception. GPL/AGPL never pass.
import { readFileSync } from 'node:fs';

const allowed = new Set(['MIT', 'ISC', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', '0BSD', 'OFL-1.1', 'BlueOak-1.0.0', 'CC0-1.0']);

// name (or name prefix ending in "*") => reason. Mirrored in docs/dependencies.md.
const buildOnlyMpl =
    'MPL-2.0, build-time only: a direct dependency of vite 8 and @tailwindcss/node 4 (approved stack); never shipped with the application, and the generated CSS is not covered by the MPL';
const exceptions = {
    lightningcss: buildOnlyMpl,
    'lightningcss-*': buildOnlyMpl,
};

const lock = JSON.parse(readFileSync(new URL('../package-lock.json', import.meta.url), 'utf8'));

const satisfies = (expression) =>
    expression
        .replace(/[()]/g, ' ')
        .split(/\s+OR\s+/i)
        .some((alternative) => alternative.split(/\s+AND\s+/i).every((term) => allowed.has(term.trim())));

const exceptionFor = (name) =>
    Object.entries(exceptions).find(([key]) => (key.endsWith('*') ? name.startsWith(key.slice(0, -1)) : name === key));

const failures = [];
const excepted = [];
let checked = 0;

for (const [path, meta] of Object.entries(lock.packages ?? {})) {
    if (path === '') continue; // the project itself
    checked++;
    const name = meta.name ?? path.replace(/^.*node_modules\//, '');
    const license = typeof meta.license === 'string' ? meta.license : 'UNKNOWN';
    const label = `${name}@${meta.version}: ${license}`;

    if (/\bA?GPL/i.test(license) && !/\bLGPL/i.test(license) && !satisfies(license)) {
        failures.push(`${label} (GPL/AGPL is never allowed)`);
        continue;
    }
    const exception = exceptionFor(name);
    if (exception) {
        excepted.push(`${label} — ${exception[1]}`);
        continue;
    }
    if (!satisfies(license)) failures.push(label);
}

console.log(`${checked} npm packages checked against the licence allowlist (${[...allowed].join(', ')}).`);
for (const line of excepted) console.log(`  EXCEPTION  ${line}`);
for (const line of failures) console.log(`  FAIL       ${line}`);
console.log(failures.length === 0 ? 'All licences allowed.' : `${failures.length} package(s) need review.`);
process.exit(failures.length === 0 ? 0 : 1);
