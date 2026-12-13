(function ($) {
    'use strict';

    function rowTemplate(index) {
        var types = ['text', 'email', 'phone', 'textarea', 'dropdown', 'checkbox', 'radio', 'consent', 'hidden', 'file'];
        var typeOptions = '';

        for (var i = 0; i < types.length; i++) {
            var label = types[i].charAt(0).toUpperCase() + types[i].slice(1);
            typeOptions += '<option value="' + types[i] + '">' + label + '</option>';
        }

        return '<tr class="rclfh-field-row">' +
            '<td><select name="fields[' + index + '][type]" class="rclfh-type">' + typeOptions + '</select></td>' +
            '<td><input type="text" name="fields[' + index + '][label]" value="" /></td>' +
            '<td><input type="text" name="fields[' + index + '][name]" value="" /></td>' +
            '<td><input type="checkbox" name="fields[' + index + '][required]" value="1" /></td>' +
            '<td><input type="text" name="fields[' + index + '][placeholder]" value="" /></td>' +
            '<td><input type="text" name="fields[' + index + '][default]" value="" /></td>' +
            '<td><textarea name="fields[' + index + '][options]"></textarea></td>' +
            '<td><input type="text" name="fields[' + index + '][conditional_field]" value="" placeholder="service_type" /></td>' +
            '<td><input type="text" name="fields[' + index + '][conditional_values]" value="" placeholder="basic,standard" /></td>' +
            '<td><input type="number" min="0" name="fields[' + index + '][min_length]" value="0" /></td>' +
            '<td><input type="number" min="0" name="fields[' + index + '][max_length]" value="0" /></td>' +
            '<td><input type="text" name="fields[' + index + '][regex]" value="" /></td>' +
            '<td><input type="text" name="fields[' + index + '][allowed_mime]" value="" /></td>' +
            '<td><input type="number" min="0" name="fields[' + index + '][max_size_mb]" value="0" /></td>' +
            '<td><button class="button rclfh-move-up" type="button">↑</button> <button class="button rclfh-move-down" type="button">↓</button></td>' +
            '<td><button type="button" class="button rclfh-remove-row">Remove</button></td>' +
            '</tr>';
    }

    function reindexRows() {
        $('#rclfh-fields-table tbody tr.rclfh-field-row').each(function (i) {
            $(this).find('input, select, textarea').each(function () {
                var name = $(this).attr('name');
                if (!name) {
                    return;
                }
                $(this).attr('name', name.replace(/fields\[\d+\]/, 'fields[' + i + ']'));
            });
        });
    }

    $(document).on('click', '#rclfh-add-field', function () {
        var count = $('#rclfh-fields-table tbody tr.rclfh-field-row').length;
        $('#rclfh-fields-table tbody').append(rowTemplate(count));
    });

    $(document).on('click', '.rclfh-remove-row', function () {
        $(this).closest('tr').remove();
        reindexRows();
    });

    $(document).on('click', '.rclfh-move-up', function () {
        var row = $(this).closest('tr');
        row.prev().before(row);
        reindexRows();
    });

    $(document).on('click', '.rclfh-move-down', function () {
        var row = $(this).closest('tr');
        row.next().after(row);
        reindexRows();
    });
})(jQuery);
