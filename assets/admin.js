(function ($) {
    "use strict";

    var i18n = window.dcCfAdmin || {
        confirmDelete: "Czy na pewno usunac formularz?",
        copiedNotice: "Shortcode skopiowany.",
        removeLabel: "Usun pole"
    };

    function activateTab(tabButton) {
        var tabId = tabButton.data("tab");
        $(".dc-cf-tab").removeClass("active");
        tabButton.addClass("active");
        $(".dc-cf-tab-content").removeClass("active").attr("hidden", true);
        $("#" + tabId).addClass("active").removeAttr("hidden");
    }

    function buildFieldRow(index) {
        return '' +
            '<div class="dc-cf-field-row">' +
            '<span class="dc-cf-drag-handle" title="Przeciagnij aby zmienic kolejnosc">' +
            '<span class="dashicons dashicons-menu"></span>' +
            '</span>' +
            '<input type="text" name="dc_cf_fields[' + index + '][label]" placeholder="Wyswietlany label">' +
            '<input type="text" name="dc_cf_fields[' + index + '][name]" placeholder="name">' +
            '<select name="dc_cf_fields[' + index + '][type]" class="dc-cf-field-type">' +
            '<option value="text">text</option>' +
            '<option value="number">number</option>' +
            '<option value="email">email</option>' +
            '<option value="textarea">textarea</option>' +
            '<option value="radio">radio</option>' +
            '<option value="checkbox">checkbox</option>' +
            '</select>' +
            '<label class="dc-cf-switch">' +
            '<input type="checkbox" name="dc_cf_fields[' + index + '][required]" value="1">' +
            '<span>Required</span>' +
            '</label>' +
            '<textarea name="dc_cf_fields[' + index + '][options]" class="dc-cf-field-options is-hidden" rows="3" placeholder="Wartosci - jedna opcja w linii"></textarea>' +
            '<button type="button" class="button-link-delete dc-cf-remove-field" title="' + i18n.removeLabel + '">' +
            '<span class="dashicons dashicons-trash"></span>' +
            '</button>' +
            '</div>';
    }

    function getNextFieldIndex(container) {
        var maxIndex = -1;

        container.find(".dc-cf-field-row input[name*='[label]']").each(function () {
            var nameAttr = $(this).attr("name") || "";
            var match = nameAttr.match(/^dc_cf_fields\[(\d+)\]\[label\]$/);

            if (!match) {
                return;
            }

            var index = parseInt(match[1], 10);
            if (!isNaN(index) && index > maxIndex) {
                maxIndex = index;
            }
        });

        return maxIndex + 1;
    }

    /**
     * Normalizes dc_cf_fields[0..n] names in DOM order so PHP never merges
     * duplicate indices and no row is dropped after drag/remove/add.
     */
    function reindexFieldRows() {
        var container = $("#dc-cf-field-rows");
        container.find(".dc-cf-field-row").each(function (rowIndex) {
            $(this).find("input, select, textarea").each(function () {
                var el = $(this);
                var nm = el.attr("name");
                if (!nm || nm.indexOf("dc_cf_fields[") !== 0) {
                    return;
                }
                el.attr("name", nm.replace(/^dc_cf_fields\[\d+\]/, "dc_cf_fields[" + rowIndex + "]"));
            });
        });
    }

    function initSortable() {
        var container = $("#dc-cf-field-rows");
        if (!container.length || !$.fn.sortable) {
            return;
        }
        if (container.hasClass("ui-sortable")) {
            container.sortable("destroy");
        }
        container.sortable({
            handle: ".dc-cf-drag-handle",
            items: ".dc-cf-field-row",
            placeholder: "dc-cf-sort-placeholder",
            start: function (event, ui) {
                ui.item.addClass("is-dragging");
                ui.placeholder.height(ui.item.outerHeight());
            },
            stop: function (event, ui) {
                ui.item.removeClass("is-dragging");
            }
        });
    }

    function toggleOptionsVisibility(selectField) {
        var row = selectField.closest(".dc-cf-field-row");
        var optionsField = row.find(".dc-cf-field-options");
        var type = selectField.val();
        if (type === "radio" || type === "checkbox") {
            optionsField.removeClass("is-hidden");
        } else {
            optionsField.addClass("is-hidden");
        }
    }

    $(document).on("click", ".dc-cf-tab", function () {
        activateTab($(this));
    });

    $(document).on("click", "#dc-cf-add-field", function () {
        var container = $("#dc-cf-field-rows");
        var index = getNextFieldIndex(container);
        container.append(buildFieldRow(index));
        initSortable();
    });

    $(document).on("change", ".dc-cf-field-type", function () {
        toggleOptionsVisibility($(this));
    });

    $(document).on("click", ".dc-cf-remove-field", function () {
        var row = $(this).closest(".dc-cf-field-row");
        var totalRows = $("#dc-cf-field-rows .dc-cf-field-row").length;
        if (totalRows <= 1) {
            row.find("input[type='text'], textarea").val("");
            row.find("select").val("text");
            row.find(".dc-cf-field-options").addClass("is-hidden");
            row.find("input[type='checkbox']").prop("checked", false);
            return;
        }
        row.remove();
    });

    $(document).on("click", ".dc-cf-delete-btn", function (e) {
        if (!window.confirm(i18n.confirmDelete)) {
            e.preventDefault();
        }
    });

    $(document).on("click", ".dc-cf-copy-shortcode", function () {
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

    $(function () {
        $(".dc-cf-field-type").each(function () {
            toggleOptionsVisibility($(this));
        });
        initSortable();
        if ($.fn.wpColorPicker) {
            $(".dc-cf-color-field").wpColorPicker();
        }

        $("form.dc-cf-form").on("submit", function () {
            reindexFieldRows();
        });
    });
})(jQuery);
