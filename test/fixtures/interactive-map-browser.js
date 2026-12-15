document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var result = document.getElementById('result');
    function check(condition, message) {
        if (!condition) throw new Error(message);
    }
    try {
        var buttons = document.querySelectorAll('.eei-map-focus');
        var markers = document.querySelectorAll('.leaflet-marker-icon');
        check(buttons.length === 3 && markers.length === 3, 'all overlapping markers remain present');
        check(!document.querySelector('.eei-map-canvas').hidden, 'map remains available when tiles are blocked');
        check(document.querySelector('.eei-map-locations').children.length === 3, 'all locations remain in the list');
        check(document.querySelector('.leaflet-control-zoom-in').getAttribute('role') === 'button', 'zoom control has button semantics');
        markers.forEach(function (marker) { check(marker.tabIndex === 0, 'marker is keyboard focusable'); });
        buttons.forEach(function (button, index) {
            check(!button.hidden && button.getAttribute('aria-controls') === 'eei-map-1', 'list control is available and associated');
            button.click();
            var popups = document.querySelectorAll('.leaflet-popup-content');
            var popup = popups[popups.length - 1];
            check(popup && popup.querySelector('a').getAttribute('href') === '/item/' + (index + 1), 'each list control opens its own marker');
        });
        result.textContent = 'Interactive map browser regression passed';
    } catch (error) {
        result.textContent = 'Interactive map browser regression FAILED: ' + error.message;
        throw error;
    }
});
