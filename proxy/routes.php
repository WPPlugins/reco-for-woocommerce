<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

add_action('rest_api_init', function () {
    register_rest_route('reco/v1', '/rating/(?P<id>\d+)', [
        'methods' => 'GET',
        'callback' => 'reco_fetch_external_rating_with_cache',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('reco/v1', '/rating-distribution/(?P<id>\d+)', [
        'methods' => 'GET',
        'callback' => 'reco_fetch_external_rating_distribution_with_cache',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('reco/v1', '/reviews/(?P<id>\d+)', [
        'methods' => 'GET',
        'callback' => 'reco_fetch_external_reviews_with_cache',
        'permission_callback' => '__return_true',
    ]);
});