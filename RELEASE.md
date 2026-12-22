# Release Checklist

Releases are automated. Bump the version, write the notes, merge to `main` — the
tag, the signed build, and publishing all follow from that. **Don't tag by hand.**

## How the automation fits together

| Workflow | Trigger | What it does |
|---|---|---|
| `auto-tag.yml` | push to `main` touching `package.json` | Creates the matching `vX.Y.Z` tag (no-op if it already exists) |
| `release.yml` | push of a `v*` tag | Gates on typecheck + build + tests, then signs, notarizes, uploads, and publishes |

`auto-tag.yml` tags with `RELEASE_TAG_PAT` rather than `GITHUB_TOKEN`, because tags
created with the workflow token deliberately don't trigger other workflows —
`release.yml` would never fire.

## 1. Bump the version

`package.json` only:

```json
"version": "X.Y.Z"
```

That committed value is what triggers the tag. `release.yml` also sets it from the
tag at build time, so the two can't drift.

### The companion plugin has its own version

App-only releases don't touch it. When you change anything in `companion-plugin/`,
bump both the `Version:` header and `WPOE_VERSION` in
`wp-offline-editor-companion.php`. CI fails if the plugin changed since the last
release and the version didn't rise, because sites would never be offered the change.

- **Sites** read the version from the plugin source at the latest release's tag, and
  are offered an update only when it is higher than theirs. Every release must still
  attach `wp-offline-editor-companion.zip`: it's what they download, and plugins
  older than 1.5.6 treat every release as an update and fall back to a ZIP of the
  whole repository if it's missing.
- **The app** warns only when a site's plugin is older than `MIN_PLUGIN_VERSION` in
  `src/shared/version-utils.ts`. Raise that only when the app needs something a newer
  plugin added.
- Mention a plugin update in the release notes whenever there is one.

## 2. Write the release notes

**Required to publish.** Create `.github/release-notes/vX.Y.Z.md`:

- **First line** — the release title (becomes the release name; a leading `#` is stripped)
- **Blank line**
- **Body** — user-facing Markdown: what changed for the person using the app, not the internals

Without this file the build still runs and uploads assets, but the release stays an
unpublished draft and the publish step fails loudly.

## 3. Verify locally

```bash
pnpm test
npx tsc --noEmit -p tsconfig.node.json
npx tsc --noEmit -p tsconfig.web.json
pnpm build
```

CI runs all of these again, but failing here saves a round trip. Note that
`pnpm test` rebuilds the native SQLite module for Node and restores the Electron
build afterwards — see `scripts/run-tests.mjs`.

## 4. Commit, open a PR, merge

```bash
git checkout -b release/vX.Y.Z
git add package.json .github/release-notes/vX.Y.Z.md
git commit -m "Release X.Y.Z"
git push -u origin release/vX.Y.Z
gh pr create --base main
```

Merge once CI is green. **The merge is what starts the release** — nothing before it
tags or builds.

## 5. Watch the run

```bash
gh run list --limit 3
gh run watch <run-id> --interval 30
```

Budget roughly 5–10 minutes; Apple notarization dominates.

## 6. Confirm the result

```bash
gh release view vX.Y.Z --json name,isDraft,assets \
  --jq '{name, isDraft, assets: [.assets[].name]}'
```

Expect `isDraft: false` and all six assets: the DMG, its blockmap, the mac ZIP, its
blockmap, `latest-mac.yml`, and `wp-offline-editor-companion.zip`. The workflow
asserts this itself, so a green run means they're all there.

## If the release is left as a draft

Almost always a missing or malformed notes file. Notes are read from `main`'s HEAD
rather than from the tag, so the fix needs no new tag: commit
`.github/release-notes/vX.Y.Z.md` to `main`, then re-run the `build-mac` job and it
will publish.

```bash
gh run rerun <run-id> --job <build-mac-job-id>
```

## Updating your local app (optional)

```bash
npx electron-rebuild
pnpm build
npx electron-builder --mac --dir
cp -R dist/mac-arm64/NP\ Presspad.app /Applications/
```

## Known issues

- **Duplicate drafts.** electron-builder can create two draft releases for one
  tag and split the assets between them (hit in v1.1.6, v1.1.7). This is a race
  in electron-builder, not something we cause, and **every** v26 release has it —
  see the note below. The *Consolidate duplicate draft releases* step folds the
  drafts together, and *Verify release assets are complete* then fails the job if
  any of the six expected assets is missing. That pair is what actually protects
  a release; it works regardless of which electron-builder version we run.
- **Hand-tagging.** If you ever bypass `auto-tag.yml`, push the commit to `main`
  before the tag — otherwise the workflow checks out the wrong code.

## Held-back dependencies

These are deliberate. Re-check them, don't just bump them.

- **`electron-builder` pinned at `26.8.1`** (exact, no caret).

  **The original reason for this pin was wrong.** The pin was taken after the
  duplicate drafts in v1.1.6/v1.1.7, on the belief that 26.15.3 had introduced
  the bug and 26.8.1 was safe. It hadn't, and it isn't. Upstream
  [#10026](https://github.com/electron-userland/electron-builder/issues/10026)
  traced the cause to `PublishManager.getOrCreatePublisher()`, which `await`s
  `createPublisher()` *before* writing to its cache — so concurrent artifact
  uploads all see an empty cache, each builds its own `GitHubPublisher`, and each
  creates its own draft. The compiled `getOrCreatePublisher` is byte-identical in
  26.8.1 and 26.15.3. The race predates both (first reported in
  [#6676](https://github.com/electron-userland/electron-builder/issues/6676), 2022).
  It went quiet after the revert by luck, not because of it — it's a race, so it
  fires intermittently.

  So this pin buys us nothing against duplicate drafts. The consolidate + verify
  steps in `release.yml` are the real protection.

  The fix, [#10028](https://github.com/electron-userland/electron-builder/pull/10028),
  merged to `master` on 2026-07-22 — the v27 line. It shipped in
  `27.0.0-alpha.6` and is **not in any released v26**. Re-checked 2026-10-12:
  the v26 line has moved on to `26.17.0` (2026-09-26; note npm's `latest` tag
  still points at `26.15.3`, the newest v26 is under the `v26` tag), and its
  compiled `getOrCreatePublisher` is still byte-identical to 26.8.1's — no
  backport. v27 is still alpha (`27.0.0-alpha.10`). Don't wait for it.

  **The pin now only survives because unpinning needs testing, not because of the
  draft bug.** 26.8.1 → 26.15.7 is seven releases of change to the macOS artifact
  pipeline: blockmap and icon generation rewritten from `app-builder-bin` into
  TypeScript (26.14.0), the macOS zip target switched to native `zip` to preserve
  `.framework` symlinks (26.15.2), mac signing behaviour changes (26.15.0),
  `MacPackager` refactored (26.12.1), dmg toolset decoupled from Homebrew
  (26.11.0). Blockmaps and the zip are exactly what `electron-updater` consumes,
  so a green `pnpm test` proves nothing here.

  **To unpin** (worth doing — 26.15.2 in particular looks like a fix we want): do
  it early in a cycle, never the week of a release. Take `^26.17.0`, run a real
  signed build, and test an actual update from the previously published version,
  not just that the build succeeds.
- **Vite toolchain: no longer held back.** `electron-vite` 6.0.0 went stable on
  2026-10-14 and peers `vite ^6 || ^7 || ^8`, so Vite 8, `electron-vite` 6 and
  `@vitejs/plugin-react` 6 were taken together on 2026-11-01. `vite` is now a
  direct devDependency so its major is explicit rather than whatever the peer
  ranges resolve to. `externalizeDepsPlugin()` was dropped from
  `electron.vite.config.ts` — deprecated since electron-vite 5, and
  `build.externalizeDeps` defaults to `true`. If a future majors pass touches
  this, check `out/main/index.js` still `require()`s its dependencies rather than
  bundling them.
- **Electron majors are *not* held back for the database module.** Since v1.3.0
  `better-sqlite3-multiple-ciphers` is N-API, so one binary works across Electron
  majors — no rebuild against a new V8. An Electron major still deserves a human
  launch of the app before release, but it is ordinary review, not a blocker.
  One catch: `postinstall` (`electron-builder install-app-deps`, and the same
  step inside the release build) still asks `node-abi` for the new Electron's
  ABI, and fails `pnpm install` outright — "Could not detect abi for version
  45.2.1" — if the locked `node-abi` predates that major. The fix is
  `pnpm update node-abi --depth Infinity` (it's transitive, via
  `@electron/rebuild`; no override needed). Run `pnpm run postinstall` locally
  after taking an Electron major — `pnpm add` doesn't surface the failure.
  (Electron 43 → 44 and vitest 4 → 5 were taken together on 2026-10-12;
  Electron 44 → 45 and `electron-store` 11 → 12 on 2026-11-01.)
