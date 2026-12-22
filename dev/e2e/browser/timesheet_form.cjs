// Kimai's own pages with the plugin's script (views/theme/timesheet_form.html.twig).

const visibleRows = (page) => page.locator('.dz-form-row:visible').count();

async function pick(page, field, label) {
    await page.locator(`select[id$="_${field}"]`).evaluate((select, text) => {
        const option = [...select.options].find((o) => text === null ? o.value === '' : o.text.includes(text));
        select.tomselect ? select.tomselect.setValue(option.value) : (select.value = option.value, select.dispatchEvent(new Event('change', {bubbles: true})));
    }, label);
}

module.exports = {
    'entry form shows the film fields for a project with an engagement': async ({same, url, signIn}) => {
        const page = await signIn('mia');
        await page.goto(url('/de/timesheet/create'));
        same(0, await visibleRows(page), 'fields without a project');

        await pick(page, 'project', 'E2E Musterfilm');
        await page.waitForSelector('.dz-detect-banner');
        same(true, (await page.locator('.dz-detect-banner').textContent()).includes('TV FFS'), 'banner names the ruleset');
        same(true, await visibleRows(page) > 0, 'fields appear');
        same(1, await page.locator('fieldset.dz-field-group:visible > legend').count(), 'in one group');

        await pick(page, 'project', null);
        await page.waitForSelector('.dz-detect-banner', {state: 'detached'});
        same(0, await visibleRows(page), 'fields without a project again');
    },

    'working times page marks film days': async ({same, url, signIn}) => {
        const page = await signIn('mia');
        await page.goto(url('/de/contract?date=2026-03-01'));
        same(2, await page.locator('td.kpu-day[data-kpu-day="entity"]').count(), 'marked days');
    },
};
