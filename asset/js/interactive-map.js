(function () {
    'use strict';
    function initialize() {
        if (!window.L) return;
        document.querySelectorAll('.eei-interactive-map').forEach(function (section) {
            var canvas = section.querySelector('.eei-map-canvas');
            var entries = section.querySelectorAll('.eei-map-locations > li');
            if (!canvas || !entries.length) return;
            canvas.hidden = false;
            var map = L.map(canvas, {keyboard: true});
            L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>'
            }).addTo(map);
            var bounds = [];
            entries.forEach(function (entry) {
                var point = [Number(entry.dataset.latitude), Number(entry.dataset.longitude)];
                var content = entry.querySelector('.eei-location-content');
                var title = content.querySelector('h3').textContent;
                var marker = L.marker(point, {title: title, alt: title, keyboard: true}).addTo(map);
                marker.bindPopup(function () { return content.cloneNode(true); });
                bounds.push(point);
                var button = entry.querySelector('.eei-map-focus');
                button.hidden = false;
                button.addEventListener('click', function () {
                    map.setView(point, Math.max(map.getZoom(), 12));
                    marker.openPopup();
                });
            });
            map.fitBounds(bounds, {maxZoom: 14, padding: [20, 20]});
            section.querySelector('.eei-map-unavailable').hidden = true;
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
}());
