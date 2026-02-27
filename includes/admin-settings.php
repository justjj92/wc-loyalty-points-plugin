<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function wclp_page_settings() {

    $s = wclp_settings(); // always load current saved settings first

    /* ── Save handler ─────────────────────────────────────────────────────
       KEY FIX: We start from the existing saved settings and only overwrite
       the keys that are present in the current form submission. This means
       saving an email template never wipes tiers/messages/other settings.
    ───────────────────────────────────────────────────────────────────── */
    if ( isset( $_POST['wclp_save'] ) && check_admin_referer( 'wclp_settings_save' ) ) {

        $new = $s; // start with everything already saved

        // ── Only update fields that came through in this form submission ──

        // Full settings form sends wclp_rate; email template forms do not
        if ( isset( $_POST['wclp_rate'] ) ) {

            // Custom messages
            $msgs = array();
            if ( ! empty( $_POST['msg_text'] ) && is_array( $_POST['msg_text'] ) ) {
                foreach ( $_POST['msg_text'] as $i => $txt ) {
                    $txt = sanitize_text_field( $txt );
                    if ( $txt ) {
                        $msgs[] = array(
                            'text'      => $txt,
                            'placement' => sanitize_text_field( isset( $_POST['msg_placement'][$i] ) ? $_POST['msg_placement'][$i] : 'account' ),
                            'style'     => sanitize_text_field( isset( $_POST['msg_style'][$i] )     ? $_POST['msg_style'][$i]     : 'info' ),
                            'active'    => ! empty( $_POST['msg_active'][$i] ),
                        );
                    }
                }
            }

            // Tiers — now include discount_type (percent or fixed)
            $tiers = array();
            if ( ! empty( $_POST['t_label'] ) && is_array( $_POST['t_label'] ) ) {
                foreach ( $_POST['t_label'] as $i => $lbl ) {
                    $lbl   = sanitize_text_field( $lbl );
                    $pts   = max( 1, (int) ( isset( $_POST['t_pts'][$i] )  ? $_POST['t_pts'][$i]  : 100 ) );
                    $disc  = max( 0.01, (float) ( isset( $_POST['t_disc'][$i] ) ? $_POST['t_disc'][$i] : 5 ) );
                    $dtype      = ( isset( $_POST['t_dtype'][$i] ) && $_POST['t_dtype'][$i] === 'fixed' ) ? 'fixed' : 'percent';
                    $free_prod    = ( isset( $_POST['t_free_product'][$i] ) && $_POST['t_free_product'][$i] === '1' ) ? '1' : '0';
                    $free_pid     = $free_prod === '1' ? max( 0, (int) ( isset( $_POST['t_free_pid'][$i] ) ? $_POST['t_free_pid'][$i] : 0 ) ) : 0;
                    $free_label      = sanitize_text_field( isset( $_POST['t_free_label'][$i] ) ? $_POST['t_free_label'][$i] : '' );
                    $free_show_value     = ( isset( $_POST['t_free_show_value'][$i] ) && $_POST['t_free_show_value'][$i] === '1' ) ? '1' : '0';
                    $free_allow_multiple = ( isset( $_POST['t_free_allow_multiple'][$i] ) && $_POST['t_free_allow_multiple'][$i] === '1' ) ? '1' : '0';
                    if ( $dtype === 'percent' ) { $disc = min( 100, $disc ); }
                    if ( $lbl ) {
                        $tiers[] = array( 'label' => $lbl, 'points' => $pts, 'discount' => $disc, 'discount_type' => $dtype, 'free_product' => $free_prod, 'free_product_id' => $free_pid, 'free_product_label' => $free_label, 'free_product_show_value' => $free_show_value, 'free_product_allow_multiple' => $free_allow_multiple );
                    }
                }
            }
            usort( $tiers, function( $a, $b ) { return $a['points'] - $b['points']; } );

            $new['enabled']            = isset( $_POST['wclp_enabled'] )      ? '1' : '0';
            $new['points_rate']        = max( 1, (int) $_POST['wclp_rate'] );
            $new['coupon_expiry_days'] = max( 1, (int) ( isset( $_POST['coupon_expiry_days'] ) ? $_POST['coupon_expiry_days'] : 90 ) );
            $new['tiers']              = $tiers;
            $new['expiry_enabled']     = isset( $_POST['expiry_enabled'] )     ? '1' : '0';
            $new['expiry_months']      = max( 1, (int) ( isset( $_POST['expiry_months'] )    ? $_POST['expiry_months']    : 12 ) );
            $new['expiry_warn_days']   = max( 1, (int) ( isset( $_POST['expiry_warn_days'] ) ? $_POST['expiry_warn_days'] : 30 ) );
            $new['expiry_warn_email']  = isset( $_POST['expiry_warn_email'] )  ? '1' : '0';
            $new['bday_enabled']       = isset( $_POST['bday_enabled'] )       ? '1' : '0';
            $new['bday_discount']      = max( 1, min( 100, (int) ( isset( $_POST['bday_discount'] )  ? $_POST['bday_discount']  : 15 ) ) );
            $new['bday_valid_days']    = max( 1, (int) ( isset( $_POST['bday_valid_days'] ) ? $_POST['bday_valid_days'] : 7 ) );
            $new['bday_window_mode']   = ( isset( $_POST['bday_window_mode'] ) && $_POST['bday_window_mode'] === 'days' ) ? 'days' : 'month';
            $new['excluded_emails']    = sanitize_textarea_field( isset( $_POST['excluded_emails'] ) ? $_POST['excluded_emails'] : '' );
            $new['referral_enabled']   = isset( $_POST['referral_enabled'] )   ? '1' : '0';
            $new['referral_points']    = max( 1, (int) ( isset( $_POST['referral_points'] )   ? $_POST['referral_points']   : 25 ) );
            $new['referral_discount']  = max( 1, min( 100, (int) ( isset( $_POST['referral_discount'] ) ? $_POST['referral_discount'] : 5 ) ) );
            $new['custom_messages']    = $msgs;
            // Coupon prefixes
            $new['prefix_loyalty']     = strtoupper( sanitize_key( isset($_POST['prefix_loyalty'])  ? $_POST['prefix_loyalty']  : 'LOYALTY' ) );
            $new['prefix_birthday']    = strtoupper( sanitize_key( isset($_POST['prefix_birthday']) ? $_POST['prefix_birthday'] : 'BDAY'    ) );
            $new['prefix_referral']    = strtoupper( sanitize_key( isset($_POST['prefix_referral']) ? $_POST['prefix_referral'] : 'REF'     ) );
            // UI Customization
            $allowed_hex = '/^#[0-9a-fA-F]{6}$/';
            $new['ui_primary']         = preg_match($allowed_hex, isset($_POST['ui_primary'])   ? $_POST['ui_primary']   : '') ? $_POST['ui_primary']   : '#cc1d3c';
            $new['ui_primary2']        = preg_match($allowed_hex, isset($_POST['ui_primary2'])  ? $_POST['ui_primary2']  : '') ? $_POST['ui_primary2']  : '#a8172f';
            $new['ui_bg']              = preg_match($allowed_hex, isset($_POST['ui_bg'])        ? $_POST['ui_bg']        : '') ? $_POST['ui_bg']        : '#FFF5F7';
            $new['ui_border']          = preg_match($allowed_hex, isset($_POST['ui_border'])    ? $_POST['ui_border']    : '') ? $_POST['ui_border']    : '#F5C0CB';
            $new['ui_text']            = preg_match($allowed_hex, isset($_POST['ui_text'])      ? $_POST['ui_text']      : '') ? $_POST['ui_text']      : '#1A0008';
            $new['ui_muted']           = preg_match($allowed_hex, isset($_POST['ui_muted'])     ? $_POST['ui_muted']     : '') ? $_POST['ui_muted']     : '#7A4A52';
            $new['ui_hero_from']       = preg_match($allowed_hex, isset($_POST['ui_hero_from']) ? $_POST['ui_hero_from'] : '') ? $_POST['ui_hero_from'] : '#cc1d3c';
            $new['ui_hero_to']         = preg_match($allowed_hex, isset($_POST['ui_hero_to'])   ? $_POST['ui_hero_to']   : '') ? $_POST['ui_hero_to']   : '#e8556e';
            $new['ui_font_size']       = max( 11, min( 20, (int) ( isset($_POST['ui_font_size'])       ? $_POST['ui_font_size']       : 14 ) ) );
            $new['ui_border_radius']   = max(  0, min( 30, (int) ( isset($_POST['ui_border_radius'])   ? $_POST['ui_border_radius']   : 14 ) ) );
            $new['ui_card_shadow']     = isset( $_POST['ui_card_shadow'] ) ? '1' : '0';
        }

        // Email templates — each has its own key; only overwrite the one submitted
        foreach ( array( 'expiry', 'birthday', 'referral' ) as $tpl_key ) {
            if ( isset( $_POST[ 'email_tpl_' . $tpl_key ] ) ) {
                $new[ 'email_tpl_' . $tpl_key ] = wp_kses_post( wp_unslash( $_POST[ 'email_tpl_' . $tpl_key ] ) );
            }
        }

        update_option( 'wclp_settings', $new );
        $s = $new; // refresh local copy
        echo '<div class="notice notice-success is-dismissible"><p>&#10003; Settings saved.</p></div>';
    }

    // ── Test email ────────────────────────────────────────────────────────
    if ( isset( $_POST['wclp_test_email'] ) && check_admin_referer( 'wclp_test_email' ) ) {
        $to  = sanitize_email( isset( $_POST['test_email_addr'] ) ? $_POST['test_email_addr'] : '' );
        $tpl = sanitize_text_field( isset( $_POST['test_email_tpl'] ) ? $_POST['test_email_tpl'] : '' );
        if ( $to && $tpl ) {
            $vars = array(
                'name'          => 'Test Customer',
                'points'        => '150',
                'expiry_date'   => date( 'F j, Y', strtotime( '+30 days' ) ),
                'account_url'   => wc_get_account_endpoint_url( 'loyalty-points' ),
                'discount'      => '15',
                'window'        => 'all of ' . date('F'),
                'referred_name' => 'Jane Smith',
                'balance'       => '250',
            );
            $body = wclp_render_email_template( $tpl, $vars );
            wclp_send_email( $to, '[TEST] Loyalty Email: ' . ucfirst( $tpl ), $body );
            echo '<div class="notice notice-success is-dismissible"><p>&#10003; Test email sent to <strong>' . esc_html($to) . '</strong>.</p></div>';
        }
    }

    $tiers = is_array( $s['tiers'] ) ? $s['tiers'] : array();
    $msgs  = is_array( $s['custom_messages'] ) ? $s['custom_messages'] : array();
    $defs  = wclp_default_email_templates();
    ?>
    <div class="wrap wclp-admin-wrap">
      <h1>&#127942; Loyalty Points &mdash; Settings</h1>
      <form method="POST" id="wclp-settings-form">
        <?php wp_nonce_field( 'wclp_settings_save' ); ?>

        <!-- ── Program ── -->
        <div class="wclp-card">
          <h2>Program</h2>
          <table class="form-table">
            <tr>
              <th><label for="wclp_en">Status</label></th>
              <td>
                <label class="wclp-toggle">
                  <input type="checkbox" id="wclp_en" name="wclp_enabled" value="1" <?php checked( $s['enabled'], '1' ); ?>>
                  <span class="wclp-slider"></span>
                </label>
                <span class="wclp-toggle-lbl"><?php echo $s['enabled'] === '1' ? 'Enabled' : 'Disabled'; ?></span>
              </td>
            </tr>
            <tr>
              <th><label for="wclp_rate">Points per $1</label></th>
              <td>
                <input type="number" id="wclp_rate" name="wclp_rate" value="<?php echo esc_attr( $s['points_rate'] ); ?>" min="1" max="100" class="small-text">
                <p class="description">Points awarded per $1 of order subtotal (excluding shipping and tax).</p>
              </td>
            </tr>
            <tr>
              <th><label for="coupon_expiry_days">Coupon Valid For</label></th>
              <td>
                <input type="number" id="coupon_expiry_days" name="coupon_expiry_days" value="<?php echo esc_attr( $s['coupon_expiry_days'] ); ?>" min="1" max="365" class="small-text"> days
                <p class="description">How long reward coupons remain valid after being generated.</p>
              </td>
            </tr>
          </table>
        </div>

        <!-- ── Tiers ── -->
        <div class="wclp-card">
          <h2>Reward Tiers</h2>
          <p class="description">Set the discount as a <strong>percentage</strong> (e.g. 10%) or a <strong>fixed dollar amount</strong> (e.g. $5.00 off). Auto-sorted by points on save.</p>
          <table class="wclp-tiers-tbl widefat" id="wclp-tiers-tbl">
            <thead>
              <tr>
                <th>Label</th>
                <th>Points Required</th>
                <th>Discount Type</th>
                <th>Discount Value</th>
                <th>Free Product</th>
                <th></th>
              </tr>
            </thead>
            <tbody id="wclp-tiers-body">
              <?php foreach ( $tiers as $t ) :
                $dtype = isset($t['discount_type']) ? $t['discount_type'] : 'percent';
              ?>
              <tr>
                <td><input type="text"   name="t_label[]" value="<?php echo esc_attr( $t['label'] );    ?>" class="regular-text" required></td>
                <td><input type="number" name="t_pts[]"   value="<?php echo esc_attr( $t['points'] );   ?>" min="1" class="small-text" required></td>
                <td>
                  <select name="t_dtype[]" class="wclp-dtype-select">
                    <option value="percent" <?php selected($dtype,'percent'); ?>>% Percent</option>
                    <option value="fixed"   <?php selected($dtype,'fixed');   ?>>$ Fixed Amount</option>
                  </select>
                </td>
                <td>
                  <div style="display:flex;align-items:center;gap:4px;">
                    <span class="wclp-disc-prefix"><?php echo $dtype==='fixed'?'$':''; ?></span>
                    <input type="number" name="t_disc[]" value="<?php echo esc_attr( $t['discount'] ); ?>"
                           min="<?php echo $dtype==='fixed'?'0.01':'1'; ?>"
                           step="<?php echo $dtype==='fixed'?'0.01':'1'; ?>"
                           max="<?php echo $dtype==='percent'?'100':''; ?>" class="small-text wclp-disc-val" required>
                    <span class="wclp-disc-suffix"><?php echo $dtype==='percent'?'%':''; ?></span>
                  </div>
                </td>
                <td>
                  <?php
                    $fp_enabled = isset($t['free_product']) && $t['free_product'] === '1';
                    $fp_pid     = $fp_enabled ? (int)($t['free_product_id'] ?? 0) : 0;
                    $fp_name    = '';
                    if ( $fp_pid ) {
                        $fp_product = wc_get_product( $fp_pid );
                        $fp_name = $fp_product ? $fp_product->get_name() : '';
                    }
                  ?>
                  <div class="wclp-fp-wrap" style="display:flex;flex-direction:column;gap:6px;min-width:220px;">
                    <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
                      <input type="checkbox" name="t_free_product[]" value="1"
                        <?php checked( $fp_enabled ); ?> class="wclp-fp-toggle">
                      Enable free product
                    </label>
                    <input type="hidden" name="t_free_pid[]" class="wclp-fp-pid" value="<?php echo esc_attr($fp_pid); ?>">
                    <div class="wclp-fp-search" style="<?php echo $fp_enabled ? '' : 'display:none;'; ?>">
                      <input type="text" class="wclp-fp-search-input regular-text"
                        placeholder="Search product..."
                        value="<?php echo esc_attr($fp_name); ?>"
                        autocomplete="off"
                        style="width:100%;margin-bottom:3px;">
                      <div class="wclp-fp-results" style="position:relative;"></div>
                      <?php if ( $fp_pid && $fp_name ) : ?>
                        <div class="wclp-fp-selected" style="font-size:12px;color:#059669;margin-top:2px;">
                          &#10003; <strong><?php echo esc_html($fp_name); ?></strong> (ID: <?php echo $fp_pid; ?>)
                        </div>
                      <?php endif; ?>
                      <div style="margin-top:6px;">
                        <label style="font-size:12px;color:#666;display:block;margin-bottom:3px;">Custom display name (optional)</label>
                        <input type="text" name="t_free_label[]" class="regular-text"
                          placeholder="e.g. Free Tumbler"
                          value="<?php echo esc_attr( isset($t['free_product_label']) ? $t['free_product_label'] : '' ); ?>"
                          style="width:100%;font-size:12px;">
                      </div>
                      <div style="margin-top:6px;">
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#444;cursor:pointer;">
                          <input type="checkbox" name="t_free_show_value[]" value="1"
                            <?php checked( ! empty($t['free_product_show_value']) && $t['free_product_show_value'] === '1' ); ?>>
                          Show product value on customer page
                        </label>
                      </div>
                      <div style="margin-top:6px;">
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#444;cursor:pointer;">
                          <input type="checkbox" name="t_free_allow_multiple[]" value="1"
                            <?php checked( ! empty($t['free_product_allow_multiple']) && $t['free_product_allow_multiple'] === '1' ); ?>>
                          Allow multiple redemptions
                        </label>
                        <span style="font-size:11px;color:#999;display:block;margin-top:2px;margin-left:20px;">Off = one-time only per customer. On = customer can redeem again after using their coupon.</span>
                      </div>
                    </div>
                  </div>
                </td>
                <td><button type="button" class="button wclp-rm-tier">Remove</button></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <button type="button" id="wclp-add-tier" class="button">+ Add Tier</button>
        </div>

        <!-- ── Custom Messages ── -->
        <div class="wclp-card">
          <h2>&#x1F4E3; Custom Messages</h2>
          <p class="description">Add banners for customers on their loyalty page and/or at checkout.</p>
          <div id="wclp-msgs-list">
            <?php foreach ( $msgs as $i => $msg ) : ?>
            <div class="wclp-msg-row">
              <div class="wclp-msg-row-inner">
                <input type="text" name="msg_text[]" value="<?php echo esc_attr( $msg['text'] ); ?>" class="regular-text" placeholder="e.g. Double Points Weekend!" style="flex:1;">
                <select name="msg_placement[]" style="min-width:130px;">
                  <option value="account"  <?php selected( isset($msg['placement']) ? $msg['placement'] : '', 'account'  ); ?>>Account Only</option>
                  <option value="checkout" <?php selected( isset($msg['placement']) ? $msg['placement'] : '', 'checkout' ); ?>>Checkout Only</option>
                  <option value="both"     <?php selected( isset($msg['placement']) ? $msg['placement'] : '', 'both'     ); ?>>Both</option>
                </select>
                <select name="msg_style[]" style="min-width:100px;">
                  <option value="info"  <?php selected( isset($msg['style']) ? $msg['style'] : '', 'info'  ); ?>>&#8505; Info</option>
                  <option value="promo" <?php selected( isset($msg['style']) ? $msg['style'] : '', 'promo' ); ?>>&#x1F525; Promo</option>
                </select>
                <label class="wclp-toggle" title="Active">
                  <input type="checkbox" name="msg_active[<?php echo $i; ?>]" value="1" <?php checked( ! empty( $msg['active'] ) ); ?>>
                  <span class="wclp-slider"></span>
                </label>
                <button type="button" class="button wclp-rm-msg">Remove</button>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <button type="button" id="wclp-add-msg" class="button" style="margin-top:10px;">+ Add Message</button>
        </div>

        <!-- ── Point Expiration ── -->
        <div class="wclp-card">
          <h2>&#x23F0; Point Expiration</h2>
          <table class="form-table">
            <tr>
              <th><label for="expiry_en">Enable Expiration</label></th>
              <td>
                <label class="wclp-toggle">
                  <input type="checkbox" id="expiry_en" name="expiry_enabled" value="1" <?php checked( $s['expiry_enabled'], '1' ); ?>>
                  <span class="wclp-slider"></span>
                </label>
                <p class="description">Points expire if no activity within the set window.</p>
              </td>
            </tr>
            <tr>
              <th><label for="expiry_months">Expiry Period</label></th>
              <td>
                <input type="number" id="expiry_months" name="expiry_months" value="<?php echo esc_attr( $s['expiry_months'] ); ?>" min="1" max="120" class="small-text"> months
                <p class="description">Clock resets each time a customer earns new points.</p>
              </td>
            </tr>
            <tr>
              <th>Warning Email</th>
              <td>
                <label class="wclp-toggle">
                  <input type="checkbox" name="expiry_warn_email" value="1" <?php checked( $s['expiry_warn_email'], '1' ); ?>>
                  <span class="wclp-slider"></span>
                </label>
                <span style="margin-left:8px;">Send warning</span>
                <input type="number" name="expiry_warn_days" value="<?php echo esc_attr( $s['expiry_warn_days'] ); ?>" min="1" max="90" class="small-text" style="width:55px;margin:0 4px;"> days before expiry
              </td>
            </tr>
          </table>
        </div>

        <!-- ── Birthday Discount ── -->
        <div class="wclp-card">
          <h2>&#x1F382; Birthday Discount</h2>
          <table class="form-table">
            <tr>
              <th>Enable</th>
              <td>
                <label class="wclp-toggle">
                  <input type="checkbox" name="bday_enabled" value="1" <?php checked( $s['bday_enabled'], '1' ); ?>>
                  <span class="wclp-slider"></span>
                </label>
              </td>
            </tr>
            <tr>
              <th><label for="bday_disc">Discount %</label></th>
              <td><input type="number" id="bday_disc" name="bday_discount" value="<?php echo esc_attr( $s['bday_discount'] ); ?>" min="1" max="100" class="small-text"> %</td>
            </tr>
            <tr>
              <th>Birthday Window</th>
              <td>
                <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                  <input type="radio" name="bday_window_mode" value="month" <?php checked( isset($s['bday_window_mode']) ? $s['bday_window_mode'] : 'month', 'month' ); ?>>
                  <span><strong>Entire birth month</strong> <em>(recommended)</em></span>
                </label>
                <label style="display:flex;align-items:center;gap:8px;">
                  <input type="radio" name="bday_window_mode" value="days" <?php checked( isset($s['bday_window_mode']) ? $s['bday_window_mode'] : 'month', 'days' ); ?>>
                  <span><strong>Fixed days:</strong>
                    <input type="number" name="bday_valid_days" value="<?php echo esc_attr( $s['bday_valid_days'] ); ?>" min="1" max="31" class="small-text" style="width:50px;"> days from birthday</span>
                </label>
              </td>
            </tr>
          </table>
        </div>

        <!-- ── Referral Program ── -->
        <div class="wclp-card">
          <h2>&#x1F91D; Referral Program</h2>
          <table class="form-table">
            <tr>
              <th>Enable</th>
              <td>
                <label class="wclp-toggle">
                  <input type="checkbox" name="referral_enabled" value="1" <?php checked( $s['referral_enabled'], '1' ); ?>>
                  <span class="wclp-slider"></span>
                </label>
              </td>
            </tr>
            <tr>
              <th><label for="ref_pts">Referrer Reward</label></th>
              <td>
                <input type="number" id="ref_pts" name="referral_points" value="<?php echo esc_attr( $s['referral_points'] ); ?>" min="1" class="small-text"> points
                <p class="description">Points awarded to the referring customer when their friend's first order completes.</p>
              </td>
            </tr>
            <tr>
              <th><label for="ref_disc">Referee Discount</label></th>
              <td>
                <input type="number" id="ref_disc" name="referral_discount" value="<?php echo esc_attr( $s['referral_discount'] ); ?>" min="1" max="100" class="small-text"> %
                <p class="description">One-time % off coupon given to the referred friend on signup.</p>
              </td>
            </tr>
          </table>
        </div>

        <!-- ── Exclusion List ── -->
        <div class="wclp-card">
          <h2>&#x1F6AB; Exclusion List</h2>
          <p class="description">Customers on this list will not earn or redeem points. You can also exclude per-user from the <a href="<?php echo esc_url( admin_url('admin.php?page=wclp-members') ); ?>">All Members</a> page.</p>
          <textarea name="excluded_emails" rows="5" class="large-text" placeholder="One email per line or comma-separated&#10;e.g. joe@example.com"
            style="font-family:monospace;font-size:13px;"><?php echo esc_textarea( isset($s['excluded_emails']) ? $s['excluded_emails'] : '' ); ?></textarea>
        </div>

        <!-- ── Coupon Prefixes ── -->
        <div class="wclp-card">
          <h2>&#x1F3F7; Coupon Code Prefixes</h2>
          <p class="description">Customize the prefix used when generating coupon codes. Uppercase letters and numbers only. A dash is added automatically after the prefix.</p>
          <table class="form-table" style="max-width:500px;">
            <tr>
              <th style="width:160px;">Loyalty Coupons</th>
              <td>
                <input type="text" name="prefix_loyalty" value="<?php echo esc_attr( $s['prefix_loyalty'] ?? 'LOYALTY' ); ?>"
                  class="regular-text" placeholder="LOYALTY" maxlength="20"
                  style="text-transform:uppercase;letter-spacing:.05em;font-family:monospace;">
                <p class="description" style="margin-top:4px;">e.g. <code><?php echo esc_html( $s['prefix_loyalty'] ?? 'LOYALTY' ); ?>-A1B2C3D4E5</code></p>
              </td>
            </tr>
            <tr>
              <th>Birthday Coupons</th>
              <td>
                <input type="text" name="prefix_birthday" value="<?php echo esc_attr( $s['prefix_birthday'] ?? 'BDAY' ); ?>"
                  class="regular-text" placeholder="BDAY" maxlength="20"
                  style="text-transform:uppercase;letter-spacing:.05em;font-family:monospace;">
                <p class="description" style="margin-top:4px;">e.g. <code><?php echo esc_html( $s['prefix_birthday'] ?? 'BDAY' ); ?>-A1B2C3D4E5</code></p>
              </td>
            </tr>
            <tr>
              <th>Referral Coupons</th>
              <td>
                <input type="text" name="prefix_referral" value="<?php echo esc_attr( $s['prefix_referral'] ?? 'REF' ); ?>"
                  class="regular-text" placeholder="REF" maxlength="20"
                  style="text-transform:uppercase;letter-spacing:.05em;font-family:monospace;">
                <p class="description" style="margin-top:4px;">e.g. <code><?php echo esc_html( $s['prefix_referral'] ?? 'REF' ); ?>-A1B2C3D4E5</code></p>
              </td>
            </tr>
          </table>
        </div>

        <!-- ── UI Customization ── -->
        <div class="wclp-card">
          <h2>&#x1F3A8; Customer UI Customization</h2>
          <p class="description">Customize the appearance of the loyalty program on the customer account page and checkout.</p>

          <h3 style="margin:20px 0 10px;font-size:14px;font-weight:700;color:#23282d;">Colors</h3>
          <table class="form-table" style="max-width:640px;">
            <?php
            $color_fields = array(
              'ui_primary'   => array( 'label' => 'Primary / Accent Color',     'desc' => 'Buttons, badges, highlights, active borders' ),
              'ui_primary2'  => array( 'label' => 'Primary Hover Color',         'desc' => 'Button hover and darker accent shade' ),
              'ui_hero_from' => array( 'label' => 'Hero Gradient — Start',       'desc' => 'Left color of the points balance hero banner' ),
              'ui_hero_to'   => array( 'label' => 'Hero Gradient — End',         'desc' => 'Right color of the points balance hero banner' ),
              'ui_bg'        => array( 'label' => 'Background Tint',             'desc' => 'Card backgrounds, coupon code background' ),
              'ui_border'    => array( 'label' => 'Border Color',                'desc' => 'Card borders, input borders' ),
              'ui_text'      => array( 'label' => 'Body Text Color',             'desc' => 'Primary text color' ),
              'ui_muted'     => array( 'label' => 'Muted / Secondary Text',      'desc' => 'Descriptions, secondary labels' ),
            );
            $color_defaults = array(
              'ui_primary'   => '#cc1d3c', 'ui_primary2'  => '#a8172f',
              'ui_hero_from' => '#cc1d3c', 'ui_hero_to'   => '#e8556e',
              'ui_bg'        => '#FFF5F7', 'ui_border'    => '#F5C0CB',
              'ui_text'      => '#1A0008', 'ui_muted'     => '#7A4A52',
            );
            foreach ( $color_fields as $key => $meta ) :
              $val = isset($s[$key]) ? $s[$key] : $color_defaults[$key];
            ?>
            <tr>
              <th style="width:220px;padding:8px 10px 8px 0;"><?php echo esc_html($meta['label']); ?></th>
              <td style="padding:6px 0;">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                  <input type="color" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($val); ?>"
                    id="wclp-color-<?php echo esc_attr($key); ?>"
                    style="width:44px;height:36px;padding:2px;border:1px solid #ccc;border-radius:6px;cursor:pointer;"
                    oninput="document.getElementById('wclp-hex-<?php echo esc_attr($key); ?>').value=this.value">
                  <input type="text" id="wclp-hex-<?php echo esc_attr($key); ?>"
                    value="<?php echo esc_attr($val); ?>" maxlength="7" placeholder="#rrggbb"
                    style="width:88px;font-family:monospace;font-size:13px;padding:6px 8px;border:1px solid #ccc;border-radius:4px;text-transform:uppercase;"
                    oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value)){document.getElementById('wclp-color-<?php echo esc_attr($key); ?>').value=this.value;document.getElementsByName('<?php echo esc_attr($key); ?>')[0].value=this.value;}">
                  <div style="width:36px;height:36px;border-radius:6px;border:1px solid #ccc;background:<?php echo esc_attr($val); ?>;flex-shrink:0;"
                    id="wclp-preview-<?php echo esc_attr($key); ?>"></div>
                  <span style="font-size:12px;color:#666;"><?php echo esc_html($meta['desc']); ?></span>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </table>

          <h3 style="margin:24px 0 10px;font-size:14px;font-weight:700;color:#23282d;">Typography &amp; Layout</h3>
          <table class="form-table" style="max-width:640px;">
            <tr>
              <th style="width:220px;padding:8px 10px 8px 0;">Base Font Size</th>
              <td style="padding:8px 0;">
                <div style="display:flex;align-items:center;gap:12px;">
                  <input type="range" name="ui_font_size" min="11" max="20" step="1"
                    value="<?php echo esc_attr( $s['ui_font_size'] ?? 14 ); ?>"
                    style="width:160px;"
                    oninput="document.getElementById('wclp-fs-val').textContent=this.value+'px'">
                  <span id="wclp-fs-val" style="font-size:13px;font-weight:600;min-width:36px;"><?php echo esc_html( ($s['ui_font_size'] ?? 14) . 'px' ); ?></span>
                </div>
                <p class="description" style="margin-top:4px;">Controls the base text size for customer-facing elements (11–20px)</p>
              </td>
            </tr>
            <tr>
              <th style="padding:8px 10px 8px 0;">Card Border Radius</th>
              <td style="padding:8px 0;">
                <div style="display:flex;align-items:center;gap:12px;">
                  <input type="range" name="ui_border_radius" min="0" max="30" step="1"
                    value="<?php echo esc_attr( $s['ui_border_radius'] ?? 14 ); ?>"
                    style="width:160px;"
                    oninput="document.getElementById('wclp-br-val').textContent=this.value+'px'">
                  <span id="wclp-br-val" style="font-size:13px;font-weight:600;min-width:36px;"><?php echo esc_html( ($s['ui_border_radius'] ?? 14) . 'px' ); ?></span>
                </div>
                <p class="description" style="margin-top:4px;">Controls card corner rounding (0 = sharp, 30 = very round)</p>
              </td>
            </tr>
            <tr>
              <th style="padding:8px 10px 8px 0;">Card Drop Shadow</th>
              <td style="padding:8px 0;">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                  <input type="checkbox" name="ui_card_shadow" value="1" <?php checked( ($s['ui_card_shadow'] ?? '1') === '1' ); ?>>
                  Enable subtle shadows on cards and hero
                </label>
              </td>
            </tr>
          </table>

          <!-- Live preview swatch -->
          <div style="margin-top:20px;padding:16px 20px;background:#f9f9f9;border:1px solid #e0e0e0;border-radius:8px;">
            <p style="margin:0 0 8px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#666;">Preview</p>
            <div id="wclp-ui-preview" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
              <div id="wclp-prev-hero" style="background:linear-gradient(135deg,<?php echo esc_attr($s['ui_hero_from']??'#cc1d3c'); ?>,<?php echo esc_attr($s['ui_hero_to']??'#e8556e'); ?>);padding:10px 18px;border-radius:<?php echo esc_attr($s['ui_border_radius']??14); ?>px;color:#fff;font-weight:700;font-size:13px;">🏆 1,250 pts</div>
              <div id="wclp-prev-card" style="background:<?php echo esc_attr($s['ui_bg']??'#FFF5F7'); ?>;border:2px solid <?php echo esc_attr($s['ui_primary']??'#cc1d3c'); ?>;border-radius:<?php echo esc_attr($s['ui_border_radius']??14); ?>px;padding:10px 16px;font-size:13px;color:<?php echo esc_attr($s['ui_text']??'#1A0008'); ?>;">🥇 Gold Tier</div>
              <button id="wclp-prev-btn" style="background:<?php echo esc_attr($s['ui_primary']??'#cc1d3c'); ?>;color:#fff;border:none;border-radius:999px;padding:8px 18px;font-size:13px;font-weight:600;cursor:default;">Redeem Reward</button>
              <span id="wclp-prev-badge" style="background:<?php echo esc_attr($s['ui_primary']??'#cc1d3c'); ?>;color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:999px;">10% OFF</span>
            </div>
          </div>
        </div>

        <p><button type="submit" name="wclp_save" class="button button-primary button-large">Save Settings</button></p>
      </form>

      <!-- ── Email Templates (each is its own form, no longer overwrites other settings) ── -->
      <hr style="margin:32px 0;">
      <h2 style="font-size:18px;font-weight:700;color:#cc1d3c;margin-bottom:8px;">&#x2709; Email Templates</h2>
      <p class="description" style="margin-bottom:20px;">
        Customize HTML email templates. Saving a template only updates that template — all other settings are preserved.<br>
        Available placeholders: <code>{{name}}</code>, <code>{{points}}</code>, <code>{{expiry_date}}</code>, <code>{{discount}}</code>, <code>{{account_url}}</code>, <code>{{referred_name}}</code>, <code>{{balance}}</code>, <code>{{window}}</code>
      </p>

      <?php
      $tpls = array(
          'expiry'   => array( 'label' => '&#x23F0; Points Expiring',   'vars' => '{{name}}, {{points}}, {{expiry_date}}, {{account_url}}' ),
          'birthday' => array( 'label' => '&#x1F382; Birthday Discount', 'vars' => '{{name}}, {{discount}}, {{window}}, {{account_url}}' ),
          'referral' => array( 'label' => '&#x1F91D; Referral Reward',   'vars' => '{{name}}, {{referred_name}}, {{points}}, {{balance}}, {{account_url}}' ),
      );
      foreach ( $tpls as $key => $meta ) :
        $current_tpl = ! empty( $s[ 'email_tpl_' . $key ] ) ? $s[ 'email_tpl_' . $key ] : $defs[ $key ];
      ?>
      <div class="wclp-card wclp-email-card">
        <h2><?php echo $meta['label']; ?></h2>
        <p class="description" style="margin-bottom:8px;">Available variables: <code><?php echo esc_html( $meta['vars'] ); ?></code></p>

        <!-- Template save form — only submits this one template key -->
        <form method="POST">
          <?php wp_nonce_field( 'wclp_settings_save' ); ?>
          <input type="hidden" name="wclp_save" value="1">
          <textarea name="email_tpl_<?php echo esc_attr($key); ?>" rows="12" class="large-text wclp-code-editor"
            style="font-family:monospace;font-size:12px;line-height:1.5;"><?php echo esc_textarea( $current_tpl ); ?></textarea>
          <div style="display:flex;gap:10px;margin-top:8px;flex-wrap:wrap;align-items:center;">
            <button type="submit" name="wclp_save" class="button button-primary">Save Template</button>
          </div>
        </form>

        <!-- Test email — separate nonce -->
        <form method="POST" style="display:flex;gap:8px;align-items:center;margin-top:10px;flex-wrap:wrap;">
          <?php wp_nonce_field( 'wclp_test_email' ); ?>
          <input type="hidden" name="test_email_tpl" value="<?php echo esc_attr($key); ?>">
          <input type="email" name="test_email_addr" placeholder="Send test to: email@example.com" class="regular-text" required style="min-width:220px;">
          <button type="submit" name="wclp_test_email" class="button">&#9993; Send Test Email</button>
        </form>
      </div>
      <?php endforeach; ?>

    </div>

    <script>
    jQuery(function($){
      // Toggle label
      $('#wclp_en').on('change', function(){
        $(this).closest('td').find('.wclp-toggle-lbl').text(this.checked ? 'Enabled' : 'Disabled');
      });

      // Add tier row
      $(document).on('click','#wclp-add-tier', function(){
        var row = '<tr>' +
          '<td><input type="text" name="t_label[]" class="regular-text" placeholder="e.g. Diamond" required></td>' +
          '<td><input type="number" name="t_pts[]" class="small-text" placeholder="500" min="1" required></td>' +
          '<td><select name="t_dtype[]" class="wclp-dtype-select"><option value="percent">% Percent</option><option value="fixed">$ Fixed Amount</option></select></td>' +
          '<td><div style="display:flex;align-items:center;gap:4px;"><span class="wclp-disc-prefix"></span><input type="number" name="t_disc[]" class="small-text wclp-disc-val" placeholder="10" min="1" step="1" required><span class="wclp-disc-suffix">%</span></div></td>' +
          '<td>' +
            '<div class="wclp-fp-wrap" style="display:flex;flex-direction:column;gap:6px;min-width:220px;">' +
              '<label style="display:flex;align-items:center;gap:6px;font-size:13px;">' +
                '<input type="checkbox" name="t_free_product[]" value="1" class="wclp-fp-toggle"> Enable free product' +
              '</label>' +
              '<input type="hidden" name="t_free_pid[]" class="wclp-fp-pid" value="">' +
              '<div class="wclp-fp-search" style="display:none;">' +
                '<input type="text" class="wclp-fp-search-input regular-text" placeholder="Search product..." autocomplete="off" style="width:100%;margin-bottom:3px;">' +
                '<div class="wclp-fp-results" style="position:relative;"></div>' +
                '<div style="margin-top:6px;"><label style="font-size:12px;color:#666;display:block;margin-bottom:3px;">Custom display name (optional)</label><input type="text" name="t_free_label[]" class="regular-text" placeholder="e.g. Free Tumbler" style="width:100%;font-size:12px;"></div>' +
                '<div style="margin-top:6px;"><label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#444;cursor:pointer;"><input type="checkbox" name="t_free_show_value[]" value="1"> Show product value on customer page</label></div>' +
                '<div style="margin-top:6px;"><label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#444;cursor:pointer;"><input type="checkbox" name="t_free_allow_multiple[]" value="1"> Allow multiple redemptions</label><span style="font-size:11px;color:#999;display:block;margin-top:2px;margin-left:20px;">Off = one-time only per customer. On = customer can redeem again after using their coupon.</span></div>' +
              '</div>' +
            '</div>' +
          '</td>' +
          '<td><button type="button" class="button wclp-rm-tier">Remove</button></td>' +
          '</tr>';
        $('#wclp-tiers-body').append(row);
        $('#wclp-tiers-body tr:last-child input[type="text"]').focus();
      });

      // Remove tier
      $(document).on('click','.wclp-rm-tier', function(){
        if($('#wclp-tiers-body tr').length <= 1){ alert('You need at least one tier.'); return; }
        $(this).closest('tr').remove();
      });

      // Discount type toggle — update prefix/suffix/step/max when type changes
      $(document).on('change','.wclp-dtype-select', function(){
        var $row    = $(this).closest('tr');
        var isFixed = $(this).val() === 'fixed';
        $row.find('.wclp-disc-prefix').text(isFixed ? '$' : '');
        $row.find('.wclp-disc-suffix').text(isFixed ? '' : '%');
        var $inp = $row.find('.wclp-disc-val');
        $inp.attr('step', isFixed ? '0.01' : '1');
        $inp.attr('min',  isFixed ? '0.01' : '1');
        if(isFixed){ $inp.removeAttr('max'); } else { $inp.attr('max','100'); }
      });

      // Add message row
      var msgIdx = <?php echo count($msgs); ?>;
      $(document).on('click','#wclp-add-msg', function(){
        var html = '<div class="wclp-msg-row"><div class="wclp-msg-row-inner">' +
          '<input type="text" name="msg_text[]" class="regular-text" placeholder="e.g. Double Points Weekend!" style="flex:1;">' +
          '<select name="msg_placement[]" style="min-width:130px;"><option value="account">Account Only</option><option value="checkout">Checkout Only</option><option value="both">Both</option></select>' +
          '<select name="msg_style[]" style="min-width:100px;"><option value="info">&#8505; Info</option><option value="promo">&#x1F525; Promo</option></select>' +
          '<label class="wclp-toggle" title="Active"><input type="checkbox" name="msg_active['+msgIdx+']" value="1" checked><span class="wclp-slider"></span></label>' +
          '<button type="button" class="button wclp-rm-msg">Remove</button>' +
          '</div></div>';
        $('#wclp-msgs-list').append(html);
        msgIdx++;
      });

      $(document).on('click','.wclp-rm-msg', function(){
        $(this).closest('.wclp-msg-row').remove();
      });

      // ── Free product toggle ──────────────────────────────────
      $(document).on('change', '.wclp-fp-toggle', function(){
        var $wrap = $(this).closest('.wclp-fp-wrap');
        if ( this.checked ) {
          $wrap.find('.wclp-fp-search').show();
        } else {
          $wrap.find('.wclp-fp-search').hide();
          $wrap.find('.wclp-fp-pid').val('');
          $wrap.find('.wclp-fp-search-input').val('');
          $wrap.find('.wclp-fp-results').empty();
          $wrap.find('.wclp-fp-selected').remove();
        }
      });

      // ── Product search AJAX ──────────────────────────────────
      var fpTimer = null;
      $(document).on('input', '.wclp-fp-search-input', function(){
        var $input   = $(this);
        var $wrap    = $input.closest('.wclp-fp-wrap');
        var $results = $wrap.find('.wclp-fp-results');
        clearTimeout(fpTimer);
        var q = $.trim($input.val());
        if ( q.length < 2 ) { $results.empty(); return; }
        fpTimer = setTimeout(function(){
          $.post(ajaxurl, { action: 'wclp_search_products', nonce: '<?php echo esc_js( wp_create_nonce('wclp_admin_nonce') ); ?>', q: q }, function(r){
            $results.empty();
            if ( ! r.success || ! r.data.length ) {
              $results.html('<div style="background:#fff;border:1px solid #ddd;padding:6px 10px;font-size:12px;color:#999;">No products found</div>');
              return;
            }
            var $list = $('<div style="background:#fff;border:1px solid #ccc;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,.1);max-height:180px;overflow-y:auto;"></div>');
            $.each(r.data, function(i, p){
              var $item = $('<div style="padding:7px 12px;cursor:pointer;font-size:13px;border-bottom:1px solid #f0f0f0;" data-id="'+p.id+'" data-name="'+$('<span>').text(p.name).html()+'">'+$('<span>').text(p.name + ' (#'+p.id+')').html()+'</div>');
              $item.on('mouseenter', function(){ $(this).css('background','#f0f0f0'); });
              $item.on('mouseleave', function(){ $(this).css('background',''); });
              $item.on('click', function(){
                var id   = $(this).data('id');
                var name = $(this).data('name');
                $wrap.find('.wclp-fp-pid').val(id);
                $input.val(name);
                $results.empty();
                $wrap.find('.wclp-fp-selected').remove();
                $wrap.find('.wclp-fp-search').append('<div class="wclp-fp-selected" style="font-size:12px;color:#059669;margin-top:2px;">&#10003; <strong>'+$('<span>').text(name).html()+'</strong> (ID: '+id+')</div>');
              });
              $list.append($item);
            });
            $results.append($list);
          });
        }, 300);
      });

      // Close results when clicking outside
      $(document).on('click', function(e){
        if ( ! $(e.target).closest('.wclp-fp-wrap').length ) {
          $('.wclp-fp-results').empty();
        }
      });

      // ── Live UI preview update ───────────────────────────────
      function wclpUpdatePreview() {
        var p   = $('input[name="ui_primary"]').val()   || '#cc1d3c';
        var bg  = $('input[name="ui_bg"]').val()        || '#FFF5F7';
        var tx  = $('input[name="ui_text"]').val()      || '#1A0008';
        var hf  = $('input[name="ui_hero_from"]').val() || '#cc1d3c';
        var ht  = $('input[name="ui_hero_to"]').val()   || '#e8556e';
        var br  = $('input[name="ui_border_radius"]').val() || '14';
        $('#wclp-prev-hero').css({ background: 'linear-gradient(135deg,'+hf+','+ht+')', borderRadius: br+'px' });
        $('#wclp-prev-card').css({ background: bg, borderColor: p, color: tx, borderRadius: br+'px' });
        $('#wclp-prev-btn, #wclp-prev-badge').css({ background: p });
        $('input[type="color"]').each(function(){
          $('#wclp-preview-'+$(this).attr('name')).css('background', $(this).val());
        });
      }
      $(document).on('input change', 'input[type="color"], input[name="ui_border_radius"]', wclpUpdatePreview);
      $('input[id^="wclp-hex-"]').on('input', function(){
        var key = this.id.replace('wclp-hex-','');
        if (/^#[0-9a-fA-F]{6}$/.test(this.value)) {
          $('#wclp-color-'+key).val(this.value);
          $('input[name="'+key+'"]').val(this.value);
          $('#wclp-preview-'+key).css('background', this.value);
          wclpUpdatePreview();
        }
      });
      $(document).on('input', 'input[name^="prefix_"]', function(){
        this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g,'');
        $(this).closest('td').find('.description code').text(this.value + '-A1B2C3D4E5');
      });

    });
    </script>
    <?php
}
