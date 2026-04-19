(function () {
    "use strict";

    var mapsQueue = [];
    var initialized = false;

    function parseStyle(styleValue) {
        if (!styleValue) {
            return null;
        }
        try {
            return JSON.parse(styleValue);
        } catch (error) {
            return null;
        }
    }

    function toNumber(value) {
        var num = parseFloat(value);
        return Number.isFinite(num) ? num : null;
    }

    function buildMarkerPosition(location) {
        var lat = toNumber(location.lat);
        var lng = toNumber(location.lng);
        if (lat === null || lng === null) {
            return null;
        }
        return { lat: lat, lng: lng };
    }

    function escapeHtml(value) {
        return String(value || "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function nl2br(value) {
        return escapeHtml(value).replace(/\r\n|\n|\r/g, "<br>");
    }

    function renderSingleMap(config) {
        if (!window.google || !window.google.maps) {
            return;
        }

        var element = document.getElementById(config.elementId);
        if (!element) {
            return;
        }

        var mapStyle = parseStyle(config.style);
        var mapOptions = {
            zoom: config.zoom || 12,
            center: { lat: 52.2297, lng: 21.0122 }
        };

        if (mapStyle) {
            mapOptions.styles = mapStyle;
        }

        var map = new window.google.maps.Map(element, mapOptions);
        var bounds = new window.google.maps.LatLngBounds();
        var markerCount = 0;
        var lastMarkerPosition = null;

        (config.locations || []).forEach(function (location) {
            var markerPosition = buildMarkerPosition(location);
            if (!markerPosition) {
                return;
            }

            var markerConfig = {
                position: markerPosition,
                map: map,
                title: location.name || ""
            };

            if (config.pinImage) {
                markerConfig.icon = {
                    url: config.pinImage
                };
            }

            var marker = new window.google.maps.Marker(markerConfig);
            bounds.extend(markerPosition);
            markerCount += 1;
            lastMarkerPosition = markerPosition;

            if (location.name || location.address) {
                var infoWindow = new window.google.maps.InfoWindow({
                    content:
                        '<div class="dc-gmap-infowindow">' +
                        (location.name ? "<strong>" + escapeHtml(location.name) + "</strong><br>" : "") +
                        (location.address ? nl2br(location.address) : "") +
                        "</div>"
                });

                marker.addListener("click", function () {
                    infoWindow.open(map, marker);
                });
            }
        });

        if (markerCount > 1) {
            map.fitBounds(bounds);
        } else if (markerCount === 1 && lastMarkerPosition) {
            map.setCenter(lastMarkerPosition);
            map.setZoom(config.zoom || 12);
        }
    }

    function initAllMaps() {
        initialized = true;
        mapsQueue.forEach(function (config) {
            renderSingleMap(config);
        });
    }

    window.DCGMapFrontend = window.DCGMapFrontend || {
        register: function (config) {
            mapsQueue.push(config);
            if (initialized) {
                renderSingleMap(config);
            }
        }
    };

    window.dcGmapInitAll = initAllMaps;
})();
