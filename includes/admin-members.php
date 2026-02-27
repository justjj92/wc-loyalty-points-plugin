<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* =============================================================
   MEMBERS LIST PAGE
   ============================================================= */

function wclp_page_members() {
    // Route to detail page
    if ( isset( $_GET['member'] ) ) {
        wclp_page_member_detail( (int) $_GET['member'] );
        return;
    }

    // ── Handle all POST actions ───────────────────────────────
    wclp_handle_member_actions();

    // ── Fetch members ─────────────────────────────────────────
    $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';

    $args = array(
        'number'   => 2000,
        'orderby'  => 'display_name',
        'order'    => 'ASC',
        'fields'   => 'all',
        'role__in' => array( 'customer','subscriber','administrator','shop_manager','editor','author','contributor' ),
    );
    if ( $search ) {
        $args['search']         = '*'.$search.'*';
        $args['search_columns'] = array('user_login','user_email','display_name');
    }

    $all_users     = get_users($args);
    $loyalty_users = get_users( array('meta_key'=>'_wclp_points','number'=>2000,'fields'=>'all') );

    $merged = array();
    foreach ( array_merge($all_users,$loyalty_users) as $u ) { $merged[$u->ID] = $u; }
    uasort( $merged, function($a,$b){
        $pa = wclp_get_points($a->ID); $pb = wclp_get_points($b->ID);
        return $pa !== $pb ? $pb - $pa : strcmp($a->display_name,$b->display_name);
    });
    $users = array_values($merged);
    $total = count($users);

    $s = wclp_settings();
    $exc_normalized = str_replace(array("\r\n","\r","\n"),',',$s['excluded_emails']??'');
    $exc_emails     = array_filter(array_map('trim',explode(',',strtolower($exc_normalized))));
    ?>
    <div class="wrap wclp-admin-wrap wclp-members-wrap">
      <h1>&#127942; Loyalty Points &mdash; All Members</h1>

      <div class="wclp-card" style="overflow-x:auto;">
        <div class="wclp-member-toolbar">
          <form method="GET" style="display:contents;">
            <input type="hidden" name="page" value="wclp-members">
            <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search name or email&hellip;">
            <button type="submit" class="button">Search</button>
            <?php if ($search): ?><a href="<?php echo esc_url(admin_url('admin.php?page=wclp-members')); ?>" class="button">Clear</a><?php endif; ?>
          </form>
          <span class="wclp-member-count"><?php echo number_format($total); ?> member<?php echo $total!==1?'s':''; ?></span>
        </div>

        <?php if ( empty($users) ) : ?>
          <p>No members found.</p>
        <?php else : ?>
        <table class="wp-list-table widefat striped wclp-members-tbl" style="table-layout:fixed;">
          <colgroup>
            <col style="width:16%"><col style="width:18%"><col style="width:8%">
            <col style="width:14%"><col style="width:17%"><col style="width:10%">
            <col style="width:10%"><col style="width:7%">
          </colgroup>
          <thead>
            <tr>
              <th>Customer</th><th>Email</th><th>Points</th>
              <th>Adjust</th><th>Birthday</th><th>Referral Code</th>
              <th>Status</th><th>Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ( $users as $u ) :
            $pts          = wclp_get_points($u->ID);
            $excluded_m   = (bool) get_user_meta($u->ID,'_wclp_excluded',true);
            $excluded_l   = in_array(strtolower($u->user_email),$exc_emails,true);
            $excluded     = $excluded_m || $excluded_l;
            $bday         = get_user_meta($u->ID,'_wclp_birthday',true);
            $ref_code     = wclp_get_referral_code($u->ID);
            $role         = !empty($u->roles) ? $u->roles[0] : '';
          ?>
            <tr class="<?php echo $excluded?'wclp-row-excluded':''; ?>">
              <td>
                <strong><?php echo esc_html($u->display_name); ?></strong><br>
                <small class="wclp-role-badge"><?php echo esc_html($role); ?></small>
              </td>
              <td style="word-break:break-all;font-size:12px;"><?php echo esc_html($u->user_email); ?></td>
              <td>
                <?php if ($excluded_l): ?>
                  <span class="wclp-excluded-pill wclp-excluded-list" title="Excluded via email list">List</span>
                <?php elseif ($excluded_m): ?>
                  <span class="wclp-excluded-pill" title="Excluded via toggle">Excl.</span>
                <?php elseif ($pts > 0): ?>
                  <span class="wclp-pts-pill"><?php echo number_format($pts); ?></span>
                <?php else: ?>
                  <span class="wclp-pts-zero">0</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!$excluded): ?>
                <form method="POST" class="wclp-inline-form">
                  <?php wp_nonce_field('wclp_do_adjust'); ?>
                  <input type="hidden" name="uid" value="<?php echo (int)$u->ID; ?>">
                  <input type="number" name="delta" placeholder="±pts" style="width:62px;" class="small-text" required>
                  <input type="text" name="note" placeholder="Reason" style="width:80px;" class="small-text">
                  <button type="submit" name="wclp_do_adjust" class="button button-small">+/-</button>
                </form>
                <?php endif; ?>
              </td>
              <td>
                <form method="POST" class="wclp-inline-form">
                  <?php wp_nonce_field('wclp_set_bday'); ?>
                  <input type="hidden" name="uid" value="<?php echo (int)$u->ID; ?>">
                  <input type="date" name="bday" value="<?php echo esc_attr($bday); ?>" max="<?php echo date('Y-m-d'); ?>" style="width:130px;" class="small-text">
                  <button type="submit" name="wclp_set_bday" class="button button-small">Set</button>
                </form>
              </td>
              <td>
                <code style="font-size:11px;background:#f5f5f5;padding:2px 6px;border-radius:4px;"><?php echo esc_html($ref_code); ?></code>
              </td>
              <td>
                <form method="POST" class="wclp-inline-form">
                  <?php wp_nonce_field('wclp_toggle_exclude'); ?>
                  <input type="hidden" name="uid" value="<?php echo (int)$u->ID; ?>">
                  <?php if ($excluded_m): ?>
                    <button type="submit" name="wclp_toggle_exclude" class="button button-small wclp-btn-enroll">Re-enroll</button>
                  <?php elseif (!$excluded_l): ?>
                    <button type="submit" name="wclp_toggle_exclude" class="button button-small wclp-btn-exclude">Exclude</button>
                  <?php else: ?>
                    <span style="font-size:11px;color:#c2410c;">Via list</span>
                  <?php endif; ?>
                </form>
              </td>
              <td>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wclp-members&member='.(int)$u->ID)); ?>" class="button button-small">&#x1F4C4; View</a>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>
    <?php
}

/* =============================================================
   SHARED ACTION HANDLER — used by both list and detail pages
   ============================================================= */

function wclp_handle_member_actions() {
    if ( isset( $_POST['wclp_do_adjust'] ) && check_admin_referer( 'wclp_do_adjust' ) ) {
        $uid   = (int) ( isset($_POST['uid']) ? $_POST['uid'] : 0 );
        $delta = (int) ( isset($_POST['delta']) ? $_POST['delta'] : 0 );
        $note  = sanitize_text_field( isset($_POST['note']) && $_POST['note'] !== '' ? $_POST['note'] : 'Admin adjustment' );
        if ( $uid && $delta !== 0 ) {
            wclp_adjust_points( $uid, $delta, 'manual', $note, null );
            $u   = get_userdata($uid);
            $new = wclp_get_points($uid);
            echo '<div class="notice notice-success is-dismissible"><p>Updated <strong>'
                . esc_html($u ? $u->display_name : '#'.$uid)
                . '</strong> &mdash; new balance: <strong>' . number_format($new) . ' pts</strong>.</p></div>';
        }
    }

    if ( isset( $_POST['wclp_toggle_exclude'] ) && check_admin_referer( 'wclp_toggle_exclude' ) ) {
        $uid = (int) ( isset($_POST['uid']) ? $_POST['uid'] : 0 );
        if ( $uid ) {
            $exc = get_user_meta($uid,'_wclp_excluded',true);
            if ($exc) { delete_user_meta($uid,'_wclp_excluded'); $msg = 'Re-enrolled in loyalty program.'; }
            else      { update_user_meta($uid,'_wclp_excluded','1'); $msg = 'Excluded from loyalty program.'; }
            $u = get_userdata($uid);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($msg) . ' (' . esc_html($u?$u->display_name:'#'.$uid) . ')</p></div>';
        }
    }

    if ( isset( $_POST['wclp_set_bday'] ) && check_admin_referer( 'wclp_set_bday' ) ) {
        $uid = (int) ( isset($_POST['uid']) ? $_POST['uid'] : 0 );
        $dob = sanitize_text_field( isset($_POST['bday']) ? $_POST['bday'] : '' );
        if ( $uid && $dob ) {
            update_user_meta($uid,'_wclp_birthday',$dob);
            $u = get_userdata($uid);
            echo '<div class="notice notice-success is-dismissible"><p>Birthday updated for <strong>' . esc_html($u?$u->display_name:'#'.$uid) . '</strong>.</p></div>';
        }
    }

    if ( isset( $_POST['wclp_backfill'] ) && check_admin_referer( 'wclp_backfill' ) ) {
        $uid = (int) ( isset($_POST['uid']) ? $_POST['uid'] : 0 );
        if ( $uid ) {
            $total = wclp_backfill_points($uid);
            $u     = get_userdata($uid);
            if ( $total > 0 ) {
                echo '<div class="notice notice-success is-dismissible"><p>Backfilled <strong>' . number_format($total) . ' pts</strong> for <strong>' . esc_html($u?$u->display_name:'#'.$uid) . '</strong> from past orders.</p></div>';
            } else {
                echo '<div class="notice notice-warning is-dismissible"><p>No new orders found to backfill for <strong>' . esc_html($u?$u->display_name:'#'.$uid) . '</strong>. All completed orders may already have points assigned.</p></div>';
            }
        }
    }

    if ( isset( $_POST['wclp_del_coupon'] ) && check_admin_referer( 'wclp_del_coupon' ) ) {
        $uid  = (int) ( isset($_POST['uid']) ? $_POST['uid'] : 0 );
        $code = sanitize_text_field( isset($_POST['coupon_code']) ? $_POST['coupon_code'] : '' );
        if ( $uid && $code ) {
            wclp_delete_coupon($code,$uid);
            echo '<div class="notice notice-success is-dismissible"><p>Coupon <strong>' . esc_html($code) . '</strong> deleted.</p></div>';
        }
    }
}

/* =============================================================
   BACKFILL — robust cross-version implementation
   ============================================================= */

function wclp_backfill_points( $user_id ) {
    $s    = wclp_settings();
    $rate = max(1,(int)$s['points_rate']);

    // Try wc_get_orders first, fall back to get_posts for older WC versions
    $order_ids = array();

    if ( function_exists('wc_get_orders') ) {
        $orders = wc_get_orders( array(
            'customer_id' => $user_id,
            'status'      => array('wc-completed'),
            'limit'       => -1,
            'return'      => 'ids',
        ) );
        if ( is_array($orders) ) {
            $order_ids = $orders;
        }
    }

    // Fallback: query posts table directly
    if ( empty($order_ids) ) {
        global $wpdb;
        $order_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
             WHERE p.post_type IN ('shop_order','woocommerce_order')
               AND p.post_status = 'wc-completed'
               AND pm.meta_key = '_customer_user'
               AND pm.meta_value = %d",
            $user_id
        ) );
    }

    // Also check HPOS (WooCommerce High Performance Order Storage)
    if ( empty($order_ids) ) {
        global $wpdb;
        $hpos_table = $wpdb->prefix . 'wc_orders';
        if ( $wpdb->get_var("SHOW TABLES LIKE '{$hpos_table}'") === $hpos_table ) {
            $order_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT id FROM {$hpos_table}
                 WHERE customer_id = %d AND status = 'wc-completed'",
                $user_id
            ) );
        }
    }

    if ( empty($order_ids) ) { return 0; }

    $total_pts = 0;
    foreach ( $order_ids as $oid ) {
        $oid = (int) $oid;
        if ( get_post_meta($oid,'_wclp_awarded',true) ) { continue; }

        // Try to get the order object for accurate subtotal
        $order    = function_exists('wc_get_order') ? wc_get_order($oid) : null;
        $subtotal = 0;

        if ( $order ) {
            $subtotal = max(0,(float)$order->get_subtotal()-(float)$order->get_total_discount());
        } else {
            // Fallback to post meta
            $subtotal = (float) get_post_meta($oid,'_order_subtotal',true);
            $discount = (float) get_post_meta($oid,'_order_discount',true);
            $subtotal = max(0,$subtotal - $discount);
        }

        $pts = (int) floor($subtotal * $rate);
        if ($pts < 1) { continue; }

        wclp_adjust_points($user_id,$pts,'backfill','Backfilled from Order #'.$oid,$oid);
        update_post_meta($oid,'_wclp_awarded',$pts);
        $total_pts += $pts;
    }

    return $total_pts;
}

/* =============================================================
   MEMBER DETAIL PAGE
   ============================================================= */

function wclp_page_member_detail( $user_id ) {
    global $wpdb;

    $u = get_userdata($user_id);
    if ( ! $u ) { echo '<div class="wrap"><p>User not found.</p></div>'; return; }

    // Handle ALL actions (shared handler covers adjust, backfill, exclude, bday, coupon delete)
    wclp_handle_member_actions();

    // Re-fetch points AFTER any action has been applied
    $pts      = wclp_get_points($user_id);
    $s        = wclp_settings();
    $ref_code = wclp_get_referral_code($user_id);
    $refs     = get_user_meta($user_id,'_wclp_referrals',true);
    $refs     = is_array($refs) ? $refs : array();

    // Point history — fresh query after any adjustments
    $log = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}loyalty_points_log WHERE user_id = %d ORDER BY created_at DESC LIMIT 100",
        $user_id
    ) );

    $redeemed = get_user_meta($user_id,'_wclp_redeemed_coupons',true);
    $redeemed = is_array($redeemed) ? $redeemed : array();

    $orders = array();
    if ( function_exists('wc_get_orders') ) {
        $orders = wc_get_orders( array(
            'customer_id' => $user_id,
            'limit'       => 50,
            'orderby'     => 'date',
            'order'       => 'DESC',
        ) );
    }

    // Fallback for orders
    if ( empty($orders) ) {
        global $wpdb;
        $oids = $wpdb->get_col( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON p.ID=pm.post_id
             WHERE p.post_type IN ('shop_order','woocommerce_order')
               AND pm.meta_key='_customer_user' AND pm.meta_value=%d
             ORDER BY p.post_date DESC LIMIT 50",
            $user_id
        ) );
        foreach ( $oids as $oid ) {
            $o = wc_get_order((int)$oid);
            if ($o) { $orders[] = $o; }
        }
    }

    $back_url = admin_url('admin.php?page=wclp-members');
    // Preserve member param on form submissions so we stay on detail page
    $self_url = admin_url('admin.php?page=wclp-members&member='.(int)$user_id);
    ?>
    <div class="wrap wclp-admin-wrap wclp-members-wrap">
      <h1>
        <a href="<?php echo esc_url($back_url); ?>" class="button" style="margin-right:12px;">&#8592; Members</a>
        &#127942; <?php echo esc_html($u->display_name); ?>
        <span style="font-size:14px;font-weight:400;color:#999;margin-left:8px;"><?php echo esc_html($u->user_email); ?></span>
      </h1>

      <!-- Summary row -->
      <div class="wclp-detail-summary">
        <div class="wclp-detail-stat">
          <span class="wclp-detail-stat-num" style="color:#cc1d3c;"><?php echo number_format($pts); ?></span>
          <span class="wclp-detail-stat-lbl">Current Points</span>
        </div>
        <div class="wclp-detail-stat">
          <span class="wclp-detail-stat-num"><?php echo count($orders); ?></span>
          <span class="wclp-detail-stat-lbl">Orders</span>
        </div>
        <div class="wclp-detail-stat">
          <span class="wclp-detail-stat-num"><?php echo count($redeemed); ?></span>
          <span class="wclp-detail-stat-lbl">Coupons Generated</span>
        </div>
        <div class="wclp-detail-stat">
          <span class="wclp-detail-stat-num"><?php echo count($refs); ?></span>
          <span class="wclp-detail-stat-lbl">Referrals Made</span>
        </div>
        <div class="wclp-detail-stat">
          <code style="font-size:15px;background:#fff0f3;padding:4px 10px;border-radius:6px;color:#cc1d3c;"><?php echo esc_html($ref_code); ?></code>
          <span class="wclp-detail-stat-lbl">Referral Code</span>
        </div>
      </div>

      <!-- Quick actions — POST back to same detail page URL -->
      <div class="wclp-card" style="padding:16px 24px;">
        <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
          <form method="POST" action="<?php echo esc_url($self_url); ?>" style="display:flex;gap:6px;align-items:center;">
            <?php wp_nonce_field('wclp_do_adjust'); ?>
            <input type="hidden" name="uid" value="<?php echo (int)$user_id; ?>">
            <strong style="margin-right:4px;">Adjust Points:</strong>
            <input type="number" name="delta" placeholder="e.g. 50 or -50" class="small-text" style="width:110px;" required>
            <input type="text" name="note" placeholder="Reason" class="regular-text" style="width:160px;">
            <button type="submit" name="wclp_do_adjust" class="button">Apply</button>
          </form>
          <span style="color:#ccc;">|</span>
          <form method="POST" action="<?php echo esc_url($self_url); ?>" style="display:flex;gap:6px;align-items:center;">
            <?php wp_nonce_field('wclp_backfill'); ?>
            <input type="hidden" name="uid" value="<?php echo (int)$user_id; ?>">
            <button type="submit" name="wclp_backfill" class="button"
              onclick="return confirm('Scan all past completed orders and award points for any not yet counted?');">
              &#x1F4E6; Backfill Past Orders
            </button>
          </form>
          <span style="color:#ccc;">|</span>
          <a href="<?php echo esc_url(get_edit_user_link($user_id)); ?>" class="button">&#9998; Edit User Profile</a>
        </div>
      </div>

      <div class="wclp-detail-grid">

        <!-- Point History -->
        <div class="wclp-card wclp-detail-card">
          <h2>&#x1F4C8; Point History</h2>
          <?php if ( empty($log) ) : ?>
            <p style="color:#999;">No point activity yet.</p>
          <?php else : ?>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>Date</th><th>Type</th><th>Points</th><th>Note</th><th>Order</th></tr></thead>
            <tbody>
            <?php foreach ($log as $row) :
              $pos = $row->points > 0;
            ?>
              <tr>
                <td style="white-space:nowrap;"><?php echo esc_html(date('M j, Y', strtotime($row->created_at))); ?></td>
                <td><span class="wclp-log-type wclp-log-<?php echo esc_attr($row->type); ?>"><?php echo esc_html(ucfirst($row->type)); ?></span></td>
                <td style="font-weight:700;color:<?php echo $pos?'#15803d':'#b91c1c'; ?>">
                  <?php echo $pos?'+':''; echo number_format($row->points); ?>
                </td>
                <td style="font-size:12px;"><?php echo esc_html($row->note); ?></td>
                <td>
                  <?php if ($row->order_id) : ?>
                    <a href="<?php echo esc_url(admin_url('post.php?post='.$row->order_id.'&action=edit')); ?>">#<?php echo (int)$row->order_id; ?></a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <!-- Coupons -->
        <div class="wclp-card wclp-detail-card">
          <h2>&#x1F3AB; Coupons</h2>
          <?php if ( empty($redeemed) ) : ?>
            <p style="color:#999;">No coupons generated yet.</p>
          <?php else : ?>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>Code</th><th>Discount</th><th>Tier</th><th>Expires</th><th>Status</th><th>Delete</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($redeemed) as $c) :
              $is_used    = !empty($c['used']);
              $exp        = !empty($c['expiry']) ? $c['expiry'] : null;
              $is_expired = $exp && $exp < date('Y-m-d') && !$is_used;
            ?>
              <tr style="<?php echo $is_used||$is_expired?'opacity:.6':''; ?>">
                <td><code style="font-size:11px;"><?php echo esc_html($c['code']); ?></code></td>
                <td><?php echo esc_html($c['discount']); ?>%</td>
                <td><?php echo esc_html(isset($c['tier'])?$c['tier']:'—'); ?></td>
                <td><?php echo $exp ? esc_html(date('M j, Y',strtotime($exp))) : '—'; ?></td>
                <td>
                  <?php if ($is_used): ?>
                    <span class="wclp-log-type wclp-log-redeem">Used</span>
                  <?php elseif ($is_expired): ?>
                    <span class="wclp-log-type" style="background:#fee2e2;color:#991b1b;">Expired</span>
                  <?php else: ?>
                    <span class="wclp-log-type wclp-log-earn">Active</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!$is_used) : ?>
                  <form method="POST" action="<?php echo esc_url($self_url); ?>" style="display:inline;">
                    <?php wp_nonce_field('wclp_del_coupon'); ?>
                    <input type="hidden" name="uid" value="<?php echo (int)$user_id; ?>">
                    <input type="hidden" name="coupon_code" value="<?php echo esc_attr($c['code']); ?>">
                    <button type="submit" name="wclp_del_coupon" class="button button-small wclp-rm-tier"
                      onclick="return confirm('Delete coupon <?php echo esc_attr($c['code']); ?>? This cannot be undone.');">
                      &#x1F5D1;
                    </button>
                  </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <!-- Purchase History -->
        <div class="wclp-card wclp-detail-card">
          <h2>&#x1F6D2; Purchase History</h2>
          <?php if ( empty($orders) ) : ?>
            <p style="color:#999;">No orders found.</p>
          <?php else : ?>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>Order</th><th>Date</th><th>Total</th><th>Status</th><th>Points</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $order) :
              $oid     = $order->get_id();
              $awarded = (int)get_post_meta($oid,'_wclp_awarded',true);
              $status  = $order->get_status();
            ?>
              <tr>
                <td><a href="<?php echo esc_url(admin_url('post.php?post='.$oid.'&action=edit')); ?>">#<?php echo $oid; ?></a></td>
                <td style="white-space:nowrap;"><?php echo esc_html(date('M j, Y', strtotime($order->get_date_created()))); ?></td>
                <td><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
                <td><span class="wclp-log-type wclp-log-<?php echo esc_attr($status); ?>" style="text-transform:capitalize;"><?php echo esc_html($status); ?></span></td>
                <td>
                  <?php if ($awarded): ?>
                    <span style="color:#15803d;font-weight:600;">+<?php echo number_format($awarded); ?></span>
                  <?php else: ?>
                    <span style="color:#999;">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <!-- Referrals -->
        <?php if (!empty($refs)) : ?>
        <div class="wclp-card wclp-detail-card">
          <h2>&#x1F91D; Referral History</h2>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>Referred User</th><th>Date</th><th>Points Earned</th></tr></thead>
            <tbody>
            <?php foreach ($refs as $r) :
              $ru = get_userdata($r['user_id']);
            ?>
              <tr>
                <td><?php echo esc_html($ru?$ru->display_name:'User #'.$r['user_id']); ?></td>
                <td><?php echo esc_html(date('M j, Y',strtotime($r['date']))); ?></td>
                <td style="color:#15803d;font-weight:600;">+<?php echo number_format($r['points']); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>

      </div><!-- /.wclp-detail-grid -->
    </div>
    <?php
}
