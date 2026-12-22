// Update hint on the overview. versions.json is answered here: no request leaves the machine.

const VERSIONS = 'https://shrippen.github.io/versions.json';
const NEWER = {format: 1, projects: {'kimai-drehzettel': {version: '99.0.0', date: '2026-12-22', url: 'https://github.com/shrippen/kimai-drehzettel-bundle/releases/tag/v99.0.0'}}};

async function overview(signIn, url, person) {
    const page = await signIn(person);
    const requests = [];
    await page.route(VERSIONS, (route) => {
        requests.push(route.request().url());
        return route.fulfill({json: NEWER, headers: {'Access-Control-Allow-Origin': '*'}});
    });
    await page.goto(url('/de/drehzettel/'));

    return {page, requests};
}

async function setting(page, url, on) {
    await page.goto(url('/de/admin/system-config/edit/drehzettel'));
    await page.locator('input[type=checkbox][id$="_value"]').setChecked(on, {force: true});
    await Promise.all([page.waitForNavigation(), page.locator('.box_drehzettel [type=submit], form [type=submit]').first().click()]);
}

module.exports = {
    'update hint for system administrators, once a day, can be turned off': async ({same, url, signIn}) => {
        const {page, requests} = await overview(signIn, url, 'kim');
        await page.waitForSelector('.kpu-update:visible');
        same(true, (await page.textContent('.kpu-update')).includes('99.0.0'), 'names the version');
        await page.goto(url('/de/drehzettel/'));
        same([VERSIONS], requests, 'one request, no parameters');

        await setting(page, url, false);
        await page.goto(url('/de/drehzettel/'));
        same(0, await page.locator('.kpu-update').count(), 'turned off');
        await setting(page, url, true);
        await page.goto(url('/de/drehzettel/'));
        same(1, await page.locator('.kpu-update').count(), 'turned on again');
    },

    'no update hint for others': async ({same, url, signIn}) => {
        const {page, requests} = await overview(signIn, url, 'lea');
        same([0, []], [await page.locator('.kpu-update').count(), requests], 'nothing shown, nothing fetched');
    },
};
