// The week page's edit mode and layout (week.html.twig, _week_day_edit.html.twig).

const DAY = '2026-03-02';
const FIELDS = `#dz-edit-${DAY}`;

const open = (page) => page.click(`tr[data-key="${DAY}"] .dz-edit-toggle`);
const field = (page, name) => page.locator(`[name="day[${DAY}][${name}]"].dz-field`);

/** Pixels the page and the table are wider than their frame. */
const overflow = (page) => page.evaluate(() => {
    const table = document.querySelector('.kpu-table-wrap');
    return [document.documentElement.scrollWidth - window.innerWidth, table.scrollWidth - table.clientWidth];
});

module.exports = {
    'week edit mode opens one day and cancel takes its input back': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        same(false, await page.locator(FIELDS).isVisible(), 'closed at first');

        await open(page);
        same([true, 'true'], [await page.locator(FIELDS).isVisible(), await page.getAttribute(`tr[data-key="${DAY}"] .dz-edit-toggle`, 'aria-expanded')], 'open');

        const catering = (days) => page.waitForFunction((text) => document.querySelector('tfoot').textContent.includes(text), `${days} × Catering`);
        await field(page, 'break').fill('30');
        await field(page, 'catering').check();
        await catering(1);

        await page.click(`${FIELDS} .dz-edit-cancel`);
        same(false, await page.locator(FIELDS).isVisible(), 'closed again');
        same(['', false], [await field(page, 'break').inputValue(), await field(page, 'catering').isChecked()], 'input taken back');
        await catering(0);
    },

    'week edit mode saves from the button in the row': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        await open(page);
        await field(page, 'shooting_day').fill('12');
        await Promise.all([page.waitForNavigation(), page.click(`${FIELDS} button[type=submit]`)]);
        same('12', await field(page, 'shooting_day').inputValue(), 'stored');
    },

    'week edit mode opens the day whose input keeps it from being saved': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        await open(page);
        await field(page, 'break').fill('900');
        await page.click('tr.dz-day:not(.dz-editing) .dz-edit-toggle');
        same(false, await page.locator(FIELDS).isVisible(), 'closed with a wrong value');
        await page.locator('.dz-edit-row:visible button[type=submit]').click();
        same(true, await page.locator(FIELDS).isVisible(), 'opened, the browser can show its message');
    },

    'week edit mode asks to shorten a note over the limit, it does not cut it': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        await open(page);
        const note = field(page, 'note');
        await note.evaluate((area) => { area.defaultValue = 'x'.repeat(area.maxLength + 100); });
        await note.press('End');
        await note.press('Backspace');
        await page.click(`${FIELDS} button[type=submit]`);
        same([true, true, 599], await note.evaluate((area) => [area.isConnected, area.validity.tooLong, area.value.length]), 'not sent');
    },

    'week fits a phone and a laptop': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        for (const width of [390, 1280]) {
            await page.setViewportSize({width, height: 900});
            await page.goto(week);
            same([0, 0], await overflow(page), `${width} px, reading`);
            await open(page);
            same([0, 0], await overflow(page), `${width} px, editing`);
        }
    },
};
