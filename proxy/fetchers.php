<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function reco_api_get($product_id, $endpoint, $query = [], $version = 'v1')
{
    if (get_transient('reco_api_down')) {
        return reco_api_failed();
    }
    $api_url = add_query_arg(
        array_merge(['apiKey' => get_option('mosp_api_key')], $query),
        'https://api.reco.se/' . $version . '/product-review/store/' . get_option('mosp_store_id') . '/product/' . rawurlencode($product_id) . '/' . $endpoint
    );
    $started = microtime(true);
    $response = wp_remote_get($api_url, ['timeout' => 3]);
    $code = (int) wp_remote_retrieve_response_code($response);
    if (microtime(true) - $started > 2) {
        set_transient('reco_api_down', 1, MINUTE_IN_SECONDS);
    }
    if (is_wp_error($response) || $code >= 500) {
        set_transient('reco_api_down', 1, MINUTE_IN_SECONDS);
        return reco_api_failed();
    }
    return $code === 200 ? (json_decode(wp_remote_retrieve_body($response), true) ?: []) : [];
}

function reco_api_failed()
{
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    if (!headers_sent()) {
        nocache_headers();
        header('cf-edge-cache: no-cache');
    }
    return null;
}

function reco_fetch_external_rating_with_cache($request)
{
    $product_id = $request['id'];
    $cache_key = 'reco_rating_' . $product_id;
    $reload_cache = filter_var($request['reloadCache'] ?? false, FILTER_VALIDATE_BOOLEAN);

    // Try to get from cache
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false && !$reload_cache) {
        return rest_ensure_response($cached_data);
    }

    // No cache — fetch from external service
    $data = reco_api_get($product_id, 'productRating', [], 'v2');
    if ($data === null) {
        return new WP_REST_Response(['error' => 'Failed to fetch data'], 500);
    }

    $response_data = [
        'meanRating' => $data['meanRating'] ?? null,
        'reviewCount' => $data['reviewCount'] ?? 0,
    ];

    set_transient($cache_key, $response_data, HOUR_IN_SECONDS + wp_rand(0, 15 * MINUTE_IN_SECONDS));

    return rest_ensure_response($response_data);
}

function reco_fetch_external_rating_distribution_with_cache($request)
{
    $product_id = $request['id'];
    $reload_cache = filter_var($request['reloadCache'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $cache_key = 'reco_rating_distribution_' . $product_id;

    // Try to get from cache
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false && !$reload_cache) {
        return rest_ensure_response($cached_data);
    }

    // No cache — fetch from external service
    $data = reco_api_get($product_id, 'productRatingDistribution', [], 'v2');
    if ($data === null) {
        return new WP_REST_Response(['error' => 'Failed to fetch data'], 500);
    }

    $response_data = [
        'meanRating' => $data['meanRating'] ?? null,
        'reviewCount' => $data['reviewCount'] ?? 0,
        'rating1' => $data['rating1'] ?? 0,
        'rating2' => $data['rating2'] ?? 0,
        'rating3' => $data['rating3'] ?? 0,
        'rating4' => $data['rating4'] ?? 0,
        'rating5' => $data['rating5'] ?? 0,
        'sizeSummary' => reco_size_summary($data),
    ];

    set_transient($cache_key, $response_data, HOUR_IN_SECONDS);

    return rest_ensure_response($response_data);
}

function reco_fetch_external_reviews_with_cache($request)
{
    $product_id = $request['id'];
    $offset = max(0, (int) ($request['offset'] ?? 0));
    $limit = min(50, max(1, (int) ($request['limit'] ?? 50)));
    $reload_cache = filter_var($request['reloadCache'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $cache_key = 'reco_reviews_' . $product_id . '_' . $offset . '_' . $limit;
    $total_key = 'reco_reviews_total_' . $product_id;
    $known_total = get_transient($total_key);

    if (!reco_reviews_page_exists($offset, $limit, $known_total)) {
        return rest_ensure_response(['meanRating' => null, 'reviewCount' => (int) $known_total, 'reviews' => []]);
    }

    // Try to get from cache
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false && !$reload_cache) {
        return rest_ensure_response($cached_data);
    }
    // No cache — fetch from external service
    $data = reco_api_get($product_id, 'reviews', ['offset' => $offset, 'limit' => $limit]);
    if ($data === null) {
        return new WP_REST_Response(['error' => 'Failed to fetch reviews data'], 500);
    }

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

        return reco_review_answer_fields($review) + [
            'reviewer'     => $review['reviewerName'] ?? 'Anonymous',
            'text'         => reco_review_text($review),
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
    if (!empty($data)) {
        reco_sync_ratings_to_wc_meta($product_id, $response_data['meanRating'], $response_data['reviewCount']);
    }

    set_transient($total_key, (int) $total_reviews, HOUR_IN_SECONDS);
    if ($offset === 0 || !empty($reviews)) {
        set_transient($cache_key, $response_data, HOUR_IN_SECONDS);
    }

    return rest_ensure_response($response_data);
}

function reco_reviews_page_exists($offset, $limit, $known_total)
{
    return $offset % $limit === 0 && ($offset === 0 || $known_total === false || $offset < (int) $known_total);
}

function reco_review_text($review)
{
    return ($review['visible'] ?? true) !== false && is_string($review['reviewText'] ?? null) ? $review['reviewText'] : '';
}

function reco_size_summary($distribution)
{
    $size = $distribution['answerSummary']['size'] ?? null;
    if (!is_array($size)) {
        return null;
    }
    $summary = [];
    foreach (['small', 'as_expected', 'large'] as $answer) {
        $summary[$answer] = max(0, (int) ($size[$answer] ?? 0));
    }
    return array_sum($summary) > 0 ? $summary : null;
}

function reco_review_answer_fields($review)
{
    $visible = ($review['visible'] ?? true) !== false;
    $answers = $visible && is_array($review['answers'] ?? null) ? $review['answers'] : [];
    $size = $answers['size'] ?? null;
    $height = $answers['height'] ?? null;
    $purchased_size = $visible && is_string($review['purchasedSize'] ?? null) ? trim($review['purchasedSize']) : '';

    return [
        'sizeAnswer'    => in_array($size, ['small', 'as_expected', 'large'], true) ? $size : null,
        'height'        => in_array($height, ['under_160', '160_169', '170_179', '180_189', '190_plus'], true) ? $height : null,
        'purchasedSize' => $purchased_size !== '' ? $purchased_size : null,
    ];
}

function reco_sync_ratings_to_wc_meta($product_id, $meanRating, $reviewCount) {
    // Only sync if at least one Reco UI display option is enabled
    if (!get_option('mosp_display_reviews') && !get_option('mosp_display_ratings')) {
        return;
    }
    reco_update_product_meta_if_changed($product_id, '_wc_average_rating', floatval($meanRating));
    reco_update_product_meta_if_changed($product_id, '_wc_review_count', intval($reviewCount));
}

function reco_update_product_meta_if_changed($product_id, $meta_key, $value) {
    if (!ctype_digit((string) $product_id) || !in_array(get_post_type((int) $product_id), ['product', 'product_variation'], true)) {
        return;
    }
    if (get_post_meta($product_id, $meta_key, true) !== (string) $value) {
        update_post_meta($product_id, $meta_key, $value);
    }
}

function reco_get_external_review_count($product_id, $reload_cache) {
    $data = reco_fetch_external_rating_with_cache(['id' => $product_id, 'reloadCache' => $reload_cache])->get_data();
    if (!array_key_exists('reviewCount', $data)) {
        return 0;
    }

    // update product meta with new values from external source
    // Only sync if at least one Reco UI display option is enabled
    if (isset($data['meanRating']) && (get_option('mosp_display_reviews') || get_option('mosp_display_ratings'))) {
        reco_update_product_meta_if_changed($product_id, '_wc_review_count', intval($data['reviewCount']));
    }

    return $data['reviewCount'];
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
