/**
 * After WooCommerce's suites have run with the plugin active: did the
 * plugin do its work, and did it do it without errors?
 *
 * WooCommerce's tests passing says the plugin got in nobody's way. It does
 * not say the plugin worked: a plugin that threw inside its own queue job
 * leaves every WooCommerce assertion green. So this drains the plugin's
 * queue and fails on
 *
 *   - any queued job of the plugin's that failed;
 *   - any PHP error, warning or notice raised from the plugin's files;
 *   - no sale reaching the mock at all, with --require-sales (the E2E
 *     suite pays for orders at checkout; the API suite need not).
 *
 * Run from WooCommerce's plugins/woocommerce directory, where
 * `pnpm wp-env:e2e` resolves, with the mock VCR listening on the host.
 *
 * Usage: node check-plugin-outcome.mjs [--require-sales]
 */

import { spawnSync } from 'node:child_process';

const PLUGIN_SLUG = 'vcr-am-fiscal-receipts';
const QUEUE_GROUP = 'vcr';
const MOCK_LOG_URL = 'http://127.0.0.1:9876/__test/log';

const requireSales = process.argv.includes('--require-sales');

function wp(args) {
    const result = spawnSync('pnpm', ['--silent', 'wp-env:e2e', 'run', 'cli', '--', 'wp', ...args], {
        encoding: 'utf8',
        maxBuffer: 64 * 1024 * 1024,
    });

    if (result.status !== 0) {
        throw new Error(`wp ${args.join(' ')} exited ${result.status}\n${result.stderr}\n${result.stdout}`);
    }

    return result.stdout.trim();
}

/**
 * Counted in SQL against the group's own row, which answers one way only.
 * Through as_get_scheduled_actions() the API run reported pending actions
 * in this group while `action-scheduler run --group` said the group did not
 * exist; why the two disagreed was not worked out.
 */
function countActions(status) {
    const php = 'global $wpdb;'
        + ' echo (int) $wpdb->get_var($wpdb->prepare('
        + '"SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions a'
        + ' JOIN {$wpdb->prefix}actionscheduler_groups g ON g.group_id = a.group_id'
        + ' WHERE g.slug = %s AND a.status = %s", '
        + `'${QUEUE_GROUP}', '${status}'));`;
    const answer = wp(['eval', php]);

    if (! /^\d+$/.test(answer)) {
        throw new Error(`counting ${status} actions printed ${JSON.stringify(answer)}, not a number`);
    }

    return Number(answer);
}

const problems = [];

// `action-scheduler run --group` refuses a group nothing was ever queued in,
// which is a real outcome here: a run whose orders never reached a paid
// status queues nothing. So it runs only when there is something to run.
if (countActions('pending') > 0) {
    wp(['action-scheduler', 'run', `--group=${QUEUE_GROUP}`, '--force']);
}

const failed = countActions('failed');
const pending = countActions('pending');
const complete = countActions('complete');
console.log(`Queue "${QUEUE_GROUP}": ${complete} complete, ${pending} pending, ${failed} failed`);

if (failed > 0) {
    const php = `foreach (as_get_scheduled_actions(['group' => '${QUEUE_GROUP}', 'status' => 'failed', 'per_page' => 20]) as $id => $action) {`
        + ' $logs = ActionScheduler::logger()->get_logs($id);'
        + ' $last = end($logs);'
        + ` echo $id, ' ', $action->get_hook(), ' ', wp_json_encode($action->get_args()), ': ', $last ? $last->get_message() : '(no log)', "\\n"; }`;
    console.log(wp(['eval', php]));
    problems.push(`${failed} of the plugin's queued jobs failed`);
}

// Where every order the plugin looked at ended up, and why. The numbers
// below say whether it filed anything; this says what it decided instead.
const outcomes = wp(['eval', `
    $rows = [];
    foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order', 'status' => array_keys(wc_get_order_statuses())]) as $order) {
        $status = $order->get_meta('_vcr_fiscal_status');
        if ($status === '') {
            continue;
        }
        $key = $status . ' | ' . ($order->get_meta('_vcr_last_error') ?: '-');
        $rows[$key] = ($rows[$key] ?? 0) + 1;
    }
    arsort($rows);
    foreach ($rows as $key => $count) {
        echo $count, ' x ', $key, "\\n";
    }
`]);
console.log(`Orders by fiscal status | last error:\n${outcomes === '' ? '(none)' : outcomes}`);

const debugLog = wp(['eval', 'echo is_readable(WP_CONTENT_DIR . "/debug.log") ? file_get_contents(WP_CONTENT_DIR . "/debug.log") : "";']);
const ourLines = debugLog
    .split('\n')
    .filter((line) => line.includes(`plugins/${PLUGIN_SLUG}/`) && /PHP (Fatal|Warning|Notice|Deprecated|Parse)/.test(line));

if (ourLines.length > 0) {
    console.log(ourLines.join('\n'));
    problems.push(`${ourLines.length} PHP error line(s) from the plugin's files in debug.log`);
}

const response = await fetch(MOCK_LOG_URL);

if (! response.ok) {
    throw new Error(`${MOCK_LOG_URL} answered ${response.status}`);
}

const requests = await response.json();
const count = (method, url) => requests.filter((entry) => entry.method === method && entry.url === url).length;
const sales = count('POST', '/api/v1/sales');
const refunds = count('POST', '/api/v1/sales/refund');
console.log(`Mock VCR: ${requests.length} request(s), ${sales} sale(s), ${refunds} refund(s)`);

if (requireSales && sales === 0) {
    problems.push('no sale reached the mock VCR: the plugin filed nothing for the orders the suite paid for');
}

if (problems.length > 0) {
    console.error(`\n${problems.join('\n')}`);
    process.exit(1);
}
