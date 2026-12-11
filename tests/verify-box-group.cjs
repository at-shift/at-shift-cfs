// Run in both Classic and Block editor modes on a disposable local WordPress.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
for (const key of ['WP_PATH', 'WP_CLI_PATH', 'WP_TEST_URL', 'WP_TEST_USER', 'WP_TEST_PASSWORD']) {
    assert.ok(process.env[key], `${key} is required`);
}
const { chromium } = require('playwright');
const base = process.env.WP_TEST_URL;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
const wp = (...args) => execFileSync(process.env.PHP_BINARY || 'php', [process.env.WP_CLI_PATH, `--path=${process.env.WP_PATH}`, ...args], { encoding: 'utf8' }).trim();
const fixture = action => JSON.parse(wp('eval-file', path.join(__dirname, 'fixtures/box-group.php'), action));
let browser;
(async () => {
    const f = fixture('reset');
    browser = await chromium.launch({ headless: true, executablePath: process.env.BROWSER_EXECUTABLE_PATH });
    const page = await browser.newPage({ viewport: { width: 1440, height: 1100 }, hasTouch: true });
    page.setDefaultTimeout(30000);
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog', d => d.accept());
    await page.goto(`${base}/wp-login.php`);
    await page.waitForTimeout(300);
    await page.locator('#user_login').fill(process.env.WP_TEST_USER);
    await page.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);
    await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    const box = `.field-${f.names.contact_box} > .cfs_box > .cfs-box`;
    const rows = '.field-items > .cfs_loop > .loop_wrapper';
    async function openPost() {
        await page.goto(`${base}/wp-admin/post.php?post=${f.post}&action=edit`);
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
        const meta = page.locator('.postbox').filter({ has: page.locator(box) });
        if ((await meta.getAttribute('class')).split(' ').includes('closed')) await meta.locator('.handlediv').click();
        await page.locator(box).waitFor({ state: 'visible' });
        await page.waitForFunction(() => !!window.CFS?.validate_all_fields && !!jQuery('.field-items > .cfs_loop').data('ui-sortable'), null, { timeout: 30000 });
    }
    async function save() {
        if (await page.locator('body.block-editor-page').count()) {
            await page.evaluate(async () => { await wp.data.dispatch('core/editor').savePost(); });
            await page.waitForFunction(() => !wp.data.select('core/edit-post').isSavingMetaBoxes());
        } else await Promise.all([page.waitForNavigation(), page.locator('#save-post').click()]);
        await openPost();
        return fixture('read').values;
    }
    await openPost();
    assert.equal(await page.locator(`${box} > .cfs-box-title`).textContent(), 'Contact details');
    assert.equal(await page.locator(`${box} > .cfs-box-notes`).textContent(), 'Related contact fields, kept together.');
    assert.equal(await page.locator(`.field-${f.names.contact_box} > label`).count(), 0);
    assert.equal(await page.locator('.field-contact_name input').inputValue(), 'Alex');
    assert.equal(await page.locator(`.field-${f.names.blank_box} .cfs-box-title`).count(), 0);
    assert.equal(await page.locator(`${rows} .cfs-box-notes`).count(), 2);
    assert.equal(await page.locator(`input[name="cfs[input][${f.ids.contact_box}][value]"]`).count(), 0);

    for (const width of [1440, 820, 375]) {
        await page.setViewportSize({ width, height: 1100 });
        await page.waitForTimeout(300); // TinyMCE and the Block editor resize their toolbars asynchronously.
        const dimensions = await page.locator(box).evaluate(node => {
            const b = node.getBoundingClientRect();
            return { width: b.width, overflow: node.scrollWidth - node.clientWidth,
                contained: Array.from(node.querySelectorAll('.cfs-box-fields > .field > .cfs_text input, .cfs-box-fields > .field > .cfs_email input')).every(input => {
                    const r = input.getBoundingClientRect();
                    return r.x >= b.x && r.right <= b.right + 1;
                }) };
        });
        if (process.env.SCREENSHOT_DIR) await page.locator(box).screenshot({ path: path.join(process.env.SCREENSHOT_DIR, `box-${width}.png`) });
        if (dimensions.overflow > 1) console.error(await page.locator(box).evaluate(node => {
            const right = node.getBoundingClientRect().right;
            return Array.from(node.querySelectorAll('*')).filter(child => child.getBoundingClientRect().right > right + 1).slice(0, 12).map(child => ({
                tag: child.tagName, class: child.className, style: child.getAttribute('style'),
                width: child.getBoundingClientRect().width, maxWidth: getComputedStyle(child).maxWidth
            }));
        }));
        assert.ok(dimensions.width > 100 && dimensions.overflow <= 1 && dimensions.contained, `${width}: Box and fields fit: ${JSON.stringify(dimensions)}`);
    }
    console.log('PASS: boxed labels/notes, no duplicated headings, blank/empty boxes and 1440/820/375px layout');

    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.locator('.field-contact_name input').fill('');
    assert.equal(await page.evaluate(() => CFS.validate_all_fields()), false);
    assert.equal(await page.locator('.field-contact_name.cfs-field-invalid').count(), 1);
    await page.locator('.field-contact_name input').fill('Updated contact');
    const selector = page.locator(`.field-${f.names.contact_condition} > .cfs_conditional select.cfs-conditional-selector`);
    await page.locator('.field-contact_detail input').fill('');
    assert.equal(await page.evaluate(() => CFS.validate_all_fields()), false);
    await selector.selectOption('hide');
    assert.equal(await page.evaluate(() => CFS.validate_all_fields()), true);
    await selector.selectOption('show');
    await page.locator('.field-contact_detail input').fill('Updated note');
    console.log('PASS: required validation inside Box and conditional branches');

    await page.waitForFunction(() => {
        const node = document.querySelector('.field-contact_body textarea');
        return node && window.tinymce?.get(node.id)?.initialized;
    });
    await page.evaluate(() => tinymce.get(document.querySelector('.field-contact_body textarea').id).setContent('<p>Edited contact body</p>'));
    const b = page.locator(rows).nth(1);
    await b.locator('.field-item_title input').fill('B edited');
    await page.evaluate(selector => {
        const node = document.querySelectorAll(selector)[1].querySelector('.field-item_body textarea');
        tinymce.get(node.id).setContent('<p>B edited body</p>');
    }, rows);
    await page.locator(`${rows} > .cfs_loop_head.open .cfs_toggle_field`).evaluateAll(nodes => nodes.forEach(n => n.click()));
    await b.locator(':scope > .cfs_loop_head .cfs_loop_move_up').tap();
    await page.locator('.field-items > .cfs_loop > .table_footer > .cfs_add_field').click();
    const last = page.locator(rows).last();
    assert.equal(await last.locator('.field-item_title input').inputValue(), 'New item');
    await last.locator('.field-item_title input').fill('C');
    await last.locator('.field-item_detail input').fill('C note');
    const saved = await save();
    assert.equal(saved.contact_name, 'Updated contact');
    assert.equal(saved.contact_detail, 'Updated note');
    assert.match(saved.contact_body, /Edited contact body/);
    assert.deepEqual(saved.items.map(r => r.item_title), ['B edited', 'A', 'C']);
    assert.match(saved.items[0].item_body, /B edited body/);
    assert.equal(saved.items[0].item_detail, 'B note');
    assert.equal(saved.items[2].item_detail, 'C note');
    assert.equal(saved.control, 'UNCHANGED');
    assert.equal(saved.accordion_text, 'Accordion value');
    assert.equal(saved.conditional_text, 'Conditional value');
    console.log('PASS: Loop Box reorder/add/save/reload, rich-text preservation and independent values');

    // Exercise the real field group editor, including a newly created Box and child.
    await page.goto(`${base}/wp-admin/post.php?post=${f.group}&action=edit`);
    await page.locator('#cfs_fields .table_footer .cfs_add_field').click();
    const item = page.locator('#cfs_fields > .inside > ul.fields > li').last();
    await item.locator(':scope > .field .field_type select').selectOption('box');
    assert.equal(await item.locator(':scope > .field .field_option:visible').count(), 0);
    await item.locator(':scope > .field input[name$="[label]"]').fill('New editor box');
    assert.ok((await item.getAttribute('class')).includes('cfs-structure-box'));
    assert.equal(await item.locator(':scope > ul .cfs-structure-child-warning').count(), 1);
    await item.locator(':scope > .field .cfs_add_field_below').click();
    const child = item.locator(':scope > ul > li').filter({ has: page.locator('.field') }).last();
    await child.locator('input[name$="[label]"]').fill('Editor child');
    await child.locator('input[name$="[label]"]').press('Tab');
    await child.locator('input.cfs-editable-field-name').fill('editor_child');
    await Promise.all([page.waitForNavigation(), page.locator('#publish').click()]);
    const definition = fixture('read').fields;
    const createdBox = definition.find(field => field.label === 'New editor box');
    const createdChild = definition.find(field => field.name === 'editor_child');
    assert.equal(createdBox.type, 'box');
    assert.match(createdBox.name, /^box\d+$/);
    assert.equal(createdChild.parent_id, createdBox.id);
    assert.equal(await page.locator('.cfs-structure-badge-box').count() > 0, true);
    assert.deepEqual(errors, []);
    console.log('PASS: editor creates/saves Box with generated name, nested child and structural badge');
})().catch(e => { console.error(e); process.exitCode = 1; }).finally(async () => { if (browser) await browser.close(); });
