// Kimai's own pages with the plugin's script (views/theme/timesheet_form.html.twig).

const visibleRows = (page) => page.locator('.dz-form-row:visible').count();

async function pick(page, field, label) {
    await page.locator(`select[id$="_${field}"]`).evaluate((select, text) => {
        const option = [...select.options].find((o) => text === null ? o.value === '' : o.text.includes(text));
        select.tomselect ? select.tomselect.setValue(option.value) : (select.value = option.value, select.dispatchEvent(new Event('change', {bubbles: true})));
    }, label);
}

/** Id of the newest entry in Kimai's own list. */
async function lastEntry(page, url) {
    await page.goto(url('/de/timesheet/?daterange='));
    const href = await page.locator('[data-href*="/timesheet/"][data-href$="/edit"], a[href*="/timesheet/"][href$="/edit"]').first().evaluate((e) => e.dataset.href || e.getAttribute('href'));
    return href.match(/timesheet\/(\d+)\/edit/)[1];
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

    'switching "shooting day" off takes the entry out of the week, on brings it back': async ({same, week, url, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        const workOf = () => page.locator('tfoot td').nth(2).textContent();
        const work = await workOf();
        same(2, await page.locator('tr.dz-day').count(), 'days before');

        const entry = await lastEntry(page, url);
        const flip = async (on) => {
            await page.goto(url(`/de/timesheet/${entry}/edit`));
            await page.locator('input[type=checkbox][id$="_drehzettelFilmDay"]').setChecked(on, {force: true});
            await Promise.all([page.waitForNavigation(), page.locator('form[name^="timesheet"] [type=submit]').first().click()]);
            await page.goto(week);
        };

        await flip(false);
        same(1, await page.locator('tr.dz-day').count(), 'one day left');
        same(true, (await page.locator('tbody').textContent()).includes('Kein Drehtag'), 'the day says why');
        await page.goto(url(`/de/timesheet/${entry}/edit`));
        same(false, await page.locator('input[type=checkbox][id$="_drehzettelFilmDay"]').isChecked(), 'the form remembers');

        await flip(false); // saved once more, still off
        same(1, await page.locator('tr.dz-day').count(), 'still one day');
        await flip(true);
        same([2, work], [await page.locator('tr.dz-day').count(), await workOf()], 'as before');
    },

    'working times page marks film days': async ({same, url, signIn}) => {
        const page = await signIn('mia');
        await page.goto(url('/de/contract?date=2026-03-01'));
        same(2, await page.locator('td.kpu-day[data-kpu-day="entity"]').count(), 'marked days');
    },
};
