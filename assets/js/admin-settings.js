jQuery(document).ready(function($){
    const tabs = $('.nav-tab');
    const contents = $('.tab-content');

    function activateTab(tabId) {
        tabs.removeClass('nav-tab-active');
        contents.hide();
        $(`.nav-tab[href="${tabId}"]`).addClass('nav-tab-active');
        $(tabId).show();
        if (tabId === '#tab-appearance') {
            $('.wp-color-picker-field').wpColorPicker();
        }
    }

    tabs.on('click', function(e) {
        e.preventDefault();
        const tabId = $(this).attr('href');
        history.replaceState(null, '', tabId);
        activateTab(tabId);
        
        // Load reviews when switching to reviews tab
        if (tabId === '#tab-reviews') {
            loadReviews();
        }
        
        // Fetch store settings for sync limit when switching to order sync tab
        if (tabId === '#tab-order-sync') {
            fetchStoreSettings();
        }
    });

    const initialTab = window.location.hash || '#tab-sync';
    activateTab(initialTab);
    
    // Initial fetch if we start on the order sync tab
    if (initialTab === '#tab-order-sync') {
        fetchStoreSettings();
    }

    const frame = wp.media({
        title: recoAdminSettings.selectLogoText,
        button: { text: recoAdminSettings.useLogoText },
        multiple: false
    });

    $('#mosp_store_logo_button').on('click', function(e) {
        e.preventDefault();
        frame.open();
    });

    frame.on('select', function() {
        const attachment = frame.state().get('selection').first().toJSON();
        $('#mosp_store_logo').val(attachment.url);
        $('#mosp_store_logo_preview').attr('src', attachment.url).show();
    });

    // Handle product grouping method dropdown
    function toggleGroupingMetaRow() {
        const groupingMethod = $('#mosp_product_grouping_method').val();
        if (groupingMethod === 'metadata_attribute' || groupingMethod === 'metadata_fallback') {
            $('#mosp_product_grouping_meta_row').show();
        } else {
            $('#mosp_product_grouping_meta_row').hide();
        }
    }

    $('#mosp_product_grouping_method').on('change', toggleGroupingMetaRow);
    toggleGroupingMetaRow(); // Initialize on page load

    // --- Test Connection Button ---
    $('#reco-test-connection-btn').on('click', function(e){
        e.preventDefault();
        const apiKey = $('#mosp_api_key').val().trim();
        const storeId = $('#mosp_store_id').val().trim();
        const $result = $('#reco-test-connection-result');

        if (!apiKey || !storeId) {
            $result.text(recoAdminSettings.missingConfigText).css({ color: '#d63638' });
            return;
        }

        $result.text(recoAdminSettings.testingConnectionText + ' …').css({ color: '#2271b1' });

        $.post(ajaxurl, {
            action: 'reco_test_connection',
            nonce: recoAdminSettings.testConnectionNonce,
            apiKey: apiKey,
            storeId: storeId
        }).done(function(response){
            if (response && response.success) {
                $result.text(recoAdminSettings.connectionSuccessText).css({ color: '#2c9b2c' });
            } else {
                const msg = response && response.data ? response.data : recoAdminSettings.connectionFailedText;
                $result.text(msg).css({ color: '#d63638' });
            }
        }).fail(function(){
            $result.text(recoAdminSettings.connectionFailedText).css({ color: '#d63638' });
        });
    });


    // --- Fetch Store Settings for Sync Limit ---
    function fetchStoreSettings() {
        $.post(ajaxurl, {
            action: 'reco_get_store_settings',
            nonce: recoAdminSettings.getStoreSettingsNonce
        }).done(function(response) {
            if (response && response.success && response.data && response.data.maximumOrderAgeDays) {
                $('#reco-sync-limit-static').hide();
                $('#reco-sync-limit-info .max-days').text(response.data.maximumOrderAgeDays);
                $('#reco-sync-limit-info').show();
            }
        });
    }

    // Reviews Management functionality
    let reviewsCurrentPage = 1;
    let reviewsPerPage = 20;
    let reviewsQuery = '';
    let reviewsTotal = 0;

    function loadReviews() {
        const offset = (reviewsCurrentPage - 1) * reviewsPerPage;
        
        $('#reviews-table-body').html('<tr><td colspan="7" style="text-align: center; padding: 20px;">' + recoAdminSettings.loadingReviewsText + '</td></tr>');
        
        $.post(ajaxurl, {
            action: 'reco_fetch_reviews',
            nonce: recoAdminSettings.fetchReviewsNonce,
            query: reviewsQuery,
            offset: offset,
            limit: reviewsPerPage
        }, function(response) {
            if (response.success) {
                const data = response.data;
                reviewsTotal = data.total;
                
                if (data.results && data.results.length > 0) {
                    let html = '';
                    data.results.forEach(function(review) {
                        const customerName = review.reviewerName || 'N/A';
                        const lang = review.lang || 'N/A';
                        const rating = review.rating || 'N/A';
                        const reviewText = review.reviewText || 'N/A';
                        const visible = review.visible || 'N/A';
                        const created = review.created ? new Date(review.created).toLocaleDateString() : 'N/A';
                        
                        html += `<tr>
                            <td>${customerName}</td>
                            <td>${reviewText}</td>
                            <td>${lang}</td>
                            <td>${rating}</td>
                            <td>
                                <input type="checkbox" 
                                       class="review-visibility-toggle" 
                                       data-review-id="${review.id}"
                                       ${visible === true ? 'checked' : ''}
                                       data-nonce="${$('#reco_toggle_visibility_nonce').val()}"
                                />
                            </td>
                            <td>${created}</td>
                        </tr>`;
                    });
                    $('#reviews-table-body').html(html);
                } else {
                    $('#reviews-table-body').html('<tr><td colspan="7" style="text-align: center; padding: 20px;">' + recoAdminSettings.noReviewsText + '</td></tr>');
                }
                
                updatePagination();
            } else {
                $('#reviews-table-body').html('<tr><td colspan="7" style="text-align: center; padding: 20px; color: red;">' + recoAdminSettings.errorLoadingText + (response.data || 'Unknown error') + '</td></tr>');
            }
        }).fail(function() {
            $('#reviews-table-body').html('<tr><td colspan="7" style="text-align: center; padding: 20px; color: red;">' + recoAdminSettings.errorConnectingText + '</td></tr>');
        });
    }

    function updatePagination() {
        const totalPages = Math.ceil(reviewsTotal / reviewsPerPage);
        
        $('#reviews-count').text(recoAdminSettings.totalText + ' ' + reviewsTotal + ' ' + recoAdminSettings.reviewsText);
        $('#current-page').text(reviewsCurrentPage);
        $('#total-pages').text(totalPages);
        
        $('#first-page-btn, #prev-page-btn').prop('disabled', reviewsCurrentPage <= 1);
        $('#next-page-btn, #last-page-btn').prop('disabled', reviewsCurrentPage >= totalPages);
        
        $('#reviews-pagination').show();
    }

    // Search functionality
    $('#search-reviews-btn').on('click', function() {
        reviewsQuery = $('#reviews-search').val();
        reviewsCurrentPage = 1;
        loadReviews();
    });

    $('#reviews-search').on('keypress', function(e) {
        if (e.which === 13) { // Enter key
            $('#search-reviews-btn').click();
        }
    });

    // Page size change
    $('#reviews-per-page').on('change', function() {
        reviewsPerPage = parseInt($(this).val());
        reviewsCurrentPage = 1;
        loadReviews();
    });

    // Pagination controls
    $('#first-page-btn').on('click', function() {
        reviewsCurrentPage = 1;
        loadReviews();
    });

    $('#prev-page-btn').on('click', function() {
        if (reviewsCurrentPage > 1) {
            reviewsCurrentPage--;
            loadReviews();
        }
    });

    $('#next-page-btn').on('click', function() {
        const totalPages = Math.ceil(reviewsTotal / reviewsPerPage);
        if (reviewsCurrentPage < totalPages) {
            reviewsCurrentPage++;
            loadReviews();
        }
    });

    $('#last-page-btn').on('click', function() {
        reviewsCurrentPage = Math.ceil(reviewsTotal / reviewsPerPage);
        loadReviews();
    });

    // Handle review visibility toggle
    $(document).on('change', '.review-visibility-toggle', function() {
        const checkbox = $(this);
        const reviewId = checkbox.data('review-id');
        const nonce = checkbox.data('nonce');
        const visible = checkbox.prop('checked');
        
        // Disable the checkbox while processing
        checkbox.prop('disabled', true);
        
        $.post(ajaxurl, {
            action: 'reco_toggle_review_visibility',
            nonce: nonce,
            review_id: reviewId,
            visible: visible
        }, function(response) {
            if (!response.success) {
                // Revert the checkbox if there was an error
                checkbox.prop('checked', !visible);
                alert('Failed to update review visibility: ' + (response.data || 'Unknown error'));
            }
        }).fail(function() {
            // Revert the checkbox if the request failed
            checkbox.prop('checked', !visible);
            alert('Failed to update review visibility: Could not connect to server');
        }).always(function() {
            // Re-enable the checkbox
            checkbox.prop('disabled', false);
        });
    });

    // --- Bulk Order Sync ---
    let syncInterval = null;
    let syncGroup = null;

    $('#reco-sync-orders-btn').on('click', function(e) {
        e.preventDefault();
        const dateFrom = $('#reco_sync_date_from').val();
        const dateTo = $('#reco_sync_date_to').val();
        const $btn = $(this);
        const $status = $('#reco-sync-status');

        if (!dateFrom || !dateTo) {
            $status.text(recoAdminSettings.selectDateMsg).css({ color: '#d63638' });
            return;
        }

        $btn.prop('disabled', true);
        $status.text(recoAdminSettings.schedulingMsg).css({ color: '#2271b1' });

        $.post(ajaxurl, {
            action: 'reco_bulk_sync_orders',
            nonce: recoAdminSettings.bulkSyncNonce,
            date_from: dateFrom,
            date_to: dateTo
        }).done(function(response) {
            if (response.success) {
                syncGroup = response.data.group;
                const count = response.data.count;
                const msg = recoAdminSettings.syncingMsg.replace('{count}', count);
                const link = ` <a href="${recoAdminSettings.actionSchedulerUrl}" target="_blank">${recoAdminSettings.viewProgressText}</a>`;
                $status.html(msg + link).css({ color: '#2271b1' });
                
                // Start polling
                startSyncPolling();
            } else {
                $status.text(response.data || recoAdminSettings.errorMsg).css({ color: '#d63638' });
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            $status.text(recoAdminSettings.errorMsg).css({ color: '#d63638' });
            $btn.prop('disabled', false);
        });
    });

    function startSyncPolling() {
        if (syncInterval) {
            clearInterval(syncInterval);
        }

        syncInterval = setInterval(function() {
            $.post(ajaxurl, {
                action: 'reco_get_sync_status',
                nonce: recoAdminSettings.bulkSyncNonce,
                group: syncGroup
            }).done(function(response) {
                if (response.success) {
                    const data = response.data;
                    const $status = $('#reco-sync-status');
                    
                    if (data.total > 0) {
                        const completed = data.complete + data.failed;
                        let statusText = `Syncing: ${completed}/${data.total} completed`;
                        if (data.failed > 0) {
                            statusText += ` (${data.failed} failed)`;
                        }
                        const link = ` <a href="${recoAdminSettings.actionSchedulerUrl}" target="_blank">${recoAdminSettings.viewProgressText}</a>`;
                        $status.html(statusText + link);

                        if (data.pending === 0) {
                            clearInterval(syncInterval);
                            $('#reco-sync-orders-btn').prop('disabled', false);
                            $status.text(statusText + ' - ' + recoAdminSettings.syncCompletedMsg).css({ color: '#2c9b2c' });
                        }
                    } else if (data.total === 0 && data.pending === 0) {
                        // Handle case where it might have finished instantly or was empty
                        clearInterval(syncInterval);
                        $('#reco-sync-orders-btn').prop('disabled', false);
                        $status.text(recoAdminSettings.syncCompletedMsg).css({ color: '#2c9b2c' });
                    }
                }
            }).fail(function() {
                clearInterval(syncInterval);
                $('#reco-sync-orders-btn').prop('disabled', false);
                $('#reco-sync-status').text(recoAdminSettings.errorMsg).css({ color: '#d63638' });
            });
        }, 3000);
    }

    // Resume sync polling if there's an active group from a previous session
    if (recoAdminSettings.activeSyncGroup) {
        syncGroup = recoAdminSettings.activeSyncGroup;
        $('#reco-sync-orders-btn').prop('disabled', true);
        startSyncPolling();
    }
});
