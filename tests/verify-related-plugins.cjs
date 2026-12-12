const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
for (const key of ['WP_PATH', 'WP_CLI_PATH', 'WP_TEST_URL', 'WP_TEST_USER', 'WP_TEST_PASSWORD']) {
    assert.ok(process.env[key], `${key} is required`);
}
const base = process.env.WP_TEST_URL;
const guideLabels = {
    en_US: ['Field group setup guide', 'Field value output reference', 'AI connection and input guide'],
    ja: ['フィールドグループ設定ガイド', 'フィールド値の出力リファレンス', 'AI接続・入力ガイド'],
};
const descriptions = {
    en_US: [
        "Add and organize user profile fields in an attractive layout.",
        "Customize your WordPress login screen with a stylish design.",
        "Create feeds for your site content. Include values from atshift Fields.",
        "Build organization and membership sites. Manage site members and access to content."
    ],
    ja: [
        "\u30e6\u30fc\u30b6\u30fc\u30d7\u30ed\u30d5\u30a3\u30fc\u30eb\u306e\u9805\u76ee\u3092\u8ffd\u52a0\u30fb\u6574\u7406\u3057\u7f8e\u3057\u304f\u6574\u3048\u307e\u3059\u3002",
        "WordPress \u306e\u30ed\u30b0\u30a4\u30f3\u753b\u9762\u3092\u30b9\u30c6\u30ad\u306a\u753b\u9762\u306b\u30ab\u30b9\u30bf\u30de\u30a4\u30ba\u3057\u307e\u3059\u3002",
        "\u30b5\u30a4\u30c8\u306e\u30b3\u30f3\u30c6\u30f3\u30c4\u3092\u914d\u4fe1\u3059\u308b\u30d5\u30a3\u30fc\u30c9\u3092\u4f5c\u6210\u3057\u307e\u3059\u3002atshift Fields \u306e\u5024\u3092\u8a2d\u5b9a\u3067\u304d\u307e\u3059\u3002",
        "\u7d44\u7e54\u3084\u4f1a\u54e1\u30b5\u30a4\u30c8\u306e\u69cb\u7bc9\u3002\u30b5\u30a4\u30c8\u306e\u4f1a\u54e1\u3068\u30b3\u30f3\u30c6\u30f3\u30c4\u3078\u306e\u30a2\u30af\u30bb\u30b9\u3092\u7ba1\u7406\u3057\u307e\u3059\u3002"
    ],
};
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
    // Let core's delayed login focus finish before filling either field.
    await page.waitForTimeout(350);
    await page.locator('#user_login').fill(process.env.WP_TEST_USER);
    await page.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);
    try {
        await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    } catch (error) {
        if (process.env.SCREENSHOT_DIR) await page.screenshot({path: path.join(process.env.SCREENSHOT_DIR, 'related-login-failure.png')});
        throw error;
    }
    for (const locale of ['en_US', 'ja']) {
        wp('user', 'meta', 'update', userId, 'locale', locale);
        for (const width of [1440, 820, 375]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${base}/wp-admin/edit.php?post_type=atshift_cfs`);
            const panel = page.locator('#wpbody-content > .wrap > #atshift-cfs-related');
            await panel.waitFor({ state: 'visible' });
            const heading = locale === 'ja' ? 'atshift \u306e\u95a2\u9023\u30d7\u30e9\u30b0\u30a4\u30f3' : 'Related atshift plugins';
            assert.equal(await panel.locator('h2').textContent(), heading);
            assert.deepEqual(await panel.locator('dd').allTextContents(), descriptions[locale], 'Approved product descriptions');
            const prefix = locale === 'ja' ? 'https://plugins.at-shift.net/' : 'https://plugins.at-shift.net/en/';
            assert.deepEqual(await panel.locator('dl a').evaluateAll(nodes => nodes.map(node => node.href)), ['user-profile-fields', 'freeform-login', 'feed-builder', 'members'].map(slug => prefix + slug + '/'));
            const guides = panel.locator('.atshift-cfs-guide-links');
            assert.deepEqual(await guides.locator('a').allTextContents(), guideLabels[locale]);
            assert.deepEqual(await guides.locator('a').evaluateAll(nodes => nodes.map(node => node.href)), ['guide', 'output', 'ai'].map(slug => prefix + 'fields/' + slug + '/'));
            assert.ok(await guides.evaluate(node => node.getBoundingClientRect().bottom <= node.closest('#atshift-cfs-related').querySelector('h2').getBoundingClientRect().top), 'Guides appear above related plugins');
            assert.ok(await guides.locator('li').evaluateAll(nodes => nodes.every(node => node.scrollWidth <= node.clientWidth + 1)), 'Guide labels fit');
            const geometry = await panel.evaluate(node => ({
                width: node.clientWidth, overflow: node.scrollWidth - node.clientWidth,
                belowTable: node.getBoundingClientRect().top >= document.querySelector('#posts-filter').getBoundingClientRect().bottom,
            }));
            assert.ok(geometry.width > 100 && geometry.overflow <= 1 && geometry.belowTable, JSON.stringify(geometry));
            assert.ok(await panel.locator('dd').evaluateAll(nodes => nodes.every(node => node.scrollWidth <= node.clientWidth + 1)), 'Descriptions fit their columns');
            await panel.scrollIntoViewIfNeeded();
            if (process.env.SCREENSHOT_DIR) await panel.screenshot({ path: path.join(process.env.SCREENSHOT_DIR, `related-${locale}-${width}.png`) });
            console.log(`PASS: ${locale} / ${width}px, three documentation links above four related plugins`);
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
