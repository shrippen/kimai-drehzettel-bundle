// Browser tests against the local Kimai (dev/reset.sh), headless, invented people only.
// Usage: node dev/e2e/browser.cjs [filter]      needs Playwright with Chromium
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

const ROOT = path.resolve(__dirname, '../..');
const BASE = 'http://127.0.0.1:8091';
const TIMEOUT = 10000; // ms

function php(...args) {
    return execFileSync('docker', ['compose', '-f', `${ROOT}/dev/compose.yaml`, 'exec', '-T', '--user', 'www-data', 'kimai',
        'php', '/opt/kimai/var/plugins/DrehzettelBundle/dev/e2e/browser-world.php', ...args], {encoding: 'utf8'});
}

async function signIn(browser, person, password, options = {}) {
    const page = await (await browser.newContext(options)).newPage();
    page.setDefaultTimeout(TIMEOUT);
    await page.goto(`${BASE}/de/login`);
    await page.fill('input[name=_username]', `e2e_${person}`);
    await page.fill('input[name=_password]', password);
    await Promise.all([page.waitForURL((url) => !url.pathname.includes('login')), page.press('input[name=_password]', 'Enter')]);
    return page;
}

async function main() {
    const filter = process.argv[2] ?? '';
    const browser = await chromium.launch();
    let checks = 0;
    let failures = 0;

    for (const file of fs.readdirSync(`${__dirname}/browser`).filter((f) => f.endsWith('.cjs')).sort()) {
        for (const [name, test] of Object.entries(require(`${__dirname}/browser/${file}`))) {
            if (!`${file} ${name}`.includes(filter)) {
                continue;
            }
            const world = JSON.parse(php());
            const same = (expected, actual, what) => {
                checks++;
                if (JSON.stringify(expected) !== JSON.stringify(actual)) {
                    failures++;
                    console.log(`FAIL ${name}: ${what}\n  expected: ${JSON.stringify(expected)}\n  actual:   ${JSON.stringify(actual)}`);
                }
            };
            try {
                await test({
                    same,
                    week: `${BASE}/de/drehzettel/${world.engagement}/week/2026/10`,
                    url: (route) => `${BASE}${route}`,
                    signIn: (person, options) => signIn(browser, person, world.password, options),
                });
            } catch (error) {
                same('no exception', String(error), 'ran');
            }
        }
    }

    php('clear');
    await browser.close();
    console.log(`\n${checks} checks, ${failures} failures`);
    process.exit(failures === 0 ? 0 : 1);
}

main();
