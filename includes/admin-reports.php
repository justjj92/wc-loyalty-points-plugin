<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function wclp_page_reports() {
    global $wpdb;
    $table = $wpdb->prefix . 'loyalty_points_log';



    $range  = isset($_GET['range']) ? sanitize_text_field($_GET['range']) : '30';
    $days   = in_array($range, array('7','30','90','365','all')) ? $range : '30';
    $where  = $days === 'all' ? '' : $wpdb->prepare("AND created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)", (int)$days);
    $table  = $wpdb->prefix . 'loyalty_points_log';

    // ── Summary stats ─────────────────────────────────────────
    $total_earned   = (int)$wpdb->get_var("SELECT COALESCE(SUM(points),0) FROM {$table} WHERE type='earn' AND points>0 {$where}");
    $total_redeemed = abs((int)$wpdb->get_var("SELECT COALESCE(SUM(points),0) FROM {$table} WHERE type='redeem' {$where}"));
    $total_expired  = abs((int)$wpdb->get_var("SELECT COALESCE(SUM(points),0) FROM {$table} WHERE type='expire' {$where}"));
    $total_referral = (int)$wpdb->get_var("SELECT COALESCE(SUM(points),0) FROM {$table} WHERE type='referral' {$where}");
    $total_refunded = abs((int)$wpdb->get_var("SELECT COALESCE(SUM(points),0) FROM {$table} WHERE type='refund' {$where}"));

    // Outstanding points (all users)
    $outstanding = (int)$wpdb->get_var("SELECT COALESCE(SUM(meta_value),0) FROM {$wpdb->usermeta} WHERE meta_key='_wclp_points'");

    // Active coupons count
    $active_coupons = (int)$wpdb->get_var(
        "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON p.ID=pm.post_id AND pm.meta_key='_wclp_loyalty_coupon'
         WHERE p.post_type='shop_coupon' AND p.post_status='publish'"
    );

    // ── Chart data: daily points earned last N days ────────────
    $chart_days  = $days === 'all' ? 90 : min((int)$days, 90);
    $chart_rows  = $wpdb->get_results(
        "SELECT DATE(created_at) as d, SUM(points) as pts
         FROM {$table}
         WHERE type='earn' AND points>0
           AND created_at >= DATE_SUB(NOW(), INTERVAL {$chart_days} DAY)
         GROUP BY DATE(created_at)
         ORDER BY d ASC"
    );
    $chart_data  = array();
    for ( $i = $chart_days - 1; $i >= 0; $i-- ) {
        $chart_data[ date('Y-m-d', strtotime("-{$i} days")) ] = 0;
    }
    foreach ( $chart_rows as $row ) {
        if ( isset($chart_data[$row->d]) ) { $chart_data[$row->d] = (int)$row->pts; }
    }

    // ── Monthly breakdown ──────────────────────────────────────
    $monthly = $wpdb->get_results(
        "SELECT DATE_FORMAT(created_at,'%Y-%m') as month,
                SUM(CASE WHEN type='earn'    AND points>0 THEN points  ELSE 0 END) as earned,
                SUM(CASE WHEN type='redeem'              THEN -points ELSE 0 END) as redeemed
         FROM {$table}
         GROUP BY DATE_FORMAT(created_at,'%Y-%m')
         ORDER BY month DESC
         LIMIT 12"
    );

    // ── Top earners ────────────────────────────────────────────
    $top_earners = $wpdb->get_results(
        "SELECT user_id, SUM(points) as total
         FROM {$table}
         WHERE type='earn' AND points>0 {$where}
         GROUP BY user_id
         ORDER BY total DESC
         LIMIT 10"
    );

    // ── Recent redemptions ─────────────────────────────────────
    $redemptions = $wpdb->get_results(
        "SELECT l.*, u.display_name
         FROM {$table} l
         LEFT JOIN {$wpdb->users} u ON l.user_id=u.ID
         WHERE l.type='redeem' {$where}
         ORDER BY l.created_at DESC
         LIMIT 25"
    );

    // ── Referral activity ──────────────────────────────────────
    $referrals = $wpdb->get_results(
        "SELECT l.*, u.display_name
         FROM {$table} l
         LEFT JOIN {$wpdb->users} u ON l.user_id=u.ID
         WHERE l.type='referral' {$where}
         ORDER BY l.created_at DESC
         LIMIT 25"
    );

    // Format chart labels for display (show fewer labels if many days)
    $chart_labels = array_keys($chart_data);
    $chart_values = array_values($chart_data);
    $label_step   = max(1, (int)ceil(count($chart_labels)/20));
    $display_labels = array();
    foreach ($chart_labels as $i => $lbl) {
        $display_labels[] = ($i % $label_step === 0) ? date('M j', strtotime($lbl)) : '';
    }
    ?>
    <div class="wrap wclp-admin-wrap wclp-members-wrap">
      <h1>&#x1F4CA; Loyalty Points &mdash; Reports</h1>

      <!-- Range selector + Clear period -->
      <div style="margin-bottom:20px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <strong>Period:</strong>
        <?php foreach (['7'=>'Last 7 days','30'=>'Last 30 days','90'=>'Last 90 days','365'=>'Last year','all'=>'All time'] as $val=>$lbl): ?>
          <a href="<?php echo esc_url(add_query_arg('range',$val)); ?>"
             class="button <?php echo $days===$val?'button-primary':''; ?>"><?php echo esc_html($lbl); ?></a>
        <?php endforeach; ?>

      </div>

      <!-- Summary cards -->
      <div class="wclp-report-grid">
        <?php
        $stats = array(
            array('icon'=>'&#x2B06;', 'num'=>number_format($total_earned),   'lbl'=>'Points Earned',    'color'=>'#15803d'),
            array('icon'=>'&#x1F3AB;','num'=>number_format($total_redeemed), 'lbl'=>'Points Redeemed',  'color'=>'#cc1d3c'),
            array('icon'=>'&#x23F0;', 'num'=>number_format($total_expired),  'lbl'=>'Points Expired',   'color'=>'#d97706'),
            array('icon'=>'&#x1F91D;','num'=>number_format($total_referral), 'lbl'=>'Referral Points',  'color'=>'#7c3aed'),
            array('icon'=>'&#x1F4B3;','num'=>number_format($outstanding),    'lbl'=>'Outstanding Pts',  'color'=>'#0369a1'),
            array('icon'=>'&#x1F3AB;','num'=>number_format($active_coupons), 'lbl'=>'Active Coupons',   'color'=>'#be185d'),
        );
        foreach ($stats as $st): ?>
        <div class="wclp-report-card">
          <span class="wclp-report-icon"><?php echo $st['icon']; ?></span>
          <span class="wclp-report-num" style="color:<?php echo esc_attr($st['color']); ?>"><?php echo $st['num']; ?></span>
          <span class="wclp-report-lbl"><?php echo esc_html($st['lbl']); ?></span>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Points Earned Chart -->
      <div class="wclp-card">
        <h2>&#x1F4C8; Points Earned — Last <?php echo $chart_days; ?> Days</h2>
        <canvas id="wclp-chart-earned" height="80"></canvas>
      </div>

      <!-- Monthly Breakdown -->
      <div class="wclp-card">
        <h2>&#x1F4C5; Monthly Breakdown</h2>
        <table class="widefat striped" style="font-size:13px;">
          <thead><tr><th>Month</th><th>Earned</th><th>Redeemed</th><th>Net</th></tr></thead>
          <tbody>
          <?php foreach ($monthly as $row): ?>
            <tr>
              <td><?php echo esc_html(date('F Y', strtotime($row->month.'-01'))); ?></td>
              <td style="color:#15803d;font-weight:600;">+<?php echo number_format($row->earned); ?></td>
              <td style="color:#cc1d3c;font-weight:600;">-<?php echo number_format($row->redeemed); ?></td>
              <td style="font-weight:600;"><?php $net=$row->earned-$row->redeemed; echo ($net>=0?'+':'').number_format($net); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="wclp-detail-grid" style="grid-template-columns:1fr 1fr;gap:20px;">

        <!-- Top Earners -->
        <div class="wclp-card">
          <h2>&#x1F3C6; Top Earners</h2>
          <?php if (empty($top_earners)): ?>
            <p style="color:#999;">No data yet.</p>
          <?php else: ?>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>#</th><th>Customer</th><th>Points Earned</th><th>Balance</th></tr></thead>
            <tbody>
            <?php foreach ($top_earners as $i=>$row):
              $eu = get_userdata($row->user_id);
            ?>
              <tr>
                <td style="color:#999;"><?php echo $i+1; ?></td>
                <td>
                  <?php if ($eu): ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wclp-members&member='.(int)$row->user_id)); ?>">
                      <?php echo esc_html($eu->display_name); ?>
                    </a>
                  <?php else: ?>
                    User #<?php echo (int)$row->user_id; ?>
                  <?php endif; ?>
                </td>
                <td style="color:#15803d;font-weight:600;">+<?php echo number_format($row->total); ?></td>
                <td><span class="wclp-pts-pill"><?php echo number_format(wclp_get_points($row->user_id)); ?></span></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <!-- Recent Redemptions -->
        <div class="wclp-card">
          <h2>&#x1F3AB; Recent Redemptions</h2>
          <?php if (empty($redemptions)): ?>
            <p style="color:#999;">No redemptions yet.</p>
          <?php else: ?>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>Customer</th><th>Points</th><th>Note</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($redemptions as $row): ?>
              <tr>
                <td><?php echo esc_html($row->display_name ?? 'User #'.$row->user_id); ?></td>
                <td style="color:#cc1d3c;font-weight:600;"><?php echo number_format($row->points); ?></td>
                <td style="font-size:12px;"><?php echo esc_html($row->note); ?></td>
                <td style="white-space:nowrap;"><?php echo esc_html(date('M j, Y',strtotime($row->created_at))); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <!-- Referral Activity -->
        <div class="wclp-card">
          <h2>&#x1F91D; Referral Activity</h2>
          <?php if (empty($referrals)): ?>
            <p style="color:#999;">No referrals yet.</p>
          <?php else: ?>
          <table class="widefat striped" style="font-size:13px;">
            <thead><tr><th>Referrer</th><th>Points Awarded</th><th>Note</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($referrals as $row): ?>
              <tr>
                <td><?php echo esc_html($row->display_name ?? 'User #'.$row->user_id); ?></td>
                <td style="color:#7c3aed;font-weight:600;">+<?php echo number_format($row->points); ?></td>
                <td style="font-size:12px;"><?php echo esc_html($row->note); ?></td>
                <td style="white-space:nowrap;"><?php echo esc_html(date('M j, Y',strtotime($row->created_at))); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

      </div>
    </div>

    <script>
    (function(){
      var ctx = document.getElementById('wclp-chart-earned');
      if(!ctx){return;}
      var labels = <?php echo json_encode($display_labels); ?>;
      var values = <?php echo json_encode($chart_values); ?>;
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: labels,
          datasets:[{
            label: 'Points Earned',
            data: values,
            backgroundColor: 'rgba(204,29,60,0.15)',
            borderColor: '#cc1d3c',
            borderWidth: 2,
            borderRadius: 4,
          }]
        },
        options: {
          responsive: true,
          plugins: { legend:{display:false}, tooltip:{callbacks:{title:function(items){
            return <?php echo json_encode(array_values($chart_labels)); ?>[items[0].dataIndex] || '';
          }}}},
          scales: {
            x: { grid:{display:false}, ticks:{maxRotation:0,autoSkip:false} },
            y: { beginAtZero:true, ticks:{precision:0} }
          }
        }
      });
    })();


    </script>
    <?php
}
