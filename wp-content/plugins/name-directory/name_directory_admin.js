/**
 * Javascript to help the Name Directory in the WordPress admin
 * This file is part of the Name Directory plugin for WordPress
 */


/**
 * Export an HTML table to CSV
 * From: https://jsfiddle.net/mnsinger/65hqxygo/
 * @param table
 * @param filename
 */
function name_directory_exportTableToCSV(table, filename)
{
    // Get all the rows in given table which have at least one TD or TH element
    const rows = table.find('tr:has(td),tr:has(th)');

    // Temporary delimiter characters unlikely to be typed by keyboard
    // This is to avoid accidentally splitting the actual contents
    const tmpColDelim = String.fromCharCode(11); // vertical tab character
    const tmpRowDelim = String.fromCharCode(0); // null character

    const colDelim = '","';  // Column Delimiter
    const rowDelim = '"\r\n"'; // Row Delimiter

    // Grab text from table and map it into the CSV formatted string
    const csv = '"' + rows.map(function (i, row) {
        var row = jQuery(row), cols = row.find('td,th');

        return cols.map(function (j, col) {
            var col = jQuery(col), text = col.text();

            // Prevent spreadsheet formula injection (CSV injection) from submitted names
            if (/^[=+\-@\t\r]/.test(text))
            {
                text = "'" + text;
            }

            return text.replace(/"/g, '""'); // escape double quotes

        }).get().join(tmpColDelim);

    }).get().join(tmpRowDelim).split(tmpRowDelim).join(rowDelim).split(tmpColDelim).join(colDelim) + '"';

    // Force the data to download
    const csvData = 'data:application/csv;charset=utf-8,' + encodeURIComponent(csv);
    jQuery(this).attr({ 'download': filename, 'href': csvData, 'target': '_blank' });
}

/* Save a named preference to a cookie */
function name_directory_savePreference(name, value)
{
    const expires = "";
    document.cookie = name+"="+value+expires+"; path=/";
}

/* Read the named preference from cookie */
function name_directory_readPreference(name)
{
    let nameEQ = name + "=";
    let ca = document.cookie.split(";");
    for(let i=0;i < ca.length;i++)
    {
        let c = ca[i];
        while (c.charAt(0)==" ") c = c.substring(1,c.length);
        if (c.indexOf(nameEQ) == 0) return c.substring(nameEQ.length,c.length);
    }
    return null;
}

/**
 * All actions combined
 */
jQuery(document).ready(function()
{
    jQuery('.toggle-info').on('click', function(event)
    {
        event.preventDefault();
        jQuery('#embed_code_' + jQuery(this).attr('data-id')).toggle();
        return false;
    });

    if(jQuery(".name_directory_import_page #import-upload-form").length > 0)
    {
        // Build the import options with .text(), so translated labels are never parsed as HTML
        const import_form = jQuery(".name_directory_import_page #import-upload-form");
        const import_options = [
            ['shortcodes_enabled_on_import', 'shortcodes_enabled_on_import', name_directory_adminjs.shortcodes_enabled_on_import],
            ['use_utf8_import', 'use_utf8_import', name_directory_adminjs.use_utf8_import],
            ['empty_dir_on_import', 'empty_on_import', name_directory_adminjs.empty_directory_on_import]
        ];
        jQuery.each(import_options, function (i, option)
        {
            const checkbox = jQuery('<input type="checkbox" value="1">').attr({ 'name': option[0], 'id': option[1] });
            const label = jQuery('<label>').attr('for', option[1]).text(option[2]);
            import_form.prepend(jQuery('<p>').append(checkbox, ' ', label));
        });
    }

    jQuery("#input_compact").on("click", function(e)
    {
        jQuery("#published_yes").attr("checked", "checked");
        jQuery("#add_description, #add_published, #add_submitter").hide();
        name_directory_savePreference("wp-plugin-nd-add_form", "compact");
    });

    jQuery("#input_extensive").on("click", function(e)
    {
        jQuery("#add_description, #add_published, #add_submitter").show();
        name_directory_savePreference("wp-plugin-nd-add_form", "extensive");
    });

    jQuery('.namedirectory_confirmdelete').on('click', function()
    {
        let delete_directory = confirm(name_directory_adminjs.delete_question);
        if(delete_directory == false)
        {
            return false;
        }
    });

    let pref = name_directory_readPreference("wp-plugin-nd-add_form");
    if(pref != null)
    {
        jQuery("#input_" + pref).trigger("click");
        if(! window.location.hash)
        {
            jQuery("html, body").animate({scrollTop:0}, 1);
        }
    }

    jQuery("#add_form_ajax_submit").val("name_directory_ajax_names");

    jQuery("#add_name_ajax").on("submit", function(e)
    {
        if(typeof tinyMCE !== "undefined")
        {
            tinyMCE.triggerSave();
        }

        let form_data = jQuery(this).serialize();

        e.preventDefault();

        jQuery("#add_button").attr("disabled", "disabled");

        jQuery.ajax({
            url: name_directory_adminjs.ajaxurl,
            type: "POST",
            data: form_data,
            success: function(data)
            {
                window.scroll(0,0);
                jQuery("#add_result").addClass("updated").slideDown().html(data);
                jQuery("#add_name_ajax input[type=text], #add_name_ajax textarea, #edit_name_id").val("");

                jQuery("#edit_name_id").remove();
                jQuery("#add_name input").val("");
                jQuery("#add_description input").val("");
                jQuery("#add_submitter input").val("");
                if(typeof tinyMCE !== "undefined")
                {
                    tinyMCE.activeEditor.setContent('');
                }

            },
            error: function(data)
            {
                window.location.reload();
            },
            complete: function(data)
            {
                jQuery("#add_button").removeAttr("disabled");
            }
        });

        return false;
    });

    jQuery(".toggle_published").on("click", function(e) {
        e.preventDefault();

        const name_id = jQuery(this).attr("data-nameid");
        const update_ref = jQuery(this).attr("id");

        jQuery.ajax({
            url: name_directory_adminjs.ajaxurl,
            type: "POST",
            data: {
                action: "name_directory_switch_name_published_status",
                name_id: name_id,
                ndnonce: name_directory_adminjs.nd_ajax_nonce
            }
        }).done(function(status)
        {
            jQuery("#" + update_ref).prop("checked", parseInt(status));
        });
    });

    // This must be an a-element hyperlink, so it can download 'data:'-uri's
    jQuery("#export_name_directory_names_button").on('click', function (event)
    {
        name_directory_exportTableToCSV.apply(this, [jQuery('#export_names'), 'name_directory_export.csv']);
    });
});
