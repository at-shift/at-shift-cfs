// Real field-editor drag/drop followed by additions, saves and value readback.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
for (const key of ['WP_PATH', 'WP_CLI_PATH', 'WP_TEST_URL', 'WP_TEST_USER', 'WP_TEST_PASSWORD']) assert.ok(process.env[key], key);
const base = process.env.WP_TEST_URL;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
const wp = (...args) => execFileSync(process.env.PHP_BINARY || 'php', [process.env.WP_CLI_PATH, `--path=${process.env.WP_PATH}`, ...args], { encoding: 'utf8' }).trim();
const fixture = action => JSON.parse(wp('eval-file', path.join(__dirname, 'fixtures/box-group.php'), action));
let browser, page;
(async () => {
    const f = fixture('reset');
    // Generated layout/conditional names are renumbered on save; field IDs stay stable.
    const original = fixture('read').input_values;
    browser = await chromium.launch({ headless: true, executablePath: process.env.BROWSER_EXECUTABLE_PATH });
    page = await browser.newPage({ viewport: { width: 1440, height: 2400 } });
    page.setDefaultTimeout(30000);
    const errors = [], dialogs = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', async dialog => { dialogs.push(dialog.message()); await dialog.accept(); });
    await page.goto(`${base}/wp-login.php`);
    await page.waitForTimeout(300);
    await page.locator('#user_login').fill(process.env.WP_TEST_USER);
    await page.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);
    await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    await page.goto(`${base}/wp-admin/post.php?post=${f.group}&action=edit`);
    const root = page.locator('#cfs_fields > .inside > ul.fields');
    const item = id => root.locator(`input.field_id[value="${id}"]`).locator('xpath=ancestor::li[1]');
    const head = node => node.locator(':scope > .field > .field_meta');
    const parentId = node => node.locator(':scope > .field .parent_id').inputValue();
    async function edit(node) {
        if (!await node.locator(':scope > .field > .field_form').isVisible()) await head(node).locator('.field_label .cfs_edit_field').click();
    }
    async function close(node) {
        if (await node.locator(':scope > .field > .field_form').isVisible()) await node.locator(':scope > .field .field_actions input.cfs_edit_field').click();
    }
    async function addInside(node, name, type = 'text') {
        await edit(node);
        await node.locator(':scope > .field .cfs_add_field_below').click();
        const child = node.locator(':scope > ul > li').filter({ has: page.locator('.field') }).last();
        if (type !== 'text') await child.locator(':scope > .field .field_type select').selectOption(type);
        await child.locator(':scope > .field input[name$="[label]"]').fill(name);
        await child.locator(':scope > .field input[name$="[label]"]').press('Tab');
        if (type === 'text') await child.locator(':scope > .field input.cfs-editable-field-name').fill(name);
        await close(child);
        await close(node);
        return child;
    }
    async function dragBefore(source, target, inset = 12) {
        const handle = head(source).locator('.field_order');
        await handle.scrollIntoViewIfNeeded();
        const start = await handle.boundingBox();
        await page.mouse.move(start.x + start.width / 2, start.y + start.height / 2);
        await page.mouse.down();
        await page.mouse.move(start.x + start.width / 2, start.y + start.height / 2 + 8, { steps: 3 });
        await page.waitForTimeout(150);
        await head(target).scrollIntoViewIfNeeded();
        const end = await head(target).boundingBox();
        await page.mouse.move(end.x + inset, end.y + 4, { steps: 25 });
        await page.waitForTimeout(250);
        await page.mouse.up();
        await page.waitForTimeout(150);
    }
    async function save() {
        await Promise.all([page.waitForNavigation(), page.locator('#publish').click()]);
        const result = fixture('read');
        for (const [key, value] of Object.entries(original)) assert.deepEqual(result.input_values[key], value, `Existing field ID ${key} survives structural edits`);
        return result.fields;
    }
    const field = (definitions, name) => {
        const found = definitions.find(d => d.name === name);
        assert.ok(found, `Saved field ${name} exists`);
        return found;
    };

    await dragBefore(item(f.ids.contact_box), item(f.ids.control));
    assert.equal(await parentId(item(f.ids.contact_box)), '0');
    await addInside(item(f.ids.contact_box), 'after_move');
    let definitions = await save();
    assert.ok(definitions.findIndex(d => d.id === f.ids.contact_box) > definitions.findIndex(d => d.id === f.ids.items));
    assert.equal(field(definitions, 'after_move').parent_id, f.ids.contact_box);
    assert.equal(field(definitions, 'contact_name').parent_id, f.ids.contact_box);
    console.log('PASS: move a populated Box, add inside before saving, retain subtree and existing values');

    const afterMove = field(definitions, 'after_move').id;
    await edit(item(afterMove));
    await item(afterMove).locator(':scope > .field .cfs_add_field_below').click();
    const sibling = item(afterMove).locator('xpath=following-sibling::li[1]');
    await sibling.locator(':scope > .field input[name$="[label]"]').fill('Sibling added');
    await sibling.locator(':scope > .field input[name$="[label]"]').press('Tab');
    await sibling.locator(':scope > .field input.cfs-editable-field-name').fill('after_move_sibling');
    await close(sibling);
    await close(item(afterMove));
    definitions = await save();
    assert.equal(field(definitions, 'after_move_sibling').parent_id, f.ids.contact_box);
    await dragBefore(item(field(definitions, 'after_move_sibling').id), item(f.ids.contact_name), 65);
    definitions = await save();
    assert.equal(definitions.filter(d => d.parent_id === f.ids.contact_box)[0].name, 'after_move_sibling');
    console.log('PASS: add below an existing Box child, reorder the new child and retain the parent after reload');

    await dragBefore(item(f.ids.contact_email), item(f.ids.control));
    definitions = await save();
    assert.equal(field(definitions, 'contact_email').parent_id, 0);
    await dragBefore(item(f.ids.contact_email), item(f.ids.contact_name), 65);
    definitions = await save();
    assert.equal(field(definitions, 'contact_email').parent_id, f.ids.contact_box);
    console.log('PASS: move a stored input out of and back into a Box without losing its value');

    await dragBefore(item(f.ids.blank_box), item(f.ids.accordion_box), 65);
    await addInside(item(f.ids.blank_box), 'after_reparent');
    definitions = await save();
    assert.equal(definitions.find(d => d.id === f.ids.blank_box).parent_id, f.ids.accordion);
    assert.equal(field(definitions, 'after_reparent').parent_id, f.ids.blank_box);
    await dragBefore(item(f.ids.blank_box), item(f.ids.control));
    definitions = await save();
    assert.equal(definitions.find(d => d.id === f.ids.blank_box).parent_id, 0);
    assert.equal(field(definitions, 'after_reparent').parent_id, f.ids.blank_box);
    console.log('PASS: move a populated Box into an Accordion, add a child, then move the whole Box back to the root');

    const loopBox = item(f.ids.item_box);
    await addInside(item(f.ids.items), 'Second row box', 'box');
    definitions = await save();
    const secondBox = definitions.find(d => d.label === 'Second row box');
    assert.equal(secondBox.parent_id, f.ids.items);
    await dragBefore(item(secondBox.id), loopBox, 65);
    assert.equal(await parentId(item(secondBox.id)), String(f.ids.items));
    await addInside(loopBox, 'row_after_move');
    definitions = await save();
    assert.equal(field(definitions, 'row_after_move').parent_id, f.ids.item_box);
    assert.equal(definitions.filter(d => d.parent_id === f.ids.items)[0].id, secondBox.id);
    console.log('PASS: reorder Boxes inside a Loop, then add a child without changing saved rows');

    const sourceChildren = definitions.filter(d => d.parent_id === f.ids.blank_box);
    await edit(item(f.ids.blank_box));
    await item(f.ids.blank_box).locator(':scope > .field .cfs_field_actions_toggle').click();
    await item(f.ids.blank_box).locator(':scope > .field .cfs_duplicate_field').click();
    const copy = item(f.ids.blank_box).locator('xpath=following-sibling::li[1]');
    await copy.locator(':scope > .field input[name$="[label]"]').fill('Copied Box');
    await addInside(copy, 'copy_extra');
    definitions = await save();
    const duplicate = definitions.find(d => d.label === 'Copied Box');
    assert.ok(duplicate.id !== f.ids.blank_box && duplicate.name !== f.names.blank_box);
    const copiedChildren = definitions.filter(d => d.parent_id === duplicate.id);
    assert.equal(copiedChildren.length, sourceChildren.length + 1);
    assert.ok(copiedChildren.every(d => sourceChildren.every(source => d.id !== source.id && d.name !== source.name)));
    assert.equal(field(definitions, 'copy_extra').parent_id, duplicate.id);
    await edit(item(duplicate.id));
    await item(duplicate.id).locator(':scope > .field .cfs_field_actions_toggle').click();
    await item(duplicate.id).locator(':scope > .field .cfs_delete_field').click();
    definitions = await save();
    assert.ok(!definitions.some(d => d.id === duplicate.id || copiedChildren.some(c => c.id === d.id)));
    assert.equal(field(definitions, 'blank_text').parent_id, f.ids.blank_box);
    console.log('PASS: duplicate a Box, add an independent child, delete the copy and keep the original intact');
    assert.equal(dialogs.filter(message => !/^(Add this field\?|Delete this field\?)/.test(message)).length, 0, `Unexpected dialogs: ${dialogs.join('; ')}`);
    if (process.env.SCREENSHOT_DIR) await root.screenshot({ path: path.join(process.env.SCREENSHOT_DIR, 'box-structure.png') });

    async function openPost() {
        await page.goto(`${base}/wp-admin/post.php?post=${f.post}&action=edit`);
        if (await page.locator('body.block-editor-page').count()) {
            const welcome = page.getByRole('dialog').getByRole('button', { name: 'Close', exact: true });
            const panel = page.getByRole('button', { name: 'Meta Boxes', exact: true });
            await welcome.or(panel).first().waitFor();
            if (await welcome.isVisible()) await welcome.click();
            if (await panel.getAttribute('aria-expanded') === 'false') { await panel.focus(); await page.keyboard.press('Enter'); }
        }
        await page.locator('.field-after_move input').waitFor();
    }
    await openPost();
    for (const name of ['after_move', 'after_move_sibling', 'after_reparent']) await page.locator(`.field-${name} input`).fill(`Value for ${name}`);
    const rows = page.locator('.field-items > .cfs_loop > .loop_wrapper');
    assert.equal(await rows.count(), 2);
    for (let i = 0; i < 2; i++) {
        const row = rows.nth(i);
        if (!await row.locator('.field-row_after_move input').isVisible()) await row.locator(':scope > .cfs_loop_head .cfs_toggle_field').click();
        await row.locator('.field-row_after_move input').fill(`Row ${i + 1} extra`);
    }
    if (await page.locator('body.block-editor-page').count()) {
        await page.evaluate(async () => { await wp.data.dispatch('core/editor').savePost(); });
        await page.waitForFunction(() => !wp.data.select('core/edit-post').isSavingMetaBoxes());
    } else await Promise.all([page.waitForNavigation(), page.locator('#save-post').click()]);
    await openPost();
    const values = fixture('read').values;
    for (const name of ['after_move', 'after_move_sibling', 'after_reparent']) assert.equal(values[name], `Value for ${name}`);
    assert.deepEqual(values.items.map(r => r.row_after_move), ['Row 1 extra', 'Row 2 extra']);
    assert.deepEqual(values.items.map(r => r.item_title), ['A', 'B']);
    assert.equal(values.contact_name, 'Alex');
    assert.equal(values.contact_email, 'alex@example.invalid');
    assert.equal(values.blank_text, 'No heading needed');
    assert.equal(values.control, 'UNCHANGED');
    assert.deepEqual(errors, []);
    console.log('PASS: newly added fields accept separate top-level/Loop-row values and persist through post save/reload');
})().catch(async error => {
    console.error(error);
    if (page && process.env.SCREENSHOT_DIR) await page.screenshot({ path: path.join(process.env.SCREENSHOT_DIR, 'structure-failure.png') });
    process.exitCode = 1;
}).finally(async () => { if (browser) await browser.close(); });
