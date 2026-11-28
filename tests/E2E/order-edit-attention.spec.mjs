import { test, expect } from '@playwright/test';
import { logIn } from './helpers/admin.mjs';
import { resetMockLog, resetMockPlan } from './helpers/mock-vcr.mjs';
import { evalFile, readVcrMeta, resetFiscalMeta, wpCli } from './helpers/wp-cli.mjs';

/**
 * E2E: an order whose receipt needs attention can still be edited, and its
 * "Fiscalize now" button reaches its handler.
 *
 * The meta box sits inside WooCommerce's order form. It used to render the
 * button as a form of its own, and forms do not nest: the browser dropped
 * the inner `<form>`, the inner `</form>` closed WooCommerce's, and the
 * box's hidden `action` and `_wpnonce` fields were submitted with the
 * order. Every order showing the button could not be saved -- not its
 * status, not its addresses -- and the button never reached its handler
 * either. Nothing here caught it, because no spec saved an order from that
 * screen; WooCommerce's own order-edit tests did, run with the plugin
 * active (.github/workflows/woo-core.yml).
 */
test.describe('Order edit screen with a receipt that needs attention', () => {
    let orderId;

    const clearFiscalizeQueue = () => wpCli([
        'db', 'query',
        "DELETE FROM wp_actionscheduler_actions WHERE hook = 'vcr_fiscalize_order'",
    ]);

    test.beforeEach(async () => {
        await resetMockLog();
        await resetMockPlan();
        await resetFiscalMeta();
        await clearFiscalizeQueue();

        orderId = await evalFile('create-paid-order.php');
        expect(orderId).toMatch(/^\d+$/);

        // Paying the order queued it. An order that needs attention has
        // nothing queued, and a queued action left here gets run by the
        // async runner on the next admin page load, moving the status off
        // manual_required before the spec looks at the screen.
        await clearFiscalizeQueue();

        await wpCli([
            'eval',
            `$order = wc_get_order(${orderId});`
            + " $order->update_meta_data('_vcr_fiscal_status', 'manual_required');"
            + " $order->update_meta_data('_vcr_last_error', 'Set by the E2E spec.');"
            + ' $order->save();',
        ]);
    });

    async function openOrder(page) {
        const editUrl = await wpCli(['eval', `echo wc_get_order(${orderId})->get_edit_order_url();`]);
        await page.goto(editUrl);
        await expect(page.getByRole('link', { name: 'Fiscalize now' })).toBeVisible();
    }

    test('saving the order keeps the new status', async ({ page }) => {
        await logIn(page);
        await openOrder(page);

        await page.locator('#order_status').selectOption('wc-on-hold');
        await page.locator('button.save_order').click();

        await expect(page.locator('#order_status')).toHaveValue('wc-on-hold');
        const status = await wpCli(['eval', `echo wc_get_order(${orderId})->get_status();`]);
        expect(status).toBe('on-hold');
    });

    test('"Fiscalize now" queues the order again', async ({ page }) => {
        await logIn(page);
        await openOrder(page);

        await page.getByRole('link', { name: 'Fiscalize now' }).click();

        await expect(page).toHaveURL(/vcr_notice=fiscalize_enqueued/);

        // The retry starts a new round: a fresh idempotency revision and a
        // new action. The action may already have run by now (the redirect
        // loads an admin page, which kicks the async runner), so it is
        // counted whatever its status, and the status meta is not asserted.
        const meta = await readVcrMeta(orderId);
        expect(meta._vcr_idempotency_revision).toBe('1');

        const queued = await wpCli([
            'db', 'query', '--skip-column-names',
            `SELECT COUNT(*) FROM wp_actionscheduler_actions WHERE hook = 'vcr_fiscalize_order' AND args = '[${orderId}]'`,
        ]);
        expect(queued.trim()).toBe('1');
    });
});
