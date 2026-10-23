document.addEventListener('DOMContentLoaded', function () {
    const initWidget = widget => {
        widget.dataset.recoDone = '1';
        const variant = widget.dataset.styleVariant || 'stars';
        const clickable = widget.dataset.clickable || "1";
        const productId = widget.dataset.productId;
        const urlParams = new URLSearchParams(window.location.search);
        const cacheBypass = urlParams.get('reloadCache') !== null && urlParams.get('reloadCache') !== 'false';
        if (clickable === "1") {
            widget.style.cursor = 'pointer';
            widget.style.pointerEvents = 'auto';
            window.addEventListener('load', () => {
                widget.addEventListener('click', function () {
                    const reviewTabLink = document.querySelector('a[href="#tab-reviews"]');
                    const reviewTabPanel = document.querySelector('#tab-reviews');
                    const fallbackTarget = document.querySelector('.reco-reviews-title-widget');

                    if (reviewTabLink && reviewTabPanel) {
                        reviewTabLink.click();
                        reviewTabPanel.scrollIntoView({ behavior: 'smooth' });
                    } else if (fallbackTarget) {
                        fallbackTarget.scrollIntoView({ behavior: 'smooth' });
                    }
                });
            });
        }
        (!cacheBypass && widget.dataset.meanRating !== undefined
            ? Promise.resolve({
                meanRating: widget.dataset.meanRating === '' ? null : parseFloat(widget.dataset.meanRating),
                reviewCount: parseInt(widget.dataset.reviewCount, 10),
            })
            : fetch(`/index.php?rest_route=/reco/v1/rating/${productId}&reloadCache=${cacheBypass}`).then(res => res.json()))
            .then(data => {
                const meanRating = data.meanRating;
                const reviewCount = data.reviewCount;

                if (meanRating === null || !reviewCount) {
                    widget.style.display = 'none';
                    return;
                }

                const fixedRating = meanRating.toFixed(1);
                const starRating = Math.round(meanRating * 2) / 2;
                let html = '';

                if (variant === 'stars') {
                    html = `
                        <div class="reco-woo-rating">
                            <meter class="reco-woo-sr-only" min="1" max="5" value=${fixedRating}>Betyg ${fixedRating} av 5</meter>
                            <div class="reco-woo-mask reco-woo-rating-strip" style="--rating: ${starRating};" aria-hidden="true"></div>
                        </div>
                    `;
                    widget.innerHTML = html;
                    if (cacheBypass) {
                        widget.click();
                    }
                } else if (variant === 'stars-rating') {
                    html = `
                        <div class="reco-woo-rating">
                            <meter class="reco-woo-sr-only" min="1" max="5" value=${fixedRating}>Betyg ${fixedRating} av 5</meter>
                            <div class="reco-woo-mask reco-woo-rating-strip" style="--rating: ${starRating};" aria-hidden="true"></div>
                            <span class="reco-woo-rating-primary">${fixedRating}</span>
                        </div>
                    `;
                    widget.innerHTML = html;
                    if (cacheBypass) {
                        widget.click();
                    }
                } else if (variant === 'stars-rating-count') {
                    html = `
                        <div class="reco-woo-rating">
                            <meter class="reco-woo-sr-only" min="1" max="5" value=${fixedRating}>Betyg ${fixedRating} av 5</meter>
                            <div class="reco-woo-mask reco-woo-rating-strip" style="--rating: ${starRating};" aria-hidden="true"></div>
                            <span class="reco-woo-rating-primary">${fixedRating}</span>
                            <span class="reco-woo-rating-secondary">(${reviewCount})</span>
                        </div>
                    `;
                    widget.innerHTML = html;
                    if (cacheBypass) {
                        widget.click();
                    }
                } else if (variant === 'stars-rating-count-text') {
                    html = `
                        <div class="reco-woo-rating">
                            <meter class="reco-woo-sr-only" min="1" max="5" value=${fixedRating}>Betyg ${fixedRating} av 5</meter>
                            <div class="reco-woo-mask reco-woo-rating-strip" style="--rating: ${starRating};" aria-hidden="true"></div>
                            <span class="reco-woo-rating-primary">${fixedRating}</span>
                            <span>${reviewCount} ${recowoo_i18n.reviews}</span>
                        </div>
                    `;
                    widget.innerHTML = html;
                    if (cacheBypass) {
                        widget.click();
                    }
                }
                widget.innerHTML = html;
                if (cacheBypass) {
                    widget.click();
                }
            })
            .catch(err => {
                console.error('Error fetching ratings:', err);
                widget.innerHTML = '<!-- Error loading ratings -->';
            });
    };
    const initAll = () => document.querySelectorAll('.reco-rating-widget[data-product-id]:not([data-reco-done])').forEach(initWidget);
    initAll();
    if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(initAll).observe(document.body, { childList: true, subtree: true });
    }
});