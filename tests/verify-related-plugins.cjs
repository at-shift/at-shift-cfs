const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
for (const key of ['WP_PATH', 'WP_CLI_PATH', 'WP_TEST_URL', 'WP_TEST_USER', 'WP_TEST_PASSWORD']) {
    assert.ok(process.env[key], `${key} is required`);
}
const base = process.env.WP_TEST_URL;
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
const wp = (...args) => execFileSync(process.env.PHP_BINARY || 'php', [process.env.WP_CLI_PATH, `--path=${process.env.WP_PATH}`, ...args], { encoding: 'utf8' }).trim();
const userId = wp('user', 'get', process.env.WP_TEST_USER, '--field=ID');
const oldLocale = JSON.parse(wp('user', 'meta', 'list', userId, '--keys=locale', '--format=json'));
let browser;
(async () => {
    browser = await chromium.launch({ headless: true, executablePath: process.env.BROWSER_EXECUTABLE_PATH });
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    const errors = [];
    const productRequests = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('request', request => {
        if (new URL(request.url()).hostname === 'plugins.at-shift.net') productRequests.push(request.url());
    });
    await page.goto(`${base}/wp-login.php`);
    await page.locator('#user_login').fill(process.env.WP_TEST_USER);
    await page.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);
    await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    for (const locale of ['en_US', 'ja']) {
        wp('user', 'meta', 'update', userId, 'locale', locale);
        for (const width of [1440, 820, 375]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${base}/wp-admin/edit.php?post_type=atshift_cfs`);
            const panel = page.locator('#wpbody-content > .wrap > #atshift-cfs-related');
            await panel.waitFor({ state: 'visible' });
            const heading = locale === 'ja' ? 'atshift \u306e\u95a2\u9023\u30d7\u30e9\u30b0\u30a4\u30f3' : 'Related atshift plugins';
            assert.equal(await panel.locator('h2').textContent(), heading);
            const prefix = locale === 'ja' ? 'https://plugins.at-shift.net/' : 'https://plugins.at-shift.net/en/';
            assert.deepEqual(await panel.locator('a').evaluateAll(nodes => nodes.map(node => node.href)), ['user-profile-fields', 'freeform-login', 'feed-builder', 'members'].map(slug => prefix + slug + '/'));
            const geometry = await panel.evaluate(node => ({
                width: node.clientWidth, overflow: node.scrollWidth - node.clientWidth,
                belowTable: node.getBoundingClientRect().top >= document.querySelector('#posts-filter').getBoundingClientRect().bottom,
            }));
            assert.ok(geometry.width > 100 && geometry.overflow <= 1 && geometry.belowTable, JSON.stringify(geometry));
            await panel.scrollIntoViewIfNeeded();
            if (process.env.SCREENSHOT_DIR) await panel.screenshot({ path: path.join(process.env.SCREENSHOT_DIR, `related-${locale}-${width}.png`) });
            console.log(`PASS: ${locale} / ${width}px, four localized links below Field Groups`);
        }
    }
    for (const route of ['post-new.php?post_type=atshift_cfs', 'post-new.php', 'edit.php', 'index.php']) {
        await page.goto(`${base}/wp-admin/${route}`);
        assert.equal(await page.locator('#atshift-cfs-related').count(), 0, route);
    }
    assert.deepEqual(productRequests, [], 'No product-site requests before clicking a link');
    assert.deepEqual(errors, [], 'No browser errors');
    console.log('PASS: no promotion on field/post editing or other screens, no remote requests');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(async () => {
    if (browser) await browser.close();
    if (oldLocale.length) wp('user', 'meta', 'update', userId, 'locale', oldLocale[0].meta_value);
    else wp('user', 'meta', 'delete', userId, 'locale');
});
