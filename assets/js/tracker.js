/**
 * EM Analytics - Tracking Script
 * Lightweight, privacy-first page tracking
 */

(function () {
    'use strict';

    // Don't track if DNT is enabled
    if (navigator.doNotTrack === '1') {
        return;
    }

    function trackPageview() {
        const data = new FormData();
        data.append('action', 'em_analytics_track');
        data.append('nonce', window.emAnalytics.nonce);
        data.append('url', window.location.pathname);
        data.append('title', document.title);
        data.append('referrer', document.referrer);
        data.append('screen_width', window.screen.width);

        fetch(window.emAnalytics.ajaxUrl, {
            method: 'POST',
            body: data,
            credentials: 'same-origin'
        }).catch(function () {
            // Silently fail
        });
    }

    // Track on page load
    if (document.readyState === 'complete') {
        trackPageview();
    } else {
        window.addEventListener('load', trackPageview);
    }

})();
