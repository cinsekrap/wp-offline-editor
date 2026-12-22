/**
 * The oldest companion plugin this version of the app works with.
 *
 * The plugin has its own version number and most app releases don't touch it, so
 * this is a floor, not a match. Raise it only when the app starts relying on
 * something a newer plugin added, or when older plugins have a security problem
 * worth nagging about — and never above the version in companion-plugin/, or the
 * app asks for an update that doesn't exist (a test enforces that).
 *
 * 1.3.10: closed the scratchpad read holes; no behaviour change since.
 */
export const MIN_PLUGIN_VERSION = '1.3.10'

function parseVersion(version: string): number[] | null {
  const match = version.match(/^(\d+)\.(\d+)(?:\.(\d+))?/)
  return match ? [Number(match[1]), Number(match[2]), Number(match[3] ?? 0)] : null
}

/** Negative when a < b, positive when a > b, 0 when equal; null if either isn't a version. */
export function compareVersions(a: string, b: string): number | null {
  const left = parseVersion(a)
  const right = parseVersion(b)
  if (!left || !right) return null
  for (let i = 0; i < 3; i++) {
    if (left[i] !== right[i]) return left[i] - right[i]
  }
  return 0
}

/** True when the site's plugin is older than the app needs. An unreadable version is not "old". */
export function isPluginOutdated(pluginVersion: string, minimum = MIN_PLUGIN_VERSION): boolean {
  const order = compareVersions(pluginVersion, minimum)
  return order !== null && order < 0
}

export function pluginOutdatedMessage(pluginVersion: string): string {
  return `This site has companion plugin v${pluginVersion}, but Presspad needs v${MIN_PLUGIN_VERSION} or later. Update the plugin or some elements may not sync with your WordPress site.`
}
