// This runner is intentionally restricted to the disposable MCP test database.
const assert = require('node:assert/strict');
const {execFileSync, spawn} = require('node:child_process');
const {randomBytes} = require('node:crypto');
const path = require('node:path');
const fs = require('node:fs');
const env = {...process.env};
assert.equal(env.ATSHIFT_CFS_DISPOSABLE, '1');
const base = new URL(env.WP_TEST_URL);
assert.equal(base.hostname, '127.0.0.1');
const wp = (...args) => execFileSync(env.PHP_BINARY, [env.WP_CLI_PATH, `--path=${env.WP_PATH}`, ...args], {encoding: 'utf8', env}).trim();
assert.match(wp('config', 'get', 'DB_NAME'), /^fields_mcp_\d{14}$/);
assert.equal(wp('option', 'get', 'home'), base.origin);
env.WP_TEST_USER = 'mcp_test_admin';
env.WP_TEST_PASSWORD = randomBytes(24).toString('hex');
wp('user', 'update', env.WP_TEST_USER, `--user_pass=${env.WP_TEST_PASSWORD}`);
const logPath = env.TEST_OUTPUT_DIR;
assert.ok(logPath);
fs.mkdirSync(logPath, {recursive: true});
env.SCREENSHOT_DIR = logPath;
const log = fs.openSync(path.join(logPath, 'http.log'), 'a');
const previousPermissions = wp('option', 'get', 'atshift_cfs_mcp_permissions', '--format=json');
wp('option', 'update', 'atshift_cfs_mcp_permissions', JSON.stringify({read: true, write: true, upload: true, terms: true, publish: true, live: true}), '--format=json');
fs.copyFileSync(path.join(__dirname, 'fixtures/mcp-exposure.php'), path.join(env.WP_PATH, 'wp-content/mu-plugins/mcp-exposure.php'));
const server = spawn(env.PHP_BINARY, ['-S', `${base.hostname}:${base.port}`, '-t', env.WP_PATH], {env: {...env, ATSHIFT_CFS_TEST_MCP: 'settings'}, stdio: ['ignore', log, log]});
function nodeTest(file) {
    const output = execFileSync(process.execPath, [path.join(__dirname, file)], {env, encoding: 'utf8', timeout: 300000});
    console.log(output.trim());
    fs.writeFileSync(path.join(logPath, `${wp('option', 'get', 'loop_test_editor')}-${file}.txt`), output);
}
async function transportTest() {
    const fixturePath = path.join(__dirname, 'fixtures/mcp-workflow.php');
    const fixture = JSON.parse(wp('eval-file', fixturePath, 'reset'));
    const name = `MCP test ${randomBytes(6).toString('hex')}`;
    const password = wp('user', 'application-password', 'create', env.WP_TEST_USER, name, '--porcelain');
    const credentials = JSON.parse(wp('user', 'application-password', 'list', env.WP_TEST_USER, '--format=json'));
    const uuid = credentials.find(item => item.name === name).uuid;
    const endpoint = `${base.origin}/?rest_route=/mcp/mcp-adapter-default-server`;
    const headers = {'Content-Type': 'application/json', 'Accept': 'application/json, text/event-stream',
        'Authorization': `Basic ${Buffer.from(`${env.WP_TEST_USER}:${password}`).toString('base64')}`};
    let id = 0;
    async function rpc(method, params) {
        const response = await fetch(endpoint, {method: 'POST', headers, body: JSON.stringify({jsonrpc: '2.0', id: ++id, method, params})});
        const body = await response.json();
        assert.equal(response.status, 200, JSON.stringify(body));
        assert.ok(!body.error, JSON.stringify(body.error));
        if (response.headers.get('Mcp-Session-Id')) headers['Mcp-Session-Id'] = response.headers.get('Mcp-Session-Id');
        return body.result;
    }
    try {
        const init = await rpc('initialize', {protocolVersion: '2025-03-26', capabilities: {}, clientInfo: {name: 'Fields local regression', version: '1'}});
        headers['MCP-Protocol-Version'] = init.protocolVersion;
        const tools = await rpc('tools/list', {});
        const execute = tools.tools.find(tool => tool.name.endsWith('execute-ability'));
        assert.ok(execute);
        async function ability(ability_name, parameters) {
            const result = await rpc('tools/call', {name: execute.name, arguments: {ability_name, parameters}});
            assert.ok(!result.isError, `${ability_name}: ${JSON.stringify(result)}`);
            const data = result.structuredContent || JSON.parse(result.content.find(item => item.type === 'text').text);
            assert.equal(data.success, true, JSON.stringify(data));
            return data.data;
        }
        const parameters = {post_id: fixture.post, group_id: fixture.group};
        const schema = await ability('atshift-fields/get-field-schema', parameters);
        assert.ok(schema.fields.some(field => field.id === fixture.ids.publish));
        const current = await ability('atshift-fields/get-current-values', parameters);
        const image = await ability('atshift-fields/upload-field-file', {...parameters, expected_revision: current.revision,
            field_id: fixture.ids.image, filename: 'http-workflow.png',
            content_base64: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII='});
        const term = await ability('atshift-fields/create-field-term', {...parameters, expected_revision: current.revision,
            field_id: fixture.ids.category, taxonomy: 'category', name: `HTTP MCP test ${fixture.post}`});
        const found = await ability('atshift-fields/search-field-options', {...parameters, field_id: fixture.ids.category, search: `HTTP MCP test ${fixture.post}`});
        assert.ok(found.items.some(item => item.id === term.term_id));
        const operations = [
            {op: 'set-value', field_id: fixture.ids.title, value: 'Through authenticated HTTP MCP'},
            {op: 'set-value', field_id: fixture.ids.image, value: image.attachment_id},
            {op: 'set-value', field_id: fixture.ids.category, value: [term.term_id]},
            {op: 'add-row', field_id: fixture.ids.rows, values: {[fixture.ids.text]: 'First row'}},
        ];
        const preview = await ability('atshift-fields/validate-field-values', {...parameters, expected_revision: current.revision, operations});
        assert.equal(preview.valid, true);
        const saved = await ability('atshift-fields/save-draft', {...parameters, expected_revision: current.revision, operations});
        assert.equal(saved.saved, true);
        const readState = () => JSON.parse(wp('eval-file', fixturePath, 'read'));
        assert.equal(readState().thumbnail, image.attachment_id);
        assert.ok(readState().terms.includes(term.term_id));
        const published = await ability('atshift-fields/set-publication', {...parameters, field_id: fixture.ids.publish,
            expected_revision: saved.revision, intent: 'publish', confirmed: true});
        assert.equal(published.status, 'publish');
        const live = await ability('atshift-fields/get-current-values', parameters);
        const updated = await ability('atshift-fields/update-published-fields', {...parameters, expected_revision: live.revision,
            confirmed: true, operations: [{op: 'set-value', field_id: fixture.ids.text,
                row_ref: live.values[fixture.ids.rows][0].row_ref, value: 'Live row updated'}]});
        assert.equal(updated.saved, true);
        assert.equal(readState().values.http_rows[0].http_text, 'Live row updated');
        assert.equal(readState().post.post_status, 'publish');
        assert.equal(readState().post.post_content, 'Unconfigured native body remains unchanged.');
        wp('option', 'update', 'atshift_cfs_mcp_permissions', JSON.stringify({read: true}), '--format=json');
        const denied = await rpc('tools/call', {name: execute.name, arguments: {ability_name: 'atshift-fields/update-published-fields',
            parameters: {...parameters, expected_revision: updated.revision, confirmed: true,
                operations: [{op: 'set-value', field_id: fixture.ids.title, value: 'Must not be saved'}]}}});
        assert.ok(denied.isError || denied.structuredContent?.success === false || /not.*exposed|not.*available|not.*found|not.*allow|disabled|denied/i.test(JSON.stringify(denied)));
        assert.equal(readState().post.post_title, 'Through authenticated HTTP MCP');
        wp('option', 'update', 'atshift_cfs_mcp_permissions', JSON.stringify({read: true, write: true, upload: true, terms: true, publish: true, live: true}), '--format=json');
        const unauthenticated = await fetch(endpoint, {method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({jsonrpc: '2.0', id: 1, method: 'tools/list', params: {}})});
        assert.ok([401, 403].includes(unauthenticated.status));
        console.log('PASS: HTTP MCP schema/search/upload/term/create-row/validate/save/publish/live-update/readback, permission revocation and anonymous denial');
    } finally {
        wp('user', 'application-password', 'delete', env.WP_TEST_USER, uuid);
        wp('eval-file', fixturePath, 'cleanup');
    }
}
(async () => {
    try {
        for (let i = 0; i < 30; i++) {
            if (server.exitCode !== null) throw new Error('Dedicated test server did not start');
            try { if ((await fetch(base)).ok) break; } catch {}
            await new Promise(r => setTimeout(r, 200));
        }
        const files = ['verify-box-group.cjs', 'verify-loop-touch.cjs', 'verify-field-ui-smoke.cjs', 'verify-mcp-editor.cjs', 'verify-mcp-settings.cjs'];
        const selectedFiles = env.MCP_HTTP_ONLY === '1' ? [] : (env.MCP_TEST_FILES ? env.MCP_TEST_FILES.split(',') : files);
        assert.ok(selectedFiles.every(file => files.includes(file)));
        for (const editor of ['classic', 'block']) {
            wp('option', 'update', 'loop_test_editor', editor);
            console.log(`EDITOR: ${editor}`);
            for (const file of selectedFiles) nodeTest(file);
        }
        await transportTest();
    } finally {
        if (server.exitCode === null) {
            server.kill('SIGTERM');
            await new Promise(resolve => server.once('exit', resolve));
        }
        fs.closeSync(log);
        wp('option', 'update', 'atshift_cfs_mcp_permissions', previousPermissions, '--format=json');
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
