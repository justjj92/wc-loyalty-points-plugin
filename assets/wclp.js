/* WC Loyalty Points — Frontend JS v1.0.2 */
(function ($) {
    'use strict';

    var ajax  = wclpData.ajax;
    var nonce = wclpData.nonce;

    /* ── ACCOUNT PAGE ─────────────────────────── */
    if ( wclpData.isAcct === '1' ) {

        // Redeem button
        $(document).on( 'click', '.wclp-btn-redeem', function () {
            var $btn = $(this);
            var idx  = parseInt( $btn.data('idx'), 10 );

            $btn.prop( 'disabled', true ).text( 'Processing…' );

            $.post( ajax, { action: 'wclp_redeem', nonce: nonce, idx: idx }, function ( res ) {
                if ( res.success ) {
                    updateBalance( res.data.points );
                    injectCoupon( res.data );
                    refreshTierStates( res.data.points );
                    showMsg( res.data.msg, 'ok' );
                } else {
                    showMsg( res.data.msg, 'err' );
                    $btn.prop( 'disabled', false ).text( 'Redeem Reward' );
                }
            }).fail( function () {
                showMsg( 'Request failed. Please try again.', 'err' );
                $btn.prop( 'disabled', false ).text( 'Redeem Reward' );
            });
        });

        // Copy button
        $(document).on( 'click', '.wclp-btn-copy', function () {
            var $btn = $(this);
            var code = $btn.data('code');
            copyText( code, $btn );
        });

        function updateBalance( pts ) {
            $('#wclp-balance').text( fmtNum(pts) );
        }

        function refreshTierStates( pts ) {
            $('.wclp-card').each( function () {
                var $card = $(this);
                var label = $card.find('.wclp-bar-label').text();
                var match = label.match( /\/ ([\d,]+)/ );
                if ( ! match ) { return; }
                var req = parseInt( match[1].replace(/,/g,''), 10 );

                if ( pts >= req ) {
                    $card.removeClass('wclp-card--off').addClass('wclp-card--on');
                    $card.find('.wclp-badge-off').replaceWith('<span class="wclp-badge-on">&#10003; Unlocked</span>');
                    var $btn = $card.find('.wclp-btn-locked');
                    if ( $btn.length ) {
                        var idx = $card.find('[data-idx]').data('idx') || $card.index();
                        $btn.replaceWith('<button class="wclp-btn wclp-btn-redeem" data-idx="' + idx + '">Redeem Reward</button>');
                    }
                } else {
                    $card.removeClass('wclp-card--on').addClass('wclp-card--off');
                    var need = req - pts;
                    $card.find('.wclp-badge-on').replaceWith('<span class="wclp-badge-off">' + fmtNum(need) + ' pts needed</span>');
                    var $rb = $card.find('.wclp-btn-redeem');
                    if ( $rb.length ) {
                        $rb.replaceWith('<button class="wclp-btn wclp-btn-locked" disabled aria-disabled="true">&#128274; Locked</button>');
                    }
                }

                var fill = Math.min(100, pts > 0 ? Math.round(pts / req * 100) : 0);
                var shown = Math.min(pts, req);
                $card.find('.wclp-bar-fill').css('width', fill + '%');
                $card.find('.wclp-bar').attr('aria-valuenow', fill);
                $card.find('.wclp-bar-label').text( fmtNum(shown) + ' / ' + fmtNum(req) + ' pts' );
            });
        }

        function injectCoupon( data ) {
            var today = data.date || new Date().toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});
            var expiry = data.expiry ? 'Expires ' + esc(data.expiry) : '';

            // Build discount badge
            var discBadge;
            if ( data.free_product_name ) {
                var fpLabel = data.free_product_label || data.free_product_name;
                discBadge = '<span class="wclp-coupon-disc wclp-coupon-disc--free">&#x1F381; FREE: ' + esc(fpLabel) + '</span>';
            } else {
                var discTxt = data.discount_type === 'fixed'
                    ? '$' + parseFloat(data.discount).toFixed(2) + ' OFF'
                    : esc(data.discount) + '% OFF';
                discBadge = '<span class="wclp-coupon-disc">' + discTxt + '</span>';
            }

            // Build product link button if free product
            var productLinkBtn = '';
            if ( data.free_product_url ) {
                var btnLbl = data.free_product_label || data.free_product_name || 'Product';
                productLinkBtn =
                    '<a href="' + esc(data.free_product_url) + '" class="wclp-btn wclp-btn-product-link" target="_blank">' +
                      '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>' +
                      ' View ' + esc(btnLbl) +
                    '</a>';
            }

            var html =
                '<div class="wclp-coupon">' +
                  '<div class="wclp-coupon-meta">' +
                    '<span class="wclp-coupon-tier">' + esc(data.tier) + '</span>' +
                    discBadge +
                    '<span class="wclp-coupon-date">' + esc(today) + '</span>' +
                    ( expiry ? '<span class="wclp-coupon-expiry">' + expiry + '</span>' : '' ) +
                  '</div>' +
                  '<div class="wclp-coupon-row">' +
                    '<code class="wclp-code">' + esc(data.code) + '</code>' +
                    '<button class="wclp-btn wclp-btn-copy" data-code="' + esc(data.code) + '">' +
                      '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>' +
                      ' Copy' +
                    '</button>' +
                    productLinkBtn +
                  '</div>' +
                '</div>';

            if ( ! $('#wclp-coupons-section').length ) {
                var section =
                    '<div class="wclp-section" id="wclp-coupons-section">' +
                      '<h2 class="wclp-h2">Active Coupon Codes</h2>' +
                      '<p class="wclp-desc">Copy a code and paste it at checkout. Coupons are single-use.</p>' +
                      '<div id="wclp-coupons-list"></div>' +
                    '</div>';
                $('.wclp-section').last().after(section);
            }

            $('#wclp-coupons-list').prepend(html);

            // If this was a one-time free product, mark the tier card as claimed
            if ( data.free_product_name && ! data.free_allow_multiple ) {
                $('.wclp-btn-redeem[data-idx="' + data.idx + '"]').replaceWith(
                    '<button class="wclp-btn wclp-btn-claimed" disabled aria-disabled="true">&#10003; Already Claimed</button>'
                );
                var $card = $('.wclp-card').eq( data.idx );
                $card.removeClass('wclp-card--on').addClass('wclp-card--off');
            }

            document.getElementById('wclp-coupons-section').scrollIntoView({behavior:'smooth',block:'nearest'});
        }

        function showMsg( text, type ) {
            var $m = $('#wclp-msg');
            $m.removeClass('wclp-msg-ok wclp-msg-err')
              .addClass( type === 'ok' ? 'wclp-msg-ok' : 'wclp-msg-err' )
              .text(text).show();
            setTimeout(function(){ $m.fadeOut(); }, 6000);
        }
    }

    /* ── CHECKOUT PAGE ────────────────────────── */
    if ( wclpData.isChkt === '1' ) {

        // Apply existing coupon
        $(document).on( 'click', '.wclp-btn-apply', function () {
            var $btn = $(this);
            var code = $btn.data('code');
            $btn.prop('disabled', true).text('Applying…');
            applyCoupon( code, function(ok, msg) {
                $btn.prop('disabled', false).text('Apply');
                checkoutMsg( msg, ok ? 'ok' : 'err' );
                if (ok) { $(document.body).trigger('update_checkout'); }
            });
        });

        // Redeem + apply new coupon
        $(document).on( 'click', '#wclp-redeem-checkout', function () {
            var $btn = $(this);
            var idx  = parseInt( $('#wclp-tier-select').val(), 10 );
            if ( isNaN(idx) || $('#wclp-tier-select').val() === '' ) {
                checkoutMsg('Please select a tier first.', 'err');
                return;
            }
            $btn.prop('disabled', true).text('Processing…');

            $.post( ajax, { action: 'wclp_redeem', nonce: nonce, idx: idx }, function (res) {
                $btn.prop('disabled', false).text('Redeem & Apply');
                if ( res.success ) {
                    checkoutMsg('Coupon ' + res.data.code + ' created!', 'ok');
                    applyCoupon( res.data.code, function(ok, msg) {
                        checkoutMsg( msg, ok ? 'ok' : 'err' );
                        if (ok) { $(document.body).trigger('update_checkout'); }
                    });
                } else {
                    checkoutMsg( res.data.msg, 'err' );
                }
            }).fail(function(){
                $btn.prop('disabled', false).text('Redeem & Apply');
                checkoutMsg('Request failed. Please try again.', 'err');
            });
        });

        function applyCoupon( code, cb ) {
            $.post( ajax, { action: 'wclp_apply_coupon', nonce: nonce, code: code }, function(res) {
                cb( res.success, res.success ? res.data.msg : res.data.msg );
            }).fail(function(){ cb(false, 'Request failed.'); });
        }

        function checkoutMsg( text, type ) {
            var $m = $('#wclp-checkout-msg');
            $m.removeClass('wclp-chk-ok wclp-chk-err')
              .addClass( type === 'ok' ? 'wclp-chk-ok' : 'wclp-chk-err' )
              .text(text);
        }
    }

    /* ── UTILITIES ────────────────────────────── */
    function copyText( text, $btn ) {
        function done() {
            var orig = $btn.html();
            $btn.addClass('wclp-copied').html('&#10003; Copied!');
            setTimeout(function(){ $btn.removeClass('wclp-copied').html(orig); }, 2000);
        }
        if ( navigator.clipboard ) {
            navigator.clipboard.writeText(text).then(done).catch(function(){
                fallbackCopy(text); done();
            });
        } else {
            fallbackCopy(text); done();
        }
    }

    function fallbackCopy(text) {
        var el = document.createElement('textarea');
        el.value = text;
        el.style.position = 'fixed';
        el.style.opacity  = '0';
        document.body.appendChild(el);
        el.focus(); el.select();
        try { document.execCommand('copy'); } catch(e){}
        document.body.removeChild(el);
    }

    function fmtNum(n) {
        return String(n).replace(/\B(?=(\d{3})+(?!\d))/g,',');
    }

    function esc(str) {
        return String(str)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

}(jQuery));

/* ── Referral share button ── */
(function($){
  $(document).on('click','#wclp-share-btn',function(){
    var url = $(this).data('url');
    copyText(url, $(this));
  });

  /* Birthday claim */
  $(document).on('click','#wclp-claim-bday',function(){
    var $btn = $(this);
    $btn.prop('disabled',true).text('Claiming...');
    $.post(wclpData.ajax,{action:'wclp_claim_birthday',nonce:wclpData.nonce},function(r){
      if(r.success){
        location.reload();
      } else {
        alert(r.data.msg||'Could not claim.');
        $btn.prop('disabled',false).text('\uD83C\uDF81 Claim Birthday Discount');
      }
    });
  });
}(jQuery));
