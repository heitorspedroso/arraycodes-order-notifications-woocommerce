#!/bin/bash
# Prepares the wp-env development site (http://localhost:8888, admin / password) for the E2E specs.
# Run it with: npm run test:e2e:setup
# It never touches any other site: wp-env has its own containers and database.
set -euo pipefail

wp plugin activate woocommerce arraycodes-order-notifications-woocommerce 2>&1 | grep -v "_load_textdomain_just_in_time" || true

# `wp option update` exits with an error when the value is already the same: keep the script re-runnable.
set_option() { wp option update "$@" > /dev/null 2>&1 || true; }

# Skip the WooCommerce onboarding wizard and the "coming soon" page.
set_option woocommerce_coming_soon no
set_option woocommerce_onboarding_profile --format=json '{"skipped":true}'
set_option woocommerce_task_list_hidden yes
set_option woocommerce_show_marketplace_suggestions no

# Credentials are fake: no spec ever reaches Meta (only the webhook spec posts to this site).
# The App Secret is required by the webhook, and the spec signs the body with the same value.
wp eval '
$options = get_option( "arraycodes_on_fields_free", array() );
$options = is_array( $options ) ? $options : array();
$options["whatsapp_api_token"]        = "e2e-token";
$options["whatsapp_api_account_id"]   = "111";
$options["whatsapp_api_phone_number"] = "222";
$options["whatsapp_api_app_secret"]   = "e2e-app-secret";
update_option( "arraycodes_on_fields_free", $options );
'

echo "[e2e setup] Done."
