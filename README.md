# WC Loyalty Points Plugin

A complete WooCommerce loyalty rewards plugin. No third-party dependencies.

---

## Installation

1. Upload the `wc-loyalty-points` folder to `/wp-content/plugins/`
2. Activate the plugin via **Plugins → Installed Plugins**
3. Go to **Settings → Permalinks** and click **Save Changes** (flushes rewrite rules so the account tab works)
4. Configure your tiers at **Loyalty Points → Settings**

---

## Features

### Customer-Facing
- **Account tab** — "Loyalty Points" tab in My Account with:
  - Animated points balance hero card
  - Tier cards showing progress bars, lock/unlock states
  - Multiple tiers can be unlocked simultaneously
  - Redeeming deducts points and locks tiers accordingly
  - Generated coupon cards appear below with one-click copy button
- **Checkout panel** — Appears above order notes, lets customers:
  - See their point balance
  - Apply existing unused coupon codes
  - Redeem points for a new coupon and auto-apply it in one click

### Admin
- **Loyalty Points → Settings**
  - Enable/Disable toggle (hides everything from customers when off)
  - Points-per-dollar rate
  - Add / remove / edit tiers (label, points threshold, % discount)
- **Loyalty Points → All Members**
  - Table of every user with a points balance
  - Manual point adjustment (positive or negative) with optional reason note

### Technical
- Every redemption generates a **unique coupon code** (never static)
- Coupons are restricted to the redeeming customer's email
- Coupons expire in 90 days, single-use
- Points are awarded when order status changes to **Completed**
- Points are stored in `wp_usermeta` (`_wclp_points`)
- Full history logged to `wp_loyalty_points_log` table
- Double-award prevention via order meta

---

## Tier Behavior

| State | Condition |
|-------|-----------|
| Locked (visible, greyed out) | Points < tier threshold |
| Unlocked (active) | Points ≥ tier threshold |
| After redemption | Points are deducted; tiers below new balance stay active |

Multiple tiers can be unlocked at once. Redeeming a tier deducts its point cost, which may drop the customer below other tier thresholds.

---

## File Structure

```
wc-loyalty-points/
├── wc-loyalty-points.php   ← Main plugin file
├── assets/
│   ├── wclp.css            ← Frontend styles
│   ├── wclp.js             ← Frontend JS (account + checkout)
│   ├── wclp-admin.css      ← Admin styles
│   └── wclp-admin.js       ← Admin JS (tier editor)
└── README.md
```

---

## Requirements

- WordPress 5.8+
- WooCommerce 6.0+
- PHP 7.4+
