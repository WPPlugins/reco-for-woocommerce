function recoEscapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function recoReviewAnswersHtml(review, texts) {
    if (review.visible === false) {
        return '';
    }
    const own = (labels, key) => typeof key === 'string' && Object.prototype.hasOwnProperty.call(labels || {}, key) ? labels[key] : null;
    const parts = [
        own(texts.heightLabels, review.height),
        typeof review.purchasedSize === 'string' && review.purchasedSize && typeof texts.boughtSizeText === 'string'
            ? texts.boughtSizeText.replace('%s', () => recoEscapeHtml(review.purchasedSize))
            : null,
        own(texts.sizeLabels, review.sizeAnswer),
    ].filter(Boolean);
    return parts.length ? `<div class="reco-woo-review-answers">${parts.join(' · ')}</div>` : '';
}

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

        const escapeHtml = recoEscapeHtml;

        function render(data) {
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
                    ${review.visible !== false ? escapeHtml(review.text) : ''}
                    ${recoReviewAnswersHtml(review, recoReviewsList)}
                    <footer class="reco-woo-review-footer">
                        <span><strong>${escapeHtml(review.reviewer)}</strong> - ${recoReviewsList.verifiedCustomerText}</span>
                        <span>${escapeHtml(review.dateCreated)}</span>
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
        }

        function loadReviews() {
            moreBtn.textContent = recoReviewsList.loadingText;
            fetch(`/index.php?rest_route=/reco/v1/reviews/${productId}&offset=${offset}&limit=${limit}&reloadCache=${cacheBypass}`)
                .then(res => res.json())
                .then(render)
                .catch(err => {
                    console.error('Reco review fetch failed:', err);
                    moreBtn.textContent = recoReviewsList.errorLoadingText;
                });
        }

        moreBtn.addEventListener('click', loadReviews);
        if (!cacheBypass && widget.dataset.initial) {
            render(JSON.parse(widget.dataset.initial));
        } else {
            loadReviews();
        }
    });
});
