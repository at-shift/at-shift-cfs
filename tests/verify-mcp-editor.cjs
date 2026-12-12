const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
const env = process.env;
const base = env.WP_TEST_URL;
assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname));
const wp = (...args) => execFileSync(env.PHP_BINARY, [env.WP_CLI_PATH, `--path=${env.WP_PATH}`, ...args], {encoding: 'utf8'}).trim();
const fixturePath = path.join(__dirname, 'fixtures/box-group.php');
const aiPath = path.join(__dirname, 'fixtures/mcp-editor.php');
(async () => {
    const browser = await chromium.launch({headless: true, executablePath: env.BROWSER_EXECUTABLE_PATH});
    try {
        const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
        page.on('dialog', dialog => dialog.accept());
        const errors = [];
        page.on('pageerror', error => errors.push(error.stack || error.message));
        await page.goto(`${base}/wp-login.php`);
        await page.waitForTimeout(350);
        await page.locator('#user_login').fill(env.WP_TEST_USER);
        await page.locator('#user_pass').fill(env.WP_TEST_PASSWORD);
        await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
        const fixture = JSON.parse(wp('eval-file', fixturePath, 'reset'));
        const editor = `${base}/wp-admin/post.php?post=${fixture.post}&action=edit`;
        async function open() {
            await page.goto(editor);
            if (await page.locator('body.block-editor-page').count()) {
                const welcome = page.getByRole('dialog').getByRole('button', {name: 'Close', exact: true});
                const panel = page.getByRole('button', {name: 'Meta Boxes', exact: true});
                await welcome.or(panel).first().waitFor();
                if (await welcome.isVisible()) await welcome.click();
                if (await panel.getAttribute('aria-expanded') === 'false') await panel.click();
            }
            const box = page.locator('.postbox').filter({has: page.locator('.field-contact_name')});
            if ((await box.getAttribute('class')).split(' ').includes('closed')) await box.locator('.handlediv').click();
            await page.locator('.field-contact_name input[type=text]').waitFor();
            // The conflict response navigates to wp_die, which does not opt into core's view transitions.
            await page.addStyleTag({content: '@view-transition { navigation: none; }'});
        }
        async function save(conflict) {
            if (await page.locator('body.block-editor-page').count()) {
                const request = page.waitForResponse(r => r.request().method() === 'POST' &&
                    (r.url().includes('post.php') || (conflict && r.status() === 409)));
                await page.evaluate(() => { void wp.data.dispatch('core/editor').savePost(); });
                const response = await request;
                if (conflict) assert.equal(response.status(), 409);
                else assert.ok([200, 302].includes(response.status()));
                if (conflict) {
                    try { await page.getByText(await page.evaluate(() => CFSBlockEditor.saveConflict), {exact: true}).first().waitFor(); }
                    catch (error) {
                        console.error('Notice state:', await page.evaluate(() => ({notices: wp.data.select('core/notices').getNotices(), message: CFSBlockEditor.saveConflict})));
                        if (env.TEST_OUTPUT_DIR) await page.screenshot({path: path.join(env.TEST_OUTPUT_DIR, 'block-conflict-failure.png'), fullPage: true});
                        throw error;
                    }
                }
                // Metabox iframe error bodies are not consistently retrievable in Chromium.
                // Assert the status here and verify the persisted values below.
            } else {
                const response = await Promise.all([page.waitForNavigation(), page.locator('#save-post').click()]);
                assert.equal(response[0].status(), conflict ? 409 : 200);
                if (conflict) await page.getByText('Fields changed since they were loaded. Reload before saving.').waitFor();
            }
        }
        async function autosave(conflict) {
            const result = await page.evaluate(async () => {
                if (document.body.classList.contains('block-editor-page')) {
                    try {
                        await wp.apiFetch({path: CFSBlockEditor.postRestPath + '/autosaves', method: 'POST', data: {
                            title: document.querySelector('.field-native_title input[type=text]').value,
                            content: document.querySelector('.field-native_content textarea').value
                        }});
                        return {success: true};
                    } catch (error) { return {success: false, code: error.code}; }
                }
                const data = {wp_autosave: {
                    post_id: document.querySelector('#post_ID').value,
                    post_type: document.querySelector('#post_type').value,
                    _wpnonce: document.querySelector('#_wpnonce').value,
                    post_title: document.querySelector('.field-native_title input[type=text]').value,
                    content: document.querySelector('.field-native_content textarea').value
                }};
                jQuery(document).trigger('heartbeat-send', [data]);
                if (!data.wp_autosave.atshift_cfs_native_revision) throw new Error('Missing autosave revision');
                const response = await jQuery.post(ajaxurl, {action: 'heartbeat', _nonce: heartbeatSettings.nonce, screen_id: 'post', data});
                jQuery(document).trigger('heartbeat-tick', [response]);
                return response.wp_autosave;
            });
            assert.equal(result.success, !conflict, JSON.stringify(result));
        }
        await open();
        assert.equal(JSON.parse(wp('eval-file', aiPath, 'save')).saved, true);
        await page.locator('.field-contact_name input[type=text]').fill('Stale human edit');
        await save(true);
        if (env.TEST_OUTPUT_DIR) {
            const mode = await page.locator('body.block-editor-page').count() ? 'block' : 'classic';
            await page.screenshot({path: path.join(env.TEST_OUTPUT_DIR, `${mode}-stale-editor.png`)});
        }
        let result = JSON.parse(wp('eval-file', fixturePath, 'read'));
        assert.equal(result.values.contact_name, 'Alex');
        assert.equal(result.values.items[0].item_title, 'Changed by AI');
        await open();
        await page.locator('.field-contact_name input[type=text]').fill('Fresh human edit');
        await save(false);
        result = JSON.parse(wp('eval-file', fixturePath, 'read'));
        assert.equal(result.values.contact_name, 'Fresh human edit');
        assert.equal(result.values.items[0].item_title, 'Changed by AI');
        assert.equal(result.values.items[0].item_body, '<p>A body</p>');
        await page.locator('.field-contact_name input[type=text]').fill('Second human edit');
        await save(false);
        result = JSON.parse(wp('eval-file', fixturePath, 'read'));
        assert.equal(result.values.contact_name, 'Second human edit');
        wp('eval-file', aiPath, 'native-setup');
        await open();
        const nativeTitle = page.locator('.field-native_title input[type=text]');
        const nativeContent = page.locator('.field-native_content textarea');
        await nativeTitle.fill('Stale native title');
        await nativeContent.fill('Stale native content');
        assert.equal(JSON.parse(wp('eval-file', aiPath, 'native-save')).saved, true);
        await autosave(true);
        assert.deepEqual(JSON.parse(wp('eval-file', aiPath, 'native-read')), {title: 'Changed by AI native', content: '<p>Changed by AI body</p>'});
        await save(true);
        assert.deepEqual(JSON.parse(wp('eval-file', aiPath, 'native-read')), {title: 'Changed by AI native', content: '<p>Changed by AI body</p>'});
        await open();
        await nativeTitle.fill('Fresh native title');
        await nativeContent.fill('Fresh native content');
        await autosave(false);
        await save(false);
        assert.deepEqual(JSON.parse(wp('eval-file', aiPath, 'native-read')), {title: 'Fresh native title', content: 'Fresh native content'});
        await nativeTitle.fill('Second native title');
        await nativeContent.fill('Second native content');
        await save(false);
        assert.deepEqual(JSON.parse(wp('eval-file', aiPath, 'native-read')), {title: 'Second native title', content: 'Second native content'});
        assert.deepEqual(errors, []);
        console.log('PASS: stale editor rejected with visible error; reload and repeated saves succeed; AI and rich text values preserved');
        console.log('PASS: native title/body stale overwrite rejected; reload and two consecutive native field saves succeed');
        console.log('PASS: stale autosave rejected before native writes; fresh autosave advances revision and permits subsequent manual saves');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
