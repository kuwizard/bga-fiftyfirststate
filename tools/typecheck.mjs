// Type-checks the client as tsconfig.json does, plus what the server really
// sends: every getAllDatas() and state args payload GamedatasShapeTest builds on
// the harness is assigned to its type in src/ts/types.d.ts, so a changed PHP
// payload fails here. bga-framework.d.ts is synced from BGA and never edited:
// its own errors are ignored. Emits nothing; exits 1 on any other error.
//
//   composer typecheck      (needs tools/harness/start-db.sh)

import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import ts from 'typescript';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const configPath = path.join(root, 'tsconfig.json');
const ignoredFile = path.join(root, 'bga-framework.d.ts');
/** Never written to disk: the compiler reads it from memory */
const payloadsFile = path.join(root, 'src/ts/__payloads__.ts');

// getAllDatas() alone, without what BGA's framework adds to it; `score` is an int here
const HEADER = `
type SentPlayer = Omit<FsPlayer, 'beginner' | 'eliminated' | 'is_ai' | 'zombie' | 'score'> & { score: number };
type SentGamedatas = Omit<FsGamedatas, 'gamestate' | 'gamestates' | 'playerorder' | 'players'> & { players: FsIdMap<SentPlayer> };
`;

/** The harness's payloads by file name, and whether the test that makes them passed. */
function payloads() {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'fs-payloads-'));
    try {
        const run = spawnSync('php', ['vendor/bin/phpunit', '-c', 'tools/tests/phpunit.xml', '--filter', 'GamedatasShapeTest'], {
            cwd: root,
            env: { ...process.env, PAYLOADS_DIR: dir, XDEBUG_MODE: 'off' },
            encoding: 'utf8',
        });
        if (run.status !== 0) {
            process.stderr.write(run.error ? `${run.error.message}\n` : run.stdout + run.stderr);
        }
        const files = fs.readdirSync(dir).sort()
            .map((name) => [name.replace(/\.json$/, ''), JSON.parse(fs.readFileSync(path.join(dir, name), 'utf8'))]);

        return { files, passed: run.status === 0 };
    } finally {
        fs.rmSync(dir, { recursive: true, force: true });
    }
}

/** One typed constant per payload, and the line each one starts at. */
function source(files) {
    let text = HEADER;
    const starts = [];
    files.forEach(([name, payload], i) => {
        const state = name.match(/^args-(\w+)\./)?.[1];
        // BGA leaves out a `_private` that holds nothing for the viewer
        if (state && payload?._private === null) delete payload._private;
        const type = state ? `FsStateArgs['${state}']` : 'SentGamedatas';
        starts.push({ line: text.split('\n').length - 1, name });
        text += `const payload${i}: ${type} = ${JSON.stringify(payload, null, 4)};\n`;
    });

    return { text, starts };
}

const host = {
    getCanonicalFileName: (fileName) => fileName,
    getCurrentDirectory: () => root,
    getNewLine: () => '\n',
};

const { config, error } = ts.readConfigFile(configPath, ts.sys.readFile);
if (error) {
    process.stderr.write(ts.formatDiagnosticsWithColorAndContext([error], host));
    process.exit(1);
}
const parsed = ts.parseJsonConfigFileContent(config, ts.sys, root, { skipLibCheck: false, noEmit: true }, configPath);

const { files, passed } = payloads();
const { text, starts } = source(files);

const compilerHost = ts.createCompilerHost(parsed.options);
const { getSourceFile, fileExists, readFile } = compilerHost;
compilerHost.fileExists = (file) => path.resolve(file) === payloadsFile || fileExists(file);
compilerHost.readFile = (file) => (path.resolve(file) === payloadsFile ? text : readFile(file));
compilerHost.getSourceFile = (file, language, ...rest) => (path.resolve(file) === payloadsFile
    ? ts.createSourceFile(file, text, language)
    : getSourceFile.call(compilerHost, file, language, ...rest));

const program = ts.createProgram([...parsed.fileNames, payloadsFile], parsed.options, compilerHost);
const diagnostics = [...parsed.errors, ...ts.getPreEmitDiagnostics(program)]
    .filter((d) => d.file === undefined || path.resolve(d.file.fileName) !== ignoredFile);

/** A payload's error names the payload and the line of JSON; the others are tsc's own. */
function format(d) {
    if (d.file === undefined || path.resolve(d.file.fileName) !== payloadsFile) {
        return ts.formatDiagnosticsWithColorAndContext([d], host);
    }
    const { line } = d.file.getLineAndCharacterOfPosition(d.start);
    const payload = starts.findLast((s) => s.line <= line)?.name ?? '(header)';

    return `${payload}: ${text.split('\n')[line].trim()}\n  ${ts.flattenDiagnosticMessageText(d.messageText, '\n  ')}\n`;
}

if (diagnostics.length > 0) {
    // One payload's mistake repeats in every table: each message once
    const messages = new Map(diagnostics.map((d) => [ts.flattenDiagnosticMessageText(d.messageText, '\n'), d]));
    for (const d of messages.values()) process.stderr.write(format(d));
    process.stderr.write(`\n${diagnostics.length} error(s), ${messages.size} distinct, not counting bga-framework.d.ts.\n`);
}
if (files.length === 0) {
    process.stderr.write('typecheck: the harness sent no payloads.\n');
}
if (diagnostics.length > 0 || files.length === 0 || !passed) {
    process.exit(1);
}

console.log(`typecheck: ${parsed.fileNames.length} files and ${files.length} payloads, no errors.`);
