<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function reco_render_rating_distribution_shortcode($atts)
{
    // Allow optional ID override
    $atts = shortcode_atts([
        'id' => null,
    ], $atts, 'reco-rating-distribution');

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
                return '<!-- Reco rating: invalid product -->';
            }

            $common_product_id = reco_get_widget_product_id($product);
            if ($common_product_id === false) {
                // For widgets, we might want to show a message instead of completely failing
                $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
                return "<!-- Reco rating: Cannot determine product ID using method '{$grouping_method}' for product {$post->ID} -->";
            }
        }
    }

    if (!$common_product_id) {
        return '<!-- Reco rating: no product found -->';
    }

    if (!get_option('mosp_display_ratings')) {
        return '<!-- Reco ratings widget disabled -->';
    }
    $rating_color = get_option('mosp_rating_color', '#000000');
    $distribution = reco_fetch_external_rating_distribution_with_cache(['id' => $common_product_id])->get_data();
    ob_start();
    ?>
    <div class="reco-rating-distribution-widget" style="margin-top: 20px;--rwoo-brand-color: <?php echo esc_attr($rating_color); ?>;"
         data-product-id="<?php echo esc_attr($common_product_id); ?>"
         <?php if (array_key_exists('meanRating', $distribution)) : ?>data-distribution="<?php echo esc_attr(wp_json_encode($distribution)); ?>"<?php endif; ?>>
        <span class="reco-woo-ratings">...</span>
    </div>
    <?php
    // Enqueue the script
    wp_enqueue_script(
        'reco-rating-distribution',
        plugin_dir_url(dirname(__FILE__)) . 'assets/js/reco-rating-distribution.js',
        [],
        RECO_WOO_VERSION,
        true
    );
    
    // Pass translatable strings to JavaScript
    wp_localize_script('reco-rating-distribution', 'recoRatingDistribution', [
        'reviewsText' => esc_html__('reviews', 'reco-for-woocommerce'),
        'showDistributionText' => esc_html__('Show rating distribution', 'reco-for-woocommerce'),
        'hideDistributionText' => esc_html__('Hide rating distribution', 'reco-for-woocommerce'),
        'showSizeSummary' => !get_option('mosp_hide_size_summary'),
        'sizeText' => esc_html__('Size', 'reco-for-woocommerce'),
        'sizeLabels' => [
            'small' => esc_html__('Runs small', 'reco-for-woocommerce'),
            'as_expected' => esc_html__('As expected', 'reco-for-woocommerce'),
            'large' => esc_html__('Runs large', 'reco-for-woocommerce'),
        ]
    ]);
    
    return ob_get_clean();
}
