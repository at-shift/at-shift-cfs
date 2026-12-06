// Run against a disposable local WordPress installation, in both editor modes.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
for (const key of ['WP_PATH', 'WP_CLI_PATH', 'WP_TEST_URL', 'WP_TEST_USER', 'WP_TEST_PASSWORD']) {
    assert.ok(process.env[key], `${key} is required`);
}
const base = process.env.WP_TEST_URL;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
function wp(...args) {
    return execFileSync(process.env.PHP_BINARY || 'php', [process.env.WP_CLI_PATH,
        `--path=${process.env.WP_PATH}`, ...args], { encoding: 'utf8' }).trim();
}
const fixture = action => JSON.parse(wp('eval-file', path.join(__dirname, 'fixtures/loop-reorder.php'), action));
const field = '.field-parents';
const loop = `${field} > .cfs_loop`;
const rows = `${loop} > .loop_wrapper`;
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
            if (await panel.getAttribute('aria-expanded') === 'false') {
                await panel.focus();
                await page.keyboard.press('Enter');
            }
        }
        const metabox = page.locator('.postbox').filter({ has: page.locator(field) });
        if ((await metabox.getAttribute('class')).split(' ').includes('closed')) await metabox.locator('.handlediv').click();
        await page.waitForFunction(selector => !!jQuery(selector).data('ui-sortable'), loop);
    }
    async function collapseRows() {
        await page.locator(`${rows} > .cfs_loop_head.open .cfs_toggle_field`).evaluateAll(nodes => {
            nodes.forEach(node => node.click());
        });
    }
    async function layout() {
        return page.locator(field).evaluate(node => {
            const rect = el => {
                const b = el.getBoundingClientRect();
                return { x: b.x, y: b.y, width: b.width, right: b.right, bottom: b.bottom };
            };
            const container = node.querySelector(':scope > .cfs_loop');
            return {
                toggle: rect(node.querySelector(':scope > .cfs_loop_toggle')),
                loop: rect(container),
                rows: Array.from(container.children).filter(el => el.classList.contains('loop_wrapper')).map(rect),
            };
        });
    }
    const cases = ['none', 'label', 'notes', 'both', 'required', 'empty'];
    for (const mode of cases) {
        const post = fixture(`layout-${mode}`).post;
        await openPost(post);
        assert.equal(await page.locator(`${field} > label`).count(), ['label', 'both', 'required'].includes(mode) ? 1 : 0);
        assert.equal(await page.locator(`${field} > p.notes`).count(), ['notes', 'both'].includes(mode) ? 1 : 0);
        if (mode === 'empty') {
            assert.equal(await page.locator(rows).count(), 0);
            await page.locator(`${loop} > .table_footer > .cfs_add_field`).tap();
            await page.locator(`${rows} > .cfs_loop_body > .field-parent_label input`).fill('New row');
        }
        await collapseRows();
        for (const width of [1440, 820, 375]) {
            await page.setViewportSize({ width, height: 1100 });
            const bounds = await layout();
            if (process.env.EXPECT_BROKEN === '1') {
                assert.equal(mode, 'none');
                assert.ok(bounds.rows[0].width < bounds.loop.width - 10, 'Released CSS must reproduce the first-row squeeze');
                assert.ok(Math.abs(bounds.rows[1].width - bounds.loop.width) <= 1);
                console.log('REPRODUCED: only the first row is narrowed by the visibility icon when the heading and notes are absent.');
                return;
            }
            assert.ok(bounds.loop.y >= bounds.toggle.bottom + 7, `${mode}/${width}: loop must clear the visibility icon with a gap`);
            for (const row of bounds.rows) {
                assert.ok(Math.abs(row.width - bounds.loop.width) <= 1, `${mode}/${width}: row must retain the full loop width`);
                assert.ok(Math.abs(row.x - bounds.loop.x) <= 1, `${mode}/${width}: row start must align`);
            }
            for (const action of await page.locator(`${rows} > .cfs_loop_head .cfs_loop_actions`).all()) {
                const b = await action.boundingBox();
                const parent = await action.locator('..').boundingBox();
                assert.ok(b.x >= parent.x && b.x + b.width <= parent.x + parent.width + 1);
            }
            if (process.env.SCREENSHOT_DIR && ['none', 'both'].includes(mode)) {
                await page.locator(field).scrollIntoViewIfNeeded();
                await page.waitForTimeout(200);
                await page.locator(field).screenshot({ path: path.join(process.env.SCREENSHOT_DIR, `loop-heading-${mode}-${width}.png`) });
            }
        }
        await page.locator(`${field} > .cfs_loop_toggle`).tap();
        assert.equal(await page.locator(`${rows} > .cfs_loop_body.open`).count(), await page.locator(rows).count());
        await page.locator(`${field} > .cfs_loop_toggle`).tap();
        assert.equal(await page.locator(`${rows} > .cfs_loop_body.open`).count(), 0);
        console.log(`PASS: ${mode}, full-width rows at 1440/820/375px and visibility toggle`);
    }

    const post = fixture('layout-none').post;
    await openPost(post);
    await collapseRows();
    await page.locator(`${rows}:nth-child(2) > .cfs_loop_head .cfs_loop_move_up`).tap();
    if (await page.locator('body.block-editor-page').count()) {
        await page.evaluate(async () => { await wp.data.dispatch('core/editor').savePost(); });
        await page.waitForFunction(() => !wp.data.select('core/edit-post').isSavingMetaBoxes());
    } else await Promise.all([page.waitForNavigation(), page.locator('#save-post').click()]);
    await openPost(post);
    const saved = fixture('read');
    assert.deepEqual(saved.parents.map(row => row.parent_label), ['B', 'A']);
    assert.deepEqual(saved.parents[0].children.map(row => row.child_text), ['B1', 'B2']);
    assert.equal(saved.independent[0].control_text, 'CONTROL');
    assert.deepEqual(errors, []);
    console.log('PASS: headingless Loop arrow reorder, save/reload and nested API values');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(async () => { if (browser) await browser.close(); });
