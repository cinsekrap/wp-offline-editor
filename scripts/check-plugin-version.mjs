#!/usr/bin/env node
/**
 * Fails when the companion plugin has changed since the last release but its
 * version hasn't gone up. Sites are offered a plugin update only when that
 * version rises, so an unbumped change would ship and never reach anyone.
 *
 * Compares against the newest release tag before this commit (HEAD^, so the
 * answer is the same whether or not HEAD has just been tagged). Needs full
 * history and tags: `fetch-depth: 0` in CI.
 */
import { execFileSync } from 'child_process'

const DIR = 'companion-plugin'
const FILE = `${DIR}/wp-offline-editor-companion.php`
const git = (...args) => execFileSync('git', args, { encoding: 'utf8' }).trim()

const versionAt = (ref) => {
  const match = git('show', `${ref}:${FILE}`).match(/^ \* Version: (\d+)\.(\d+)\.(\d+)$/m)
  if (!match) throw new Error(`No "Version: X.Y.Z" header in ${FILE} at ${ref}`)
  return match.slice(1).map(Number)
}

const base = git('describe', '--tags', '--abbrev=0', '--match', 'v*', 'HEAD^')
const changed = git('diff', '--name-only', base, 'HEAD', '--', DIR)
if (!changed) {
  console.log(`Companion plugin unchanged since ${base}.`)
  process.exit(0)
}

const before = versionAt(base)
const now = versionAt('HEAD')
const i = now.findIndex((n, idx) => n !== before[idx])
if (i === -1 || now[i] < before[i]) {
  console.error(
    `::error::The companion plugin changed since ${base} but its version didn't go up (${before.join('.')} → ${now.join('.')}).\n` +
      `Bump both the Version header and WPOE_VERSION in ${FILE}. Changed files:\n${changed}`
  )
  process.exit(1)
}
console.log(`Companion plugin changed since ${base}: ${before.join('.')} → ${now.join('.')}.`)
