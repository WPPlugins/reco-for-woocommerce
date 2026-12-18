<?php
/**
 * Plugin Name: Reco For Woocommerce
 * Plugin URI: https://www.reco.se/reco-for-woocommerce
 * Description: Sync WooCommerce orders with external product review service.
 * Version: 1.0.13
 * Author: Reco Sverige AB
 * Author URI: https://www.reco.se
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPL2
 * Text Domain: reco-for-woocommerce
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) exit;

define('MOSP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RECOWOO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('RECO_WOO_VERSION', '1.0.13');

require_once MOSP_PLUGIN_DIR . 'includes/settings-page.php';
require_once MOSP_PLUGIN_DIR . 'includes/order-sync.php';
require_once MOSP_PLUGIN_DIR . 'includes/widget-utils.php';

require_once plugin_dir_path(__FILE__) . 'templates/reco-rating.php';
require_once plugin_dir_path(__FILE__) . 'templates/reco-rating-distribution.php';
require_once plugin_dir_path(__FILE__) . 'templates/reco-rating-small.php';
require_once plugin_dir_path(__FILE__) . 'templates/reco-reviews-tab.php';
require_once plugin_dir_path(__FILE__) . 'templates/reco-reviews-list.php';
require_once plugin_dir_path(__FILE__) . 'templates/reco-reviews-title.php';
require_once plugin_dir_path(__FILE__) . 'proxy/fetchers.php';
require_once plugin_dir_path(__FILE__) . 'proxy/routes.php';


/// ACTIONS


add_action('init', function () {
    add_shortcode('reco-rating', function($atts) {
        return shortcode_unautop(reco_render_rating_shortcode($atts));
    });
    add_shortcode('reco-rating-small', function($atts) {
        return shortcode_unautop(reco_render_rating_small_shortcode($atts));
    });
    add_shortcode('reco-rating-distribution', 'reco_render_rating_distribution_shortcode');
    add_shortcode('reco-reviews-list', 'reco_render_reviews_list_shortcode');
    add_shortcode('reco-reviews-title', 'reco_render_reviews_title_shortcode');
});


add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'reco-rating-style',
        plugin_dir_url(__FILE__) . 'assets/css/reco-rating.css',
        [],
        RECO_WOO_VERSION
    );
});

/// FILTERS
// Ensure shortcodes are rendered in product description and short description
add_filter('the_content', 'do_shortcode', 11);
add_filter('woocommerce_short_description', 'do_shortcode', 11);


add_filter('woocommerce_product_tabs', function ($tabs) {
    global $product;

    // If reviews are disabled in plugin settings, do not modify the tabs
    if (!get_option('mosp_display_reviews')) {
        return $tabs;
    }

    // Keep going only if product and reviews tab exist
    if (!isset($tabs['reviews']) || !$product) {
        return $tabs;
    }

    $common_product_id = reco_get_widget_product_id($product);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public cache parameter, non-critical read-only operation
    $reload_cache = (isset($_GET['reloadCache']) && sanitize_text_field(wp_unslash($_GET['reloadCache'])) === 'true')  ? 'true' : 'false';
    $review_count = $common_product_id ? reco_get_external_review_count($common_product_id, $reload_cache) : 0;

    // translators: %d is the number of reviews.
    $tabs['reviews']['title'] = sprintf(__('Reviews (%d)', 'reco-for-woocommerce'), $review_count);
    $tabs['reviews']['callback'] = 'reco_reviews_tab_content';

    return $tabs;
}, 50);

// color picker registration
add_action('admin_enqueue_scripts', function ($hook_suffix) {
    if ($hook_suffix === 'settings_page_mosp') {
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script(
            'mosp-color-picker-init',
            plugins_url('assets/js/color-picker-init.js', __FILE__),
            ['wp-color-picker'],
            RECO_WOO_VERSION,
            true
        );
        wp_enqueue_media();
        wp_enqueue_script('jquery');

        // Enqueue admin settings script
        wp_enqueue_script(
            'reco-admin-settings',
            plugins_url('assets/js/admin-settings.js', __FILE__),
            ['jquery', 'wp-color-picker'],
            RECO_WOO_VERSION,
            true
        );

        // Pass translatable strings and settings to JavaScript
        wp_localize_script('reco-admin-settings', 'recoAdminSettings', [
            'selectLogoText' => esc_html__('Select or Upload Store Logo', 'reco-for-woocommerce'),
            'useLogoText' => esc_html__('Use this logo', 'reco-for-woocommerce'),
            'loadingReviewsText' => esc_html__('Loading reviews...', 'reco-for-woocommerce'),
            'noReviewsText' => esc_html__('No reviews found.', 'reco-for-woocommerce'),
            'errorLoadingText' => esc_html__('Error loading reviews: ', 'reco-for-woocommerce'),
            'errorConnectingText' => esc_html__('Error: Could not connect to server.', 'reco-for-woocommerce'),
            'totalText' => esc_html__('Total:', 'reco-for-woocommerce'),
            'reviewsText' => esc_html__('reviews', 'reco-for-woocommerce'),
            'fetchReviewsNonce' => wp_create_nonce('reco_fetch_reviews'),

            // Order Sync
            'bulkSyncNonce' => wp_create_nonce('reco_bulk_sync_nonce'),
            'syncingMsg' => esc_html__('Syncing {count} orders in the background...', 'reco-for-woocommerce'),
            'noOrdersMsg' => esc_html__('No orders found for the selected date range.', 'reco-for-woocommerce'),
            'selectDateMsg' => esc_html__('Please select valid dates.', 'reco-for-woocommerce'),
            'errorMsg' => esc_html__('An error occurred during sync.', 'reco-for-woocommerce'),
            'syncCompletedMsg' => esc_html__('Sync completed', 'reco-for-woocommerce'),
            'schedulingMsg' => esc_html__('Scheduling...', 'reco-for-woocommerce'),
            'actionSchedulerUrl' => admin_url('tools.php?page=action-scheduler&status=pending'),
            'viewProgressText' => esc_html__('View progress in Action Scheduler', 'reco-for-woocommerce'),

            // Test connection UI
            'testingConnectionText' => esc_html__('Testing...', 'reco-for-woocommerce'),
            'connectionSuccessText' => esc_html__('Successfully connected', 'reco-for-woocommerce'),
            'connectionFailedText' => esc_html__('Connection failed', 'reco-for-woocommerce'),
            'missingConfigText' => esc_html__('Please enter both API Key and Store ID.', 'reco-for-woocommerce'),
            'testConnectionNonce' => wp_create_nonce('reco_test_connection'),
            'getStoreSettingsNonce' => wp_create_nonce('reco_get_store_settings'),
            'activeSyncGroup' => get_option('reco_active_bulk_sync_group', '')
        ]);
    }
});

/**
 * Schema
 * - aggregateRating from Reco Product Reviews distribution
 * - up to 5 latest reviews from Reco Product Reviews
 */
add_filter( 'woocommerce_structured_data_product', function( $markup, $product ) {

    if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
        return $markup;
    }

    // Helper: normalize WP_REST_Response / WP_Error / array
    $normalize = function( $res ) {
        if ( is_wp_error( $res ) || $res === null ) {
            return null;
        }
        if ( is_a( $res, 'WP_REST_Response' ) ) {
            $res = $res->get_data();
        }
        return is_array( $res ) ? $res : null;
    };

    // Determine the “common” product id Reco Product Reviews expects
    $common_id = null;
    if ( function_exists( 'reco_get_widget_product_id' ) ) {
        $common_id = reco_get_widget_product_id( $product ); // respects your grouping setting
    }
    if ( ! $common_id ) {

        $common_id = $product->get_parent_id() ?: $product->get_id();
    }

    // --- Aggregate Rating via Reco Product Reviews ---
    $meanRating   = null;
    $reviewCount  = null;

    $display_reviews = get_option( 'mosp_display_reviews' );
    $display_ratings = get_option( 'mosp_display_ratings' );

    if ( ( $display_reviews || $display_ratings ) && function_exists( 'reco_fetch_external_rating_distribution_with_cache' ) ) {
        $dist_raw = reco_fetch_external_rating_distribution_with_cache( [ 'id' => $common_id ] );
        $dist     = $normalize( $dist_raw );

        if ( $dist && ! empty( $dist['meanRating'] ) ) {
            $meanRating  = round( floatval( $dist['meanRating'] ), 1 );
            $reviewCount = intval( $dist['reviewCount'] ?? 0 );

            $markup['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => $meanRating,
                'bestRating'  => 5,
                'worstRating' => 1,
                'reviewCount' => $reviewCount,

                'ratingCount' => $reviewCount,
            ];
        }
    }

    if ( empty( $markup['aggregateRating'] ) ) {
        $wc_avg   = floatval( $product->get_average_rating() );
        $wc_count = intval( $product->get_review_count() );
        if ( $wc_count > 0 && $wc_avg > 0 ) {
            $markup['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => round( $wc_avg, 1 ),
                'bestRating'  => 5,
                'worstRating' => 1,
                'reviewCount' => $wc_count,
                'ratingCount' => $wc_count,
            ];
        }
    }

    if ( $display_reviews && function_exists( 'reco_fetch_external_reviews_with_cache' ) ) {
        $reviews_raw = reco_fetch_external_reviews_with_cache( [
            'id'    => $common_id,
            'limit' => absint(get_option('mosp_default_reviews_count', '10')),
        ] );

        $reviews_data = $normalize( $reviews_raw );
        if ( is_array( $reviews_data ) && ! empty( $reviews_data['reviews'] ) ) {
            $reviews   = [];
            $base_link = get_permalink( $product->get_id() );

            foreach ( array_slice( $reviews_data['reviews'], 0, 5 ) as $r ) {

                $name   = isset( $r['reviewer'] ) ? wp_strip_all_tags( $r['reviewer'] ) : 'Anonymous';
                $body   = isset( $r['text'] ) ? wp_strip_all_tags( $r['text'] ) : '';
                $grade  = isset( $r['grade'] ) ? floatval( $r['grade'] ) : null;

                // Only include reviews that have a body and a valid grade
                if ( $body === '' || $grade === null ) {
                    continue;
                }

                $review = [
                    '@type'      => 'Review',
                    // The 'reviewBody' should contain only the text content
                    'reviewBody' => $body,
                    // 'isBasedOn' is good for indicating the product page URL
                    'isBasedOn'  => $base_link,
                    'author'     => [
                        '@type' => 'Person',
                        'name'  => $name,
                    ],
                    'reviewRating' => [
                        '@type'      => 'Rating',
                        'ratingValue'=> $grade,
                        'bestRating' => 5,
                        'worstRating'=> 1,
                    ],
                ];

                if ( ! empty( $r['dateCreated'] ) ) {
                    $review['datePublished'] = $r['dateCreated'];
                }

                $reviews[] = $review;
            }

            if ( ! empty( $reviews ) ) {
                $markup['review'] = $reviews;
            }
        }
    }

    return $markup;
}, 10, 2 );

add_action('admin_init', 'mosp_maybe_send_branding_update');

function mosp_maybe_send_branding_update() {
    // Only handle admin POST requests
    $request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
    if ( ! is_admin() || 'POST' !== strtoupper( $request_method ) ) {
        return;
    }

    // Must be a settings update for our pages
    if ( ! isset( $_POST['option_page'], $_POST['_wpnonce'] ) ) {
        return;
    }

    $option_page = sanitize_text_field( wp_unslash( $_POST['option_page'] ) );

    // Only react to our known settings groups
    $allowed_groups = [ 'mosp_options_group', 'mosp_appearance_group' ];
    if ( ! in_array( $option_page, $allowed_groups, true ) ) {
        return;
    }

    // Enforce capability
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Verify the Settings API nonce for this group. Exits on failure.
    check_admin_referer( $option_page . '-options' );

    // All good – notify external service about the settings change
    mosp_notify_external_service_about_settings();
}

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_script(
        'reco-rating',
        plugin_dir_url(__FILE__) . 'assets/js/reco-rating.js',
        [],
        RECO_WOO_VERSION,
        true // Load in footer
    );
    // Pass translation strings to JS
    wp_localize_script('reco-rating', 'recowoo_i18n', [
            'reviews' => __('reviews', 'reco-for-woocommerce'),
    ]);
});

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_script(
        'reco-rating-small',
        plugin_dir_url(__FILE__) . 'assets/js/reco-rating-small.js',
        [],
        RECO_WOO_VERSION,
        true // Load in footer
    );
});

$recowoo_rating_widget_position = get_option('mosp_rating_widget_position');

function reco_render_rating_shortcode_in_product_listing() {
    $rating_widget_variant = get_option('mosp_rating_widget_variant');
    if ($rating_widget_variant == 'stars-rating') {
        return do_shortcode('[reco-rating style="stars-rating" clickable="0"]');
    } else if ($rating_widget_variant == 'stars-rating-count') {
        return do_shortcode('[reco-rating style="stars-rating-count" clickable="0"]');
    } else if ($rating_widget_variant == 'stars-rating-count-text') {
        return do_shortcode('[reco-rating style="stars-rating-count-text" clickable="0"]');
    } else {
        return do_shortcode('[reco-rating clickable="0"]');
    }
}
if (get_option('mosp_display_ratings')) {
    if ($recowoo_rating_widget_position == 'after_title') {
        add_action('woocommerce_after_shop_loop_item_title', function () {
            echo wp_kses_post(reco_render_rating_shortcode_in_product_listing());
        }, 20);
    } else if ($recowoo_rating_widget_position == 'before_title') {
        add_action('woocommerce_before_shop_loop_item_title', function () {
            echo wp_kses_post(reco_render_rating_shortcode_in_product_listing());
        }, 20);
    } else if ($recowoo_rating_widget_position == 'after_product') {
        add_action('woocommerce_after_shop_loop_item', function () {
            echo wp_kses_post(reco_render_rating_shortcode_in_product_listing());
        }, 20);
    } else if ($recowoo_rating_widget_position == 'before_product') {
        add_action('woocommerce_before_shop_loop_item', function () {
            echo wp_kses_post(reco_render_rating_shortcode_in_product_listing());
        }, 20);
    }
}
