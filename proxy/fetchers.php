<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function reco_fetch_external_rating_with_cache($request)
{
    $store_id = get_option('mosp_store_id');
    $api_key = get_option('mosp_api_key');
    $product_id = $request['id'];
    $cache_key = 'reco_rating_' . $product_id;
    $reload_cache = $request['reloadCache'] ?? false;

    // Try to get from cache
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false && $reload_cache === false) {
        return rest_ensure_response($cached_data);
    }

    // No cache — fetch from external service
    $api_url = 'https://api.reco.se/v1/product-review/store/' . $store_id . '/product/' . $product_id . '/productRating?apiKey='. $api_key;
    $response = wp_remote_get($api_url);
    if (is_wp_error($response)) {
        return new WP_REST_Response(['error' => 'Failed to fetch data'], 500);
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    $response_data = [
        'meanRating' => $data['meanRating'] ?? null,
        'reviewCount' => $data['reviewCount'] ?? 0,
    ];

    // Cache it for 5 minutes (300 seconds)
    set_transient($cache_key, $response_data, 5 * MINUTE_IN_SECONDS);

    return rest_ensure_response($response_data);
}

function reco_fetch_external_rating_distribution_with_cache($request)
{
    $store_id = get_option('mosp_store_id');
    $api_key = get_option('mosp_api_key');
    $product_id = $request['id'];
    $reload_cache = $request['reloadCache'] ?? false;
    $cache_key = 'reco_rating_distribution_' . $product_id;

    // Try to get from cache
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false && $reload_cache === false) {
        return rest_ensure_response($cached_data);
    }

    // No cache — fetch from external service
    $api_url = 'https://api.reco.se/v1/product-review/store/' . $store_id . '/product/' . $product_id . '/productRatingDistribution?apiKey='. $api_key;
    $response = wp_remote_get($api_url);
    if (is_wp_error($response)) {
        return new WP_REST_Response(['error' => 'Failed to fetch data'], 500);
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    $response_data = [
        'meanRating' => $data['meanRating'] ?? null,
        'reviewCount' => $data['reviewCount'] ?? 0,
        'rating1' => $data['rating1'] ?? 0,
        'rating2' => $data['rating2'] ?? 0,
        'rating3' => $data['rating3'] ?? 0,
        'rating4' => $data['rating4'] ?? 0,
        'rating5' => $data['rating5'] ?? 0,
    ];

    // Cache it for 5 minutes (300 seconds)
    set_transient($cache_key, $response_data, 5 * MINUTE_IN_SECONDS);

    return rest_ensure_response($response_data);
}

function reco_fetch_external_reviews_with_cache($request)
{
    $store_id = get_option('mosp_store_id');
    $api_key = get_option('mosp_api_key');
    $product_id = $request['id'];
    $offset = $request['offset'] ?? 0;
    $limit = $request['limit'] ?? 50;
    $reload_cache = $request['reloadCache'] ?? false;
    $cache_key = 'reco_reviews_' . $product_id;

    // Try to get from cache
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false && $reload_cache === false) {
        return rest_ensure_response($cached_data);
    }
    // No cache — fetch from external service
    $api_url = 'https://api.reco.se/v1/product-review/store/' . $store_id . '/product/' . $product_id . '/reviews?apiKey='. $api_key . '&offset=' . $offset . '&limit=' . $limit;
    $response = wp_remote_get($api_url);
    if (is_wp_error($response)) {
        return new WP_REST_Response(['error' => 'Failed to fetch reviews data'], 500);
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    $reviews_raw = $data['results'] ?? [];
    $total_reviews = $data['total'] ?? 0;

    $formatter = new IntlDateFormatter(
        'sv_SE',                   // Swedish locale
        IntlDateFormatter::LONG,  // Date format
        IntlDateFormatter::NONE   // No time
    );
    $formatter->setPattern('d MMMM yyyy'); // Custom format: e.g. 25 februari 2025

    // Map reviews to only expose safe fields, but keep all reviews
    $reviews = array_map(function ($review) use ($formatter) {
        $grade = isset($review['rating']) ? floatval($review['rating']) : null;
        $created_raw = $review['created'] ?? null;

        $formatted_date = null;
        if ($created_raw) {
            $date = new DateTime($created_raw);
            $formatted_date = $formatter->format($date);
        }

        return [
            'reviewer'     => $review['reviewerName'] ?? 'Anonymous',
            'text'         => $review['reviewText'] ?? '',
            'grade'        => $grade,
            'fixedRating'  => $grade !== null ? number_format($grade, 1) : null, // like .toFixed(1)
            'starRating'   => $grade !== null ? round($grade * 2) / 2 : null,     // round to nearest 0.5
            'dateCreated'  => $formatted_date,
            'visible'      => $review['visible'] ?? true
        ];
    }, array_values($reviews_raw));

    $response_data = [
        'meanRating' => $data['meanRating'] ?? null,
        'reviewCount' => $total_reviews,
        'reviews' => $reviews
    ];

    //update product meta with new values from external source
    reco_sync_ratings_to_wc_meta($product_id, $response_data['meanRating'], $response_data['reviewCount']);

    // Cache it for 5 minutes (300 seconds)
    set_transient($cache_key, $response_data, 5 * MINUTE_IN_SECONDS);

    return rest_ensure_response($response_data);
}

function reco_sync_ratings_to_wc_meta($product_id, $meanRating, $reviewCount) {
    // Only sync if at least one Reco UI display option is enabled
    if (!get_option('mosp_display_reviews') && !get_option('mosp_display_ratings')) {
        return;
    }
    update_post_meta($product_id, '_wc_average_rating', floatval($meanRating));
    update_post_meta($product_id, '_wc_review_count', intval($reviewCount));
}

function reco_get_external_review_count($product_id, $reload_cache) {
    $store_id = get_option('mosp_store_id');
    $api_key = get_option('mosp_api_key');
    $cache_key = 'reco_review_count_' . $product_id;
    $cached = get_transient($cache_key);
    if ($cached !== false && $reload_cache === false) {
        return $cached;
    }
    $api_url = 'https://api.reco.se/v1/product-review/store/' . $store_id . '/product/' . $product_id . '/productRating?apiKey='. $api_key;
    $response = wp_remote_get($api_url);

    if (is_wp_error($response)) {
        return 0;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    $count = $data['reviewCount'] ?? 0;

    // update product meta with new values from external source
    // Only sync if at least one Reco UI display option is enabled
    if (get_option('mosp_display_reviews') || get_option('mosp_display_ratings')) {
        update_post_meta($product_id, '_wc_review_count', intval($count));
    }

    set_transient($cache_key, $count, 5 * MINUTE_IN_SECONDS);
    return $count;
}

function mosp_notify_external_service_about_settings()
{
    $api_key = get_option('mosp_api_key');
    $store_id = get_option('mosp_store_id');
    $brand_color = get_option('mosp_rating_color');
    $logo_url = get_option('mosp_store_logo');

    if (!$api_key || !$store_id) {
        return; // missing config
    }

    $url = add_query_arg([
        'apiKey' => $api_key,
        'storeId' => $store_id,
    ], 'https://api.reco.se/v1/product-review/store/' . $store_id . '/settings');

    $response = wp_remote_post($url, [
        'method'    => 'POST',
        'headers'   => ['Content-Type' => 'application/json'],
        'body'      => json_encode([
            'brandColor' => $brand_color,
            'logoUrl'    => $logo_url,
        ]),
        'timeout'   => 10,
    ]);

    if (is_wp_error($response) && defined('WP_DEBUG') && WP_DEBUG) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only runs in debug mode
        error_log('RecoWoo: Failed to notify external service: ' . $response->get_error_message());
    }
}

function reco_fetch_all_reviews($query = '', $offset = 0, $limit = 20)
{
    $store_id = get_option('mosp_store_id');
    $api_key = get_option('mosp_api_key');

    if (!$api_key || !$store_id) {
        return new WP_Error('missing_config', 'Missing API key or store ID');
    }

    $api_url = add_query_arg([
        'storeId' => $store_id,
        'apiKey' => $api_key,
        'query' => $query,
        'offset' => $offset,
        'limit' => $limit,
    ], 'https://api.reco.se/v1/product-review/store/' . $store_id . '/reviews/search');

    $response = wp_remote_get($api_url);
    
    if (is_wp_error($response)) {
        return $response;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        return new WP_Error('invalid_json', 'Invalid JSON response from API');
    }

    return $data;
}

function reco_set_review_visibility($review_id, $visible) {
    $store_id = get_option('mosp_store_id');
    if (empty($store_id)) {
        return new WP_Error('missing_store_id', 'Store ID is not configured');
    }

    $api_url = add_query_arg([
        'apiKey' => get_option('mosp_api_key')
    ], 'https://api.reco.se/v1/product-review/store/' . $store_id . '/review/' . $review_id . '/visibility');

    $response = wp_remote_request($api_url, [
        'method' => 'PATCH',
        'headers' => [
            'Content-Type' => 'application/json'
        ],
        'body' => json_encode([
            'visible' => $visible
        ])
    ]);

    if (is_wp_error($response)) {
        return $response;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    if ($response_code !== 200) {
        return new WP_Error(
            'api_error',
            'Failed to update review visibility',
            ['status' => $response_code]
        );
    }

    return true;
}
