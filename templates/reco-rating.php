<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function reco_render_rating_shortcode($atts)
{
    // Allow optional ID and style override
    $atts = shortcode_atts([
        'id' => null,
        'style' => 'stars', // default style
        'clickable' => true, // click navigates to review section
    ], $atts, 'reco-rating');

    $style_variant = sanitize_key($atts['style']); // make sure it's safe
    $clickable = $atts['clickable'];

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
    $rating = reco_get_widget_rating($common_product_id);
    //log product id and atts
    ob_start();
    ?>
    <div class="reco-rating-widget" style="margin-top: 20px; --rwoo-brand-color: <?php echo esc_attr($rating_color); ?>;"
         data-product-id="<?php echo esc_attr($common_product_id); ?>"
         <?php if ($rating) : ?>data-mean-rating="<?php echo esc_attr($rating['meanRating'] ?? ''); ?>" data-review-count="<?php echo esc_attr($rating['reviewCount']); ?>"<?php endif; ?>
         data-style-variant="<?php echo esc_attr($style_variant); ?>"
         data-clickable="<?php echo esc_attr($clickable); ?>">
        <span class="reco-woo-ratings">...</span>
    </div>
    <?php
    return ob_get_clean();
}
