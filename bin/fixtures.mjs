#!/usr/bin/env node
// Writes the expected HTML next to every tests/fixtures/markdown/*.md, as Nera
// renders the page: frontmatter split off by `@nera-static/plugin-utils`, the
// body through `new MarkdownIt({ html: true })` (`@nera-static/core`,
// `src/core.js`). The package's renderer is compared with these files, so they
// are committed; run this again whenever a fixture changes.
//
//   <name>.html         what Nera shows (raw HTML passes through)
//   <name>.strip.html   the same without the raw HTML tokens: what the package
//                       shows with an empty `html` list. Only written when it
//                       differs from <name>.html.
//   <name>.meta.json    the frontmatter, when the file has any (dates as ISO
//                       strings)
//
// markdown-it, yaml and plugin-utils come from a checkout of the Nera
// generator, by default the sibling folder `../generator` (NERA_GENERATOR
// names another one). The package itself has no Node dependency.
//
//   node bin/fixtures.mjs           write the files
//   node bin/fixtures.mjs --check   write nothing, exit 1 when one is stale

import fs from 'node:fs'
import path from 'node:path'
import { createRequire } from 'node:module'
import { fileURLToPath, pathToFileURL } from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const dir = path.join(root, 'tests/fixtures/markdown')
const generator = path.resolve(process.env.NERA_GENERATOR ?? path.join(root, '../generator'))
const check = process.argv.includes('--check')

const load = async (name) => {
    const require = createRequire(path.join(generator, 'package.json'))
    let resolved
    try {
        resolved = require.resolve(name)
    } catch {
        console.error(`Cannot find ${name} in ${generator}. Run "npm install" there or set NERA_GENERATOR.`)
        process.exit(2)
    }
    return import(pathToFileURL(resolved).href)
}

const { default: MarkdownIt } = await load('markdown-it')
const { default: yaml } = await load('yaml')
const { FRONTMATTER_OPTIONS, splitFrontmatter } = await load('@nera-static/plugin-utils/frontmatter')

const md = new MarkdownIt({ html: true })

const isRawHtml = (token) => token.type === 'html_block' || token.type === 'html_inline'

// The tokens without raw HTML, at both levels: blocks and the children of an
// inline token.
const withoutRawHtml = (tokens) => tokens
    .filter((token) => !isRawHtml(token))
    .map((token) => {
        if (token.children) token.children = withoutRawHtml(token.children)
        return token
    })

const stale = []

const write = (file, content) => {
    const current = fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : null
    if (current === content) return
    stale.push(path.relative(root, file))
    if (!check) fs.writeFileSync(file, content)
}

const remove = (file) => {
    if (!fs.existsSync(file)) return
    stale.push(path.relative(root, file))
    if (!check) fs.rmSync(file)
}

const names = fs.readdirSync(dir).filter((name) => name.endsWith('.md')).sort()

for (const name of names) {
    const base = path.join(dir, name.slice(0, -'.md'.length))
    const raw = fs.readFileSync(path.join(dir, name), 'utf8')
    const split = splitFrontmatter(raw)
    const body = split ? split.body : raw

    const html = md.render(body)
    write(`${base}.html`, html)

    const env = {}
    const stripped = md.renderer.render(withoutRawHtml(md.parse(body, env)), md.options, env)
    if (stripped === html) remove(`${base}.strip.html`)
    else write(`${base}.strip.html`, stripped)

    if (split) {
        const meta = yaml.parse(split.yamlText, FRONTMATTER_OPTIONS) || {}
        write(`${base}.meta.json`, `${JSON.stringify(meta, null, 4)}\n`)
    } else {
        remove(`${base}.meta.json`)
    }
}

if (check && stale.length > 0) {
    console.error(`Stale fixtures:\n${stale.map((file) => `  ${file}`).join('\n')}`)
    process.exit(1)
}

console.log(check ? `${names.length} fixtures are up to date.` : `${names.length} fixtures, ${stale.length} files written or removed.`)
