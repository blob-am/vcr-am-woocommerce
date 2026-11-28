<?php

/**
 * Connects the plugin to the mock VCR before WooCommerce's own suites run.
 *
 * Run once with `wp eval-file`, after activation. An unconnected plugin
 * files nothing, so without this the run would only prove that the plugin
 * loads; connected, every order WooCommerce's tests pay for goes through
 * the queue and out to the mock.
 *
 * No strict_types declaration: eval-file runs the file through eval(),
 * where one is fatal.
 *
 * Unlike tests/E2E/mu-plugins/vcr-e2e-bootstrap.php this writes once and
 * leaves the store's own settings alone: WooCommerce's specs change the
 * currency and read it back, so nothing here may reset it per request.
 */

if (! class_exists(BlobSolutions\WooCommerceVcrAm\Settings\KeyStore::class)) {
    fwrite(STDERR, "The plugin is not loaded: activate it before running this\n");
    exit(1);
}

$options = [
    // wp-env reaches the host, where the workflow starts the mock, through
    // this name.
    'vcr_base_url' => 'http://host.docker.internal:9876/api/v1',
    'vcr_default_cashier_id' => '1',
    'vcr_shipping_sku' => 'shipping',
    'vcr_fee_sku' => 'fee',
    // WooCommerce's tests create their own products, none of them in the
    // mock register's catalog. Without a code to create them with, the
    // plugin parks every such order for the merchant ("Needs your
    // attention"), which is right for a store and files nothing in a test.
    'vcr_catalog_classifier_code' => '56.10',
    'vcr_catalog_department_id' => '1',
];

foreach ($options as $option => $value) {
    update_option($option, $value, false);

    if (get_option($option) !== $value) {
        fwrite(STDERR, "{$option} did not store\n");
        exit(1);
    }
}

(new BlobSolutions\WooCommerceVcrAm\Settings\KeyStore('vcr_api_key_encrypted'))->put('woo-core-api-key');

echo "Plugin connected to the mock VCR\n";
