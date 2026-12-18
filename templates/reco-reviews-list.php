<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function reco_render_reviews_list_shortcode($atts)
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
                return '<!-- Reco reviews: invalid product -->';
            }

            $common_product_id = reco_get_widget_product_id($product);
            if ($common_product_id === false) {
                // For widgets, we might want to show a message instead of completely failing
                $grouping_method = get_option('mosp_product_grouping_method', 'parent_id');
                return "<!-- Reco reviews: Cannot determine product ID using method '{$grouping_method}' for product {$post->ID} -->";
            }
        }
    }

    if (!$common_product_id) {
        return '<!-- Reco reviews: no product found -->';
    }
    $rating_color = get_option('mosp_rating_color', '#000000');
    $reviews_count = absint(get_option('mosp_default_reviews_count', '10'));
    $initial = reco_fetch_external_reviews_with_cache(['id' => $common_product_id, 'limit' => $reviews_count])->get_data();
    ob_start();
    ?>
    <div class="reco-reviews-list-widget" style="margin-top: 5px;--rwoo-brand-color: <?php echo esc_attr($rating_color); ?>;" data-product-id="<?php echo esc_attr($common_product_id); ?>"
         <?php if (array_key_exists('reviews', $initial)) : ?>data-initial="<?php echo esc_attr(wp_json_encode($initial)); ?>"<?php endif; ?>>
        <section class="reco-woo-reviews">
            <div class="review-list"></div>
            <footer class="reco-woo-reviews-footer">
                <div><?php echo esc_html__('Showing', 'reco-for-woocommerce') ?> <span class="reco-loaded">0</span> <span><?php echo esc_html__('of', 'reco-for-woocommerce') ?></span> <span class="reco-total">?</span> <?php echo esc_html__('reviews', 'reco-for-woocommerce') ?></div>
                <div class="reco-woo-button" role="button" tabindex="0" style="background-color: <?php echo esc_attr($rating_color); ?>;"><?php echo esc_html__('Show more', 'reco-for-woocommerce') ?></div>
                <small><?php echo esc_html__('The customer relationships are verified by the fact that they have completed a full purchase, after which they were invited to leave a review of the product.', 'reco-for-woocommerce') ?></small>
            </footer>
        </section>
    </div>
    <?php
    // Enqueue the script
    wp_enqueue_script(
        'reco-reviews-list',
        plugin_dir_url(dirname(__FILE__)) . 'assets/js/reco-reviews-list.js',
        [],
        RECO_WOO_VERSION,
        true
    );
    
    // Pass translatable strings and settings to JavaScript
    wp_localize_script('reco-reviews-list', 'recoReviewsList', [
        'defaultReviewsCount' => $reviews_count,
        'loadingText' => esc_html__('Loading...', 'reco-for-woocommerce'),
        'showMoreText' => esc_html__('Show more', 'reco-for-woocommerce'),
        'errorLoadingText' => esc_html__('Error loading', 'reco-for-woocommerce'),
        'verifiedCustomerText' => esc_html__('Verified customer', 'reco-for-woocommerce'),
        /* translators: %s: the size the reviewer bought, for example L */
        'boughtSizeText' => esc_html__('Bought size %s', 'reco-for-woocommerce'),
        'sizeLabels' => [
            'small' => esc_html__('Runs small', 'reco-for-woocommerce'),
            'as_expected' => esc_html__('As expected', 'reco-for-woocommerce'),
            'large' => esc_html__('Runs large', 'reco-for-woocommerce'),
        ],
        'heightLabels' => [
            'under_160' => esc_html__('Under 160 cm', 'reco-for-woocommerce'),
            '160_169' => esc_html__('160–169 cm', 'reco-for-woocommerce'),
            '170_179' => esc_html__('170–179 cm', 'reco-for-woocommerce'),
            '180_189' => esc_html__('180–189 cm', 'reco-for-woocommerce'),
            '190_plus' => esc_html__('190+ cm', 'reco-for-woocommerce'),
        ]
    ]);
    
    return ob_get_clean();
}
