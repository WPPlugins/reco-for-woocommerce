<?php
if ( ! defined( 'ABSPATH' ) ) exit;
function reco_reviews_tab_content()
{
    global $product;

    if (!$product) {
        echo '<p>No product found.</p>';
        return;
    }

    if (!get_option('mosp_display_reviews')) {
        return '<!-- Reco reviews widget disabled -->';
    }

    $common_product_id = reco_get_widget_product_id($product);
    if ($common_product_id === false) {
        // For tabs, show an error message since this is usually a critical issue
        $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
        echo '<!-- Reco reviews tab: Cannot determine product ID using method \'' . esc_html($grouping_method) . '\' for product ' . esc_html($product->get_id()) . ' -->';
        return;
    }

    echo '<div class="reco-custom-review-block" data-product-id="' . esc_attr($common_product_id) . '">';
    echo do_shortcode('[reco-rating-distribution]');
    echo do_shortcode('[reco-reviews-list]');
    echo '</div>';
}
