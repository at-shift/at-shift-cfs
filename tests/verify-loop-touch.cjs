// Touch emulation is not a substitute for testing an actual older iPad.
// Uses the same disposable local WordPress fixture as verify-loop-reorder.cjs.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
for (const key of ['WP_PATH', 'WP_CLI_PATH', 'WP_TEST_URL', 'WP_TEST_USER', 'WP_TEST_PASSWORD']) {
    assert.ok(process.env[key], `${key} is required`);
}
const base = process.env.WP_TEST_URL;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
const fixture = path.join(__dirname, 'fixtures/loop-reorder.php');
function wp(...args) {
    return execFileSync(process.env.PHP_BINARY || 'php', [process.env.WP_CLI_PATH,
        `--path=${process.env.WP_PATH}`, ...args], { encoding: 'utf8' }).trim();
}
const data = action => JSON.parse(wp('eval-file', fixture, action));
const outer = '.field-parents > .cfs_loop';
const rows = `${outer} > .loop_wrapper`;
const head = row => `${rows}:nth-child(${row}) > .cfs_loop_head`;
let browser;
let page;
(async () => {
    browser = await chromium.launch({ headless: true, executablePath: process.env.BROWSER_EXECUTABLE_PATH });
    page = await browser.newPage({ viewport: { width: 820, height: 1180 }, hasTouch: true });
    const errors = [];
    page.on('pageerror', error => { errors.push(error.message); console.error('Browser error:', error.message); });
    page.on('dialog', dialog => dialog.accept());
    await page.goto(`${base}/wp-login.php`);
    await page.waitForTimeout(300); // WordPress's delayed login focus.
    await page.locator('#user_login').fill(process.env.WP_TEST_USER);
    await page.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);
    await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    async function expand() {
        if (await page.locator('body.block-editor-page').count()) {
            const welcome = page.getByRole('dialog').getByRole('button', { name: 'Close', exact: true });
            const panel = page.getByRole('button', { name: 'Meta Boxes', exact: true });
            await welcome.or(panel).first().waitFor();
            if (await welcome.isVisible()) await welcome.click();
            await panel.waitFor();
            if (await panel.getAttribute('aria-expanded') === 'false') {
                await panel.focus();
                await page.keyboard.press('Enter');
            }
        }
        const metabox = page.locator('.postbox').filter({ has: page.locator('.field-parents') });
        if ((await metabox.getAttribute('class')).split(' ').includes('closed')) await metabox.locator('.handlediv').click();
    }
    async function reset(action = 'reset') {
        const post = data(action).post;
        await page.goto(`${base}/wp-admin/post.php?post=${post}&action=edit`);
        await expand();
        await page.waitForFunction(selector => !!jQuery(selector).data('ui-sortable'), outer);
        await page.waitForTimeout(500);
    }
    async function save() {
        if (await page.locator('body.block-editor-page').count()) {
            await page.evaluate(async () => { await wp.data.dispatch('core/editor').savePost(); });
            await page.waitForFunction(() => !wp.data.select('core/edit-post').isSavingMetaBoxes());
        } else await Promise.all([page.waitForNavigation(), page.locator('#save-post').click()]);
        await page.reload();
        await expand();
        const result = data('read');
        assert.equal(result.independent[0].control_text, 'CONTROL');
        return result.parents;
    }
    async function collapse(selector) {
        await page.locator(`${selector} > .loop_wrapper > .cfs_loop_head`).evaluateAll(nodes => {
            for (const node of nodes) {
                node.classList.remove('open');
                node.nextElementSibling.classList.remove('open');
            }
        });
    }
    async function dragTouch(selector) {
        const client = await page.context().newCDPSession(page);
        await client.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 1 });
        const heads = page.locator(`${selector} > .loop_wrapper > .cfs_loop_head`);
        await heads.nth(1).scrollIntoViewIfNeeded();
        await page.waitForTimeout(300);
        const a = await heads.nth(0).boundingBox();
        const b = await heads.nth(1).boundingBox();
        const x = b.x + 55, start = b.y + b.height / 2, end = a.y + 2;
        if (process.env.DEBUG_TOUCH) {
            console.log('Touch target:', await page.evaluate(({ x, y }) => ({ x, y, target: document.elementFromPoint(x, y).outerHTML.slice(0, 220), touch: jQuery.support.touch, scrollY, scale: visualViewport.scale }), { x, y: start }));
            await page.evaluate(() => {
                window.touchLog = [];
                jQuery(document).on('touchstart touchmove touchend sortstart sortupdate sortstop', event => {
                    window.touchLog.push([event.type, event.target.className]);
                });
            });
        }
        await client.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y: start }] });
        for (let i = 1; i <= 16; i++) {
            await client.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x, y: start + (end - start) * i / 16 }] });
            await page.waitForTimeout(16);
        }
        await client.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
        await client.detach();
        if (process.env.DEBUG_TOUCH) console.log('Touch events:', await page.evaluate(() => window.touchLog));
    }
    await reset();
    await collapse(outer);
    if (process.env.PREVIEW_ONLY) {
        await page.locator(outer).screenshot({ path: path.join(process.env.SCREENSHOT_DIR, 'loop-controls-preview.png') });
        return;
    }
    await dragTouch(outer);
    const labels = () => page.locator(`${rows} > .cfs_loop_body > .field-parent_label input`).evaluateAll(nodes => nodes.map(n => n.value));
    if (process.env.EXPECT_BROKEN === '1') {
        assert.deepEqual(await labels(), ['A', 'B']);
        console.log('REPRODUCED: touch drag leaves row order unchanged on the released version.');
        return;
    }
    assert.deepEqual(await labels(), ['B', 'A']);
    assert.deepEqual((await save()).map(row => row.parent_label), ['B', 'A']);
    console.log('PASS: touch drag, save, reload and API readback');

    await reset();
    await collapse(outer);
    const up = page.locator(`${head(2)} .cfs_loop_move_up`);
    await up.tap();
    assert.deepEqual(await labels(), ['B', 'A']);
    assert.equal(await page.locator(head(1)).evaluate(n => n.classList.contains('open')), false);
    assert.equal(await page.locator(`${head(1)} .cfs_loop_move_up`).getAttribute('aria-disabled'), 'true');
    await page.locator(`${head(1)} .cfs_loop_move_up`).tap({ force: true });
    assert.deepEqual(await labels(), ['B', 'A']);
    await page.locator(`${head(1)} .cfs_loop_move_down`).tap();
    assert.deepEqual(await labels(), ['A', 'B']);
    await page.locator(`${head(2)} .cfs_loop_move_up`).focus();
    await page.keyboard.press('Enter');
    assert.deepEqual(await labels(), ['B', 'A']);
    await page.locator(`${head(1)} .cfs_loop_move_down`).focus();
    await page.keyboard.press('Space');
    assert.deepEqual(await labels(), ['A', 'B']);
    await page.locator(`${head(2)} .cfs_loop_move_up`).tap();
    await page.locator(`${head(1)} .cfs_toggle_field`).tap();
    const inner = `${rows}:nth-child(1) .field-children > .cfs_loop`;
    await collapse(inner);
    await page.locator(`${inner} > .loop_wrapper:nth-child(2) > .cfs_loop_head .cfs_loop_move_up`).tap();
    await page.locator(`${inner} > .table_footer > .cfs_add_field`).tap();
    await page.locator(`${inner} > .loop_wrapper`).last().locator('.field-child_text input').fill('B-button-added');
    let saved = await save();
    assert.deepEqual(saved.map(row => row.parent_label), ['B', 'A']);
    assert.deepEqual(saved[0].children.map(row => row.child_text), ['B2', 'B1', 'B-button-added']);
    assert.deepEqual(saved[1].children.map(row => row.child_text), ['A1', 'A2']);
    console.log('PASS: touch/keyboard buttons, boundaries, collapsed rows, nested move then append');

    await reset();
    await collapse(outer);
    await page.locator(`${outer} > .table_footer > .cfs_add_field`).tap();
    const newRow = `${rows}:nth-child(3)`;
    await page.locator(`${newRow} .field-parent_label input`).fill('NEW');
    const newInner = `${newRow} .field-children > .cfs_loop`;
    await page.locator(`${newInner} > .table_footer > .cfs_add_field`).tap();
    await page.locator(`${newInner} .field-child_text input`).fill('N1');
    await page.locator(`${newInner} > .table_footer > .cfs_add_field`).tap();
    await page.locator(`${newInner} .field-child_text input`).last().fill('N2');
    await collapse(newInner);
    await dragTouch(newInner);
    await page.locator(`${newRow} > .cfs_loop_head .cfs_loop_move_up`).tap();
    saved = await save();
    assert.deepEqual(saved.map(row => row.parent_label), ['A', 'NEW', 'B']);
    assert.deepEqual(saved[1].children.map(row => row.child_text), ['N2', 'N1']);
    console.log('PASS: newly added nested loops support touch drag and parent buttons');

    await reset('reset-rich');
    const bodyB = page.frameLocator(`${rows}:nth-child(2) .field-parent_body iframe`).locator('body');
    await bodyB.fill('B edited before moving');
    await page.locator(`${head(2)} .cfs_loop_move_up`).tap();
    const movedBody = page.frameLocator(`${rows}:nth-child(1) .field-parent_body iframe`).locator('body');
    await movedBody.waitFor();
    assert.match(await movedBody.innerText(), /B edited before moving/);
    await movedBody.fill('B edited after moving');
    saved = await save();
    assert.deepEqual(saved.map(row => row.parent_label), ['B', 'A']);
    assert.match(saved[0].parent_body, /B edited after moving/);
    assert.match(saved[1].parent_body, /A original body/);
    console.log('PASS: unsaved WYSIWYG text survives button move, further editing and save');

    // A failed touch bridge must not prevent the non-dragging fallback.
    await page.route('**/jquery.ui.touch-punch*', route => route.abort());
    await reset();
    await collapse(outer);
    await page.locator(`${head(2)} .cfs_loop_move_up`).tap();
    assert.deepEqual((await save()).map(row => row.parent_label), ['B', 'A']);
    await page.unroute('**/jquery.ui.touch-punch*');
    console.log('PASS: arrow buttons still work when the touch bridge cannot load');

    for (const width of [820, 375]) {
        await page.setViewportSize({ width, height: 1180 });
        await collapse(outer);
        await page.locator(outer).scrollIntoViewIfNeeded();
        for (const button of await page.locator(`${head(1)} .cfs_loop_actions button`).all()) {
            const box = await button.boundingBox();
            assert.ok(box.width >= 44 && box.height >= 44);
            const container = await page.locator(head(1)).boundingBox();
            assert.ok(box.x >= container.x && box.x + box.width <= container.x + container.width + 1);
        }
        if (process.env.SCREENSHOT_DIR) await page.locator(outer).screenshot({ path: path.join(process.env.SCREENSHOT_DIR, `loop-controls-${width}.png`) });
    }
    assert.deepEqual(errors, []);
    console.log('PASS: tablet/mobile button sizing, containment, no browser errors');
})().catch(async error => {
    console.error(error);
    if (page && process.env.SCREENSHOT_DIR) await page.screenshot({ path: path.join(process.env.SCREENSHOT_DIR, 'touch-failure.png') });
    process.exitCode = 1;
}).finally(async () => { if (browser) await browser.close(); });
