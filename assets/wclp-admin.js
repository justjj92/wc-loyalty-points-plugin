/* WC Loyalty Points — Admin JS v1.2.0 */
(function ($) {
    'use strict';

    // Toggle label
    $(document).on('change', '#wclp_en', function () {
        $(this).closest('td').find('.wclp-toggle-lbl').text(this.checked ? 'Enabled' : 'Disabled');
    });

    // Add Tier Row
    $(document).on('click', '#wclp-add-tier', function () {
        var row = '<tr>' +
            '<td><input type="text" name="t_label[]" class="regular-text" placeholder="e.g. Diamond" required></td>' +
            '<td><input type="number" name="t_pts[]" class="small-text" placeholder="500" min="1" required></td>' +
            '<td><input type="number" name="t_disc[]" class="small-text" placeholder="15" min="1" max="100" required> %</td>' +
            '<td><button type="button" class="button wclp-rm-tier">Remove</button></td></tr>';
        $('#wclp-tiers-body').append(row);
        $('#wclp-tiers-body tr:last-child input[type="text"]').focus();
    });

    $(document).on('click', '.wclp-rm-tier', function () {
        if ($('#wclp-tiers-body tr').length <= 1) { alert('You need at least one tier.'); return; }
        $(this).closest('tr').remove();
    });

    // Add Message Row
    var msgIdx = $('#wclp-msgs-list .wclp-msg-row').length;
    $(document).on('click', '#wclp-add-msg', function () {
        var html = '<div class="wclp-msg-row"><div class="wclp-msg-row-inner">' +
            '<input type="text" name="msg_text[]" class="regular-text" placeholder="e.g. Double Points Weekend!" style="flex:1;">' +
            '<select name="msg_placement[]" style="min-width:130px;"><option value="account">Account Only</option><option value="checkout">Checkout Only</option><option value="both">Both</option></select>' +
            '<select name="msg_style[]" style="min-width:100px;"><option value="info">&#8505; Info</option><option value="promo">&#x1F525; Promo</option></select>' +
            '<label class="wclp-toggle" title="Active"><input type="checkbox" name="msg_active[' + msgIdx + ']" value="1" checked><span class="wclp-slider"></span></label>' +
            '<button type="button" class="button wclp-rm-msg">Remove</button></div></div>';
        $('#wclp-msgs-list').append(html);
        msgIdx++;
    });

    $(document).on('click', '.wclp-rm-msg', function () {
        $(this).closest('.wclp-msg-row').remove();
    });

})(jQuery);
