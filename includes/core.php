<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* =============================================================
   ACTIVATION
   ============================================================= */

register_activation_hook( WCLP_FILE, 'wclp_activate' );
function wclp_activate() {
    wclp_create_table();
    if ( ! get_option( 'wclp_settings' ) ) {
        update_option( 'wclp_settings', wclp_default_settings() );
    }
    update_option( 'wclp_needs_flush', '1' );
    // Assign referral codes to existing users
    wclp_assign_missing_referral_codes();
}

/* Ensure table exists on every admin load — handles updates without deactivate/reactivate */
add_action( 'admin_init', 'wclp_maybe_create_table' );
function wclp_maybe_create_table() {
    if ( get_transient( 'wclp_table_checked' ) ) { return; }
    global $wpdb;
    $log = $wpdb->prefix . 'loyalty_points_log';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '{$log}'" ) !== $log ) {
        wclp_create_table();
    }
    set_transient( 'wclp_table_checked', '1', DAY_IN_SECONDS );
}

function wclp_create_table() {
    global $wpdb;
    $col = $wpdb->get_charset_collate();
    $log = $wpdb->prefix . 'loyalty_points_log';
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( "CREATE TABLE IF NOT EXISTS {$log} (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id     BIGINT UNSIGNED NOT NULL,
        points      INT             NOT NULL,
        type        VARCHAR(50)     NOT NULL DEFAULT 'earn',
        note        VARCHAR(255)    NOT NULL DEFAULT '',
        order_id    BIGINT UNSIGNED          DEFAULT NULL,
        expiry_date DATE                     DEFAULT NULL,
        created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY expiry_date (expiry_date)
    ) {$col};" );
}

/* =============================================================
   DEFAULT SETTINGS
   ============================================================= */

function wclp_default_settings() {
    return array(
        'enabled'             => '1',
        'points_rate'         => 1,
        'tiers'               => array(
            array( 'label' => 'Bronze',   'points' => 100,  'discount' => 5,  'discount_type' => 'percent' ),
            array( 'label' => 'Silver',   'points' => 250,  'discount' => 10, 'discount_type' => 'percent' ),
            array( 'label' => 'Gold',     'points' => 500,  'discount' => 15, 'discount_type' => 'percent' ),
            array( 'label' => 'Platinum', 'points' => 1000, 'discount' => 20, 'discount_type' => 'percent' ),
        ),
        'coupon_expiry_days'  => 90,
        'expiry_enabled'      => '0',
        'expiry_months'       => 12,
        'expiry_warn_days'    => 30,
        'expiry_warn_email'   => '1',
        'bday_enabled'        => '1',
        'bday_discount'       => 15,
        'bday_valid_days'     => 7,
        'bday_window_mode'    => 'month',
        'excluded_emails'     => '',
        'referral_enabled'    => '1',
        'referral_points'     => 25,
        'referral_discount'   => 5,
        'custom_messages'     => array(),
        'email_tpl_expiry'    => '',
        'email_tpl_birthday'  => '',
        'email_tpl_referral'  => '',
        // Coupon prefixes
        'prefix_loyalty'      => 'LOYALTY',
        'prefix_birthday'     => 'BDAY',
        'prefix_referral'     => 'REF',
        // UI Customization
        'ui_primary'          => '#cc1d3c',
        'ui_primary2'         => '#a8172f',
        'ui_bg'               => '#FFF5F7',
        'ui_border'           => '#F5C0CB',
        'ui_text'             => '#1A0008',
        'ui_muted'            => '#7A4A52',
        'ui_hero_from'        => '#cc1d3c',
        'ui_hero_to'          => '#e8556e',
        'ui_font_size'        => '14',
        'ui_border_radius'    => '14',
        'ui_card_shadow'      => '1',
    );
}

function wclp_settings() {
    $saved = get_option( 'wclp_settings', array() );
    if ( ! is_array( $saved ) ) { $saved = array(); }
    return array_merge( wclp_default_settings(), $saved );
}

function wclp_is_enabled() {
    $s = wclp_settings();
    return isset( $s['enabled'] ) && $s['enabled'] === '1';
}

/* =============================================================
   USER HELPERS
   ============================================================= */

function wclp_get_points( $user_id ) {
    return (int) get_user_meta( $user_id, '_wclp_points', true );
}

function wclp_user_excluded( $user_id ) {
    if ( get_user_meta( $user_id, '_wclp_excluded', true ) ) { return true; }
    $s    = wclp_settings();
    $list = isset( $s['excluded_emails'] ) ? $s['excluded_emails'] : '';
    if ( ! $list ) { return false; }
    $user = get_userdata( $user_id );
    if ( ! $user ) { return false; }
    $normalized = str_replace( array( "\r\n", "\r", "\n" ), ',', $list );
    $emails     = array_filter( array_map( 'trim', explode( ',', strtolower( $normalized ) ) ) );
    return in_array( strtolower( $user->user_email ), $emails, true );
}

function wclp_adjust_points( $user_id, $delta, $type, $note, $order_id, $expiry_date = null ) {
    global $wpdb;
    $current = wclp_get_points( $user_id );
    $new     = max( 0, $current + (int) $delta );
    update_user_meta( $user_id, '_wclp_points', $new );
    if ( (int) $delta > 0 ) {
        update_user_meta( $user_id, '_wclp_last_earn', current_time( 'mysql' ) );
    }
    // Build insert data — exclude order_id entirely when null to avoid %d/null mismatch
    $log_data    = array(
        'user_id'    => (int) $user_id,
        'points'     => (int) $delta,
        'type'       => sanitize_text_field( $type ),
        'note'       => sanitize_text_field( $note ),
        'created_at' => current_time( 'mysql' ),
    );
    $log_formats = array( '%d', '%d', '%s', '%s', '%s' );
    if ( $order_id ) {
        $log_data['order_id'] = (int) $order_id;
        $log_formats[]        = '%d';
    }
    if ( $expiry_date ) {
        $log_data['expiry_date'] = $expiry_date;
        $log_formats[]           = '%s';
    }
    $result = $wpdb->insert( $wpdb->prefix . 'loyalty_points_log', $log_data, $log_formats );
    if ( $result === false ) {
        // Table may not exist — try to create it and retry once
        wclp_create_table();
        $wpdb->insert( $wpdb->prefix . 'loyalty_points_log', $log_data, $log_formats );
    }
    return $new;
}

function wclp_tier_icon( $label ) {
    $lower = strtolower( $label );
    if ( strpos( $lower, 'platinum' ) !== false ) { return '&#x1F48E;'; }
    if ( strpos( $lower, 'gold'     ) !== false ) { return '&#x1F947;'; }
    if ( strpos( $lower, 'silver'   ) !== false ) { return '&#x1F948;'; }
    if ( strpos( $lower, 'bronze'   ) !== false ) { return '&#x1F949;'; }
    return '&#x1F3C5;';
}

/* =============================================================
   COUPON GENERATOR
   ============================================================= */

function wclp_generate_coupon( $user_id, $tier, $type = 'loyalty' ) {
    if ( ! function_exists( 'wc_get_order' ) ) { return false; }
    $s      = wclp_settings();
    $pfx_loyalty  = strtoupper( sanitize_key( ! empty($s['prefix_loyalty'])  ? $s['prefix_loyalty']  : 'LOYALTY' ) );
    $pfx_birthday = strtoupper( sanitize_key( ! empty($s['prefix_birthday']) ? $s['prefix_birthday'] : 'BDAY'    ) );
    $pfx_referral = strtoupper( sanitize_key( ! empty($s['prefix_referral']) ? $s['prefix_referral'] : 'REF'     ) );
    $prefix = $type === 'birthday' ? $pfx_birthday . '-' : ( $type === 'referral' ? $pfx_referral . '-' : $pfx_loyalty . '-' );
    $code   = $prefix . strtoupper( substr( md5( $user_id . $tier['label'] . time() . wp_generate_password( 8, false ) ), 0, 10 ) );

    $coupon_id = wp_insert_post( array(
        'post_title'   => $code,
        'post_status'  => 'publish',
        'post_type'    => 'shop_coupon',
        'post_excerpt' => ( $type === 'birthday' ? 'Birthday' : ( $type === 'referral' ? 'Referral' : 'Loyalty: ' . $tier['label'] ) ) . ' for user ' . $user_id,
    ), true );
    if ( is_wp_error( $coupon_id ) ) { return false; }

    $user = get_userdata( $user_id );
    if ( ! $user ) { return false; }

    $days = $type === 'birthday'
        ? max( 1, (int) $s['bday_valid_days'] )
        : max( 1, (int) $s['coupon_expiry_days'] );

    $expiry = date( 'Y-m-d', strtotime( '+' . $days . ' days' ) );

    $is_free_product = ! empty( $tier['free_product'] ) && $tier['free_product'] === '1' && ! empty( $tier['free_product_id'] );
    if ( $is_free_product ) {
        // Use fixed_product discount set to the product's current price.
        // This deducts exactly that product's price from its line item only —
        // a percent coupon with product_ids still discounts the whole cart total.
        $fp_obj    = wc_get_product( (int) $tier['free_product_id'] );
        $fp_price  = $fp_obj ? (float) $fp_obj->get_price() : 0;
        update_post_meta( $coupon_id, 'discount_type',  'fixed_product' );
        update_post_meta( $coupon_id, 'coupon_amount',  (string) $fp_price );
        update_post_meta( $coupon_id, 'product_ids',    array( (int) $tier['free_product_id'] ) );
        update_post_meta( $coupon_id, 'free_shipping',  'no' );
    } else {
        $disc_type = ( isset( $tier['discount_type'] ) && $tier['discount_type'] === 'fixed' ) ? 'fixed_cart' : 'percent';
        update_post_meta( $coupon_id, 'discount_type',          $disc_type );
        update_post_meta( $coupon_id, 'coupon_amount',          (string) $tier['discount'] );
    }
    update_post_meta( $coupon_id, 'usage_limit',          '1' );
    update_post_meta( $coupon_id, 'usage_limit_per_user', '1' );
    update_post_meta( $coupon_id, 'individual_use',       'yes' );
    update_post_meta( $coupon_id, 'customer_email',       array( $user->user_email ) );
    update_post_meta( $coupon_id, 'expiry_date',          $expiry );
    update_post_meta( $coupon_id, '_wclp_loyalty_coupon', '1' );
    update_post_meta( $coupon_id, '_wclp_coupon_type',    $type );
    update_post_meta( $coupon_id, '_wclp_owner',          (int) $user_id );
    update_post_meta( $coupon_id, '_wclp_expiry',         $expiry );

    return $code;
}

/** Delete a loyalty coupon from WooCommerce and remove from user meta */
function wclp_delete_coupon( $code, $user_id = null ) {
    $coupon = new WC_Coupon( $code );
    if ( $coupon->get_id() ) {
        wp_delete_post( $coupon->get_id(), true );
    }
    if ( $user_id ) {
        $redeemed = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
        if ( is_array( $redeemed ) ) {
            $redeemed = array_filter( $redeemed, function( $c ) use ( $code ) {
                return $c['code'] !== $code;
            } );
            update_user_meta( $user_id, '_wclp_redeemed_coupons', array_values( $redeemed ) );
        }
    }
}

/* =============================================================
   REFERRAL CODES
   ============================================================= */

function wclp_get_referral_code( $user_id ) {
    $code = get_user_meta( $user_id, '_wclp_referral_code', true );
    if ( ! $code ) {
        $code = wclp_generate_referral_code( $user_id );
    }
    return $code;
}

function wclp_generate_referral_code( $user_id ) {
    $user = get_userdata( $user_id );
    $slug = $user ? strtoupper( substr( preg_replace( '/[^a-z0-9]/i', '', $user->display_name ), 0, 4 ) ) : 'USER';
    $code = $slug . strtoupper( substr( md5( $user_id . wp_generate_password( 4, false ) ), 0, 6 ) );
    update_user_meta( $user_id, '_wclp_referral_code', $code );
    // Index code -> user_id for fast lookup
    update_option( 'wclp_ref_' . $code, $user_id );
    return $code;
}

function wclp_assign_missing_referral_codes() {
    $users = get_users( array( 'number' => 5000, 'fields' => 'ids' ) );
    foreach ( $users as $uid ) {
        if ( ! get_user_meta( $uid, '_wclp_referral_code', true ) ) {
            wclp_generate_referral_code( $uid );
        }
    }
}

function wclp_get_user_by_referral_code( $code ) {
    return (int) get_option( 'wclp_ref_' . sanitize_text_field( $code ) );
}

/* =============================================================
   BIRTHDAY HELPERS
   ============================================================= */

function wclp_birthday_active( $user_id ) {
    $s = wclp_settings();
    if ( empty( $s['bday_enabled'] ) || $s['bday_enabled'] !== '1' ) { return false; }
    $bday = get_user_meta( $user_id, '_wclp_birthday', true );
    if ( ! $bday ) { return false; }
    $birth_month = date( 'm', strtotime( $bday ) );
    $today       = date( 'Y-m-d' );
    $mode        = isset( $s['bday_window_mode'] ) ? $s['bday_window_mode'] : 'month';
    if ( $mode === 'month' ) {
        $year        = date( 'Y' );
        $month_start = $year . '-' . $birth_month . '-01';
        $month_end   = date( 'Y-m-t', strtotime( $month_start ) );
        return ( $today >= $month_start && $today <= $month_end );
    } else {
        $birth_day      = date( 'd', strtotime( $bday ) );
        $this_year_bday = date( 'Y' ) . '-' . $birth_month . '-' . $birth_day;
        $valid_days     = max( 1, (int) $s['bday_valid_days'] );
        $window_end     = date( 'Y-m-d', strtotime( $this_year_bday . ' +' . $valid_days . ' days' ) );
        return ( $today >= $this_year_bday && $today <= $window_end );
    }
}

function wclp_birthday_claimed_this_year( $user_id ) {
    return (int) get_user_meta( $user_id, '_wclp_bday_claimed_year', true ) === (int) date( 'Y' );
}

/* =============================================================
   EMAIL HELPERS
   ============================================================= */

function wclp_send_email( $to, $subject, $html_body ) {
    add_filter( 'wp_mail_content_type', function() { return 'text/html'; } );
    wp_mail( $to, $subject, $html_body );
}

function wclp_render_email_template( $template_key, $vars = array() ) {
    $s        = wclp_settings();
    $defaults = wclp_default_email_templates();
    $tpl      = ! empty( $s[ 'email_tpl_' . $template_key ] ) ? $s[ 'email_tpl_' . $template_key ] : $defaults[ $template_key ];
    foreach ( $vars as $k => $v ) {
        $tpl = str_replace( '{{' . $k . '}}', esc_html( $v ), $tpl );
    }
    return $tpl;
}

function wclp_default_email_templates() {
    $site = get_bloginfo( 'name' );
    return array(
        'expiry' => '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:24px;">
<h2 style="color:#cc1d3c;">&#x23F0; Your loyalty points are expiring soon</h2>
<p>Hi {{name}},</p>
<p>Just a reminder &mdash; your <strong>{{points}} loyalty points</strong> at ' . esc_html($site) . ' will expire on <strong>{{expiry_date}}</strong>.</p>
<p>Log in to redeem them before they\'re gone!</p>
<p><a href="{{account_url}}" style="background:#cc1d3c;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;display:inline-block;">View My Points</a></p>
<p style="color:#999;font-size:12px;">This email was sent by ' . esc_html($site) . '</p>
</div>',
        'birthday' => '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:24px;">
<h2 style="color:#cc1d3c;">&#x1F382; Happy Birthday, {{name}}!</h2>
<p>Wishing you a wonderful birthday from everyone at ' . esc_html($site) . '.</p>
<p>As a birthday gift, you\'ve unlocked a <strong>{{discount}}% off</strong> coupon &mdash; valid {{window}}.</p>
<p><a href="{{account_url}}" style="background:#cc1d3c;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;display:inline-block;">Claim My Birthday Discount</a></p>
<p style="color:#999;font-size:12px;">This email was sent by ' . esc_html($site) . '</p>
</div>',
        'referral' => '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:24px;">
<h2 style="color:#cc1d3c;">&#x1F389; You earned a referral reward!</h2>
<p>Hi {{name}},</p>
<p>Great news &mdash; <strong>{{referred_name}}</strong> just signed up using your referral code. You\'ve earned <strong>{{points}} points</strong>!</p>
<p>Your new balance: <strong>{{balance}} points</strong></p>
<p><a href="{{account_url}}" style="background:#cc1d3c;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;display:inline-block;">View My Points</a></p>
<p style="color:#999;font-size:12px;">This email was sent by ' . esc_html($site) . '</p>
</div>',
    );
}

/* =============================================================
   INIT — endpoint + flush
   ============================================================= */

add_action( 'init', 'wclp_on_init', 1 );
function wclp_on_init() {
    add_rewrite_endpoint( 'loyalty-points', EP_ROOT | EP_PAGES );
    // Flush rewrite rules if needed (activation hook, or version change from zip update)
    if ( get_option( 'wclp_needs_flush' ) || get_option( 'wclp_flushed_version' ) !== WCLP_VERSION ) {
        flush_rewrite_rules( false );
        delete_option( 'wclp_needs_flush' );
        update_option( 'wclp_flushed_version', WCLP_VERSION );
        // Migrate any existing free-product coupons from percent/100 to fixed_product
        wclp_migrate_free_product_coupons();
    }
}

/**
 * Fix coupons generated before v1.3.1 that used percent/100 for free products.
 * Converts them to fixed_product at the product's current price so only that
 * line item is discounted instead of the entire cart.
 */
function wclp_migrate_free_product_coupons() {
    if ( ! function_exists( 'wc_get_product' ) ) { return; }
    $s     = wclp_settings();
    $tiers = is_array( $s['tiers'] ) ? $s['tiers'] : array();

    // Build a map of product_id => price for all free-product tiers
    $fp_map = array();
    foreach ( $tiers as $t ) {
        if ( ! empty($t['free_product']) && $t['free_product'] === '1' && ! empty($t['free_product_id']) ) {
            $pid = (int) $t['free_product_id'];
            if ( ! isset($fp_map[$pid]) ) {
                $obj = wc_get_product( $pid );
                $fp_map[$pid] = $obj ? (float) $obj->get_price() : 0;
            }
        }
    }
    if ( empty($fp_map) ) { return; }

    // Find all loyalty coupons that are percent/100 and have a product_ids restriction
    $coupon_ids = get_posts( array(
        'post_type'      => 'shop_coupon',
        'post_status'    => 'publish',
        'posts_per_page' => 500,
        'meta_query'     => array(
            array( 'key' => '_wclp_loyalty_coupon', 'value' => '1' ),
            array( 'key' => 'discount_type',         'value' => 'percent' ),
            array( 'key' => 'coupon_amount',          'value' => '100' ),
        ),
        'fields' => 'ids',
    ) );

    foreach ( $coupon_ids as $cid ) {
        $product_ids = get_post_meta( $cid, 'product_ids', true );
        if ( empty($product_ids) || ! is_array($product_ids) ) { continue; }
        $pid = (int) $product_ids[0];
        if ( ! isset($fp_map[$pid]) || $fp_map[$pid] <= 0 ) { continue; }
        update_post_meta( $cid, 'discount_type', 'fixed_product' );
        update_post_meta( $cid, 'coupon_amount', (string) $fp_map[$pid] );
    }
}

/* =============================================================
   WC HOOKS
   ============================================================= */

add_action( 'plugins_loaded', 'wclp_setup_wc_hooks', 20 );
function wclp_setup_wc_hooks() {
    if ( ! class_exists( 'WooCommerce' ) ) { return; }

    add_action( 'woocommerce_order_status_completed',           'wclp_earn_points' );
    add_action( 'woocommerce_order_status_refunded',            'wclp_handle_full_refund' );
    add_action( 'woocommerce_order_partially_refunded',         'wclp_handle_partial_refund', 10, 2 );
    add_filter( 'woocommerce_account_menu_items',               'wclp_account_menu_items' );
    add_action( 'woocommerce_account_loyalty-points_endpoint',  'wclp_account_page' );
    add_action( 'woocommerce_before_order_notes',               'wclp_checkout_panel' );
    add_action( 'wp_enqueue_scripts',                           'wclp_enqueue' );
    add_action( 'wp_ajax_wclp_redeem',                          'wclp_ajax_redeem' );
    add_action( 'wp_ajax_wclp_apply_coupon',                    'wclp_ajax_apply_coupon' );
    add_action( 'wp_ajax_wclp_claim_birthday',                  'wclp_ajax_claim_birthday' );
    add_action( 'wp_ajax_wclp_save_birthday',                   'wclp_ajax_save_birthday' );
    add_action( 'wp_ajax_nopriv_wclp_use_referral',             'wclp_ajax_use_referral' );
    add_action( 'wp_ajax_wclp_use_referral',                    'wclp_ajax_use_referral' );
    add_action( 'wp_ajax_wclp_search_products',                 'wclp_ajax_search_products' );
    add_action( 'user_register',                                'wclp_on_user_register' );
    // Mark used coupons
    add_action( 'woocommerce_order_status_completed',           'wclp_mark_used_coupons', 20 );

    if ( ! wp_next_scheduled( 'wclp_daily_expiry' ) ) {
        wp_schedule_event( time(), 'daily', 'wclp_daily_expiry' );
    }
    add_action( 'wclp_daily_expiry', 'wclp_run_expiry' );
}

function wclp_on_user_register( $user_id ) {
    wclp_generate_referral_code( $user_id );
    // Handle referral code from cookie/session
    $ref_code = isset( $_COOKIE['wclp_ref'] ) ? sanitize_text_field( $_COOKIE['wclp_ref'] ) : '';
    if ( $ref_code ) {
        update_user_meta( $user_id, '_wclp_used_referral', $ref_code );
    }
}

/* =============================================================
   EARN POINTS
   ============================================================= */

function wclp_earn_points( $order_id ) {
    if ( ! wclp_is_enabled() ) { return; }
    $order = wc_get_order( $order_id );
    if ( ! $order ) { return; }
    $user_id = (int) $order->get_customer_id();
    if ( ! $user_id || wclp_user_excluded( $user_id ) ) { return; }
    if ( get_post_meta( $order_id, '_wclp_awarded', true ) ) { return; }

    $s      = wclp_settings();
    $rate   = max( 1, (int) $s['points_rate'] );
    $total  = max( 0, (float) $order->get_subtotal() - (float) $order->get_total_discount() );
    $points = (int) floor( $total * $rate );
    if ( $points < 1 ) { return; }

    $expiry = null;
    if ( ! empty( $s['expiry_enabled'] ) && $s['expiry_enabled'] === '1' ) {
        $expiry = date( 'Y-m-d', strtotime( '+' . max( 1, (int) $s['expiry_months'] ) . ' months' ) );
    }

    wclp_adjust_points( $user_id, $points, 'earn', 'Order #' . $order_id, $order_id, $expiry );
    update_post_meta( $order_id, '_wclp_awarded', $points );

    // Handle pending referral reward for this new user's first order
    wclp_process_referral_on_order( $user_id, $order_id );
}

function wclp_process_referral_on_order( $user_id, $order_id ) {
    $s = wclp_settings();
    if ( empty( $s['referral_enabled'] ) || $s['referral_enabled'] !== '1' ) { return; }
    if ( get_user_meta( $user_id, '_wclp_referral_rewarded', true ) ) { return; }

    $ref_code = get_user_meta( $user_id, '_wclp_used_referral', true );
    if ( ! $ref_code ) { return; }

    $referrer_id = wclp_get_user_by_referral_code( $ref_code );
    if ( ! $referrer_id || $referrer_id === $user_id ) { return; }

    $pts = max( 1, (int) $s['referral_points'] );
    wclp_adjust_points( $referrer_id, $pts, 'referral', 'Referral reward for user #' . $user_id, null );

    $referrer = get_userdata( $referrer_id );
    $referee  = get_userdata( $user_id );

    if ( $referrer && $referee ) {
        $body = wclp_render_email_template( 'referral', array(
            'name'          => $referrer->display_name,
            'referred_name' => $referee->display_name,
            'points'        => $pts,
            'balance'       => wclp_get_points( $referrer_id ),
            'account_url'   => wc_get_account_endpoint_url( 'loyalty-points' ),
        ) );
        wclp_send_email( $referrer->user_email, 'You earned a referral reward!', $body );
    }

    // Track referral
    $refs   = get_user_meta( $referrer_id, '_wclp_referrals', true );
    $refs   = is_array( $refs ) ? $refs : array();
    $refs[] = array( 'user_id' => $user_id, 'date' => current_time( 'mysql' ), 'points' => $pts );
    update_user_meta( $referrer_id, '_wclp_referrals', $refs );
    update_user_meta( $user_id, '_wclp_referral_rewarded', '1' );
}

/* =============================================================
   MARK USED COUPONS — remove from account + delete from WC
   ============================================================= */

function wclp_mark_used_coupons( $order_id ) {
    $order = wc_get_order( $order_id );
    if ( ! $order ) { return; }
    $user_id = (int) $order->get_customer_id();
    if ( ! $user_id ) { return; }

    $used_codes = $order->get_coupon_codes();
    if ( empty( $used_codes ) ) { return; }

    $redeemed = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
    if ( ! is_array( $redeemed ) ) { return; }

    $changed = false;
    foreach ( $redeemed as $i => $c ) {
        if ( in_array( strtolower( $c['code'] ), array_map( 'strtolower', $used_codes ), true ) ) {
            // Mark as used (keep in history)
            $redeemed[ $i ]['used']       = true;
            $redeemed[ $i ]['used_order'] = $order_id;
            $redeemed[ $i ]['used_date']  = current_time( 'mysql' );
            // Delete from WooCommerce
            $coupon = new WC_Coupon( $c['code'] );
            if ( $coupon->get_id() ) {
                wp_delete_post( $coupon->get_id(), true );
            }
            $changed = true;
        }
    }
    if ( $changed ) {
        update_user_meta( $user_id, '_wclp_redeemed_coupons', $redeemed );
    }
}

/* =============================================================
   REFUND HANDLING
   ============================================================= */

function wclp_handle_full_refund( $order_id ) {
    $awarded = (int) get_post_meta( $order_id, '_wclp_awarded', true );
    if ( $awarded < 1 || get_post_meta( $order_id, '_wclp_refund_deducted', true ) ) { return; }
    $order   = wc_get_order( $order_id );
    if ( ! $order ) { return; }
    $user_id = (int) $order->get_customer_id();
    if ( ! $user_id ) { return; }
    wclp_adjust_points( $user_id, -$awarded, 'refund', 'Full refund on Order #' . $order_id, $order_id );
    update_post_meta( $order_id, '_wclp_refund_deducted', $awarded );
}

function wclp_handle_partial_refund( $order_id, $refund_id ) {
    $awarded = (int) get_post_meta( $order_id, '_wclp_awarded', true );
    if ( $awarded < 1 ) { return; }
    $order = wc_get_order( $order_id );
    if ( ! $order ) { return; }
    $user_id     = (int) $order->get_customer_id();
    $order_total = (float) $order->get_subtotal() - (float) $order->get_total_discount();
    if ( ! $user_id || $order_total <= 0 ) { return; }
    $refund       = wc_get_order( $refund_id );
    if ( ! $refund ) { return; }
    $proportion   = min( 1, abs( (float) $refund->get_total() ) / $order_total );
    $deduct       = (int) round( $awarded * $proportion );
    $already      = (int) get_post_meta( $order_id, '_wclp_refund_deducted', true );
    $deduct       = min( $deduct, $awarded - $already );
    if ( $deduct < 1 ) { return; }
    wclp_adjust_points( $user_id, -$deduct, 'refund', sprintf( 'Partial refund (%.0f%%) on Order #%d', $proportion * 100, $order_id ), $order_id );
    update_post_meta( $order_id, '_wclp_refund_deducted', $already + $deduct );
}

/* =============================================================
   EXPIRY CRON
   ============================================================= */

function wclp_run_expiry() {
    $s = wclp_settings();
    if ( empty( $s['expiry_enabled'] ) || $s['expiry_enabled'] !== '1' ) { return; }
    $warn_days = max( 1, (int) $s['expiry_warn_days'] );
    $warn_date = date( 'Y-m-d', strtotime( '+' . $warn_days . ' days' ) );
    $today     = date( 'Y-m-d' );
    $users     = get_users( array( 'meta_key' => '_wclp_points', 'meta_compare' => '>', 'meta_value' => 0, 'number' => 5000 ) );
    foreach ( $users as $user ) {
        $last_earn = get_user_meta( $user->ID, '_wclp_last_earn', true );
        if ( ! $last_earn ) { continue; }
        $months   = max( 1, (int) $s['expiry_months'] );
        $exp_date = date( 'Y-m-d', strtotime( $last_earn . ' +' . $months . ' months' ) );
        if ( ! empty( $s['expiry_warn_email'] ) && $s['expiry_warn_email'] === '1'
            && $exp_date <= $warn_date && $exp_date > $today
            && ! get_user_meta( $user->ID, '_wclp_expiry_warned_' . $exp_date, true )
        ) {
            $body = wclp_render_email_template( 'expiry', array(
                'name'        => $user->display_name,
                'points'      => wclp_get_points( $user->ID ),
                'expiry_date' => date( 'F j, Y', strtotime( $exp_date ) ),
                'account_url' => wc_get_account_endpoint_url( 'loyalty-points' ),
            ) );
            wclp_send_email( $user->user_email, 'Your loyalty points are expiring soon', $body );
            update_user_meta( $user->ID, '_wclp_expiry_warned_' . $exp_date, '1' );
        }
        if ( $exp_date <= $today ) {
            $pts = wclp_get_points( $user->ID );
            if ( $pts > 0 ) {
                wclp_adjust_points( $user->ID, -$pts, 'expire', 'Points expired', null );
                delete_user_meta( $user->ID, '_wclp_last_earn' );
            }
        }
    }
}

/* =============================================================
   PRODUCT SEARCH AJAX (admin)
   ============================================================= */

function wclp_ajax_search_products() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_send_json_error(); return; }
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wclp_admin_nonce' ) ) {
        wp_send_json_error(); return;
    }
    $q       = sanitize_text_field( isset( $_POST['q'] ) ? $_POST['q'] : '' );
    $results = array();
    if ( strlen( $q ) >= 2 && class_exists( 'WC_Product_Query' ) ) {
        $query = new WC_Product_Query( array(
            's'      => $q,
            'limit'  => 15,
            'status' => 'publish',
            'return' => 'objects',
        ) );
        foreach ( $query->get_products() as $product ) {
            $results[] = array( 'id' => $product->get_id(), 'name' => $product->get_name() );
        }
    }
    wp_send_json_success( $results );
}

/* =============================================================
   REFERRAL AJAX
   ============================================================= */

function wclp_ajax_use_referral() {
    $code = isset( $_POST['code'] ) ? sanitize_text_field( $_POST['code'] ) : '';
    if ( ! $code ) { wp_send_json_error( array( 'msg' => 'No code.' ) ); return; }
    $owner_id = wclp_get_user_by_referral_code( $code );
    if ( ! $owner_id ) { wp_send_json_error( array( 'msg' => 'Invalid referral code.' ) ); return; }
    // Store in cookie for 30 days
    setcookie( 'wclp_ref', $code, time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN );
    wp_send_json_success( array( 'msg' => 'Referral code saved!' ) );
}

/* =============================================================
   BIRTHDAY AJAX
   ============================================================= */

function wclp_ajax_save_birthday() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wclp_nonce' ) ) {
        wp_send_json_error( array( 'msg' => 'Security check failed.' ) ); return;
    }
    $user_id = get_current_user_id();
    $dob     = sanitize_text_field( isset( $_POST['dob'] ) ? $_POST['dob'] : '' );
    if ( ! $user_id || ! $dob || strtotime( $dob ) > time() ) {
        wp_send_json_error( array( 'msg' => 'Invalid date.' ) ); return;
    }
    update_user_meta( $user_id, '_wclp_birthday', $dob );
    wp_send_json_success( array( 'msg' => 'Birthday saved!' ) );
}

function wclp_ajax_claim_birthday() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wclp_nonce' ) ) {
        wp_send_json_error( array( 'msg' => 'Security check failed.' ) ); return;
    }
    $user_id = get_current_user_id();
    if ( ! $user_id ) { wp_send_json_error( array( 'msg' => 'Not logged in.' ) ); return; }
    if ( ! wclp_birthday_active( $user_id ) )        { wp_send_json_error( array( 'msg' => 'Birthday window not active.' ) ); return; }
    if ( wclp_birthday_claimed_this_year( $user_id ) ) { wp_send_json_error( array( 'msg' => 'Already claimed.' ) ); return; }

    $s    = wclp_settings();
    $tier = array( 'label' => 'Birthday', 'discount' => (int) $s['bday_discount'] );
    $code = wclp_generate_coupon( $user_id, $tier, 'birthday' );
    if ( ! $code ) { wp_send_json_error( array( 'msg' => 'Could not generate coupon.' ) ); return; }

    update_user_meta( $user_id, '_wclp_bday_claimed_year', (int) date( 'Y' ) );
    $redeemed   = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
    $redeemed   = is_array( $redeemed ) ? $redeemed : array();
    $expiry_d   = date( 'Y-m-d', strtotime( '+' . max(1,(int)$s['coupon_expiry_days']) . ' days' ) );
    $redeemed[] = array( 'code' => $code, 'tier' => 'Birthday', 'discount' => $tier['discount'], 'date' => current_time( 'mysql' ), 'type' => 'birthday', 'expiry' => $expiry_d );
    update_user_meta( $user_id, '_wclp_redeemed_coupons', $redeemed );
    wp_send_json_success( array( 'msg' => 'Happy Birthday! Your coupon is ready.', 'code' => $code, 'discount' => $tier['discount'], 'date' => date('M j, Y'), 'expiry' => date('M j, Y', strtotime($expiry_d)) ) );
}

/* =============================================================
   REDEEM AJAX
   ============================================================= */

function wclp_ajax_redeem() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wclp_nonce' ) ) {
        wp_send_json_error( array( 'msg' => 'Security check failed.' ) ); return;
    }
    if ( ! wclp_is_enabled() ) { wp_send_json_error( array( 'msg' => 'Program disabled.' ) ); return; }
    $user_id = get_current_user_id();
    if ( ! $user_id || wclp_user_excluded( $user_id ) ) { wp_send_json_error( array( 'msg' => 'Not eligible.' ) ); return; }

    $idx   = isset( $_POST['idx'] ) ? (int) $_POST['idx'] : -1;
    $s     = wclp_settings();
    $tiers = is_array( $s['tiers'] ) ? $s['tiers'] : array();
    if ( ! isset( $tiers[ $idx ] ) ) { wp_send_json_error( array( 'msg' => 'Invalid tier.' ) ); return; }

    $tier   = $tiers[ $idx ];
    $points = wclp_get_points( $user_id );
    if ( $points < (int) $tier['points'] ) { wp_send_json_error( array( 'msg' => 'Not enough points.' ) ); return; }

    // One-time free product check
    $is_free_p_check   = ! empty( $tier['free_product'] ) && $tier['free_product'] === '1' && ! empty( $tier['free_product_id'] );
    $allow_multiple    = ! empty( $tier['free_product_allow_multiple'] ) && $tier['free_product_allow_multiple'] === '1';
    if ( $is_free_p_check && ! $allow_multiple ) {
        $existing = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
        $existing = is_array( $existing ) ? $existing : array();
        foreach ( $existing as $ec ) {
            if ( ! empty( $ec['free_product_id'] ) && (int) $ec['free_product_id'] === (int) $tier['free_product_id'] ) {
                $label = ! empty( $tier['free_product_label'] ) ? $tier['free_product_label'] : ( ! empty( $ec['free_product_name'] ) ? $ec['free_product_name'] : 'this free product' );
                wp_send_json_error( array( 'msg' => 'You have already redeemed ' . esc_html( $label ) . '. This reward can only be claimed once.' ) );
                return;
            }
        }
    }

    $code = wclp_generate_coupon( $user_id, $tier );
    if ( ! $code ) { wp_send_json_error( array( 'msg' => 'Could not create coupon.' ) ); return; }

    $new_pts  = wclp_adjust_points( $user_id, -( (int) $tier['points'] ), 'redeem', 'Redeemed ' . $tier['label'] . ': ' . $code, null );
    $expiry_d = date( 'Y-m-d', strtotime( '+' . max(1,(int)$s['coupon_expiry_days']) . ' days' ) );

    $is_free_p    = ! empty( $tier['free_product'] ) && $tier['free_product'] === '1' && ! empty( $tier['free_product_id'] );
    $fp_name      = '';
    if ( $is_free_p ) {
        $fp_obj  = wc_get_product( (int) $tier['free_product_id'] );
        $fp_name = $fp_obj ? $fp_obj->get_name() : '';
    }
    $coupon_entry = array( 'code' => $code, 'tier' => $tier['label'], 'discount' => $tier['discount'], 'discount_type' => isset($tier['discount_type']) ? $tier['discount_type'] : 'percent', 'date' => current_time( 'mysql' ), 'expiry' => $expiry_d );
    if ( $fp_name ) {
        $coupon_entry['free_product_name']  = $fp_name;
        $coupon_entry['free_product_id']    = (int) $tier['free_product_id'];
        $coupon_entry['free_product_label'] = ! empty( $tier['free_product_label'] ) ? $tier['free_product_label'] : $fp_name;
    }

    $redeemed   = get_user_meta( $user_id, '_wclp_redeemed_coupons', true );
    $redeemed   = is_array( $redeemed ) ? $redeemed : array();
    $redeemed[] = $coupon_entry;
    update_user_meta( $user_id, '_wclp_redeemed_coupons', $redeemed );

    $resp = array(
        'msg'            => 'Coupon created!',
        'code'           => $code,
        'tier'           => $tier['label'],
        'discount'       => $tier['discount'],
        'discount_type'  => isset($tier['discount_type']) ? $tier['discount_type'] : 'percent',
        'points'         => $new_pts,
        'date'           => date('M j, Y'),
        'expiry'         => date('M j, Y', strtotime($expiry_d)),
        'idx'            => $idx,
        'free_allow_multiple' => $allow_multiple ? '1' : '0',
    );
    if ( $fp_name ) {
        $fp_obj2 = wc_get_product( (int) $tier['free_product_id'] );
        $resp['free_product_name']  = $fp_name;
        $resp['free_product_label'] = ! empty( $tier['free_product_label'] ) ? $tier['free_product_label'] : $fp_name;
        $resp['free_product_url']   = $fp_obj2 ? $fp_obj2->get_permalink() : '';
    }
    wp_send_json_success( $resp );
}

/* =============================================================
   APPLY COUPON AJAX
   ============================================================= */

function wclp_ajax_apply_coupon() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wclp_nonce' ) ) {
        wp_send_json_error( array( 'msg' => 'Security check failed.' ) ); return;
    }
    $code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
    if ( ! $code || ! function_exists('WC') || ! WC()->cart ) { wp_send_json_error( array( 'msg' => 'Cart unavailable.' ) ); return; }
    if ( WC()->cart->add_discount( $code ) ) {
        wp_send_json_success( array( 'msg' => 'Coupon applied!' ) );
    } else {
        $notices = wc_get_notices( 'error' );
        $text    = ! empty( $notices ) ? wp_strip_all_tags( $notices[0]['notice'] ) : 'Could not apply coupon.';
        wc_clear_notices();
        wp_send_json_error( array( 'msg' => $text ) );
    }
}

/* =============================================================
   ENQUEUE
   ============================================================= */

function wclp_enqueue() {
    if ( ! wclp_is_enabled() ) { return; }
    $acct = function_exists( 'is_account_page' ) && is_account_page();
    // Explicitly exclude cart — is_checkout() can return true on cart in some themes
    $chkt = function_exists( 'is_checkout' ) && is_checkout()
            && ! ( function_exists( 'is_cart' ) && is_cart() )
            && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) );
    if ( ! $acct && ! $chkt ) { return; }
    wp_enqueue_style(  'wclp-css', WCLP_URL . 'assets/wclp.css',  array(), WCLP_VERSION );
    // Inject UI customization as CSS custom properties
    $s   = wclp_settings();
    $fs  = max( 11, min( 20, (int) ( $s['ui_font_size']     ?? 14 ) ) );
    $br  = max(  0, min( 30, (int) ( $s['ui_border_radius'] ?? 14 ) ) );
    $shadow = ! empty( $s['ui_card_shadow'] ) && $s['ui_card_shadow'] === '1';
    $sh  = $shadow ? '0 4px 24px rgba(0,0,0,.08)' : 'none';
    $shm = $shadow ? '0 8px 32px rgba(0,0,0,.16)' : 'none';
    $inline_css = sprintf(
        ':root{--lp-purple:%s;--lp-purple2:%s;--lp-bg:%s;--lp-border:%s;--lp-text:%s;--lp-muted:%s;--lp-hero-from:%s;--lp-hero-to:%s;--lp-r:%dpx;--lp-sh:%s;--lp-shm:%s;}.wclp-wrap,.wclp-checkout{font-size:%dpx;}',
        esc_attr( $s['ui_primary']   ?? '#cc1d3c' ),
        esc_attr( $s['ui_primary2']  ?? '#a8172f' ),
        esc_attr( $s['ui_bg']        ?? '#FFF5F7' ),
        esc_attr( $s['ui_border']    ?? '#F5C0CB' ),
        esc_attr( $s['ui_text']      ?? '#1A0008' ),
        esc_attr( $s['ui_muted']     ?? '#7A4A52' ),
        esc_attr( $s['ui_hero_from'] ?? '#cc1d3c' ),
        esc_attr( $s['ui_hero_to']   ?? '#e8556e' ),
        $br, $sh, $shm, $fs
    );
    wp_add_inline_style( 'wclp-css', $inline_css );
    wp_enqueue_script( 'wclp-js',  WCLP_URL . 'assets/wclp.js', array( 'jquery' ), WCLP_VERSION, true );
    wp_localize_script( 'wclp-js', 'wclpData', array(
        'ajax'   => admin_url( 'admin-ajax.php' ),
        'nonce'  => wp_create_nonce( 'wclp_nonce' ),
        'isAcct' => $acct ? '1' : '0',
        'isChkt' => $chkt ? '1' : '0',
    ) );
}
