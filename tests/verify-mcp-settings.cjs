const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const env = process.env;
assert.equal(new URL(env.WP_TEST_URL).hostname, '127.0.0.1');
const wp = (...args) => execFileSync(env.PHP_BINARY, [env.WP_CLI_PATH, `--path=${env.WP_PATH}`, ...args], {encoding: 'utf8'}).trim();
(async () => {
    const browser = await chromium.launch({headless: true, executablePath: env.BROWSER_EXECUTABLE_PATH});
    const previous = wp('option', 'get', 'atshift_cfs_mcp_permissions', '--format=json');
    const previousLocale = wp('eval', `echo get_user_meta(get_user_by('login', 'mcp_test_admin')->ID, 'locale', true);`);
    try {
        const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.goto(`${env.WP_TEST_URL}/wp-login.php`);
        await page.locator('#user_login').fill(env.WP_TEST_USER);
        await page.locator('#user_pass').fill(env.WP_TEST_PASSWORD);
        await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
        const url = `${env.WP_TEST_URL}/wp-admin/options-general.php?page=atshift-cfs-ai`;
        await page.goto(url);
        // Follow the actual registered URL rather than assuming the historical CPT slug.
        if (!await page.locator('#atshift-cfs-mcp-endpoint').count()) {
            const link = page.locator('#adminmenu a[href*="page=atshift-cfs-ai"]');
            await link.click();
        }
        await page.getByRole('heading', {name: 'AI connection', exact: true}).waitFor();
        assert.equal(await page.getByText('The Abilities API or MCP Adapter is unavailable.', {exact: false}).count(), 0);
        const endpoint = await page.locator('#atshift-cfs-mcp-endpoint').inputValue();
        assert.ok(endpoint.includes('mcp-adapter-default-server'));
        for (const key of ['read', 'write', 'upload', 'terms', 'publish', 'live']) {
            await page.locator(`[name="atshift_cfs_mcp_${key}"]`).check();
        }
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        await page.getByText('Settings saved.', {exact: true}).waitFor();
        const options = JSON.parse(wp('option', 'get', 'atshift_cfs_mcp_permissions', '--format=json'));
        for (const key of ['read', 'write', 'upload', 'terms', 'publish', 'live']) assert.equal(options[key], true);
        const download = page.waitForEvent('download');
        await page.getByRole('link', {name: 'Download AI guide'}).click();
        const guide = await download;
        const text = fs.readFileSync(await guide.path(), 'utf8');
        assert.ok(text.includes(endpoint) && text.includes('HTTP Basic') && text.includes('update-published-fields'));
        assert.ok(!text.includes('{{MCP_ENDPOINT}}') && !text.includes(env.WP_TEST_PASSWORD));
        await page.screenshot({path: path.join(env.TEST_OUTPUT_DIR, 'mcp-settings-desktop.png'), fullPage: true});
        await page.setViewportSize({width: 390, height: 844});
        await page.screenshot({path: path.join(env.TEST_OUTPUT_DIR, 'mcp-settings-mobile.png'), fullPage: true});
        const size = await page.evaluate(() => ({width: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth}));
        assert.ok(size.scroll <= size.width + 1, JSON.stringify(size));
        await page.locator('[name="atshift_cfs_mcp_read"]').uncheck();
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        assert.deepEqual(JSON.parse(wp('option', 'get', 'atshift_cfs_mcp_permissions', '--format=json')), []);
        wp('user', 'meta', 'update', env.WP_TEST_USER, 'locale', 'ja');
        await page.goto(url);
        await page.getByRole('heading', {name: 'AI 接続', exact: true}).waitFor();
        assert.ok(await page.locator('body').innerText().then(text => text.includes('公開済み')));
        await page.screenshot({path: path.join(env.TEST_OUTPUT_DIR, 'mcp-settings-ja-mobile.png'), fullPage: true});
        assert.deepEqual(errors, []);
        console.log('PASS: MCP settings enable/save/disable, safe guide download, English/Japanese and desktop/mobile layout');
    } finally {
        wp('option', 'update', 'atshift_cfs_mcp_permissions', previous, '--format=json');
        wp('user', 'meta', 'update', env.WP_TEST_USER, 'locale', previousLocale);
        await browser.close();
    }
})().catch(e => {console.error(e); process.exitCode = 1;});
