// The week page asks before unsaved input is lost, and only then.

// Follows the link to the next week; true when the browser asked first.
async function leaves(page) {
    let asked = false;
    page.once('dialog', async (dialog) => {
        asked = dialog.type() === 'beforeunload';
        await dialog.accept();
    });
    await Promise.all([page.waitForURL(/\/week\/2026\/11/), page.click('a[href*="/week/2026/11"]')]);
    page.removeAllListeners('dialog');
    return asked;
}

async function edit(page, date) {
    await page.click(`tr[data-key="${date}"] .dz-edit-toggle`);
    return page.locator(`[name="day[${date}][note]"]`);
}

module.exports = {
    'week page asks before losing input': async ({same, week, signIn}) => {
        const page = await signIn('mia');

        await page.goto(week);
        same(false, await leaves(page), 'nothing changed');

        await page.goto(week);
        await edit(page, '2026-03-02');
        same(false, await leaves(page), 'row opened, nothing changed');

        await page.goto(week);
        await (await edit(page, '2026-03-02')).fill('Umbau');
        same(true, await leaves(page), 'note changed');

        await page.goto(week);
        await edit(page, '2026-03-02');
        await page.selectOption('[name="day[2026-03-02][type]"]', 'travel');
        same(true, await leaves(page), 'day type changed');

        await page.goto(week);
        const note = await edit(page, '2026-03-02');
        await note.fill('Umbau');
        await note.fill('Regen');
        same(false, await leaves(page), 'change taken back');
    },

    'week page does not ask when saving': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        await (await edit(page, '2026-03-02')).fill('Umbau');

        let asked = false;
        page.on('dialog', async (dialog) => {
            asked = true;
            await dialog.accept();
        });
        await Promise.all([page.waitForResponse((r) => r.url().includes('/save')), page.click('tr[data-key="2026-03-02"] .dz-edit-toggle')]);
        await page.waitForLoadState();
        same(false, asked, 'while saving');
        same('Umbau', await page.locator('[name="day[2026-03-02][note]"]').inputValue(), 'saved');
        same(false, await leaves(page), 'after saving');
    },

    'week page asks again after a stopped save': async ({same, week, signIn}) => {
        const page = await signIn('mia');
        await page.goto(week);
        const note = await edit(page, '2026-03-02');
        await note.fill('Umbau');

        await page.route('**/save', (route) => route.fulfill({status: 204})); // the page stays, as after "stop"
        await page.click('tr[data-key="2026-03-02"] .dz-edit-toggle');
        await note.fill('Umbau 2');
        same(true, await leaves(page), 'input after the stopped save');
    },
};
