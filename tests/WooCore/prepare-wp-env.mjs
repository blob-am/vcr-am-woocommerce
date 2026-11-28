/**
 * Adds this plugin to WooCommerce's own E2E environment.
 *
 * WooCommerce's .github/workflows/scripts/override-wp-env-plugins.js runs
 * first and writes .wp-env.e2e.override.json, which swaps the WooCommerce
 * source checkout for the release ZIP. This edits that file rather than
 * writing a second one: wp-env reads exactly one override per config.
 *
 * Usage: node prepare-wp-env.mjs <woocommerce plugin dir> <bare|vcr>
 *
 *   bare  WooCommerce alone. The baseline: whatever fails here fails
 *         without us and says nothing about the plugin.
 *   vcr   WooCommerce with the built plugin mounted. It is mounted, not
 *         listed under `plugins`, so wp-env does not try to activate it
 *         before WooCommerce is active; the workflow activates it after
 *         WooCommerce's setup script has run.
 *
 * Both modes pin the site's PHP to the plugin's floor, so the two runs
 * differ in the plugin alone.
 */

import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PLUGIN_SLUG = 'vcr-am-fiscal-receipts';
const SITE_PHP = '8.3';

const [woocommerceDir, mode] = process.argv.slice(2);

if (woocommerceDir === undefined || (mode !== 'bare' && mode !== 'vcr')) {
    throw new Error('usage: prepare-wp-env.mjs <woocommerce plugin dir> <bare|vcr>');
}

const overridePath = path.join(woocommerceDir, '.wp-env.e2e.override.json');

if (! existsSync(overridePath)) {
    throw new Error(
        `${overridePath} does not exist: run WooCommerce's override-wp-env-plugins.js first, `
        + 'or this run would test the WooCommerce source checkout instead of the release',
    );
}

const override = JSON.parse(readFileSync(overridePath, 'utf8'));

if (override.mappings?.['wp-content/plugins/woocommerce'] === undefined) {
    throw new Error(`${overridePath} does not map the WooCommerce release: ${JSON.stringify(override)}`);
}

override.phpVersion = SITE_PHP;

if (mode === 'vcr') {
    const repositoryRoot = fileURLToPath(new URL('../..', import.meta.url));
    const builtPlugin = path.join(repositoryRoot, 'build/e2e', PLUGIN_SLUG);

    if (! existsSync(path.join(builtPlugin, `${PLUGIN_SLUG}.php`))) {
        throw new Error(`${builtPlugin} holds no built plugin: run \`npm run build:e2e-plugin\` first`);
    }

    override.mappings[`wp-content/plugins/${PLUGIN_SLUG}`] = builtPlugin;
    override.mappings['wp-content/vcr-woo-core'] = path.join(repositoryRoot, 'tests/WooCore');
}

writeFileSync(overridePath, JSON.stringify(override, null, 2));
console.log(readFileSync(overridePath, 'utf8'));
