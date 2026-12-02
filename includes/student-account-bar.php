<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * BTH CBT Front-end Account Bar.
 *
 * Shortcode: [bth_cbt_account_bar]
 *
 * A state-aware header element. Place it in any header (Site Editor
 * Shortcode block, Elementor Shortcode widget, or a theme position)
 * and it renders the correct links for the current visitor:
 *
 *   - Logged out                       : Login + Sign Up
 *   - Logged in, active subscription   : access badge + My Account + Log Out
 *   - Logged in, no subscription       : Subscribe + My Account + Log Out
 *
 * The account bar is fully filterable so the page slugs can be
 * overridden without modifying plugin code.
 */


/**
 * Get the URL of a CBT page by its logical name.
 *
 * Override any slug with the bth_cbt_page_slug_{name} filter,
 * or override the whole URL with bth_cbt_page_url_{name}.
 *
 * @param string $name One of: home, login, signup, subscribe, account,
 *                     exam, study, dashboard.
 *
 * @return string
 */
function bth_cbt_get_page_url($name)
{

    $slugs = apply_filters(
        'bth_cbt_page_slugs',
        array(
            'home'      => '',
            'login'     => 'login',
            'signup'    => 'sign-up',
            'subscribe' => 'subscribe',
            'account'   => 'my-subscription',
            'exam'      => 'examinations',
            'study'     => 'study',
            'dashboard' => '',
        )
    );

    $slug = isset($slugs[$name]) ? $slugs[$name] : '';

    $url = empty($slug) ? home_url('/') : home_url('/' . $slug . '/');

    return apply_filters('bth_cbt_page_url_' . $name, $url);
}


/**
 * Get the access badge for a logged-in student.
 *
 * Returns an array describing the student's subscription state
 * so the bar can show an appropriate pill.
 *
 * @param int $user_id WordPress user ID.
 *
 * @return array {
 *     @type string $label  Badge text.
 *     @type string $class  CSS class: active, grace, expired, none.
 *     @type string $days   Remaining days (empty if not applicable).
 * }
 */
function bth_cbt_get_student_access_badge($user_id)
{

    $access = array(
        'label' => 'No Access',
        'class' => 'none',
        'days'  => '',
    );

    if (
        ! function_exists('bth_cbt_student_has_subscription_access')
        || ! bth_cbt_student_has_subscription_access($user_id)
    ) {
        return $access;
    }

    $subscription = function_exists(
        'bth_cbt_get_student_latest_subscription'
    )
        ? bth_cbt_get_student_latest_subscription($user_id)
        : null;

    if (empty($subscription)) {
        $access['label'] = 'Access';
        $access['class'] = 'active';
        return $access;
    }

    if (is_object($subscription)) {
        $subscription = get_object_vars($subscription);
    }

    $now    = current_time('timestamp', true);
    $expiry = ! empty($subscription['expiry_date'])
        ? strtotime($subscription['expiry_date'])
        : false;
    $grace  = ! empty($subscription['grace_expiry_date'])
        ? strtotime($subscription['grace_expiry_date'])
        : false;

    if ($expiry && $expiry >= $now) {

        $days = max(
            0,
            (int) ceil(($expiry - $now) / DAY_IN_SECONDS)
        );

        $access['label'] = 0 === $days
            ? 'Access expires today'
            : $days . ' days left';
        $access['class'] = 'active';
        $access['days']  = (string) $days;
    } elseif ($grace && $grace >= $now) {

        $days = max(
            0,
            (int) ceil(($grace - $now) / DAY_IN_SECONDS)
        );

        $access['label'] = 'Grace: ' . $days . ' days';
        $access['class'] = 'grace';
        $access['days']  = (string) $days;
    }

    return $access;
}


/**
 * Render the account bar styles once per request.
 *
 * @return void
 */
function bth_cbt_print_account_bar_styles()
{

    static $printed = false;

    if ($printed) {
        return;
    }

    $printed = true;

?>

    <style>
        .bth-cbt-account-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
            font-family: inherit;
        }

        .bth-cbt-account-bar a {
            text-decoration: none;
        }

        .bth-cbt-account-bar .bth-cbt-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 20px;
            border-radius: 999px;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.4;
            border: 2px solid transparent;
            cursor: pointer;
            white-space: nowrap;
            transition: background .2s ease, color .2s ease,
                border-color .2s ease;
        }

        .bth-cbt-account-bar .bth-cbt-btn-login {
            border-color: #1C4668;
            color: #1C4668;
            background: transparent;
        }

        .bth-cbt-account-bar .bth-cbt-btn-login:hover {
            background: #1C4668;
            color: #FFFFFF;
        }

        .bth-cbt-account-bar .bth-cbt-btn-primary {
            background: #F97316;
            color: #FFFFFF;
        }

        .bth-cbt-account-bar .bth-cbt-btn-primary:hover {
            background: #EA580C;
        }

        .bth-cbt-account-bar .bth-cbt-btn-outline {
            border-color: #1C4668;
            color: #1C4668;
            background: transparent;
        }

        .bth-cbt-account-bar .bth-cbt-btn-outline:hover {
            background: #1C4668;
            color: #FFFFFF;
        }

        .bth-cbt-account-bar .bth-cbt-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.4;
            white-space: nowrap;
        }

        .bth-cbt-account-bar .bth-cbt-badge.active {
            background: #DCFCE7;
            color: #166534;
        }

        .bth-cbt-account-bar .bth-cbt-badge.grace {
            background: #FFF7ED;
            color: #C2410C;
        }

        .bth-cbt-account-bar .bth-cbt-badge.expired {
            background: #FEE2E2;
            color: #991B1B;
        }

        .bth-cbt-account-bar .bth-cbt-badge.none {
            background: #E2E8F0;
            color: #475569;
        }

        .bth-cbt-account-bar .bth-cbt-logout {
            color: #64748B;
            font-size: 14px;
            font-weight: 600;
        }

        .bth-cbt-account-bar .bth-cbt-logout:hover {
            color: #1C4668;
        }

        @media (max-width: 600px) {

            .bth-cbt-account-bar .bth-cbt-btn {
                padding: 8px 16px;
                font-size: 13px;
            }

        }
    </style>

<?php

}


/**
 * Render the account bar shortcode.
 *
 * [bth_cbt_account_bar]
 *
 * @return string
 */
function bth_cbt_account_bar_shortcode()
{

    bth_cbt_print_account_bar_styles();

    ob_start();

?>

    <div class="bth-cbt-account-bar">

        <?php if (! is_user_logged_in()) : ?>

            <a class="bth-cbt-btn bth-cbt-btn-login"
                href="<?php echo esc_url(bth_cbt_get_page_url('login')); ?>">
                <?php esc_html_e('Login', 'bth-cbt-manager'); ?>
            </a>

            <a class="bth-cbt-btn bth-cbt-btn-primary"
                href="<?php echo esc_url(bth_cbt_get_page_url('signup')); ?>">
                <?php esc_html_e('Sign Up', 'bth-cbt-manager'); ?>
            </a>

        <?php else : ?>

            <?php
            $user_id = get_current_user_id();
            $badge   = bth_cbt_get_student_access_badge($user_id);

            $logout_redirect = function_exists('bth_cbt_get_auth_return_url')
                ? bth_cbt_get_auth_return_url()
                : home_url('/');

            $logout = wp_logout_url($logout_redirect);
            ?>

            <span class="bth-cbt-badge
                <?php echo esc_attr($badge['class']); ?>">
                <?php echo esc_html($badge['label']); ?>
            </span>

            <a class="bth-cbt-btn bth-cbt-btn-outline"
                href="<?php echo esc_url(bth_cbt_get_page_url('account')); ?>">
                <?php esc_html_e('My Account', 'bth-cbt-manager'); ?>
            </a>

            <?php if ('none' === $badge['class']) : ?>

                <a class="bth-cbt-btn bth-cbt-btn-primary"
                    href="<?php echo esc_url(
                                bth_cbt_get_page_url('subscribe')
                            ); ?>">
                    <?php esc_html_e('Subscribe', 'bth-cbt-manager'); ?>
                </a>

            <?php endif; ?>

            <a class="bth-cbt-logout"
                href="<?php echo esc_url($logout); ?>">
                <?php esc_html_e('Log Out', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

    </div>

<?php

    return ob_get_clean();
}


add_shortcode(
    'bth_cbt_account_bar',
    'bth_cbt_account_bar_shortcode'
);


/**
 * Print conditional-visibility helpers site-wide.
 *
 * WordPress adds the `logged-in` class to <body> for authenticated
 * users. These classes let any builder (Elementor, Site Editor, or
 * plain HTML) hide an element based on login state:
 *
 *   .bth-cbt-guest-only  -> visible only to logged-out visitors
 *   .bth-cbt-member-only -> visible only to logged-in users
 *
 * Apply the class to an Elementor element via Advanced > CSS Classes,
 * or to any block via Additional CSS class(es).
 *
 * @return void
 */
function bth_cbt_print_visibility_styles()
{

    static $printed = false;

    if ($printed) {
        return;
    }

    $printed = true;

?>

    <style>
        body.logged-in .bth-cbt-guest-only,
        body.logged-in .bth-cbt-hide-when-logged-in {
            display: none !important;
        }

        body:not(.logged-in) .bth-cbt-member-only,
        body:not(.logged-in) .bth-cbt-hide-when-logged-out {
            display: none !important;
        }
    </style>

<?php

}

add_action('wp_head', 'bth_cbt_print_visibility_styles');


/**
 * Shortcode: render content only for logged-out visitors.
 *
 * [bth_cbt_guest_only] ... [/bth_cbt_guest_only]
 *
 * @param array  $atts    Shortcode attributes (unused).
 * @param string $content Enclosed content.
 *
 * @return string
 */
function bth_cbt_guest_only_shortcode($atts, $content = '')
{

    return is_user_logged_in() ? '' : do_shortcode($content);
}

add_shortcode('bth_cbt_guest_only', 'bth_cbt_guest_only_shortcode');


/**
 * Shortcode: render content only for logged-in users.
 *
 * [bth_cbt_member_only] ... [/bth_cbt_member_only]
 *
 * @param array  $atts    Shortcode attributes (unused).
 * @param string $content Enclosed content.
 *
 * @return string
 */
function bth_cbt_member_only_shortcode($atts, $content = '')
{

    return is_user_logged_in() ? do_shortcode($content) : '';
}

add_shortcode('bth_cbt_member_only', 'bth_cbt_member_only_shortcode');


/**
 * Render the member navigation styles once per request.
 *
 * @return void
 */
function bth_cbt_print_member_nav_styles()
{
    static $printed = false;

    if ($printed) {
        return;
    }

    $printed = true;

?>

    <style>
        .bth-cbt-member-nav {
            display: flex;
            align-items: center;
            gap: 22px;
            flex-wrap: wrap;
            font-family: inherit;
        }

        .bth-cbt-member-nav a {
            text-decoration: none;
            color: #1C4668;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.4;
            transition: color .2s ease;
        }

        .bth-cbt-member-nav a:hover {
            color: #F97316;
        }

        .bth-cbt-member-nav a.bth-cbt-navlink-logout {
            color: #64748B;
        }

        .bth-cbt-member-nav a.bth-cbt-navlink-logout:hover {
            color: #1C4668;
        }

        @media (max-width: 600px) {

            .bth-cbt-member-nav {
                gap: 14px;
            }

            .bth-cbt-member-nav a {
                font-size: 14px;
            }

        }
    </style>

<?php

}


/**
 * Shortcode: navigation menu for logged-in users only.
 *
 * [bth_cbt_member_nav]
 *
 * Renders a focused member menu (Home, Study Past Questions, Exams,
 * My Account, Log Out and, when the student has no active access,
 * Subscribe). Returns nothing for logged-out visitors, so it can sit
 * in the header safely.
 *
 * Attributes (set to "0" to hide an item):
 *
 *   [bth_cbt_member_nav home="1" study="1" exam="1" account="1"
 *                       subscribe="1" logout="1"]
 *
 * @param array $atts Shortcode attributes.
 *
 * @return string
 */
function bth_cbt_member_nav_shortcode($atts)
{

    if (! is_user_logged_in()) {
        return '';
    }

    $atts = shortcode_atts(
        array(
            'home'      => '1',
            'study'     => '1',
            'exam'      => '1',
            'account'   => '1',
            'subscribe' => '1',
            'logout'    => '1',
        ),
        $atts,
        'bth_cbt_member_nav'
    );

    bth_cbt_print_member_nav_styles();

    $user_id = get_current_user_id();

    $has_access = function_exists('bth_cbt_student_has_subscription_access')
        && bth_cbt_student_has_subscription_access($user_id);

    $logout_redirect = function_exists('bth_cbt_get_auth_return_url')
        ? bth_cbt_get_auth_return_url()
        : home_url('/');

    ob_start();

?>

    <nav class="bth-cbt-member-nav">

        <?php if ('1' === $atts['home']) : ?>

            <a class="bth-cbt-navlink"
                href="<?php echo esc_url(bth_cbt_get_page_url('home')); ?>">
                <?php esc_html_e('Home', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

        <?php if ('1' === $atts['study']) : ?>

            <a class="bth-cbt-navlink"
                href="<?php echo esc_url(bth_cbt_get_page_url('study')); ?>">
                <?php esc_html_e('Study Past Questions', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

        <?php if ('1' === $atts['exam'] && $has_access) : ?>

            <a class="bth-cbt-navlink"
                href="<?php echo esc_url(bth_cbt_get_page_url('exam')); ?>">
                <?php esc_html_e('Examinations', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

        <?php if ('1' === $atts['account']) : ?>

            <a class="bth-cbt-navlink"
                href="<?php echo esc_url(bth_cbt_get_page_url('account')); ?>">
                <?php esc_html_e('My Account', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

        <?php if ('1' === $atts['subscribe'] && ! $has_access) : ?>

            <a class="bth-cbt-navlink"
                href="<?php echo esc_url(bth_cbt_get_page_url('subscribe')); ?>">
                <?php esc_html_e('Subscribe', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

        <?php if ('1' === $atts['logout']) : ?>

            <a class="bth-cbt-navlink bth-cbt-navlink-logout"
                href="<?php echo esc_url(wp_logout_url($logout_redirect)); ?>">
                <?php esc_html_e('Log Out', 'bth-cbt-manager'); ?>
            </a>

        <?php endif; ?>

    </nav>

<?php

    return ob_get_clean();
}

add_shortcode('bth_cbt_member_nav', 'bth_cbt_member_nav_shortcode');
