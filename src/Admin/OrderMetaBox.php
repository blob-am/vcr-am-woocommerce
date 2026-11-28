<?php

declare(strict_types=1);

namespace BlobSolutions\WooCommerceVcrAm\Admin;

use BlobSolutions\WooCommerceVcrAm\Fiscal\FiscalStatus;
use BlobSolutions\WooCommerceVcrAm\Fiscal\FiscalStatusMeta;
use BlobSolutions\WooCommerceVcrAm\Refund\RefundFiscalizeNowHandler;
use BlobSolutions\WooCommerceVcrAm\Refund\RefundStatusMeta;
use BlobSolutions\WooCommerceVcrAm\Request\QueryParameter;
use BlobSolutions\WooCommerceVcrAm\Support\ReportPage;
use WC_Order;
use WC_Order_Refund;
use WP_Post;

if (! defined('ABSPATH')) {
    exit;
}


/**
 * The "VCR Fiscal Receipt" sidebar meta box on the WooCommerce order
 * edit screen. Read-only summary of fiscalisation state plus a
 * "Fiscalize now" button for terminal-failure states (Failed and
 * ManualRequired).
 *
 * HPOS-aware: registers against both the new `woocommerce_page_wc-orders`
 * screen (HPOS custom-table edit) and the legacy `shop_order` post type.
 * The render callback receives a WC_Order on HPOS and a WP_Post on the
 * legacy screen, both branches are handled via the {@see self::resolveOrder()}
 * helper.
 *
 * Status-driven render — each FiscalStatus has its own renderer so the
 * UX can speak plainly to that state ("queued for next attempt" vs
 * "registered with SRC" vs "needs admin attention") without a single
 * generic template trying to be everything at once.
 */
class OrderMetaBox
{
    public const META_BOX_ID = 'vcr-fiscal-status';

    /**
     * Query-string param appended after a redirect from the Fiscalize-now
     * handler. Read by {@see self::renderNotice()} to surface success or
     * failure feedback inline in the meta box.
     */
    public const NOTICE_QUERY_PARAM = 'vcr_notice';

    public function __construct(
        private readonly FiscalStatusMeta $meta,
        private readonly RefundStatusMeta $refundMeta,
    ) {
    }

    public function register(): void
    {
        add_action('add_meta_boxes', [$this, 'addMetaBox']);
    }

    public function addMetaBox(): void
    {
        add_meta_box(
            self::META_BOX_ID,
            __('VCR Fiscal Receipt', 'vcr-am-fiscal-receipts'),
            [$this, 'render'],
            // Both screens — HPOS new + legacy post type. WC core does
            // the equivalent dual-registration for its own boxes.
            ['woocommerce_page_wc-orders', 'shop_order'],
            'side',
            'default',
        );
    }

    /**
     * @param  WC_Order|WP_Post|mixed $postOrOrder
     */
    public function render($postOrOrder): void
    {
        $order = $this->resolveOrder($postOrOrder);

        if (! $order instanceof WC_Order) {
            echo '<p>' . esc_html(__('Order not available.', 'vcr-am-fiscal-receipts')) . '</p>';

            return;
        }

        $this->renderNotice();

        $status = $this->meta->status($order);

        if ($status === null) {
            $this->renderNotEnqueued($order);
            // A refund can exist on an order this plugin never registered a
            // sale for, and its state belongs on screen all the same.
            $this->renderRefundsSection($order);
            $this->renderReportLink($order);

            return;
        }

        match ($status) {
            FiscalStatus::Pending => $this->renderPending($order),
            FiscalStatus::Success => $this->renderSuccess($order),
            FiscalStatus::Failed => $this->renderFailed($order),
            FiscalStatus::ManualRequired => $this->renderManualRequired($order),
        };

        $this->renderRefundsSection($order);
        $this->renderReportLink($order);
    }

    private function renderReportLink(WC_Order $order): void
    {
        printf(
            '<p><a href="%s">%s</a></p>',
            esc_url(ReportPage::url($order->get_id())),
            esc_html(__('Something wrong? Build a problem report', 'vcr-am-fiscal-receipts')),
        );
    }

    /**
     * @param  WC_Order|WP_Post|mixed $postOrOrder
     */
    private function resolveOrder($postOrOrder): ?WC_Order
    {
        if ($postOrOrder instanceof WC_Order) {
            return $postOrOrder;
        }

        if ($postOrOrder instanceof WP_Post) {
            $resolved = wc_get_order($postOrOrder->ID);

            return $resolved instanceof WC_Order ? $resolved : null;
        }

        return null;
    }

    private function renderNotEnqueued(WC_Order $order): void
    {
        echo '<p>' . esc_html(__(
            'Not yet fiscalised. The plugin will queue this order automatically once payment completes.',
            'vcr-am-fiscal-receipts',
        )) . '</p>';

        // WooCommerce has not announced a payment for an order in one of
        // these statuses, so the plugin has sent nothing. When the customer's
        // bank says otherwise, the gateway never reported back, and the only
        // person who can tell is the one reading this box.
        if (! in_array($order->get_status(), ['pending', 'failed'], true)) {
            return;
        }

        echo '<p>' . esc_html(__(
            'WooCommerce has not been told that this order is paid, so no receipt was requested. If the customer has in fact paid, the payment gateway did not report it back to the store: change the order status to "Processing" and the receipt will be registered.',
            'vcr-am-fiscal-receipts',
        )) . '</p>';
    }

    private function renderPending(WC_Order $order): void
    {
        $attempt = $this->meta->attemptCount($order);
        $lastError = $this->meta->lastError($order);

        echo '<p><strong>' . esc_html(__('Status:', 'vcr-am-fiscal-receipts')) . '</strong> '
            . esc_html(__('Queued for fiscalisation', 'vcr-am-fiscal-receipts')) . '</p>';

        if ($attempt > 0) {
            // absint() is the WP-idiomatic "I promise this is a safe
            // integer" wrapper that satisfies the EscapeOutput sniff
            // for printf %d substitution.
            printf(
                '<p>%s %d</p>',
                esc_html(__('Attempts so far:', 'vcr-am-fiscal-receipts')),
                absint($attempt),
            );
        }

        if ($lastError !== null) {
            $this->renderErrorBlock($lastError);
        }
    }

    private function renderSuccess(WC_Order $order): void
    {
        echo '<p><strong>' . esc_html(__('Status:', 'vcr-am-fiscal-receipts')) . '</strong> '
            . esc_html(__('Registered with SRC', 'vcr-am-fiscal-receipts')) . '</p>';

        $this->renderKeyValueTable([
            __('Fiscal serial', 'vcr-am-fiscal-receipts') => $this->meta->fiscal($order),
            __('CRN', 'vcr-am-fiscal-receipts') => $this->meta->crn($order),
            __('Receipt id', 'vcr-am-fiscal-receipts') => $this->meta->urlId($order),
        ]);
    }

    private function renderFailed(WC_Order $order): void
    {
        echo '<p><strong>' . esc_html(__('Status:', 'vcr-am-fiscal-receipts')) . '</strong> '
            . esc_html(__('Failed (retries exhausted)', 'vcr-am-fiscal-receipts')) . '</p>';

        $lastError = $this->meta->lastError($order);
        if ($lastError !== null) {
            $this->renderErrorBlock($lastError);
        }

        $this->renderFiscalizeNowButton($order);
    }

    private function renderManualRequired(WC_Order $order): void
    {
        echo '<p><strong>' . esc_html(__('Status:', 'vcr-am-fiscal-receipts')) . '</strong> '
            . esc_html(__('Needs your attention', 'vcr-am-fiscal-receipts')) . '</p>';

        $lastError = $this->meta->lastError($order);
        if ($lastError !== null) {
            $this->renderErrorBlock($lastError);
        }

        $this->renderFiscalizeNowButton($order);
    }

    /**
     * A nonce'd link, not a form: this box renders inside WooCommerce's own
     * order form, and a form cannot nest. The browser drops the inner
     * `<form>` tag, the inner `</form>` closes WooCommerce's form, and the
     * hidden `action` and `_wpnonce` fields join the order's. Shipped that
     * way, an order in this state could not be saved at all -- status,
     * addresses, nothing -- and the button itself never reached its handler.
     * A link is how WordPress and WooCommerce do a one-click action on a
     * single record too (Trash, the orders list's Complete).
     */
    private function renderFiscalizeNowButton(WC_Order $order): void
    {
        $orderId = $order->get_id();
        $url = wp_nonce_url(
            add_query_arg(
                ['action' => FiscalizeNowHandler::ACTION, 'order_id' => $orderId],
                admin_url('admin-post.php'),
            ),
            FiscalizeNowHandler::NONCE_ACTION . '_' . $orderId,
        );

        printf(
            '<p style="margin-top:1em"><a href="%s" class="button button-primary">%s</a></p>',
            esc_url($url),
            esc_html(__('Fiscalize now', 'vcr-am-fiscal-receipts')),
        );
    }

    private function renderErrorBlock(string $message): void
    {
        echo '<p><strong>' . esc_html(__('Last error:', 'vcr-am-fiscal-receipts')) . '</strong></p>';
        echo '<p style="color:#b32d2e">' . esc_html($message) . '</p>';
    }

    /**
     * @param array<string, ?string> $rows
     */
    private function renderKeyValueTable(array $rows): void
    {
        echo '<table class="widefat striped" style="margin-top:0.5em"><tbody>';

        foreach ($rows as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            echo '<tr>';
            echo '<th scope="row" style="width:40%">' . esc_html($label) . '</th>';
            echo '<td><code>' . esc_html($value) . '</code></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    private function renderNotice(): void
    {
        $notice = QueryParameter::text(self::NOTICE_QUERY_PARAM);
        if ($notice === null) {
            return;
        }

        $message = match ($notice) {
            'fiscalize_enqueued' => __('Fiscalisation re-queued. The next attempt will run shortly.', 'vcr-am-fiscal-receipts'),
            'fiscalize_skipped_success' => __('Order is already fiscalised — nothing to retry.', 'vcr-am-fiscal-receipts'),
            'fiscalize_skipped_state' => __('Order is not in a state that can be retried.', 'vcr-am-fiscal-receipts'),
            'fiscalize_invalid_order' => __('The selected order could not be found.', 'vcr-am-fiscal-receipts'),
            'refund_enqueued' => __('Refund registration re-queued. The next attempt will run shortly.', 'vcr-am-fiscal-receipts'),
            'refund_skipped_success' => __('Refund is already registered with SRC — nothing to retry.', 'vcr-am-fiscal-receipts'),
            'refund_skipped_state' => __('Refund is not in a state that can be retried.', 'vcr-am-fiscal-receipts'),
            'refund_invalid' => __('The selected refund could not be found.', 'vcr-am-fiscal-receipts'),
            default => null,
        };

        if ($message === null) {
            return;
        }

        $cssClass = ($notice === 'fiscalize_enqueued' || $notice === 'refund_enqueued')
            ? 'notice-success'
            : 'notice-warning';

        printf(
            '<div class="notice %s inline" style="padding:0.5em;margin:0 0 1em"><p>%s</p></div>',
            esc_attr($cssClass),
            esc_html($message),
        );
    }

    /**
     * Render a per-refund fiscal status block under the main sale block.
     * Each WC refund the order has gets its own mini-section showing
     * registration state and a "Register refund now" button when
     * appropriate.
     *
     * Renders nothing if the order has no refunds — keeps the meta box
     * compact for the typical "no refunds yet" case.
     */
    private function renderRefundsSection(WC_Order $order): void
    {
        $refunds = $order->get_refunds();

        if ($refunds === []) {
            return;
        }

        echo '<hr style="margin:1em 0">';
        echo '<p><strong>' . esc_html(__('Refunds:', 'vcr-am-fiscal-receipts')) . '</strong></p>';

        foreach ($refunds as $refund) {
            $this->renderRefundBlock($refund);
        }
    }

    private function renderRefundBlock(WC_Order_Refund $refund): void
    {
        $status = $this->refundMeta->status($refund);

        echo '<div style="margin:0.5em 0;padding:0.5em;border:1px solid #dcdcde">';
        printf(
            '<p style="margin:0 0 0.3em"><strong>%s</strong> #%d (%s)</p>',
            esc_html(__('Refund', 'vcr-am-fiscal-receipts')),
            absint($refund->get_id()),
            esc_html(wc_price((float) $refund->get_amount())),
        );

        if ($status === null) {
            echo '<p style="margin:0">' . esc_html(__('Status: not yet enqueued.', 'vcr-am-fiscal-receipts')) . '</p>';
            echo '</div>';

            return;
        }

        echo '<p style="margin:0 0 0.3em">';
        echo '<strong>' . esc_html(__('Status:', 'vcr-am-fiscal-receipts')) . '</strong> ';
        echo esc_html($this->refundStatusLabel($status));
        echo '</p>';

        $lastError = $this->refundMeta->lastError($refund);
        if ($lastError !== null) {
            echo '<p style="margin:0 0 0.3em;color:#b32d2e">' . esc_html($lastError) . '</p>';
        }

        if ($status === FiscalStatus::Success) {
            $fiscal = $this->refundMeta->fiscal($refund);
            $crn = $this->refundMeta->crn($refund);
            $urlId = $this->refundMeta->urlId($refund);

            $bits = [];
            if ($fiscal !== null && $fiscal !== '') {
                $bits[] = __('Fiscal:', 'vcr-am-fiscal-receipts') . ' ' . $fiscal;
            }
            if ($crn !== null && $crn !== '') {
                $bits[] = __('CRN:', 'vcr-am-fiscal-receipts') . ' ' . $crn;
            }
            if ($urlId !== null) {
                $bits[] = __('Receipt id:', 'vcr-am-fiscal-receipts') . ' ' . $urlId;
            }

            if ($bits !== []) {
                echo '<p style="margin:0;font-size:0.9em">' . esc_html(implode(' · ', $bits)) . '</p>';
            }
        }

        if ($status === FiscalStatus::Failed || $status === FiscalStatus::ManualRequired) {
            $this->renderRegisterRefundNowButton($refund);
        }

        echo '</div>';
    }

    /** A link for the reason {@see self::renderFiscalizeNowButton()} gives. */
    private function renderRegisterRefundNowButton(WC_Order_Refund $refund): void
    {
        $refundId = $refund->get_id();
        $url = wp_nonce_url(
            add_query_arg(
                ['action' => RefundFiscalizeNowHandler::ACTION, 'refund_id' => $refundId],
                admin_url('admin-post.php'),
            ),
            RefundFiscalizeNowHandler::NONCE_ACTION . '_' . $refundId,
        );

        printf(
            '<p style="margin-top:0.5em"><a href="%s" class="button button-secondary">%s</a></p>',
            esc_url($url),
            esc_html(__('Register refund now', 'vcr-am-fiscal-receipts')),
        );
    }

    private function refundStatusLabel(FiscalStatus $status): string
    {
        return match ($status) {
            FiscalStatus::Pending => __('Queued for SRC registration', 'vcr-am-fiscal-receipts'),
            FiscalStatus::Success => __('Registered with SRC', 'vcr-am-fiscal-receipts'),
            FiscalStatus::Failed => __('Failed (retries exhausted)', 'vcr-am-fiscal-receipts'),
            FiscalStatus::ManualRequired => __('Needs your attention', 'vcr-am-fiscal-receipts'),
        };
    }
}
