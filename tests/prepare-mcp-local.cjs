// Create an isolated database and WordPress copy; never reuse the source site's config.
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {randomBytes} = require('node:crypto');
const assert = require('node:assert/strict');
const env = process.env;
assert.equal(env.ATSHIFT_CFS_DISPOSABLE, '1');
for (const key of ['PHP_BINARY', 'WP_CLI_PATH', 'MYSQL_BINARY', 'WP_CORE_SOURCE']) assert.ok(env[key], key);
const root = fs.mkdtempSync('/private/tmp/fields-mcp-');
const db = 'fields_mcp_' + new Date().toISOString().replace(/\D/g, '').slice(0, 14);
const wpPath = path.join(root, 'wordpress');
const wp = (...args) => execFileSync(env.PHP_BINARY, [env.WP_CLI_PATH, `--path=${wpPath}`, ...args], {encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe']}).trim();
const mysql = query => execFileSync(env.MYSQL_BINARY, ['-uroot', '-h', '127.0.0.1', '-P', '3306', '-e', query], {encoding: 'utf8'});
fs.mkdirSync(wpPath);
for (const name of fs.readdirSync(env.WP_CORE_SOURCE)) {
    if (!name.startsWith('wp-') && !['index.php', 'xmlrpc.php', 'license.txt', 'readme.html'].includes(name)) continue;
    if (['wp-content', 'wp-config.php'].includes(name)) continue;
    fs.cpSync(path.join(env.WP_CORE_SOURCE, name), path.join(wpPath, name), {recursive: true});
}
const content = path.join(wpPath, 'wp-content');
for (const name of ['plugins', 'mu-plugins', 'themes']) fs.mkdirSync(path.join(content, name), {recursive: true});
for (const name of ['twentytwentyfive', 'twentytwentyfour']) {
    const from = path.join(env.WP_CORE_SOURCE, 'wp-content/themes', name);
    if (fs.existsSync(from)) fs.cpSync(from, path.join(content, 'themes', name), {recursive: true});
}
if (env.MCP_SKIP_ADAPTER !== '1') fs.cpSync(path.join(env.WP_CORE_SOURCE, 'wp-content/plugins/mcp-adapter'), path.join(content, 'plugins/mcp-adapter'), {recursive: true});
if (env.WP_CORE_VERSION) wp('core', 'download', `--version=${env.WP_CORE_VERSION}`, '--force', '--skip-content');
fs.symlinkSync(path.resolve(__dirname, '..'), path.join(content, 'plugins/atshift-fields-maintenance-for-custom-field-suite'));
for (const name of ['editor-mode.php', 'mcp-exposure.php']) fs.copyFileSync(path.join(__dirname, 'fixtures', name), path.join(content, 'mu-plugins', name));
mysql(`CREATE DATABASE \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`);
wp('config', 'create', `--dbname=${db}`, '--dbuser=root', '--dbpass=', '--dbhost=127.0.0.1:3306', '--skip-salts');
wp('config', 'set', 'WP_ENVIRONMENT_TYPE', 'local');
wp('config', 'set', 'WP_DEBUG', 'true', '--raw');
wp('config', 'set', 'WP_DEBUG_DISPLAY', 'false', '--raw');
wp('config', 'set', 'WP_DEBUG_LOG', 'true', '--raw');
wp('core', 'install', '--url=http://127.0.0.1:8152', '--title=Fields MCP disposable test', '--admin_user=mcp_test_admin', `--admin_password=${randomBytes(24).toString('hex')}`, '--admin_email=mcp-test@example.invalid', '--skip-email');
wp('plugin', 'activate', 'atshift-fields-maintenance-for-custom-field-suite', ...(env.MCP_SKIP_ADAPTER === '1' ? [] : ['mcp-adapter']));
console.log(JSON.stringify({root, wpPath, database: db, url: 'http://127.0.0.1:8152'}));
