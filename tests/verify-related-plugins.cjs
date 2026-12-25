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
        "Create feeds for your site content. Include values from atshift Fields. With Feed Builder 1.1.0 or later, use MCP to configure and preview feeds and save new drafts. Publish them in WordPress.",
        "Add and organize user profile fields in an attractive layout. User Profile Fields Pro Add user classifications, profile directories, and CSV tools. With Pro 1.4.0 or later, use MCP to search and count users by selected fields created in the free version and propose profile changes for administrator approval.",
        "Customize the WordPress login screen and enable passkey sign-in. Freeform Login Pro Add video backgrounds, custom logos, and more layout controls.",
        "Build a membership site with registration, member accounts, and protected content. Members Pro Add approval workflows and scheduled announcements. Use MCP to check membership status and request changes for human approval.",
    ],
    ja: [
        "サイトのコンテンツを配信するフィードを作成します。atshift Fields の値を設定できます。 Feed Builder 1.1.0 以降では、MCP からフィードを設定・プレビューし、新しい下書きとして保存できます。公開は WordPress の管理画面で行います。",
        "ユーザープロフィールの項目を追加・整理し、美しく整えます。 User Profile Fields Pro ユーザーの分類、プロフィール一覧、CSV の入出力を追加できます。 Pro 1.4.0 以降では、無料版で作成した項目のうち許可したものを使って、MCP からユーザーを検索・集計できます。プロフィールの変更も提案でき、反映には管理者の承認が必要です。",
        "WordPress のログイン画面をステキな画面にカスタマイズします。パスキーでのログインにも対応しています。 Freeform Login Pro 動画背景、独自ロゴ、より細かなレイアウト調整が使えます。",
        "会員登録、アカウント管理、会員限定コンテンツを備えた会員サイトを作れます。 Members Pro 承認フローとお知らせの予約配信を追加できます。 MCP で会員の状況を確認し、担当者の承認が必要な変更を申請できます。",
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
        for (const width of [1440, 820, 375, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${base}/wp-admin/edit.php?post_type=atshift_cfs`);
            const panel = page.locator('#wpbody-content > .wrap > #atshift-cfs-related');
            await panel.waitFor({ state: 'visible' });
            const heading = locale === 'ja' ? '関連する atshift プラグイン' : 'Related atshift plugins';
            assert.equal(await panel.locator('h2').textContent(), heading);
            const descriptionsShown = await panel.locator('dd').allInnerTexts();
            assert.deepEqual(descriptionsShown.map(text => text.trim().replace(/\s+/g, ' ')), descriptions[locale], 'Approved product descriptions');
            const prefix = locale === 'ja' ? 'https://plugins.at-shift.net/' : 'https://plugins.at-shift.net/en/';
            assert.deepEqual(await panel.locator('dt a').allTextContents(), ['atshift Feed Builder', 'atshift User Profile Fields', 'atshift Freeform Login', 'atshift Members']);
            assert.deepEqual(await panel.locator('dl a').evaluateAll(nodes => nodes.map(node => node.href)), [
                'feed-builder/', 'user-profile-fields/', 'user-profile-fields/pro/', 'freeform-login/',
                'freeform-login/#pricing', 'members/', 'members/pro/',
            ].map(path => prefix + path));
            assert.deepEqual(await panel.locator('dl > div').evaluateAll(nodes => nodes.map(node => node.querySelector('.atshift-cfs-related-pro a')?.textContent || null)), [null, 'User Profile Fields Pro', 'Freeform Login Pro', 'Members Pro']);
            assert.equal(await panel.locator('dl').evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length), width > 782 ? 2 : 1);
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
            assert.ok(await panel.locator('dt, dd, .atshift-cfs-related-pro').evaluateAll(nodes => nodes.every(node => node.scrollWidth <= node.clientWidth + 1)), 'Labels and descriptions fit their columns');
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
