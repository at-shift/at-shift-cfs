// Package the current candidate for testing before committing or publishing it.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const {createHash} = require('node:crypto');
const {execFileSync} = require('node:child_process');
const source = path.resolve(__dirname, '..');
const output = path.resolve(process.env.RELEASE_OUTPUT_DIR || path.join(source, '../packages/candidate'));
const slug = 'atshift-fields-maintenance-for-custom-field-suite';
const main = fs.readFileSync(path.join(source, 'cfs.php'), 'utf8');
const version = main.match(/^Version: (\d+\.\d+\.\d+)$/m)[1];
assert.ok(main.includes(`define( 'ATSHIFT_CFS_VERSION', '${version}' )`));
assert.ok(fs.readFileSync(path.join(source, 'readme.txt'), 'utf8').includes(`Stable tag: ${version}\n`));
const files = [...new Set(execFileSync('git', ['ls-files', '-z', '--cached', '--others', '--exclude-standard'], {cwd: source, encoding: 'utf8'}).split('\0').filter(Boolean))];
const paths = new Set(files);
for (const file of files) {
    let dir = path.dirname(file);
    while (dir !== '.') { paths.add(dir); dir = path.dirname(dir); }
}
const attrs = execFileSync('git', ['check-attr', '-z', '--stdin', 'export-ignore'], {cwd: source, input: [...paths].join('\0') + '\0', encoding: 'utf8'}).split('\0');
const excluded = new Set();
for (let i = 0; i + 2 < attrs.length; i += 3) if (attrs[i + 2] === 'set') excluded.add(attrs[i]);
const chosen = files.filter(file => {
    if (file.split('/').some(part => part.startsWith('.') || part.endsWith('~'))) return false;
    let p = file;
    while (p !== '.') { if (excluded.has(p) || excluded.has(p + '/')) return false; p = path.dirname(p); }
    // Directory export-ignore patterns are applied to directory entries by git archive.
    return !/^(tests|docs|doc|private-docs|packages)\//.test(file);
});
assert.ok(chosen.includes('templates/ai-guide.md'));
assert.equal(chosen.filter(file => file.endsWith('.po')).length, 18);
assert.equal(chosen.filter(file => file.endsWith('.mo')).length, 18);
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'fields-package-'));
try {
    const root = path.join(temp, slug);
    for (const file of chosen) {
        assert.ok(!fs.lstatSync(path.join(source, file)).isSymbolicLink(), file);
        fs.mkdirSync(path.dirname(path.join(root, file)), {recursive: true});
        fs.copyFileSync(path.join(source, file), path.join(root, file));
    }
    fs.mkdirSync(output, {recursive: true});
    const zip = path.join(output, `${slug}-${version}.zip`);
    assert.ok(!fs.existsSync(zip), 'Use a fresh candidate directory; do not overwrite a verified ZIP.');
    execFileSync('zip', ['-qrX', zip, slug], {cwd: temp});
    execFileSync('unzip', ['-tq', zip]);
    const hash = createHash('sha256').update(fs.readFileSync(zip)).digest('hex');
    fs.writeFileSync(zip + '.sha256', `${hash}  ${path.basename(zip)}\n`);
    fs.writeFileSync(path.join(output, 'manifest.json'), JSON.stringify({version, sha256: hash, files: chosen.sort()}, null, 2) + '\n');
    console.log(JSON.stringify({version, zip, sha256: hash, files: chosen.length}));
} finally { fs.rmSync(temp, {recursive: true, force: true}); }
