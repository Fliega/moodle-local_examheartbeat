// Builds the AMD modules of local_examheartbeat without grunt: esbuild turns each ES module in amd/src into a
// minified CommonJS file, and a small wrapper makes it a named define() with its dependencies, like Moodle's own build.
// Usage, from the plugin folder: node dev/build_amd.js [module ...]   (no names: every module in amd/src)
// Needs the esbuild package; set ESBUILD_PATH if it is not installed where node can find it.
const fs = require('fs');
const path = require('path');
const esbuild = require(process.env.ESBUILD_PATH || 'esbuild');

const root = path.resolve(__dirname, '..');
const srcdir = path.join(root, 'amd/src');
const outdir = path.join(root, 'amd/build');
const names = process.argv.slice(2).length ? process.argv.slice(2)
    : fs.readdirSync(srcdir).filter((f) => f.endsWith('.js')).map((f) => f.slice(0, -3));

for (const name of names) {
    const file = path.join(srcdir, name + '.js');
    const src = fs.readFileSync(file, 'utf8');
    const deps = [...src.matchAll(/^import [^;]* from '([^']+)';$/gm)].map((m) => m[1]);
    const result = esbuild.buildSync({
        entryPoints: [file],
        bundle: true,
        format: 'cjs',
        minify: true,
        target: 'es2020',
        external: deps,
        sourcemap: 'external',
        write: false,
        outdir,
    });
    const js = result.outputFiles.find((f) => f.path.endsWith('.js')).text.replace(/\/\/# sourceMappingURL=.*\n?$/, '');
    const map = result.outputFiles.find((f) => f.path.endsWith('.map'));
    const lookup = deps.map((d, i) => `${JSON.stringify(d)}:d${i}`).join(',');
    const args = deps.map((d, i) => `d${i}`).join(',');
    const out = `define(${JSON.stringify('local_examheartbeat/' + name)},${JSON.stringify(deps).replace(/,/g, ', ')},function(${args}){`
        + `var module={exports:{}},exports=module.exports,require=function(i){return {${lookup}}[i]};${js.trim()}\n`
        + `return module.exports});\n//# sourceMappingURL=${name}.min.js.map\n`;
    fs.writeFileSync(path.join(outdir, name + '.min.js'), out);
    if (map) {
        fs.writeFileSync(path.join(outdir, name + '.min.js.map'), map.text);
    }
    console.log(`built ${name}.min.js (${out.length} bytes)${deps.length ? ', deps ' + deps.join(' ') : ''}`);
}
