document.addEventListener('DOMContentLoaded', function () {
    const widgets = document.querySelectorAll('.reco-reviews-list-widget');
    
    widgets.forEach(widget => {
        const productId = widget.getAttribute('data-product-id');
        const list = widget.querySelector('.review-list');
        const moreBtn = widget.querySelector('.reco-woo-button');
        const loadedSpan = widget.querySelector('.reco-loaded');
        const totalSpan = widget.querySelector('.reco-total');

        let offset = 0;
        const limit = parseInt(recoReviewsList.defaultReviewsCount, 10);
        let total = null;

        const urlParams = new URLSearchParams(window.location.search);
        const cacheBypass = urlParams.get('reloadCache') !== null && urlParams.get('reloadCache') !== 'false';

        function loadReviews() {
            moreBtn.textContent = recoReviewsList.loadingText;
            fetch(`/index.php?rest_route=/reco/v1/reviews/${productId}&offset=${offset}&limit=${limit}&reloadCache=${cacheBypass}`)
                .then(res => res.json())
                .then(data => {
                    const reviews = data.reviews || [];
                    total = data.reviewCount || 0;
                    reviews.forEach(review => {
                        const item = document.createElement('article');
                        item.className = 'reco-woo-review';
                        item.innerHTML = `
                            <div class="reco-woo-rating">
                                <meter class="reco-woo-sr-only" min="1" max="5" value="${review.fixedRating}">Betyg ${review.fixedRating} av 5</meter>
                                <div class="reco-woo-mask reco-woo-rating-strip" style="--rating: ${review.starRating};" aria-hidden="true"></div>
                            </div>
                            ${review.visible !== false ? review.text : ''}
                            <footer class="reco-woo-review-footer">
                                <span><strong>${review.reviewer}</strong> - ${recoReviewsList.verifiedCustomerText}</span>
                                <span>${review.dateCreated}</span>
                            </footer>
                        `;
                        list.appendChild(item);
                    });

                    if (offset + limit >= total) {
                        moreBtn.style.display = 'none';
                    } else {
                        moreBtn.textContent = recoReviewsList.showMoreText;
                    }
                    loadedSpan.textContent = offset + reviews.length;
                    totalSpan.textContent = total;
                    offset += reviews.length;
                })
                .catch(err => {
                    console.error('Reco review fetch failed:', err);
                    moreBtn.textContent = recoReviewsList.errorLoadingText;
                });
        }

        moreBtn.addEventListener('click', loadReviews);
        loadReviews(); // initial load
    });
});
