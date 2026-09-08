<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('woocommerce_new_order', 'mosp_send_order_to_external_service');
add_action('woocommerce_update_order', 'mosp_send_order_to_external_service');
add_action('reco_sync_order_background', 'mosp_send_order_to_external_service');

function mosp_get_order_language($order_id, $country)
{
    $lang_option = get_option('mosp_invite_language', 'auto_site_lang');
    if ($lang_option === 'auto_site_lang') {
        $lang = get_post_meta($order_id, 'wpml_language', true)
                ?? get_post_meta($order_id, '_language_code', true)
                ?? (function_exists('pll_get_post_language') ? pll_get_post_language($order_id) : null);
        // Fallback to default site language (strip region, e.g., 'en_US' => 'en')
        if (!$lang) {
            $default_locale = get_locale(); // e.g., 'en_US'
            $lang = substr($default_locale, 0, 2);
        }
        return strtolower($lang); // Always return lowercase 2-letter code
    } else if ($lang_option === 'sv' || strtolower($country) === 'se') {
        return 'sv';
    } else {
        return 'en';
    }
}

function mosp_get_product_meta_value($product, $meta_key)
{
    // Handle internal WooCommerce meta keys with proper getter methods
    switch ($meta_key) {
        case '_sku':
            return $product->get_sku();
        case '_price':
            return $product->get_price();
        case '_regular_price':
            return $product->get_regular_price();
        case '_sale_price':
            return $product->get_sale_price();
        case '_stock':
            return $product->get_stock_quantity();
        case '_weight':
            return $product->get_weight();
        case '_length':
            return $product->get_length();
        case '_width':
            return $product->get_width();
        case '_height':
            return $product->get_height();
        default:
            // For non-internal meta keys, use the standard get_meta method
            $meta_value = $product->get_meta($meta_key);
            
            // Debug logging: show all available meta data for this product
            $all_meta = $product->get_meta_data();
            $meta_keys = [];
            foreach ($all_meta as $meta_obj) {
                $meta_keys[] = $meta_obj->get_data()['key'] . ' => ' . (mosp_normalize_attribute_value($meta_obj->get_data()['value']) ?? '[complex value]');
            }
            $meta_value_for_log = mosp_normalize_attribute_value($meta_value) ?? '[complex value]';
            wc_get_logger()->info("Product {$product->get_id()} - Requested meta key: '{$meta_key}', Value: '{$meta_value_for_log}'. All available meta: " . implode(', ', $meta_keys), ['source' => 'reco-for-woocommerce']);
            
            return $meta_value;
    }
}

function mosp_get_common_product_id($product)
{
    if (!$product) {
        return false;
    }

    $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
    $product_id = $product->get_id();
    $parent_id = $product->get_parent_id();

    switch ($grouping_method) {
        case 'product_id':
            wc_get_logger()->info("Using product_id for product " . $product_id, ['source' => 'reco-for-woocommerce']);
            // Always use product_id (this should never fail since every product has an ID)
            return $product_id;

        case 'parent_id':
            wc_get_logger()->info("Using parent_id for product " . $product_id . ", parent is " . $parent_id, ['source' => 'reco-for-woocommerce']);
            // Use parent_id only, no fallback - fail if no parent
            return $parent_id > 0 ? $parent_id : false;

        case 'metadata_attribute':
            wc_get_logger()->info("Using metadata_attribute for product " . $product_id, ['source' => 'reco-for-woocommerce']);
            // Use metadata only, no fallback - fail if metadata not found
            $meta_key = get_option('mosp_product_grouping_meta_key', '');
            if (empty($meta_key)) {
                return false; // No meta key configured
            }
            $meta_value = mosp_get_product_meta_value($product, $meta_key);
            return !empty($meta_value) ? $meta_value : false;

        case 'parent_id_fallback':
            wc_get_logger()->info("Using parent_id_fallback for product " . $product_id . ", parent is " . $parent_id, ['source' => 'reco-for-woocommerce']);
            // Use parent_id if available, otherwise fallback to product_id
            return $parent_id > 0 ? $parent_id : $product_id;

        case 'metadata_fallback':
            wc_get_logger()->info("Using metadata_fallback for product " . $product_id . ", parent is " . $parent_id, ['source' => 'reco-for-woocommerce']);
            // Use metadata with full fallback chain: metadata → parent_id → product_id
            $meta_key = get_option('mosp_product_grouping_meta_key', '');
            if (!empty($meta_key)) {
                // First try to get meta from current product
                $meta_value = mosp_get_product_meta_value($product, $meta_key);
                wc_get_logger()->info("Metadata key '{$meta_key}' has value '{$meta_value}' for product " . $product_id, ['source' => 'reco-for-woocommerce']);
                
                // If empty and this is a variation, try to get from parent product
                if (empty($meta_value) && $parent_id > 0) {
                    $parent_product = wc_get_product($parent_id);
                    if ($parent_product) {
                        $meta_value = mosp_get_product_meta_value($parent_product, $meta_key);
                        wc_get_logger()->info("Trying parent product {$parent_id} - Metadata key '{$meta_key}' has value '{$meta_value}'", ['source' => 'reco-for-woocommerce']);
                    }
                }
                
                if (!empty($meta_value)) {
                    return $meta_value;
                }
            }
            // Fallback to parent_id if meta is not available
            if ($parent_id > 0) {
                wc_get_logger()->info("Falling back to parent_id {$parent_id} for product " . $product_id, ['source' => 'reco-for-woocommerce']);
                return $parent_id;
            }
            // Final fallback to product_id
            wc_get_logger()->info("Falling back to product " . $product_id, ['source' => 'reco-for-woocommerce']);
            return $product_id;

        default:
            wc_get_logger()->info("Unknown grouping method '{$grouping_method}' for product " . $product_id . ", defaulting to parent_id", ['source' => 'reco-for-woocommerce']);
            // If no valid option is set, treat as parent_id (strict, no fallback)
            return $parent_id > 0 ? $parent_id : false;
    }
}

/**
 * Convert an order item meta value into a plain string for the Reco API.
 *
 * Returns null for values that cannot safely be represented as a string:
 * objects without __toString, nested arrays, or arrays containing such values.
 */
function mosp_normalize_attribute_value($value)
{
    if (is_string($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value) || is_bool($value) || is_null($value)) {
        return (string) $value;
    }
    if (is_object($value)) {
        return method_exists($value, '__toString') ? (string) $value : null;
    }
    if (is_array($value)) {
        $parts = [];
        foreach ($value as $element) {
            $part = is_array($element) ? null : mosp_normalize_attribute_value($element);
            if ($part === null) {
                return null;
            }
            $parts[] = $part;
        }
        return implode(', ', $parts);
    }
    return null;
}

function mosp_send_order_to_external_service($order_id)
{
    // Runs synchronously on woocommerce_new_order / woocommerce_update_order, i.e. inside
    // the customer's checkout request. A failure here must never abort the checkout.
    try {
        mosp_build_and_send_order($order_id);
    } catch (Throwable $e) {
        wc_get_logger()->error(
            "[RecoWoo] Order sync failed for order {$order_id}: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(),
            ['source' => 'reco-for-woocommerce']
        );
    }
}

function mosp_build_and_send_order($order_id)
{
    wc_get_logger()->info("Sending order to external service: " . $order_id, ['source' => 'reco-for-woocommerce']);
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    if ($order->get_status() == 'checkout-draft') {
        return;
    }
    $api_key = get_option('mosp_api_key');
    $store_id = get_option('mosp_store_id');
    $gtin_key = get_option('mosp_gtin_meta_key');
    $brand_meta_key = get_option('mosp_brand_meta_key');
    $brand_manual_value = get_option('mosp_brand_manual_value');

    if (!$api_key || !$store_id) {
        wc_get_logger()->warning("[RecoWoo] Missing API key or store ID", ['source' => 'reco-for-woocommerce']);
    }

    $products = [];
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        if (!$product) {
            continue; // skip this item if product not found
        }

        $common_product_id = mosp_get_common_product_id($product);
        if ($common_product_id === false) {
            $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
            wc_get_logger()->error("[RecoWoo] Skipping order {$order_id}: Could not determine product ID using method '{$grouping_method}' for product {$product->get_id()}", ['source' => 'reco-for-woocommerce']);
            return; // Stop processing this order
        }

        $gtin_value = $gtin_key && $product ? mosp_get_product_meta_value($product, $gtin_key) : "";
        
        // Determine brand value - use metadata if configured, otherwise use manual value
        $brand_value = "";
        if ($brand_meta_key && $product) {
            $brand_value = mosp_get_product_meta_value($product, $brand_meta_key);
        }
        if (empty($brand_value)) {
            $brand_value = $brand_manual_value;
        }

        // Extract variation attributes from order item meta, excluding keys starting with '_'
        $attributes = [];
        foreach ($item->get_meta_data() as $meta) {
            if (strpos($meta->key, '_') === 0) {
                continue;
            }
            $label = wc_attribute_label($meta->key);

            // Normalize attribute value to string for external API. Complex values
            // (objects, nested arrays) such as the data stored by product customizer
            // plugins like Lumise cannot be represented as a string and are skipped.
            $value = mosp_normalize_attribute_value($meta->value);
            if ($value === null) {
                wc_get_logger()->debug("[RecoWoo] Skipping non-scalar attribute '{$meta->key}' on order {$order_id}", ['source' => 'reco-for-woocommerce']);
                continue;
            }

            $attributes[] = [
                'key' => $label,
                'value' => $value,
            ];
        }

        $products[] = [
            'id' => $common_product_id,
            'productId' => (string) $common_product_id,
            'sku' => $product ? $product->get_sku() : null,
            'name' => $item->get_name(),
            'quantity' => $item->get_quantity(),
            'total' => $item->get_total(),
            "brand" => $brand_value,
            'price' => $product ? $product->get_price() : 0,
            'image' => $product && $product->get_image_id() ? wp_get_attachment_url($product->get_image_id()) : null,
            'gtin' => $gtin_value,
            'productUrl' => $product ? $product->get_permalink() : null,
            'attributes' => $attributes,
        ];
    }
    $country = $order->get_billing_country();
    $billing = [
        'firstName' => mosp_abbreviate_middle_name($order->get_billing_first_name()),
        'lastName' => mosp_abbreviate_middle_name($order->get_billing_last_name()),
        'company' => $order->get_billing_company(),
        'email' => $order->get_billing_email(),
        'phone' => $order->get_billing_phone(),
        'postcode' => $order->get_billing_postcode(),
        'country' => $country
    ];

    // WC-Order interface - https://woocommerce.github.io/code-reference/classes/WC-Order.html
    $payload = [
        'transactionId' => (string) $order->get_id(),
        'orderNr' => $order->get_order_number(),
        'status' => $order->get_status(),
        'total' => $order->get_total(),
        'currency' => $order->get_currency(),
        'dateCreated' => $order->get_date_created() ? $order->get_date_created()->date('c') : null,
        'dateModified' => $order->get_date_modified() ? $order->get_date_modified()->date('c') : null,
        'customerId' => $order->get_billing_email(),
        'lang' => mosp_get_order_language($order_id, $country),
        'lineItems' => $products,
        'storeId' => $store_id,
        'billing' => $billing
    ];
    
    // Log the complete JSON payload being sent using multiple methods
//    $json_payload = json_encode($payload, JSON_PRETTY_PRINT);
//    wc_get_logger()->info('[RecoWoo] Json Payload: ' . $json_payload, ['source' => 'reco-for-woocommerce']);
    
    $response = wp_remote_post('https://api.reco.se/v1/product-review/store/' . $store_id . '/transaction' . '?apiKey=' . $api_key, [
        'method' => 'POST',
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type' => 'application/json'
        ],
        'body' => json_encode($payload)
    ]);

    if (is_wp_error($response)) {
        wc_get_logger()->error('[RecoWoo] Order sync error: ' . $response->get_error_message(), ['source' => 'reco-for-woocommerce']);
    } else {
        wc_get_logger()->info('[RecoWoo] Order sync response: ' . wp_remote_retrieve_body($response), ['source' => 'reco-for-woocommerce']);
    }
}

function mosp_abbreviate_middle_name($name)
{
    $parts = preg_split('/\s+/', trim($name));
    if (count($parts) <= 2) {
        return $name;
    }

    $first = array_shift($parts);
    $last = array_pop($parts);
    $middle_initials = array_map(function($part) {
        return strtoupper(mb_substr($part, 0, 1)) . '.';
    }, $parts);

    return $first . ' ' . implode(' ', $middle_initials) . ' ' . $last;
}
