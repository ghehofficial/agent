/**
 * Mint the next version of Ghelys Agent from what is waiting under `## Unreleased` in CHANGELOG.md.
 *
 *   npm run release
 *
 * Every deploy is a release, so this runs first in every deploy. It refuses when Unreleased has
 * no bullets, which stops a deploy going out under an old version or with no notes, and stops the
 * same changes being released twice.
 *
 * Versions are `MAJOR.MONTH.BUILD`, counted from the launch month (December 2026, Asia/Manila):
 *
 *   MAJOR  the year of service: 1 for the first twelve months, 2 from December 2027, and so on.
 *   MONTH  the month within that year, 0–11 (0 = the anniversary month, December).
 *   BUILD  the deploy number within that month, starting at 0 and reset whenever MONTH changes.
 *
 * So the launch is 1.0.0, the next deploy in December 2026 is 1.0.1, the first in January 2027
 * is 1.1.0, and the first in December 2027 is 2.0.0. The result is valid semver and sorts in
 * release order. MAJOR and MONTH come from the date alone; only BUILD depends on version.json.
 */

import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const LAUNCH = { year: 2026, month: 12 };

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const changelogPath = path.join(root, 'CHANGELOG.md');
const versionPath = path.join(root, 'version.json');

const fail = (message) => {
    console.error(`release: ${message}`);
    process.exit(1);
};

const changelog = readFileSync(changelogPath, 'utf8').replace(/\r\n/g, '\n');
const current = existsSync(versionPath)
    ? JSON.parse(readFileSync(versionPath, 'utf8'))
    : null;

const heading = changelog.match(/^## Unreleased[ \t]*\n/m);
if (!heading) fail('CHANGELOG.md has no "## Unreleased" section.');

const bodyStart = heading.index + heading[0].length;
const nextHeading = changelog.slice(bodyStart).search(/^## /m);
const bodyEnd = nextHeading === -1 ? changelog.length : bodyStart + nextHeading;
const notes = changelog.slice(bodyStart, bodyEnd).trim();

if (!/^\s*[-*] \S/m.test(notes)) {
    fail(
        'nothing under "## Unreleased" in CHANGELOG.md. Add a bullet for each change being shipped, then run this again.',
    );
}

const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .formatToParts(new Date())
        .map(({ type, value }) => [type, value]),
);

const monthsSinceLaunch =
    (Number(parts.year) - LAUNCH.year) * 12 +
    (Number(parts.month) - LAUNCH.month);
if (monthsSinceLaunch < 0)
    fail('the clock reads earlier than the launch month.');

const major = Math.floor(monthsSinceLaunch / 12) + 1;
const minor = monthsSinceLaunch % 12;

const [curMajor, curMinor, curBuild] = String(current?.version ?? '')
    .split('.')
    .map(Number);
const build = curMajor === major && curMinor === minor ? curBuild + 1 : 0;
const version = `${major}.${minor}.${build}`;

const date = `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute}`;
const releasedAt = `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:00+08:00`;

const released =
    changelog.slice(0, bodyStart) +
    `\n## ${version} — ${date}\n\n${notes}\n\n` +
    changelog.slice(bodyEnd).replace(/^\n+/, '');

writeFileSync(changelogPath, released);
writeFileSync(
    versionPath,
    `${JSON.stringify({ version, released_at: releasedAt }, null, 2)}\n`,
);

console.log(version);
