// Uses the disposable local environment documented in verify-loop-touch.cjs.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
const base = process.env.WP_TEST_URL;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
function wp(...args) {
    return execFileSync(process.env.PHP_BINARY || 'php', [process.env.WP_CLI_PATH,
        `--path=${process.env.WP_PATH}`, ...args], { encoding: 'utf8' }).trim();
}
const data = action => JSON.parse(wp('eval-file', path.join(__dirname, 'fixtures/field-ui-smoke.php'), action));
let browser;
(async () => {
    browser = await chromium.launch({ headless: true, executablePath: process.env.BROWSER_EXECUTABLE_PATH });
    const page = await browser.newPage({ viewport: { width: 1440, height: 1100 }, hasTouch: true });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', dialog => dialog.accept());
    await page.goto(`${base}/wp-login.php`);
    await page.waitForTimeout(300);
    await page.locator('#user_login').fill(process.env.WP_TEST_USER);
    await page.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);
    await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    async function openPost(post) {
        await page.goto(`${base}/wp-admin/post.php?post=${post}&action=edit`);
        if (await page.locator('body.block-editor-page').count()) {
            const welcome = page.getByRole('dialog').getByRole('button', { name: 'Close', exact: true });
            const panel = page.getByRole('button', { name: 'Meta Boxes', exact: true });
            await welcome.or(panel).first().waitFor();
            if (await welcome.isVisible()) await welcome.click();
            if (await panel.getAttribute('aria-expanded') === 'false') { await panel.focus(); await page.keyboard.press('Enter'); }
        }
        await page.locator('.field-smoke_text input').waitFor();
    }
    async function save() {
        if (await page.locator('body.block-editor-page').count()) {
            await page.evaluate(async () => { await wp.data.dispatch('core/editor').savePost(); });
            await page.waitForFunction(() => !wp.data.select('core/edit-post').isSavingMetaBoxes());
        } else await Promise.all([page.waitForNavigation(), page.locator('#save-post').click()]);
    }
    let fixture;
    for (const mode of ['reset', 'with-loop']) {
        fixture = data(mode);
        await openPost(fixture.post);
        const values = { text: 'Text edited', area: 'First line\nSecond line', number: '42', email: 'test@example.test', url: 'https://example.test/path', date: '2026-12-05', left: 'Left edited', right: 'Right edited' };
        for (const [name, value] of Object.entries(values)) await page.locator(`.field-smoke_${name} ${name === 'area' ? 'textarea' : 'input'}`).fill(value);
        await page.locator('.field-smoke_date input').press('End');
        await page.locator('.field-smoke_date input').press('Tab');
        await page.locator('.field-smoke_check input[type=checkbox]').check();
        await page.locator('.field-smoke_radio input[value=b]').check();
        await page.locator('.field-smoke_select select').selectOption('b');
        await page.frameLocator('.field-smoke_rich iframe').locator('body').fill('Rich body edited.');
        await page.locator('.field-smoke_accordion .cfs-accordion-toggle').tap();
        await page.locator('.field-smoke_inside input').fill('Accordion edited');
        await page.locator('.field-smoke_condition input[value=b]').check();
        assert.equal(await page.locator('.field-smoke_branch_a').isVisible(), false);
        await page.locator('.field-smoke_branch_b input').fill('Branch B edited');
        const gallery = page.locator('.field-smoke_gallery .cfs-gallery-item');
        await page.evaluate(() => {
            const id = document.querySelector('.field-smoke_rich .wysiwyg').id;
            window.originalRichEditor = tinyMCE.get(id);
            window.originalRichBody = window.originalRichEditor.getBody();
        });
        await gallery.first().scrollIntoViewIfNeeded();
        await page.waitForTimeout(300);
        assert.deepEqual(await gallery.evaluateAll(nodes => nodes.map(node => Number(node.dataset.id))), fixture.images);
        const b = await gallery.nth(1).boundingBox();
        await page.mouse.move(b.x + 16, b.y + 16);
        await page.mouse.down();
        await page.mouse.move(b.x + 16, b.y + 21, { steps: 3 });
        await page.waitForTimeout(100);
        const target = await gallery.nth(0).boundingBox();
        await page.mouse.move(target.x + 16, target.y + 3, { steps: 20 });
        await page.mouse.up();
        assert.deepEqual(await gallery.evaluateAll(nodes => nodes.map(node => Number(node.dataset.id))), [...fixture.images].reverse());
        assert.equal(await page.evaluate(() => {
            const id = document.querySelector('.field-smoke_rich .wysiwyg').id;
            return tinyMCE.get(id) === window.originalRichEditor && tinyMCE.get(id).getBody() === window.originalRichBody;
        }), true, 'Sorting the gallery must not recreate an unrelated rich-text editor');
        await page.locator('.field-smoke_file input.remove').tap();
        await page.locator('.field-smoke_file input.add').tap();
        await page.locator('.media-modal').waitFor();
        await page.locator('.media-modal-close').click();
        await save();
        await openPost(fixture.post);
        const result = data('read'), saved = result.values;
        for (const [name, value] of Object.entries(values)) assert.equal(String(saved[`smoke_${name}`]).replace(/\r\n/g, '\n'), value);
        assert.equal(Number(saved.smoke_check), 1);
        assert.equal(saved.smoke_radio, 'b');
        assert.deepEqual(saved.smoke_select, { b: 'Choice B' });
        assert.match(saved.smoke_rich, /Rich body edited/);
        assert.equal(saved.smoke_inside, 'Accordion edited');
        assert.equal(saved.smoke_condition, 'b');
        assert.equal(saved.smoke_branch_b, 'Branch B edited');
        assert.deepEqual(saved.smoke_gallery.map(Number), [...fixture.images].reverse());
        assert.ok(!saved.smoke_file);
        assert.match(result.content, /Native body untouched/);
        if (mode === 'with-loop') assert.equal(saved.smoke_loop[0].smoke_loop_text, 'Loop control');
        console.log(`PASS: ${mode}, scalar/choice/date fields, rich text, horizontal/accordion/conditional groups, gallery reorder, file removal/media dialog, save and reload`);
    }
    await page.goto(`${base}/wp-admin/post.php?post=${fixture.group}&action=edit`);
    const list = '#cfs_fields .fields';
    const actualList = await page.locator(list).count() ? list : '.cfs_fields .fields';
    const handles = page.locator(`${actualList} > li > .field .field_order`);
    await handles.nth(1).scrollIntoViewIfNeeded();
    const first = await handles.nth(0).boundingBox(), second = await handles.nth(1).boundingBox();
    await page.mouse.move(second.x + second.width / 2, second.y + second.height / 2);
    await page.mouse.down();
    await page.mouse.move(first.x + first.width / 2, first.y + 2, { steps: 20 });
    await page.mouse.up();
    await Promise.all([page.waitForNavigation(), page.locator('#publish').click()]);
    assert.deepEqual(data('read').fields.slice(0, 2).map(field => field.name), ['smoke_area', 'smoke_text']);
    assert.deepEqual(errors, []);
    console.log('PASS: field definition mouse reorder and save, no browser errors');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(async () => { if (browser) await browser.close(); });
