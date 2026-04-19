(function ($) {
    "use strict";

    var i18n = window.dcGmapAdmin || {
        mediaTitle: "Wybierz obrazek pineski",
        mediaButton: "Uzyj obrazka",
        removeLabel: "Usun lokalizacje",
        confirmDelete: "Czy na pewno usunac mape?",
        copiedNotice: "Shortcode skopiowany."
    };

    function activateTab(tabButton) {
        var tabId = tabButton.data("tab");
        $(".dc-gmap-tab").removeClass("active");
        tabButton.addClass("active");
        $(".dc-gmap-tab-content").removeClass("active").attr("hidden", true);
        $("#" + tabId).addClass("active").removeAttr("hidden");
    }

    function buildLocationRow(index) {
        return (
            '<div class="dc-gmap-location-row">' +
                '<input type="text" name="dc_gmap_locations[' + index + '][name]" placeholder="Nazwa lokalizacji">' +
                '<textarea name="dc_gmap_locations[' + index + '][address]" placeholder="Adres" rows="2"></textarea>' +
                '<input type="text" name="dc_gmap_locations[' + index + '][lat]" placeholder="Szerokosc geograficzna">' +
                '<input type="text" name="dc_gmap_locations[' + index + '][lng]" placeholder="Dlugosc geograficzna">' +
                '<button type="button" class="button-link-delete dc-gmap-remove-location" title="' + i18n.removeLabel + '">' +
                    '<span class="dashicons dashicons-trash"></span>' +
                "</button>" +
            "</div>"
        );
    }

    $(document).on("click", ".dc-gmap-tab", function () {
        activateTab($(this));
    });

    $(document).on("click", "#dc-gmap-add-location", function () {
        var container = $("#dc-gmap-location-rows");
        var index = container.find(".dc-gmap-location-row").length;
        container.append(buildLocationRow(index));
    });

    $(document).on("click", ".dc-gmap-remove-location", function () {
        var row = $(this).closest(".dc-gmap-location-row");
        var totalRows = $("#dc-gmap-location-rows .dc-gmap-location-row").length;
        if (totalRows <= 1) {
            row.find("input").val("");
            return;
        }
        row.remove();
    });

    $(document).on("click", ".dc-gmap-media-btn", function (e) {
        e.preventDefault();
        if (!window.wp || !window.wp.media) {
            return;
        }

        var frame = wp.media({
            title: i18n.mediaTitle,
            button: {
                text: i18n.mediaButton
            },
            multiple: false
        });

        frame.on("select", function () {
            var attachment = frame.state().get("selection").first().toJSON();
            $("#dc_gmap_pin_image").val(attachment.url);
        });

        frame.open();
    });

    $(document).on("click", ".dc-gmap-delete-btn", function (e) {
        if (!window.confirm(i18n.confirmDelete)) {
            e.preventDefault();
        }
    });

    $(document).on("click", ".dc-gmap-copy-shortcode", function () {
        var shortcode = $(this).data("shortcode") || "";
        if (!shortcode) {
            return;
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(shortcode);
        } else {
            var tempInput = $("<input>");
            $("body").append(tempInput);
            tempInput.val(shortcode).trigger("select");
            document.execCommand("copy");
            tempInput.remove();
        }

        window.alert(i18n.copiedNotice);
    });
})(jQuery);
