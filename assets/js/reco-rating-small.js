document.addEventListener('DOMContentLoaded', function () {
    const urlParams = new URLSearchParams(window.location.search);
    const cacheBypass = urlParams.get('reloadCache') !== null && urlParams.get('reloadCache') !== 'false';

    document.querySelectorAll('.reco-rating-small-widget[data-product-id]').forEach(widget => {
        const productId = widget.dataset.productId;

        (!cacheBypass && widget.dataset.meanRating !== undefined
            ? Promise.resolve({
                meanRating: widget.dataset.meanRating === '' ? null : parseFloat(widget.dataset.meanRating),
                reviewCount: parseInt(widget.dataset.reviewCount, 10),
            })
            : fetch(`/index.php?rest_route=/reco/v1/rating/${productId}&reloadCache=${cacheBypass}`).then(res => res.json()))
            .then(data => {
                const meanRating = data.meanRating;
                const reviewCount = data.reviewCount;

                if (meanRating === null) {
                    widget.innerHTML = '<!-- No rating data found -->';
                    return;
                }

                const fixedRating = meanRating.toFixed(1);

                widget.innerHTML = `
                    <div class="reco-woo-rating">
                        <meter class="reco-woo-sr-only" min="1" max="5" value="${fixedRating}">
                            Rating ${fixedRating} out of 5
                        </meter>
                        <div class="reco-woo-mask reco-woo-rating-single" aria-hidden="true"></div>
                        <span class="reco-woo-rating-primary">${fixedRating}</span>
                        <span class="reco-woo-rating-secondary">(${reviewCount})</span>
                    </div>
                `;
            })
            .catch(err => {
                console.error('Error fetching rating:', err);
                widget.innerHTML = '<!-- Error loading ratings -->';
            });
    });
});