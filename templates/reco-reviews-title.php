<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function reco_render_reviews_title_shortcode($atts)
{
    $atts = shortcode_atts([
        'id' => null,
    ], $atts, 'reco-reviews-list');

    // Check if ID was explicitly provided in shortcode
    $explicit_id = $atts['id'];
    $common_product_id = null;

    if ($explicit_id) {
        // Use the explicitly provided ID directly, no grouping logic needed
        $common_product_id = $explicit_id;
    } else {
        // Auto-detect product from current context and apply grouping logic
        global $post;
        if ($post && $post->post_type === 'product') {
            $product = wc_get_product($post->ID);
            if (!$product) {
                return '<!-- Reco reviews title: invalid product -->';
            }

            $common_product_id = reco_get_widget_product_id($product);
            if ($common_product_id === false) {
                // For widgets, we might want to show a message instead of completely failing
                $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
                return '<!-- Reco reviews title: Cannot determine product ID using method \'' . esc_html($grouping_method) . '\' for product ' . esc_html($post->ID) . ' -->';
            }
        }
    }

    if (!$common_product_id) {
        return '<!-- Reco reviews title: no product found -->';
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public cache parameter, non-critical read-only operation
    $reload_cache = (isset($_GET['reloadCache']) && sanitize_text_field(wp_unslash($_GET['reloadCache'])) === 'true')  ? 'true' : 'false';
    $review_count = reco_get_external_review_count($common_product_id, $reload_cache);
    // translators: %d is the number of reviews.
    $title = sprintf(__('Reviews (%d)', 'reco-for-woocommerce'), $review_count);
    ob_start();
    ?>
    <div class="reco-reviews-title-widget">
        <?php echo esc_html($title); ?>
    </div>
    <?php
    return ob_get_clean();
}
