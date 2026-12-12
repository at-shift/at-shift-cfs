const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const env = process.env;
assert.equal(env.ATSHIFT_CFS_DISPOSABLE, '1');
assert.ok(env.TEST_OUTPUT_DIR);
fs.mkdirSync(env.TEST_OUTPUT_DIR, {recursive: true});
const wp = args => [env.WP_CLI_PATH, `--path=${env.WP_PATH}`, ...args];
assert.match(execFileSync(env.PHP_BINARY, wp(['config', 'get', 'DB_NAME']), {encoding: 'utf8'}).trim(), /^fields_mcp_\d{14}$/);
function run(name, executable, args, extraEnv = {}) {
    const output = execFileSync(executable, args, {encoding: 'utf8', env: {...env, ...extraEnv}, timeout: 120000});
    fs.writeFileSync(path.join(env.TEST_OUTPUT_DIR, name + '.txt'), output);
    console.log(name + ': ' + output.trim().split('\n').slice(-1)[0]);
}
run('php-mcp-private', env.PHP_BINARY, wp(['eval-file', 'tests/verify-mcp-loop.php']), {ATSHIFT_CFS_TEST_MCP: '0'});
run('php-mcp-exposed', env.PHP_BINARY, wp(['eval-file', 'tests/verify-mcp-loop.php']), {ATSHIFT_CFS_TEST_MCP: '1'});
run('php-mcp-typed-native', env.PHP_BINARY, wp(['eval-file', 'tests/verify-mcp-fields.php']), {ATSHIFT_CFS_TEST_MCP: '1'});
run('php-mcp-completion', env.PHP_BINARY, wp(['eval-file', 'tests/verify-mcp-completion.php']), {ATSHIFT_CFS_TEST_MCP: '1'});
run('box-php', env.PHP_BINARY, wp(['eval-file', 'tests/verify-box-group.php']));
run('url-php', env.PHP_BINARY, wp(['eval-file', 'tests/verify-url-empty.php']));
run('wysiwyg', process.execPath, ['--test', 'tests/verify-wysiwyg-lifecycle.cjs']);
const files = execFileSync('rg', ['--files', '-g', '*.php', '-g', '*.js', '-g', '*.cjs'], {encoding: 'utf8'}).trim().split('\n');
for (const file of files) {
    execFileSync(file.endsWith('.php') ? env.PHP_BINARY : process.execPath, [file.endsWith('.php') ? '-l' : '--check', file]);
}
fs.writeFileSync(path.join(env.TEST_OUTPUT_DIR, 'syntax.txt'), files.map(file => 'PASS: ' + file).join('\n') + '\n');
execFileSync('git', ['diff', '--check']);
console.log(`PASS: syntax for ${files.length} PHP/JS/CJS files and diff check`);
