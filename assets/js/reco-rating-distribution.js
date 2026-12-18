function recoSizeSummaryHtml(summary, texts) {
    if (!texts.showSizeSummary || !summary || Array.isArray(summary)) {
        return '';
    }
    const answers = ['small', 'as_expected', 'large'];
    const count = answer => Math.max(0, parseInt(summary[answer], 10) || 0);
    const total = answers.reduce((sum, answer) => sum + count(answer), 0);
    if (!total) {
        return '';
    }
    return `
                        <div class="reco-woo-size-summary">
                            <strong>${texts.sizeText}</strong>
                            ${answers.map(answer => `<div class="reco-woo-distribution-row" style="--value: ${count(answer) / total};">
                                <span>${texts.sizeLabels[answer]}</span>
                                <span></span>
                                <span>${count(answer)}</span>
                            </div>`).join('')}
                        </div>`;
}

document.addEventListener('DOMContentLoaded', function () {
    const widgets = document.querySelectorAll('.reco-rating-distribution-widget');
    
    widgets.forEach(widget => {
        const productId = widget.getAttribute('data-product-id');
        const urlParams = new URLSearchParams(window.location.search);
        const cacheBypass = urlParams.get('reloadCache') !== null && urlParams.get('reloadCache') !== 'false';
        
        (!cacheBypass && widget.dataset.distribution
            ? Promise.resolve(JSON.parse(widget.dataset.distribution))
            : fetch(`/index.php?rest_route=/reco/v1/rating-distribution/${productId}&reloadCache=${cacheBypass}`).then(res => res.json()))
            .then(data => {
                const meanRating = data.meanRating;
                const reviewCount = data.reviewCount;
                const rating1 = data.rating1;
                const rating2 = data.rating2;
                const rating3 = data.rating3;
                const rating4 = data.rating4;
                const rating5 = data.rating5;

                if (meanRating === null || !reviewCount) {
                    widget.style.display = 'none';
                    return;
                }
                const fixedRating = meanRating.toFixed(1);
                const safeDivide = (numerator, denominator) => denominator === 0 ? 0 : numerator / denominator;
                const starRating = Math.round(meanRating * 2) / 2;
                widget.innerHTML = `
                    <div class="reco-woo-surface">
                        <div class="reco-woo-surface">
                            <div class="reco-woo-rating">
                            <meter class="reco-woo-sr-only" min="1" max="5" value=${fixedRating}>Betyg ${fixedRating} av 5</meter>
                            <div class="reco-woo-mask reco-woo-rating-strip" style="--rating: ${starRating};" aria-hidden="true"></div>
                            <span class="reco-woo-rating-primary">${fixedRating}</span>
                            <span>${reviewCount} ${recoRatingDistribution.reviewsText}</span>
                        </div>
                        ${recoSizeSummaryHtml(data.sizeSummary, recoRatingDistribution)}

                        <details class="reco-woo-accordion">
                            <summary>
                                <span>${recoRatingDistribution.showDistributionText}</span>
                                <span>${recoRatingDistribution.hideDistributionText}</span>
                            </summary>
                            <div class="reco-woo-distribution">
                                <div class="reco-woo-distribution-row" style="--value: ${safeDivide(rating5, reviewCount)};">
                                    <span>5</span>
                                    <span></span>
                                    <span>${rating5}</span>
                                </div>
                                <div class="reco-woo-distribution-row" style="--value: ${safeDivide(rating4, reviewCount)};">
                                    <span>4</span>
                                    <span></span>
                                    <span>${rating4}</span>
                                </div>
                                <div class="reco-woo-distribution-row" style="--value: ${safeDivide(rating3, reviewCount)};">
                                    <span>3</span>
                                    <span></span>
                                    <span>${rating3}</span>
                                </div>
                                <div class="reco-woo-distribution-row" style="--value: ${safeDivide(rating2, reviewCount)};">
                                    <span>2</span>
                                    <span></span>
                                    <span>${rating2}</span>
                                </div>
                                <div class="reco-woo-distribution-row" style="--value: ${safeDivide(rating1, reviewCount)};">
                                    <span>1</span>
                                    <span></span>
                                    <span>${rating1}</span>
                                </div>
                            </div>
                        </details>
                    </div>
                `;
            })
            .catch(err => {
                console.error('Error fetching rating distribution:', err);
                widget.innerHTML = '<!-- Error loading ratings -->';
            });
    });
});
