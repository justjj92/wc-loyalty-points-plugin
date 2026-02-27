<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function wclp_account_menu_items( $items ) {
    if ( ! wclp_is_enabled() ) { return $items; }
    $out = array();
    foreach ( $items as $k => $v ) {
        $out[ $k ] = $v;
        if ( $k === 'orders' ) { $out['loyalty-points'] = '&#x1F3C6; Loyalty Points'; }
    }
    return $out;
}

function wclp_account_page() {
    if ( ! wclp_is_enabled() ) { echo '<p>The loyalty program is currently unavailable.</p>'; return; }

    $user_id  = get_current_user_id();

    if ( wclp_user_excluded( $user_id ) ) {
        echo '<div class="wclp-excluded-msg"><p>Your account has a special pricing arrangement. The loyalty points program is not available for your account.</p></div>';
        return;
    }

    $points   = wclp_get_points( $user_id );
    $s        = wclp_settings();
    $tiers    = is_array( $s['tiers'] ) ? $s['tiers'] : array();
    $redeemed = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
    $redeemed = is_array( $redeemed ) ? $redeemed : array();
    $ref_code = wclp_get_referral_code( $user_id );
    $refs     = get_user_meta( $user_id, '_wclp_referrals', true );
    $refs     = is_array( $refs ) ? $refs : array();

    // Expiry info
    $expiry_info = '';
    if ( ! empty( $s['expiry_enabled'] ) && $s['expiry_enabled'] === '1' && $points > 0 ) {
        $last_earn = get_user_meta( $user_id, '_wclp_last_earn', true );
        if ( $last_earn ) {
            $months      = max( 1, (int) $s['expiry_months'] );
            $exp_date    = date( 'Y-m-d', strtotime( $last_earn . ' +' . $months . ' months' ) );
            $days_left   = (int) ceil( ( strtotime( $exp_date ) - time() ) / DAY_IN_SECONDS );
            $exp_display = date( 'F j, Y', strtotime( $exp_date ) );
            if ( $days_left <= 30 ) {
                $expiry_info = '<span class="wclp-expiry-urgent">&#x26A0; ' . number_format( $points ) . ' points expire in ' . $days_left . ' day' . ( $days_left != 1 ? 's' : '' ) . ' (' . esc_html( $exp_display ) . ')</span>';
            } else {
                $expiry_info = '<span class="wclp-expiry-notice">&#x23F0; ' . number_format( $points ) . ' points expire ' . esc_html( $exp_display ) . '</span>';
            }
        }
    }

    // Custom messages
    $messages    = is_array( $s['custom_messages'] ) ? $s['custom_messages'] : array();
    $show_msgs   = array_filter( $messages, function( $m ) {
        $p = isset( $m['placement'] ) ? $m['placement'] : '';
        return ! empty( $m['active'] ) && ( $p === 'account' || $p === 'both' );
    } );

    // Birthday
    $bday          = get_user_meta( $user_id, '_wclp_birthday', true );
    $bday_active   = wclp_birthday_active( $user_id );
    $bday_claimed  = wclp_birthday_claimed_this_year( $user_id );
    $bday_enabled  = ! empty( $s['bday_enabled'] ) && $s['bday_enabled'] === '1';
    $bday_discount = (int) $s['bday_discount'];
    $bday_days     = (int) $s['bday_valid_days'];
    $bday_mode     = isset( $s['bday_window_mode'] ) ? $s['bday_window_mode'] : 'month';

    // Backfill expiry from WC coupon post meta if missing
    foreach ( $redeemed as $i => $c ) {
        if ( empty( $c['expiry'] ) && ! empty( $c['code'] ) && class_exists( 'WC_Coupon' ) ) {
            try {
                $wc_coupon = new WC_Coupon( $c['code'] );
                if ( $wc_coupon->get_id() ) {
                    $exp_raw = get_post_meta( $wc_coupon->get_id(), 'expiry_date', true );
                    if ( ! $exp_raw ) { $exp_raw = get_post_meta( $wc_coupon->get_id(), '_wclp_expiry', true ); }
                    if ( $exp_raw ) {
                        $redeemed[ $i ]['expiry'] = $exp_raw;
                    }
                }
            } catch ( Exception $e ) {}
        }
    }
    // Persist backfilled expiry dates back to user meta
    update_user_meta( $user_id, '_wclp_redeemed_coupons', $redeemed );

    // Active (unused, non-expired) coupons
    $active_coupons = array_filter( $redeemed, function( $c ) {
        if ( ! empty( $c['used'] ) ) { return false; }
        if ( ! empty( $c['expiry'] ) && $c['expiry'] < date('Y-m-d') ) { return false; }
        return true;
    } );
    $used_coupons = array_filter( $redeemed, function( $c ) {
        return ! empty( $c['used'] );
    } );

    ob_start();
    ?>
    <div class="wclp-wrap">

      <?php foreach ( $show_msgs as $msg ) : ?>
      <div class="wclp-custom-msg wclp-msg-<?php echo esc_attr( isset($msg['style']) ? $msg['style'] : 'info' ); ?>">
        <span class="wclp-custom-msg-icon">
          <?php echo isset($msg['style']) && $msg['style'] === 'promo' ? '&#x1F525;' : '&#x2139;&#xFE0F;'; ?>
        </span>
        <span><?php echo wp_kses_post( $msg['text'] ); ?></span>
      </div>
      <?php endforeach; ?>

      <!-- Balance Hero -->
      <div class="wclp-hero">
        <div class="wclp-hero-icon">&#x1F3C6;</div>
        <div class="wclp-hero-info">
          <span class="wclp-hero-label">Your Points Balance</span>
          <span class="wclp-hero-value" id="wclp-balance"><?php echo number_format( $points ); ?></span>
          <span class="wclp-hero-sub">Earn <?php echo esc_html( $s['points_rate'] ); ?> point<?php echo $s['points_rate'] != 1 ? 's' : ''; ?> for every $1 spent</span>
          <?php if ( $expiry_info ) : ?>
            <?php echo $expiry_info; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Birthday Banner -->
      <?php if ( $bday_enabled ) : ?>
      <div class="wclp-bday-section">
        <?php if ( $bday_active && ! $bday_claimed ) : ?>
          <div class="wclp-bday-banner wclp-bday-active">
            <span class="wclp-bday-emoji">&#x1F382;</span>
            <div class="wclp-bday-text">
              <strong>Happy Birthday!</strong>
              <?php
                if ( $bday_mode === 'month' ) {
                    $window_desc = 'valid through ' . date( 'F j', strtotime( date('Y-m-t') ) );
                } else {
                    $window_desc = 'valid for ' . esc_html( $bday_days ) . ' days';
                }
                echo '<span>You have a ' . esc_html( $bday_discount ) . '% birthday discount &mdash; ' . esc_html( $window_desc ) . '!</span>';
              ?>
            </div>
            <button class="wclp-btn wclp-btn-bday" id="wclp-claim-bday">&#x1F381; Claim Birthday Discount</button>
          </div>
        <?php elseif ( $bday_active && $bday_claimed ) : ?>
          <div class="wclp-bday-banner wclp-bday-claimed">
            <span class="wclp-bday-emoji">&#x1F382;</span>
            <span>Birthday discount already claimed this year &mdash; enjoy!</span>
          </div>
        <?php elseif ( $bday ) : ?>
          <div class="wclp-bday-banner wclp-bday-upcoming">
            <span class="wclp-bday-emoji">&#x1F382;</span>
            <?php
              $birth_month_name = date( 'F', strtotime( $bday ) );
              if ( $bday_mode === 'month' ) {
                  echo '<span>Your ' . esc_html( $bday_discount ) . '% birthday discount will be active all of <strong>' . esc_html( $birth_month_name ) . '</strong>.</span>';
              } else {
                  echo '<span>Your ' . esc_html( $bday_discount ) . '% birthday discount will be available on your birthday.</span>';
              }
            ?>
          </div>
        <?php else : ?>
          <div class="wclp-bday-banner wclp-bday-setup">
            <span class="wclp-bday-emoji">&#x1F382;</span>
            <div class="wclp-bday-text">
              <strong>Birthday Discount</strong>
              <span>Add your birthday to receive <?php echo esc_html( $bday_discount ); ?>% off during your birthday <?php echo $bday_mode === 'month' ? 'month' : 'week'; ?>!</span>
            </div>
            <form class="wclp-bday-form" id="wclp-bday-form">
              <input type="date" id="wclp-bday-input" name="birthday" max="<?php echo date('Y-m-d'); ?>" aria-label="Your birthday">
              <button type="submit" class="wclp-btn wclp-btn-bday-save">Save Birthday</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Reward Tiers -->
      <div class="wclp-section">
        <h2 class="wclp-h2">Reward Tiers</h2>
        <p class="wclp-desc">Tiers unlock as you earn points. Redeem to generate a unique coupon code.</p>
        <div class="wclp-grid">
          <?php foreach ( $tiers as $idx => $tier ) :
            $req      = (int) $tier['points'];
            $unlocked = $points >= $req;
            $fill     = $req > 0 ? min( 100, (int) round( $points / $req * 100 ) ) : 0;

            // Check one-time free product already redeemed
            $fp_already_claimed = false;
            $is_free_tier = ! empty($tier['free_product']) && $tier['free_product'] === '1' && ! empty($tier['free_product_id']);
            $allow_multiple = ! empty($tier['free_product_allow_multiple']) && $tier['free_product_allow_multiple'] === '1';
            if ( $is_free_tier && ! $allow_multiple ) {
                foreach ( $redeemed as $ec ) {
                    if ( ! empty($ec['free_product_id']) && (int)$ec['free_product_id'] === (int)$tier['free_product_id'] ) {
                        $fp_already_claimed = true;
                        break;
                    }
                }
            }
          ?>
          <div class="wclp-card <?php echo ( $unlocked && ! $fp_already_claimed ) ? 'wclp-card--on' : 'wclp-card--off'; ?>">
            <?php
              $dtype      = isset($tier['discount_type']) ? $tier['discount_type'] : 'percent';
              $is_free_p  = ! empty($tier['free_product']) && $tier['free_product'] === '1' && ! empty($tier['free_product_id']);
              $fp_product = $is_free_p ? wc_get_product( (int)$tier['free_product_id'] ) : null;
              $fp_display = $is_free_p ? ( ! empty($tier['free_product_label']) ? $tier['free_product_label'] : ( $fp_product ? $fp_product->get_name() : '' ) ) : '';
            ?>
            <?php if ( $is_free_p && $fp_product ) : ?>
              <div class="wclp-card-product-img">
                <?php $img_id = $fp_product->get_image_id(); ?>
                <?php if ( $img_id ) : ?>
                  <?php echo wp_get_attachment_image( $img_id, 'thumbnail', false, array( 'class' => 'wclp-product-thumb', 'alt' => esc_attr($fp_display) ) ); ?>
                <?php else : ?>
                  <div class="wclp-product-thumb-placeholder">🎁</div>
                <?php endif; ?>
              </div>
            <?php else : ?>
              <div class="wclp-card-icon"><?php echo wclp_tier_icon( $tier['label'] ); ?></div>
            <?php endif; ?>
            <div class="wclp-card-name"><?php echo esc_html( $tier['label'] ); ?></div>
            <div class="wclp-card-pct">
              <?php if ($is_free_p && $fp_product): ?>
                <span class="wclp-free-badge">🎁 FREE</span>
                <?php if ($fp_display): ?><div class="wclp-free-product-name"><?php echo esc_html($fp_display); ?></div><?php endif; ?>
                <?php
                  $show_val = ! empty($tier['free_product_show_value']) && $tier['free_product_show_value'] === '1';
                  if ( $show_val ) :
                    $fp_price = $fp_product->get_price();
                ?>
                  <div class="wclp-free-product-value">Value: <?php echo wp_kses_post( wc_price( $fp_price ) ); ?></div>
                <?php endif; ?>
              <?php elseif ($dtype === 'fixed'): ?>
                $<?php echo esc_html( number_format($tier['discount'], 2) ); ?> OFF
              <?php else: ?>
                <?php echo esc_html( $tier['discount'] ); ?>% OFF
              <?php endif; ?>
            </div>
            <div class="wclp-card-status">
              <?php if ( $unlocked ) : ?>
                <span class="wclp-badge-on">&#10003; Unlocked</span>
              <?php else : ?>
                <span class="wclp-badge-off"><?php echo number_format( $req - $points ); ?> pts needed</span>
              <?php endif; ?>
            </div>
            <div class="wclp-bar" role="progressbar" aria-valuenow="<?php echo $fill; ?>" aria-valuemin="0" aria-valuemax="100">
              <div class="wclp-bar-fill" style="width:<?php echo $fill; ?>%"></div>
            </div>
            <div class="wclp-bar-label"><?php echo number_format( min( $points, $req ) ); ?> / <?php echo number_format( $req ); ?> pts</div>
            <?php if ( $fp_already_claimed ) : ?>
              <button class="wclp-btn wclp-btn-claimed" disabled aria-disabled="true">&#10003; Already Claimed</button>
            <?php elseif ( $unlocked ) : ?>
              <button class="wclp-btn wclp-btn-redeem" data-idx="<?php echo (int) $idx; ?>">Redeem Reward</button>
            <?php else : ?>
              <button class="wclp-btn wclp-btn-locked" disabled aria-disabled="true">&#128274; Locked</button>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Active Coupons -->
      <?php if ( ! empty( $active_coupons ) ) : ?>
      <div class="wclp-section" id="wclp-coupons-section">
        <h2 class="wclp-h2">Active Coupon Codes</h2>
        <p class="wclp-desc">Copy a code and paste it at checkout. Coupons are single-use.</p>
        <div id="wclp-coupons-list">
          <?php foreach ( array_reverse( $active_coupons ) as $c ) :
            $is_bday   = isset( $c['type'] ) && $c['type'] === 'birthday';
            $expiry_ts = ! empty( $c['expiry'] ) ? strtotime( $c['expiry'] ) : null;
            $days_rem  = $expiry_ts ? (int) ceil( ( $expiry_ts - time() ) / DAY_IN_SECONDS ) : null;
          ?>
          <div class="wclp-coupon <?php echo $is_bday ? 'wclp-coupon--bday' : ''; ?>">
            <div class="wclp-coupon-meta">
              <?php if ( $is_bday ) : ?>
                <span class="wclp-coupon-tier">&#x1F382; Birthday Reward</span>
              <?php else : ?>
                <span class="wclp-coupon-tier"><?php echo esc_html( $c['tier'] ); ?></span>
              <?php endif; ?>
              <?php if ( ! empty($c['free_product_name']) ): ?>
                <span class="wclp-coupon-disc wclp-coupon-disc--free">&#x1F381; FREE: <?php echo esc_html( ! empty($c['free_product_label']) ? $c['free_product_label'] : $c['free_product_name'] ); ?></span>
              <?php elseif ( ! empty($c['discount']) ): ?>
                <span class="wclp-coupon-disc"><?php echo esc_html( $c['discount'] ); ?><?php echo ( isset($c['discount_type']) && $c['discount_type'] === 'fixed' ) ? ' OFF' : '% OFF'; ?></span>
              <?php endif; ?>
              <?php if ( $expiry_ts ) : ?>
                <?php if ( $days_rem <= 0 ) : ?>
                  <span class="wclp-coupon-expiry wclp-expiry-urgent-badge">Expired</span>
                <?php elseif ( $days_rem <= 7 ) : ?>
                  <span class="wclp-coupon-expiry wclp-expiry-urgent-badge">
                    &#x26A0; Expires <?php echo esc_html( date( 'M j, Y', $expiry_ts ) ); ?>
                    &mdash; <strong><?php echo $days_rem; ?> day<?php echo $days_rem != 1 ? 's' : ''; ?> left!</strong>
                  </span>
                <?php else : ?>
                  <span class="wclp-coupon-expiry">
                    Expires <?php echo esc_html( date( 'M j, Y', $expiry_ts ) ); ?>
                  </span>
                <?php endif; ?>
              <?php else : ?>
                <span class="wclp-coupon-expiry" style="color:#94a3b8;">No expiry on file</span>
              <?php endif; ?>
            </div>
            <div class="wclp-coupon-row">
              <code class="wclp-code"><?php echo esc_html( $c['code'] ); ?></code>
              <button class="wclp-btn wclp-btn-copy" data-code="<?php echo esc_attr( $c['code'] ); ?>">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                Copy
              </button>
              <?php if ( ! empty($c['free_product_id']) ) :
                $fp_obj  = wc_get_product( (int) $c['free_product_id'] );
                $fp_link = $fp_obj ? $fp_obj->get_permalink() : '';
                $fp_btn_label = ! empty($c['free_product_label']) ? $c['free_product_label'] : ( $fp_obj ? $fp_obj->get_name() : 'Product' );
                if ( $fp_link ) : ?>
                <a href="<?php echo esc_url( $fp_link ); ?>" class="wclp-btn wclp-btn-product-link" target="_blank">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                  View <?php echo esc_html( $fp_btn_label ); ?>
                </a>
              <?php endif; endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Used Coupons History -->
      <?php if ( ! empty( $used_coupons ) ) : ?>
      <div class="wclp-section wclp-used-section">
        <h2 class="wclp-h2">Used Coupons</h2>
        <p class="wclp-desc">Coupons you've already redeemed at checkout.</p>
        <?php foreach ( array_reverse( $used_coupons ) as $c ) : ?>
        <div class="wclp-coupon wclp-coupon--used">
          <div class="wclp-coupon-meta">
            <span class="wclp-coupon-tier"><?php echo esc_html( isset($c['tier']) ? $c['tier'] : 'Reward' ); ?></span>
            <?php if ( ! empty($c['free_product_name']) ): ?>
              <span class="wclp-coupon-disc wclp-coupon-disc--free">&#x1F381; FREE: <?php echo esc_html( ! empty($c['free_product_label']) ? $c['free_product_label'] : $c['free_product_name'] ); ?></span>
            <?php elseif ( ! empty($c['discount']) ): ?>
              <span class="wclp-coupon-disc"><?php echo esc_html( $c['discount'] ); ?><?php echo ( isset($c['discount_type']) && $c['discount_type'] === 'fixed' ) ? ' OFF' : '% OFF'; ?></span>
            <?php endif; ?>
            <span class="wclp-used-badge">&#10003; Used</span>
            <?php if ( ! empty( $c['used_order'] ) ) : ?>
              <span class="wclp-coupon-date">Order #<?php echo esc_html( $c['used_order'] ); ?></span>
            <?php endif; ?>
          </div>
          <div class="wclp-coupon-row">
            <code class="wclp-code wclp-code--used"><?php echo esc_html( $c['code'] ); ?></code>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Referral Program -->
      <?php if ( ! empty( $s['referral_enabled'] ) && $s['referral_enabled'] === '1' ) : ?>
      <div class="wclp-section wclp-referral-section">
        <h2 class="wclp-h2">&#x1F91D; Refer a Friend</h2>
        <p class="wclp-desc">Share your unique code. When a friend signs up and places their first order, you earn <strong><?php echo esc_html( $s['referral_points'] ); ?> points</strong> and they get <strong><?php echo esc_html( $s['referral_discount'] ); ?>% off</strong> their first order.</p>
        <div class="wclp-referral-card">
          <div class="wclp-referral-code-wrap">
            <span class="wclp-referral-label">Your Referral Code</span>
            <div class="wclp-referral-row">
              <code class="wclp-code wclp-ref-code" id="wclp-ref-code"><?php echo esc_html( $ref_code ); ?></code>
              <button class="wclp-btn wclp-btn-copy" data-code="<?php echo esc_attr( $ref_code ); ?>">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                Copy Code
              </button>
              <button class="wclp-btn wclp-btn-share" id="wclp-share-btn"
                      data-url="<?php echo esc_attr( add_query_arg( 'ref', $ref_code, home_url('/') ) ); ?>"
                      data-code="<?php echo esc_attr( $ref_code ); ?>">
                &#x1F517; Copy Share Link
              </button>
            </div>
          </div>
          <?php if ( ! empty( $refs ) ) : ?>
          <div class="wclp-referral-stats">
            <div class="wclp-stat-pill">
              <span class="wclp-stat-num"><?php echo count( $refs ); ?></span>
              <span class="wclp-stat-lbl">Friends Referred</span>
            </div>
            <div class="wclp-stat-pill">
              <span class="wclp-stat-num"><?php echo number_format( array_sum( array_column( $refs, 'points' ) ) ); ?></span>
              <span class="wclp-stat-lbl">Points Earned</span>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <div id="wclp-msg" role="alert" aria-live="assertive" style="display:none;"></div>
    </div>

    <script>
    (function($){
      $(document).on('submit','#wclp-bday-form',function(e){
        e.preventDefault();
        var dob=$('#wclp-bday-input').val();
        if(!dob){return;}
        $.post(wclpData.ajax,{action:'wclp_save_birthday',nonce:wclpData.nonce,dob:dob},function(r){
          if(r.success){location.reload();}
          else{alert(r.data.msg||'Could not save birthday.');}
        });
      });
    }(jQuery));
    </script>
    <?php
    echo ob_get_clean();
}

/* =============================================================
   CHECKOUT PANEL
   ============================================================= */

function wclp_checkout_panel() {
    if ( ! wclp_is_enabled() || ! is_user_logged_in() ) { return; }
    // Don't render on cart page — is_checkout() is true there in some themes
    if ( function_exists( 'is_cart' ) && is_cart() ) { return; }
    $user_id = get_current_user_id();
    if ( wclp_user_excluded( $user_id ) ) { return; }

    $points   = wclp_get_points( $user_id );
    $s        = wclp_settings();
    $tiers    = is_array( $s['tiers'] ) ? $s['tiers'] : array();
    $redeemed = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
    $redeemed = is_array( $redeemed ) ? $redeemed : array();

    // Custom messages for checkout
    $messages  = is_array( $s['custom_messages'] ) ? $s['custom_messages'] : array();
    $show_msgs = array_filter( $messages, function( $m ) {
        $p = isset( $m['placement'] ) ? $m['placement'] : '';
        return ! empty( $m['active'] ) && ( $p === 'checkout' || $p === 'both' );
    } );

    // Backfill missing expiry dates from WC coupon meta
    foreach ( $redeemed as $i => $c ) {
        if ( empty( $c['expiry'] ) && ! empty( $c['code'] ) && class_exists( 'WC_Coupon' ) ) {
            try {
                $wc_coupon = new WC_Coupon( $c['code'] );
                if ( $wc_coupon->get_id() ) {
                    $exp_raw = get_post_meta( $wc_coupon->get_id(), 'expiry_date', true );
                    if ( ! $exp_raw ) { $exp_raw = get_post_meta( $wc_coupon->get_id(), '_wclp_expiry', true ); }
                    if ( $exp_raw ) { $redeemed[ $i ]['expiry'] = $exp_raw; }
                }
            } catch ( Exception $e ) {}
        }
    }
    update_user_meta( $user_id, '_wclp_redeemed_coupons', $redeemed );

    // Unused active coupons
    $unused = array();
    if ( class_exists( 'WC_Coupon' ) ) {
        foreach ( array_reverse( $redeemed ) as $c ) {
            if ( ! empty( $c['used'] ) ) { continue; }
            if ( ! empty( $c['expiry'] ) && $c['expiry'] < date('Y-m-d') ) { continue; }
            try {
                $obj = new WC_Coupon( $c['code'] );
                if ( $obj->get_id() > 0 && $obj->get_usage_count() < 1 ) { $unused[] = $c; }
            } catch ( Exception $e ) {}
        }
    }

    $avail = array();
    foreach ( $tiers as $i => $t ) {
        if ( $points < (int) $t['points'] ) { continue; }
        // Hide one-time free products already redeemed
        $is_free_t      = ! empty($t['free_product']) && $t['free_product'] === '1' && ! empty($t['free_product_id']);
        $allow_multiple = ! empty($t['free_product_allow_multiple']) && $t['free_product_allow_multiple'] === '1';
        if ( $is_free_t && ! $allow_multiple ) {
            $already = false;
            foreach ( $redeemed as $ec ) {
                if ( ! empty($ec['free_product_id']) && (int)$ec['free_product_id'] === (int)$t['free_product_id'] ) {
                    $already = true; break;
                }
            }
            if ( $already ) { continue; }
        }
        $avail[ $i ] = $t;
    }

    if ( $points === 0 && empty( $unused ) && empty( $avail ) && empty( $show_msgs ) ) { return; }
    ?>
    <div class="wclp-checkout" id="wclp-checkout">
      <?php foreach ( $show_msgs as $msg ) : ?>
      <div class="wclp-checkout-notice wclp-msg-<?php echo esc_attr( isset($msg['style']) ? $msg['style'] : 'info' ); ?>">
        <?php echo wp_kses_post( $msg['text'] ); ?>
      </div>
      <?php endforeach; ?>

      <h3 class="wclp-checkout-title">&#11088; Loyalty Points</h3>
      <p class="wclp-checkout-bal">You have <strong><?php echo number_format( $points ); ?> points</strong>.</p>

      <?php if ( ! empty( $unused ) ) : ?>
      <div class="wclp-checkout-existing">
        <p class="wclp-checkout-subhead">Apply an existing reward coupon:</p>
        <?php foreach ( $unused as $c ) :
          $exp_ts  = ! empty($c['expiry']) ? strtotime($c['expiry']) : null;
          $is_free = ! empty($c['free_product_name']);
          $disc_label = $is_free
            ? '🎁 FREE: ' . ( ! empty($c['free_product_label']) ? $c['free_product_label'] : $c['free_product_name'] )
            : ( ( isset($c['discount_type']) && $c['discount_type'] === 'fixed' )
                ? '$' . number_format($c['discount'], 2) . ' off'
                : esc_html($c['discount']) . '% off' );
        ?>
        <div class="wclp-checkout-coupon-row">
          <span class="wclp-checkout-code"><?php echo esc_html( $c['code'] ); ?></span>
          <span class="wclp-checkout-disc <?php echo $is_free ? 'wclp-checkout-disc--free' : ''; ?>"><?php echo esc_html( $disc_label ); ?></span>
          <?php if ( $exp_ts ) : ?>
            <span class="wclp-checkout-exp">Exp <?php echo esc_html( date('M j', $exp_ts) ); ?></span>
          <?php endif; ?>
          <button type="button" class="wclp-btn wclp-btn-apply" data-code="<?php echo esc_attr( $c['code'] ); ?>">Apply</button>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php if ( ! empty( $avail ) ) : ?>
      <div class="wclp-checkout-redeem">
        <p class="wclp-checkout-subhead">Or redeem points for a new coupon:</p>
        <div class="wclp-checkout-redeem-row">
          <select id="wclp-tier-select" aria-label="Select reward tier">
            <option value="">-- Select a tier --</option>
            <?php foreach ( $avail as $i => $t ) :
              $otype    = isset($t['discount_type']) ? $t['discount_type'] : 'percent';
              $is_free  = ! empty($t['free_product']) && $t['free_product'] === '1' && ! empty($t['free_product_id']);
              $fp_lbl   = $is_free ? ( ! empty($t['free_product_label']) ? $t['free_product_label'] : 'Free Product' ) : '';
              $disc_txt = $is_free ? 'FREE: ' . $fp_lbl : ( $otype === 'fixed' ? '$' . number_format($t['discount'],2) . ' off' : esc_html($t['discount']) . '% off' );
            ?>
            <option value="<?php echo (int) $i; ?>"><?php echo esc_html( $t['label'] ); ?> — <?php echo esc_html($disc_txt); ?> (<?php echo number_format( $t['points'] ); ?> pts)</option>
            <?php endforeach; ?>
          </select>
          <button type="button" id="wclp-redeem-checkout" class="wclp-btn wclp-btn-redeem-checkout">Redeem &amp; Apply</button>
        </div>
      </div>
      <?php endif; ?>

      <div id="wclp-checkout-msg" role="alert" aria-live="polite"></div>
    </div>
    <?php
}
