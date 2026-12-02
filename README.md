# BTH CBT Manager

A Computer-Based Testing (CBT) management system for **Boki Technology Hub**, delivered as a WordPress plugin. It provides exam management, a question bank, AI-assisted topic classification, subscription billing via Paystack, student authentication, and front-end shortcodes for a complete exam experience.

- **Version:** 1.0.0
- **Author:** Boki Technology Hub
- **Text Domain:** `bth-cbt-manager`

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later (8.x recommended)
- A [Paystack](https://paystack.com/) account (for subscription payments)

## Installation

1. Copy the `bth-cbt-manager` folder into `wp-content/plugins/`.
2. Activate **BTH CBT Manager** under **Plugins** in wp-admin.
3. Open **BTH CBT** in the admin menu to configure exams, questions, and subscription plans.

Or clone directly into your plugins directory:

```
cd wp-content/plugins
git clone https://github.com/Anongomkende/BTH-CBT-Manager-plugin.git bth-cbt-manager
```

## Shortcodes

### Student experience

| Shortcode                         | Purpose                                                                                                                                                                                                         |
| --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `[bth_cbt_examination]`           | Renders the exam interface (question flow, timer, save-answer).                                                                                                                                                 |
| `[bth_cbt_study]`                 | "Study Past Questions" launcher. Filters by subject, exam type, year, question type, and topic, then starts a practice session. Free users are limited to the most recent years; subscribers unlock every year. |
| `[bth_cbt_subscription_plans]`    | Lists subscription plans and starts Paystack checkout.                                                                                                                                                          |
| `[bth_cbt_subscription_status]`   | Shows the student's subscription details (plan, status, expiry).                                                                                                                                                |
| `[bth_cbt_subscription_required]` | Access-wall notice shown to users without an active subscription.                                                                                                                                               |

### Authentication

| Shortcode          | Purpose                                                                            |
| ------------------ | ---------------------------------------------------------------------------------- |
| `[bth_cbt_login]`  | Front-end login form. Supports `redirect`, `title`, and `button` attributes.       |
| `[bth_cbt_signup]` | Front-end registration form. Creates a `subscriber` account and signs the user in. |

### Header / navigation

These are designed for the site header and adapt to the viewer's login state.

| Shortcode                                          | Purpose                                                                                                               |
| -------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `[bth_cbt_account_bar]`                            | Logged out: **Login** + **Sign Up**. Logged in: subscription badge, account link, **Log Out**.                        |
| `[bth_cbt_member_nav]`                             | Member-only menu (**Home · Study Past Questions · Examinations · My Account · Log Out**). Renders nothing for guests. |
| `[bth_cbt_guest_only] ... [/bth_cbt_guest_only]`   | Wraps content shown only to logged-out visitors.                                                                      |
| `[bth_cbt_member_only] ... [/bth_cbt_member_only]` | Wraps content shown only to logged-in users.                                                                          |

CSS helper classes are also available for page builders (Elementor, block editor):

- `bth-cbt-guest-only` — element hidden once the user logs in
- `bth-cbt-member-only` — element hidden for logged-out visitors

## Recommended pages

Create pages with the following slugs. The shortcodes and header links use these by default.

| Page                 | Slug              | Shortcode                       |
| -------------------- | ----------------- | ------------------------------- |
| Login                | `login`           | `[bth_cbt_login]`               |
| Sign Up              | `sign-up`         | `[bth_cbt_signup]`              |
| Subscribe            | `subscribe`       | `[bth_cbt_subscription_plans]`  |
| My Subscription      | `my-subscription` | `[bth_cbt_subscription_status]` |
| Study Past Questions | `study`           | `[bth_cbt_study]`               |
| Examinations         | `examinations`    | `[bth_cbt_examination]`         |

To use different slugs without editing code, add a filter in your theme or a snippet:

```php
add_filter( 'bth_cbt_page_slugs', function ( $slugs ) {
    $slugs['login']   = 'student-login';
    $slugs['signup']  = 'student-signup';
    return $slugs;
} );
```

Available slug keys: `home`, `login`, `signup`, `subscribe`, `account`, `exam`, `study`, `dashboard`.

## Access control

- Users with the `manage_options` capability (administrators) always have access.
- Students require an **active** subscription row with a `grace_expiry_date` in the future.
- **Study Past Questions** is freemium: users without an active subscription are limited to the 2 most recent exam years (tunable via the `bth_cbt_free_year_limit` filter); subscribers unlock all years. The limit is enforced server-side.
- Access is keyed to the WordPress user ID in the custom `{prefix}bth_cbt_subscriptions` table.
- Non-administrators are redirected away from wp-admin to the front end; AJAX, REST, cron, and `admin-post.php` endpoints (used by the exam and Paystack flows) are excluded so they keep working.

## Subscriptions

Subscription plans and the grace period are stored as WordPress options and managed under **BTH CBT &rarr; Subscriptions**. Payments are processed through Paystack; the callback re-verifies each transaction (amount, email, currency) before activating a subscription.

### Configuring Paystack

Go to **BTH CBT &rarr; Paystack** and paste your Paystack secret key (`sk_test_...` for testing, `sk_live_...` for live). The key is stored in the WordPress database.

The plugin also honours the `BTH_CBT_PAYSTACK_SECRET_KEY` constant in `wp-config.php` &mdash; if present, it takes precedence over the saved setting. Verify the connection from **BTH CBT &rarr; Paystack Test**.

## Project structure

```
bth-cbt-manager/
├── bth-cbt-manager.php        # Plugin bootstrap, constants, module loader
├── includes/
│   ├── exam-management.php
│   ├── topic-management.php
│   ├── question-bank.php
│   ├── question-settings.php
│   ├── ai-topic-classification.php
│   ├── import-questions.php
│   ├── question-parser.php
│   ├── question-review.php
│   ├── question-review-dashboard.php
│   ├── question-import-handler.php
│   ├── subscription-management.php
│   ├── subscription-database.php
│   ├── subscriber-management.php
│   ├── paystack-integration.php
│   ├── paystack-settings.php
│   ├── subscription-checkout.php
│   ├── payment-verification.php
│   ├── subscription-status.php
│   ├── subscription-access.php
│   ├── student-auth.php
│   ├── student-account-bar.php
│   ├── student-study.php
│   └── student-examination.php
└── .gitignore
```

## Security notes

- All front-end forms use nonces, safe redirects (`wp_validate_redirect` / `wp_safe_redirect`), and escaped output.
- Login errors are generic to prevent account enumeration.
- Registration uses a honeypot field and enforces an 8-character minimum password.

## License

Proprietary. © Boki Technology Hub. All rights reserved.
