<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mosp_register_settings()
{
    register_setting('mosp_options_group', 'mosp_api_key', [
        'sanitize_callback' => 'mosp_validate_api_key'
    ]);
    register_setting('mosp_options_group', 'mosp_store_id', [
        'sanitize_callback' => 'mosp_validate_store_id'
    ]);
    register_setting('mosp_options_group', 'mosp_gtin_meta_key', [
        'sanitize_callback' => 'sanitize_key'
    ]);
    register_setting('mosp_options_group', 'mosp_brand_meta_key', [
        'sanitize_callback' => 'mosp_validate_brand_meta_key'
    ]);
    register_setting('mosp_options_group', 'mosp_brand_manual_value', [
        'sanitize_callback' => 'mosp_validate_brand_manual_value'
    ]);
    register_setting('mosp_options_group', 'mosp_invite_language', [
        'sanitize_callback' => 'sanitize_key'
    ]);
    register_setting('mosp_options_group', 'mosp_store_logo', [
        'sanitize_callback' => 'mosp_validate_store_logo'
    ]);
    register_setting('mosp_options_group', 'mosp_product_grouping_method', [
        'sanitize_callback' => 'sanitize_key'
    ]);
    register_setting('mosp_options_group', 'mosp_product_grouping_meta_key', [
        'sanitize_callback' => 'sanitize_key'
    ]);

    if (get_option('mosp_api_key') === false) {
        add_option('mosp_api_key', 'your-api-key-from-reco');
    }
    if (get_option('mosp_store_id') === false) {
        add_option('mosp_store_id', '');
    }
    if (get_option('mosp_gtin_meta_key') === false) {
        add_option('mosp_gtin_meta_key', '');
    }
    if (get_option('mosp_brand_meta_key') === false) {
        add_option('mosp_brand_meta_key', '');
    }
    if (get_option('mosp_brand_manual_value') === false) {
        add_option('mosp_brand_manual_value', '');
    }
    if (get_option('mosp_product_grouping_method') === false) {
        add_option('mosp_product_grouping_method', 'parent_id_fallback');
    }
    if (get_option('mosp_product_grouping_meta_key') === false) {
        add_option('mosp_product_grouping_meta_key', '');
    }

    // Widget settings
    register_setting('mosp_appearance_group', 'mosp_display_ratings', [
        'sanitize_callback' => 'absint'
    ]);
    register_setting('mosp_appearance_group', 'mosp_display_reviews', [
        'sanitize_callback' => 'absint'
    ]);
    register_setting('mosp_appearance_group', 'mosp_override_wc_widget', [
        'sanitize_callback' => 'absint'
    ]);
    register_setting('mosp_appearance_group', 'mosp_default_rating_style', [
        'sanitize_callback' => 'sanitize_key'
    ]);
    register_setting('mosp_appearance_group', 'mosp_rating_color', [
        'sanitize_callback' => 'sanitize_hex_color'
    ]);
    register_setting('mosp_appearance_group', 'mosp_rating_widget_position', [
        'sanitize_callback' => 'sanitize_key'
    ]);
    register_setting('mosp_appearance_group', 'mosp_rating_widget_variant', [
        'sanitize_callback' => 'sanitize_key'
    ]);
    register_setting('mosp_appearance_group', 'mosp_default_reviews_count', [
        'sanitize_callback' => 'absint'
    ]);
    register_setting('mosp_appearance_group', 'mosp_hide_size_summary', [
        'sanitize_callback' => 'absint'
    ]);
}

add_action('admin_init', 'mosp_register_settings');

function mosp_validate_api_key($input)
{
    if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $input)) {
        return $input;
    }
    add_settings_error('mosp_api_key', 'invalid_api_key', __('API Key must be a valid UUID.', 'reco-for-woocommerce'), 'error');
    return get_option('mosp_api_key');
}

function mosp_validate_store_id($input)
{
    if (empty($input)) {
        add_settings_error('mosp_store_id', 'missing_store_id', __('Store ID is required.', 'reco-for-woocommerce'), 'error');
        return get_option('mosp_store_id');
    }
    return $input;
}

function mosp_validate_store_logo($input)
{
    if (empty($input)) {
        // Not required: show non-blocking warning (now translatable)
        add_settings_error(
            'mosp_store_logo',
            'missing_store_logo',
            __('Store logo not set. Required for product reviews.', 'reco-for-woocommerce'),
            'warning'
        );
        return '';
    }
    return esc_url_raw($input);
}

function mosp_validate_brand_meta_key($input)
{
    return sanitize_key($input);
}

function mosp_validate_brand_manual_value($input)
{
    return sanitize_text_field(trim($input));
}

function mosp_register_options_page()
{
    add_options_page(__('Reco Settings', 'reco-for-woocommerce'), __('Reco', 'reco-for-woocommerce'), 'manage_options', 'mosp', 'mosp_options_page');
}

add_action('admin_menu', 'mosp_register_options_page');

function mosp_get_all_product_meta_keys() {
    $cache_key = 'mosp_product_meta_keys';
    $cache_group = 'mosp'; // custom group to avoid collisions

    $meta_keys = wp_cache_get($cache_key, $cache_group);
    if ($meta_keys !== false) {
        return $meta_keys;
    }

    global $wpdb;

    // Direct database query is necessary here as WordPress doesn't provide an API
    // to retrieve all distinct meta keys for a specific post type.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $meta_keys = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT DISTINCT meta_key
            FROM {$wpdb->postmeta}
            WHERE post_id IN (
                SELECT ID FROM {$wpdb->posts} WHERE post_type = %s
            )
            LIMIT 500",
            'product'
        )
    );

    wp_cache_set($cache_key, $meta_keys, $cache_group, 12 * HOUR_IN_SECONDS);

    return $meta_keys;
}

function mosp_options_page()
{
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Reco Settings', 'reco-for-woocommerce'); ?></h1>
        <h2 class="nav-tab-wrapper">
            <a href="#tab-sync" class="nav-tab nav-tab-active"><?php esc_html_e('Reco Settings', 'reco-for-woocommerce'); ?></a>
            <a href="#tab-order-sync" class="nav-tab"><?php esc_html_e('Order Sync', 'reco-for-woocommerce'); ?></a>
            <a href="#tab-appearance" class="nav-tab"><?php esc_html_e('Appearance - Widget Settings', 'reco-for-woocommerce'); ?></a>
            <a href="#tab-reviews" class="nav-tab"><?php esc_html_e('Reviews Management', 'reco-for-woocommerce'); ?></a>
        </h2>

        <div id="tab-sync" class="tab-content" style="display: block;">
            <form method="post" action="options.php">
                <?php
                settings_fields('mosp_options_group');
                do_settings_sections('mosp_options_group');
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="mosp_api_key"><?php esc_html_e('API Key', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <input type="text" id="mosp_api_key" name="mosp_api_key" value="<?php echo esc_attr(get_option('mosp_api_key')); ?>" size="40"/>
                            <button type="button" class="button" id="reco-test-connection-btn" style="margin-left:8px;">
                                <?php esc_html_e('Test connection', 'reco-for-woocommerce'); ?>
                            </button>
                            <span id="reco-test-connection-result" style="margin-left:8px;"></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_store_id"><?php esc_html_e('Store ID', 'reco-for-woocommerce'); ?></label></th>
                        <td><input type="text" id="mosp_store_id" name="mosp_store_id" value="<?php echo esc_attr(get_option('mosp_store_id')); ?>" size="40"/></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_gtin_meta_key"><?php esc_html_e('GTIN Attribute', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_gtin_meta_key">
                                <option value=""><?php esc_html_e('-- Select --', 'reco-for-woocommerce'); ?></option>
                                <?php
                                $selected_key = get_option('mosp_gtin_meta_key');
                                foreach (mosp_get_all_product_meta_keys() as $key): ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($selected_key, $key); ?>>
                                        <?php echo esc_html($key); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('GTIN is used for Google Shopping and review linking.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_brand_meta_key"><?php esc_html_e('Brand Attribute', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_brand_meta_key" id="mosp_brand_meta_key">
                                <option value=""><?php esc_html_e('-- Select --', 'reco-for-woocommerce'); ?></option>
                                <?php
                                $selected_brand_key = get_option('mosp_brand_meta_key');
                                foreach (mosp_get_all_product_meta_keys() as $key): ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($selected_brand_key, $key); ?>>
                                        <?php echo esc_html($key); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Select product metadata attribute to use for brand. If not selected, manual value below will be used.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_brand_manual_value"><?php esc_html_e('Brand Manual Value', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <input type="text" name="mosp_brand_manual_value" id="mosp_brand_manual_value" value="<?php echo esc_attr(get_option('mosp_brand_manual_value')); ?>" size="40"/>
                            <p class="description"><?php esc_html_e('Enter a brand name to use for all products. This will be used only if no brand attribute is selected above.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_store_logo"><?php esc_html_e('Store Logo', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <input type="hidden" name="mosp_store_logo" id="mosp_store_logo" value="<?php echo esc_attr(get_option('mosp_store_logo')); ?>" />
                            <img id="mosp_store_logo_preview" src="<?php echo esc_url(get_option('mosp_store_logo')); ?>" style="max-height: 100px; display: <?php echo get_option('mosp_store_logo') ? 'block' : 'none'; ?>; margin-bottom: 10px;" />
                            <br/>
                            <button type="button" class="button" id="mosp_store_logo_button"><?php esc_html_e('Select Logo', 'reco-for-woocommerce'); ?></button>
                            <p class="description"><?php esc_html_e('Upload the store logo that will be shown on the review entry form.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_invite_language"><?php esc_html_e('Language for Invites', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_invite_language" id="mosp_invite_language">
                                <option value="auto_site_lang" <?php selected(get_option('mosp_invite_language'), 'auto_site_lang'); ?>><?php esc_html_e('Automatic from site language', 'reco-for-woocommerce'); ?></option>
                                <option value="auto_billing_country" <?php selected(get_option('mosp_invite_language'), 'auto_billing_country'); ?>><?php esc_html_e('Automatic from billing country', 'reco-for-woocommerce'); ?></option>
                                <?php foreach (mosp_invite_languages() as $mosp_lang_code => $mosp_lang_name): ?>
                                    <option value="<?php echo esc_attr($mosp_lang_code); ?>" <?php selected(get_option('mosp_invite_language'), $mosp_lang_code); ?>><?php echo esc_html($mosp_lang_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Automatic from billing country uses the language of the customer\'s billing country (the shipping country if the order has no billing country). English is used for countries without a supported language.', 'reco-for-woocommerce'); ?></p>
                            <p class="description"><?php esc_html_e('Automatic from site language uses the language the order was placed in, or the site language. English is used if that language is not supported.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_product_grouping_method"><?php esc_html_e('Product Grouping Method', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_product_grouping_method" id="mosp_product_grouping_method">
                                <?php $mosp_grouping_method = get_option('mosp_product_grouping_method', 'parent_id_fallback'); ?>
                                <option value="parent_id" <?php selected($mosp_grouping_method, 'parent_id'); ?>><?php esc_html_e('Use Parent ID', 'reco-for-woocommerce'); ?></option>
                                <option value="parent_id_fallback" <?php selected($mosp_grouping_method, 'parent_id_fallback'); ?>><?php esc_html_e('Use Parent ID with fallback to Product ID', 'reco-for-woocommerce'); ?></option>
                                <option value="metadata_attribute" <?php selected($mosp_grouping_method, 'metadata_attribute'); ?>><?php esc_html_e('Use Metadata Attribute', 'reco-for-woocommerce'); ?></option>
                                <option value="metadata_fallback" <?php selected($mosp_grouping_method, 'metadata_fallback'); ?>><?php esc_html_e('Use Metadata Attribute with fallback', 'reco-for-woocommerce'); ?></option>
                                <option value="product_id" <?php selected($mosp_grouping_method, 'product_id'); ?>><?php esc_html_e('Always Use Product ID', 'reco-for-woocommerce'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Choose how to group products for reviews.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr id="mosp_product_grouping_meta_row" style="display: <?php echo (get_option('mosp_product_grouping_method') === 'metadata_attribute' || get_option('mosp_product_grouping_method') === 'metadata_fallback') ? 'table-row' : 'none'; ?>;">
                        <th scope="row"><label for="mosp_product_grouping_meta_key"><?php esc_html_e('Grouping Metadata Attribute', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_product_grouping_meta_key" id="mosp_product_grouping_meta_key">
                                <option value=""><?php esc_html_e('-- Select --', 'reco-for-woocommerce'); ?></option>
                                <?php
                                $selected_grouping_key = get_option('mosp_product_grouping_meta_key');
                                foreach (mosp_get_all_product_meta_keys() as $key): ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($selected_grouping_key, $key); ?>>
                                        <?php echo esc_html($key); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Select the metadata attribute to use for grouping products. The value of this attribute will be used as the common product ID for reviews.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>

        <div id="tab-order-sync" class="tab-content" style="display: none;">
            <h2><?php esc_html_e('Bulk Order Sync', 'reco-for-woocommerce'); ?></h2>
            <p><?php esc_html_e('Sync historical orders to Reco by selecting a date range.', 'reco-for-woocommerce'); ?></p>
            <?php
            $max_age_days = get_option('reco_maximum_order_age_days');
            if ($max_age_days) : ?>
                <p id="reco-sync-limit-static">
                    <strong>
                        <?php
                        /* translators: %d is the number of days. */
                        printf(esc_html__('Currently, you can sync orders up to %d days old.', 'reco-for-woocommerce'), intval($max_age_days));
                        ?>
                    </strong>
                    <br>
                    <small><?php esc_html_e('If you want to read further back, please contact Reco customer service.', 'reco-for-woocommerce'); ?></small>
                </p>
            <?php endif; ?>
            <p id="reco-sync-limit-info" style="display: none;">
                <strong>
                    <?php
                    /* translators: %s is the number of days (filled via JS). */
                    printf(esc_html__('Currently, you can sync orders up to %s days old.', 'reco-for-woocommerce'), '<span class="max-days"></span>');
                    ?>
                </strong>
                <br>
                <small><?php esc_html_e('If you want to read further back, please contact Reco customer service.', 'reco-for-woocommerce'); ?></small>
            </p>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="reco_sync_date_from"><?php esc_html_e('From Date', 'reco-for-woocommerce'); ?></label></th>
                    <td><input type="date" id="reco_sync_date_from" name="reco_sync_date_from" /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="reco_sync_date_to"><?php esc_html_e('To Date', 'reco-for-woocommerce'); ?></label></th>
                    <td><input type="date" id="reco_sync_date_to" name="reco_sync_date_to" value="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" /></td>
                </tr>
                <tr>
                    <th scope="row"></th>
                    <td>
                        <button type="button" id="reco-sync-orders-btn" class="button button-secondary"><?php esc_html_e('Sync Orders', 'reco-for-woocommerce'); ?></button>
                        <div id="reco-sync-status" style="margin-top: 10px;"></div>
                    </td>
                </tr>
            </table>
        </div>

        <div id="tab-appearance" class="tab-content" style="display: none;">
            <form method="post" action="options.php">
                <?php
                settings_fields('mosp_appearance_group');
                do_settings_sections('mosp_appearance_group');
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="mosp_rating_widget_position"><?php esc_html_e('Show rating widget on product listings', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_rating_widget_position" id="mosp_rating_widget_position">
                                <option value="none" <?php selected(get_option('mosp_rating_widget_position'), 'none'); ?>><?php esc_html_e("Don't display", 'reco-for-woocommerce'); ?></option>
                                <option value="before_title" <?php selected(get_option('mosp_rating_widget_position'), 'before_title'); ?>><?php esc_html_e('Display before item title', 'reco-for-woocommerce'); ?></option>
                                <option value="after_title" <?php selected(get_option('mosp_rating_widget_position'), 'after_title'); ?>><?php esc_html_e('Display after item title', 'reco-for-woocommerce'); ?></option>
                                <option value="before_product" <?php selected(get_option('mosp_rating_widget_position'), 'before_product'); ?>><?php esc_html_e('Display before entire product', 'reco-for-woocommerce'); ?></option>
                                <option value="after_product" <?php selected(get_option('mosp_rating_widget_position'), 'after_product'); ?>><?php esc_html_e('Display after entire product', 'reco-for-woocommerce'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Choose where to display the rating widget in the product listings.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_rating_widget_variant"><?php esc_html_e('Rating widget style on product listings', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_rating_widget_variant" id="mosp_rating_widget_variant">
                                <option value="stars" <?php selected(get_option('mosp_rating_widget_variant'), 'stars'); ?>><?php esc_html_e('Stars only', 'reco-for-woocommerce'); ?></option>
                                <option value="stars-rating" <?php selected(get_option('mosp_rating_widget_variant'), 'stars-rating'); ?>><?php esc_html_e('Stars + rating', 'reco-for-woocommerce'); ?></option>
                                <option value="stars-rating-count" <?php selected(get_option('mosp_rating_widget_variant'), 'stars-rating-count'); ?>><?php esc_html_e('Stars + rating + count', 'reco-for-woocommerce'); ?></option>
                                <option value="stars-rating-count-text" <?php selected(get_option('mosp_rating_widget_variant'), 'stars-rating-count-text'); ?>><?php esc_html_e('Stars + rating + count + text', 'reco-for-woocommerce'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Select the type of rating widget to display in product listings.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Display ratings', 'reco-for-woocommerce'); ?></th>
                        <td><input type="checkbox" name="mosp_display_ratings" value="1" <?php checked(get_option('mosp_display_ratings'), '1'); ?> /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Display reviews', 'reco-for-woocommerce'); ?></th>
                        <td><input type="checkbox" name="mosp_display_reviews" value="1" <?php checked(get_option('mosp_display_reviews'), '1'); ?> /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Hide size summary', 'reco-for-woocommerce'); ?></th>
                        <td>
                            <input type="checkbox" name="mosp_hide_size_summary" value="1" <?php checked(get_option('mosp_hide_size_summary'), '1'); ?> />
                            <p class="description"><?php esc_html_e('Hides the summary of how reviewers found the size. The size line on each review is still shown.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_rating_color"><?php esc_html_e('Rating Star Color', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <input type="text" id="mosp_rating_color" name="mosp_rating_color" class="wp-color-picker-field" value="<?php echo esc_attr(get_option('mosp_rating_color', '#000000')); ?>" data-default-color="#000000" />
                            <p class="description"><?php esc_html_e('Select the default color for the rating stars.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mosp_default_reviews_count"><?php esc_html_e('Default Reviews Count', 'reco-for-woocommerce'); ?></label></th>
                        <td>
                            <select name="mosp_default_reviews_count" id="mosp_default_reviews_count">
                                <option value="5" <?php selected(get_option('mosp_default_reviews_count', '10'), '5'); ?>>5</option>
                                <option value="10" <?php selected(get_option('mosp_default_reviews_count', '10'), '10'); ?>>10</option>
                                <option value="15" <?php selected(get_option('mosp_default_reviews_count', '10'), '15'); ?>>15</option>
                                <option value="20" <?php selected(get_option('mosp_default_reviews_count', '10'), '20'); ?>>20</option>
                            </select>
                            <p class="description"><?php esc_html_e('Select how many reviews to display initially.', 'reco-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>

        <div id="tab-reviews" class="tab-content" style="display: none;">
            <div class="reviews-management">
                <input type="hidden" id="reco_toggle_visibility_nonce" value="<?php echo esc_attr(wp_create_nonce('reco_toggle_visibility')); ?>" />
                <div class="reviews-controls" style="margin-bottom: 20px;">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Search Reviews', 'reco-for-woocommerce'); ?></th>
                            <td>
                                <input type="text" id="reviews-search" placeholder="<?php esc_attr_e('Enter search query...', 'reco-for-woocommerce'); ?>" style="width: 300px;" />
                                <button type="button" id="search-reviews-btn" class="button"><?php esc_html_e('Search', 'reco-for-woocommerce'); ?></button>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Reviews per page', 'reco-for-woocommerce'); ?></th>
                            <td>
                                <select id="reviews-per-page">
                                    <option value="20">20</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div class="reviews-table-container">
                    <table class="wp-list-table widefat fixed striped" id="reviews-table">
                        <thead>
                            <tr>
                                <th style="width: 15%;"><?php esc_html_e('Customer', 'reco-for-woocommerce'); ?></th>
                                <th style="width: 40%;"><?php esc_html_e('Review Text', 'reco-for-woocommerce'); ?></th>
                                <th style="width: 5%;"><?php esc_html_e('Lang', 'reco-for-woocommerce'); ?></th>
                                <th style="width: 10%;"><?php esc_html_e('Rating', 'reco-for-woocommerce'); ?></th>
                                <th style="width: 10%;"><?php esc_html_e('Visible', 'reco-for-woocommerce'); ?></th>
                                <th style="width: 20%;"><?php esc_html_e('Created', 'reco-for-woocommerce'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="reviews-table-body">
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 20px;">
                                    <?php esc_html_e('Loading reviews...', 'reco-for-woocommerce'); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="reviews-pagination" id="reviews-pagination" style="margin-top: 20px; display: none;">
                    <div class="tablenav">
                        <div class="tablenav-pages">
                            <span class="displaying-num" id="reviews-count"></span>
                            <span class="pagination-links">
                                <button type="button" class="button" id="first-page-btn" disabled>&laquo;</button>
                                <button type="button" class="button" id="prev-page-btn" disabled>&lsaquo;</button>
                                <span class="paging-input">
                                    <span id="current-page">1</span> <?php esc_html_e('of', 'reco-for-woocommerce'); ?> <span id="total-pages">1</span>
                                </span>
                                <button type="button" class="button" id="next-page-btn">&rsaquo;</button>
                                <button type="button" class="button" id="last-page-btn">&raquo;</button>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}

// AJAX handler for fetching reviews
add_action('wp_ajax_reco_fetch_reviews', 'reco_handle_fetch_reviews_ajax');

function reco_handle_fetch_reviews_ajax()
{
    // Verify nonce for security
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'reco_fetch_reviews')) {
        wp_die('Security check failed');
    }

    // Check user permissions
    if (!current_user_can('manage_options')) {
        wp_die('Insufficient permissions');
    }

    $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
    $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
    $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 20;
    
    // Validate limit
    if (!in_array($limit, [20, 50, 100])) {
        $limit = 20;
    }
    
    $result = reco_fetch_all_reviews($query, $offset, $limit);
    
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    } else {
        wp_send_json_success($result);
    }
}

// Add this before the closing PHP tag
add_action('wp_ajax_reco_toggle_review_visibility', 'reco_handle_toggle_visibility_ajax');

function reco_handle_toggle_visibility_ajax() {
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'reco_toggle_visibility')) {
        wp_send_json_error('Security check failed');
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    if (!isset($_POST['review_id']) || !isset($_POST['visible'])) {
        wp_send_json_error('Missing required parameters');
    }

    $review_id = sanitize_text_field(wp_unslash($_POST['review_id']));
    $visible = filter_var(wp_unslash($_POST['visible']), FILTER_VALIDATE_BOOLEAN);
    
    $result = reco_set_review_visibility($review_id, $visible);
    
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    } else {
        wp_send_json_success();
    }
}

// --- Get Store Settings AJAX ---
add_action('wp_ajax_reco_get_store_settings', 'reco_handle_get_store_settings_ajax');

function reco_handle_get_store_settings_ajax() {
    // Nonce check
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'reco_get_store_settings')) {
        wp_send_json_error(__('Security check failed', 'reco-for-woocommerce'));
    }

    // Capability check
    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Insufficient permissions', 'reco-for-woocommerce'));
    }

    $api_key  = get_option('mosp_api_key');
    $store_id = get_option('mosp_store_id');

    if (!$api_key || !$store_id) {
        wp_send_json_error(__('Missing API key or store ID in settings.', 'reco-for-woocommerce'));
    }

    $base_url = apply_filters('reco_api_base_url', 'https://api.reco.se');
    $base_url = rtrim(esc_url_raw($base_url), '/');

    $store_part = rawurlencode($store_id);
    $api_key_q  = urlencode($api_key);
    // Use the URL specified in the issue: /v1/product-review/store/{storeId}?apiKey={apiKey}
    $url = $base_url . '/v1/product-review/store/' . $store_part . '?apiKey=' . $api_key_q;

    $args = [
        'timeout' => 10,
        'headers' => [
            'Accept' => 'application/json',
        ],
    ];

    $response = wp_remote_get($url, $args);
    if (is_wp_error($response)) {
        wp_send_json_error(__('Error: Could not connect to server.', 'reco-for-woocommerce'));
    }

    $code = wp_remote_retrieve_response_code($response);
    if ($code >= 200 && $code < 300) {
        $body = wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);
        $max_days = null;
        if (json_last_error() === JSON_ERROR_NONE && isset($decoded['maximumOrderAgeDays'])) {
            $max_days = intval($decoded['maximumOrderAgeDays']);
            update_option('reco_maximum_order_age_days', $max_days);
        }
        wp_send_json_success(['maximumOrderAgeDays' => $max_days]);
    }

    wp_send_json_error(__('Failed to fetch store settings', 'reco-for-woocommerce'));
}

// --- Test Connection AJAX ---
add_action('wp_ajax_reco_test_connection', 'reco_handle_test_connection_ajax');

function reco_handle_test_connection_ajax() {
    // Nonce check
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'reco_test_connection')) {
        wp_send_json_error(__('Security check failed', 'reco-for-woocommerce'));
    }

    // Capability check
    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Insufficient permissions', 'reco-for-woocommerce'));
    }

    $api_key  = isset($_POST['apiKey']) ? sanitize_text_field(wp_unslash($_POST['apiKey'])) : '';
    $store_id = isset($_POST['storeId']) ? sanitize_text_field(wp_unslash($_POST['storeId'])) : '';

    if ($api_key === '' || $store_id === '') {
        wp_send_json_error(__('Please enter both API Key and Store ID.', 'reco-for-woocommerce'));
    }

    $base_url = apply_filters('reco_api_base_url', 'https://api.reco.se');
    $base_url = rtrim(esc_url_raw($base_url), '/');

    $store_part = rawurlencode($store_id);
    $api_key_q  = urlencode($api_key);
    $url = $base_url . '/v1/product-review/store/' . $store_part . '/reviews/search?apiKey=' . $api_key_q . '&limit=0';

    $args = [
        'timeout' => 10,
        'headers' => [
            'Accept' => 'application/json',
        ],
    ];

    $response = wp_remote_get($url, $args);
    if (is_wp_error($response)) {
        wp_send_json_error(__('Error: Could not connect to server.', 'reco-for-woocommerce'));
    }

    $code = wp_remote_retrieve_response_code($response);
    if ($code >= 200 && $code < 300) {
        wp_send_json_success(true);
    }

    $body = wp_remote_retrieve_body($response);
    $msg  = __('Connection failed', 'reco-for-woocommerce');
    if (!empty($body)) {
        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($decoded['message'])) {
            $msg = $decoded['message'];
        } else {
            /* translators: %d is the HTTP status code returned by the API request. */
            $msg = sprintf(__('Connection failed (HTTP %d)', 'reco-for-woocommerce'), $code);
        }
    }

    wp_send_json_error($msg);
}

// --- Bulk Order Sync AJAX ---
add_action('wp_ajax_reco_bulk_sync_orders', 'reco_handle_bulk_sync_ajax');

function reco_handle_bulk_sync_ajax() {
    // Nonce check
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'reco_bulk_sync_nonce')) {
        wp_send_json_error(__('Security check failed', 'reco-for-woocommerce'));
    }

    // Capability check
    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Insufficient permissions', 'reco-for-woocommerce'));
    }

    $date_from = isset($_POST['date_from']) ? sanitize_text_field(wp_unslash($_POST['date_from'])) : '';
    $date_to   = isset($_POST['date_to']) ? sanitize_text_field(wp_unslash($_POST['date_to'])) : '';

    if (empty($date_from) || empty($date_to)) {
        wp_send_json_error(__('Please select valid dates.', 'reco-for-woocommerce'));
    }

    // Validate date range
    if (strtotime($date_from) > strtotime($date_to)) {
        wp_send_json_error(__('From date cannot be after To date.', 'reco-for-woocommerce'));
    }

    // Check Action Scheduler availability
    if (!function_exists('as_enqueue_async_action')) {
        wp_send_json_error(__('Action Scheduler is not available. Please ensure WooCommerce is active.', 'reco-for-woocommerce'));
    }

    // Query orders
    $args = [
        'date_created' => $date_from . '...' . $date_to,
        'limit'        => -1,
        'return'       => 'ids',
    ];
    $order_ids = wc_get_orders($args);

    if (empty($order_ids)) {
        wp_send_json_error(__('No orders found for the selected date range.', 'reco-for-woocommerce'));
    }

    $group = 'reco-sync-' . time();
    $count = 0;

    foreach ($order_ids as $order_id) {
        as_enqueue_async_action('reco_sync_order_background', ['order_id' => $order_id], $group);
        $count++;
    }

    update_option('reco_active_bulk_sync_group', $group);

    wp_send_json_success([
        'count' => $count,
        'group' => $group,
    ]);
}

// --- Sync Status AJAX ---
add_action('wp_ajax_reco_get_sync_status', 'reco_handle_get_sync_status_ajax');

function reco_handle_get_sync_status_ajax() {
    // Nonce check
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'reco_bulk_sync_nonce')) {
        wp_send_json_error(__('Security check failed', 'reco-for-woocommerce'));
    }

    // Capability check
    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Insufficient permissions', 'reco-for-woocommerce'));
    }

    $group = isset($_POST['group']) ? sanitize_text_field(wp_unslash($_POST['group'])) : '';

    if (empty($group)) {
        wp_send_json_error(__('Missing sync group.', 'reco-for-woocommerce'));
    }

    if (!function_exists('as_get_scheduled_actions')) {
        wp_send_json_error(__('Action Scheduler is not available.', 'reco-for-woocommerce'));
    }

    $statuses = ['pending', 'in-progress', 'complete', 'failed'];
    $summary = [
        'total'    => 0,
        'pending'  => 0,
        'complete' => 0,
        'failed'   => 0,
    ];

    foreach ($statuses as $status) {
        $actions = as_get_scheduled_actions([
            'group'    => $group,
            'status'   => $status,
            'per_page' => -1,
        ], 'ids');
        
        $count = count($actions);
        $summary['total'] += $count;
        
        if ($status === 'pending' || $status === 'in-progress') {
            $summary['pending'] += $count;
        } elseif ($status === 'complete') {
            $summary['complete'] += $count;
        } elseif ($status === 'failed') {
            $summary['failed'] += $count;
        }
    }

    if ($summary['pending'] === 0) {
        delete_option('reco_active_bulk_sync_group');
    }

    wp_send_json_success($summary);
}
