<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Widget utility functions for Reco WooCommerce plugin
 */

function reco_get_widget_product_id($product)
{
    if (!$product) {
        return false;
    }

    $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
    $product_id = $product->get_id();
    $parent_id = $product->get_parent_id();

    switch ($grouping_method) {
        case 'product_id':
            // Always use product_id (this should never fail since every product has an ID)
            return $product_id;

        case 'parent_id':
            // Use parent_id only, no fallback - fail if no parent
            return $parent_id > 0 ? $parent_id : false;

        case 'metadata_attribute':
            // Use metadata only, no fallback - fail if metadata not found
            $meta_key = get_option('mosp_product_grouping_meta_key', '');
            if (empty($meta_key)) {
                return false; // No meta key configured
            }
            $meta_value = $product->get_meta($meta_key);
            return !empty($meta_value) ? $meta_value : false;

        case 'parent_id_fallback':
            // Use parent_id if available, otherwise fallback to product_id
            return $parent_id > 0 ? $parent_id : $product_id;

        case 'metadata_fallback':
            // Use metadata with full fallback chain: metadata → parent_id → product_id
            $meta_key = get_option('mosp_product_grouping_meta_key', '');
            if (!empty($meta_key)) {
                $meta_value = $product->get_meta($meta_key);
                if (!empty($meta_value)) {
                    return $meta_value;
                }
            }
            // Fallback to parent_id if meta is not available
            if ($parent_id > 0) {
                return $parent_id;
            }
            // Final fallback to product_id
            return $product_id;

        default:
            // If no valid option is set, treat as parent_id (strict, no fallback)
            return $parent_id > 0 ? $parent_id : false;
    }
}

function reco_get_widget_rating($common_product_id)
{
    $data = reco_fetch_external_rating_with_cache(['id' => $common_product_id])->get_data();
    return array_key_exists('meanRating', $data) ? $data : null;
}
