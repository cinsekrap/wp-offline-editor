import { readFileSync } from 'fs'
import { resolve } from 'path'
import { describe, it, expect } from 'vitest'
import {
  MIN_PLUGIN_VERSION,
  compareVersions,
  isPluginOutdated,
  pluginOutdatedMessage
} from '@shared/version-utils'

describe('compareVersions', () => {
  it('compares numerically, not alphabetically', () => {
    expect(compareVersions('1.3.10', '1.3.9')).toBeGreaterThan(0)
    expect(compareVersions('1.10.0', '1.9.9')).toBeGreaterThan(0)
  })

  it('ignores build metadata and treats a missing patch as 0', () => {
    expect(compareVersions('0.7.5-build.4', '0.7.5')).toBe(0)
    expect(compareVersions('1.4', '1.4.0')).toBe(0)
  })

  it('is null when either side is not a version', () => {
    expect(compareVersions('not-a-version', '1.0.0')).toBeNull()
  })
})

describe('isPluginOutdated', () => {
  it('is true only below the minimum', () => {
    expect(isPluginOutdated('1.3.9', '1.3.10')).toBe(true)
    expect(isPluginOutdated('1.3.10', '1.3.10')).toBe(false)
  })

  it('accepts any newer plugin, whatever the minor or major', () => {
    expect(isPluginOutdated('1.5.6', '1.3.10')).toBe(false)
    expect(isPluginOutdated('2.0.0', '1.3.10')).toBe(false)
  })

  it('does not nag about a version it cannot read', () => {
    expect(isPluginOutdated('unknown')).toBe(false)
  })
})

describe('pluginOutdatedMessage', () => {
  it('names both the installed and the needed version', () => {
    const message = pluginOutdatedMessage('1.2.0')
    expect(message).toContain('v1.2.0')
    expect(message).toContain(`v${MIN_PLUGIN_VERSION}`)
  })
})

describe('companion plugin source', () => {
  const source = readFileSync(
    resolve(__dirname, '../../companion-plugin/wp-offline-editor-companion.php'),
    'utf8'
  )
  const header = source.match(/^ \* Version: (\d+\.\d+\.\d+)$/m)?.[1]
  const constant = source.match(/define\( 'WPOE_VERSION', '([^']+)' \);/)?.[1]

  it('has one version, in both the header and WPOE_VERSION', () => {
    expect(header).toBeDefined()
    expect(constant).toBe(header)
  })

  it('satisfies the minimum this app asks for', () => {
    expect(isPluginOutdated(header!)).toBe(false)
  })
})
