<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Check whether a user can access the CBT platform.
 *
 * Administrators have unrestricted access.
 * Students must have valid subscription access.
 *
 * @param int $user_id WordPress user ID.
 *
 * @return bool
 */
function bth_cbt_can_access_platform($user_id = 0)
{

    /*
     * Administrators always have access.
     */
    if (current_user_can('manage_options')) {
        return true;
    }


    /*
     * Get current user if no user ID is supplied.
     */
    if (empty($user_id)) {

        if (! is_user_logged_in()) {
            return false;
        }

        $user_id = get_current_user_id();
    }


    /*
     * Validate user.
     */
    $user = get_userdata($user_id);

    if (! $user) {
        return false;
    }


    /*
     * Administrators remain unrestricted.
     */
    if (user_can($user, 'manage_options')) {
        return true;
    }


    /*
     * Check subscription access.
     */
    if (! function_exists(
        'bth_cbt_student_has_subscription_access'
    )) {

        return false;
    }


    return bth_cbt_student_has_subscription_access(
        $user_id
    );
}


/**
 * Check whether the current visitor can access CBT.
 *
 * @return bool
 */
function bth_cbt_current_user_can_access_platform()
{

    if (! is_user_logged_in()) {
        return false;
    }

    return bth_cbt_can_access_platform(
        get_current_user_id()
    );
}


/**
 * Display a subscription access notice.
 *
 * Shortcode:
 * [bth_cbt_subscription_required]
 */
function bth_cbt_subscription_required_shortcode()
{

    if (! is_user_logged_in()) {

        $login_url = wp_login_url(
            get_permalink()
        );

        return '<div class="bth-cbt-access-notice">
            <h3>Login Required</h3>
            <p>Please log in to access the CBT examination platform.</p>
            <a href="' . esc_url($login_url) . '">
                Login to Your Account
            </a>
        </div>';
    }


    if (bth_cbt_current_user_can_access_platform()) {

        return '';
    }


    return '<div class="bth-cbt-access-notice">
        <h3>Subscription Required</h3>
        <p>Your account does not currently have access to the CBT examination platform.</p>
        <p>Please subscribe to a plan to continue.</p>
        <a href="' . esc_url(
        home_url('/subscribe/')
    ) . '">
            View Subscription Plans
        </a>
    </div>';
}


add_shortcode(
    'bth_cbt_subscription_required',
    'bth_cbt_subscription_required_shortcode'
);


/**
 * Route users to the correct destination after they log in.
 *
 * The CBT platform is front-end only for students, so a student who
 * logs in without an explicit destination should never land inside
 * wp-admin. Administrators keep the standard WordPress behaviour.
 *
 * Security notes:
 * - Failed authentication attempts (WP_Error) are never altered.
 * - Any destination supplied elsewhere (e.g. a link made with
 *   wp_login_url() or the new authentication layer) is validated
 *   with wp_validate_redirect() before it is used, which blocks
 *   open-redirect attempts to external hosts.
 * - Administrators are never downgraded to a front-end page.
 *
 * @param string           $redirect_to           Destination WordPress intends to use.
 * @param string           $requested_redirect_to Raw destination requested by the visitor.
 * @param WP_User|WP_Error $user                  Authenticated user, or an error.
 *
 * @return string
 */
function bth_cbt_filter_login_redirect(
    $redirect_to,
    $requested_redirect_to,
    $user
) {

    /*
     * Never interfere with a failed authentication attempt.
     */
    if (! ($user instanceof WP_User)) {
        return $redirect_to;
    }


    /*
     * A destination explicitly requested by the visitor takes
     * precedence, provided it resolves to a safe, local URL.
     * This keeps links such as wp_login_url( get_permalink() )
     * working for both the subscription pages and the exam wall.
     */
    if (! empty($requested_redirect_to)) {

        $validated = wp_validate_redirect(
            $requested_redirect_to,
            ''
        );

        if (! empty($validated)) {
            return $validated;
        }
    }


    /*
     * Administrators keep full access to the WordPress dashboard.
     */
    if (user_can($user, 'manage_options')) {

        return ! empty($redirect_to)
            ? $redirect_to
            : admin_url();
    }


    /*
     * Respect a concrete destination set by another authentication
     * layer. Only WordPress' own generic fallbacks are overridden,
     * so the new authentication system can take control simply by
     * returning its own destination at a higher priority.
     */
    $generic_targets = array(
        '',
        admin_url(),
        admin_url('profile.php'),
        home_url('/'),
    );

    if (! in_array($redirect_to, $generic_targets, true)) {

        return wp_validate_redirect(
            $redirect_to,
            home_url('/')
        );
    }


    /*
     * Route students by subscription access:
     * - Active access -> the CBT platform.
     * - No access     -> the subscription plans page.
     */
    if (
        function_exists('bth_cbt_student_has_subscription_access')
        && bth_cbt_student_has_subscription_access($user->ID)
    ) {
        return home_url('/');
    }

    return home_url('/subscribe/');
}


add_filter(
    'login_redirect',
    'bth_cbt_filter_login_redirect',
    99,
    3
);


/**
 * Restrict the WordPress admin area to administrators.
 *
 * Students use the CBT platform from the front end only. Requests
 * that must keep working are explicitly excluded so that examination
 * answer saving, Paystack checkout, payment callbacks, file uploads
 * and background tasks are never interrupted.
 *
 * Security notes:
 * - Only administrators (manage_options) are allowed in wp-admin.
 * - The check runs on admin_init, before any admin screen renders.
 * - Non-screen endpoints (AJAX, REST, cron, admin-post.php) are
 *   left untouched to avoid breaking required functionality.
 *
 * @return void
 */
function bth_cbt_restrict_admin_area()
{

    /*
     * Anonymous visitors are handled by WordPress core.
     */
    if (! is_user_logged_in()) {
        return;
    }


    /*
     * Administrators keep full access to the dashboard.
     */
    if (current_user_can('manage_options')) {
        return;
    }


    /*
     * Never interfere with non-screen admin requests:
     * - AJAX  : the exam "save answer" handler runs via admin-ajax.php.
     * - REST  : REST API requests.
     * - Cron  : scheduled background jobs.
     * - admin-post.php : Paystack checkout and payment callback.
     * - File uploads initiated from the front end.
     */
    $excluded_scripts = array(
        'admin-ajax.php',
        'admin-post.php',
        'async-upload.php',
        'media-upload.php',
    );

    $current_script = isset($GLOBALS['pagenow'])
        ? $GLOBALS['pagenow']
        : '';

    if (
        wp_doing_ajax()
        || wp_doing_cron()
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (defined('DOING_CRON') && DOING_CRON)
        || (defined('REST_REQUEST') && REST_REQUEST)
        || in_array($current_script, $excluded_scripts, true)
    ) {
        return;
    }


    /*
     * Send students to the correct front-end destination.
     */
    $destination = (
        function_exists('bth_cbt_student_has_subscription_access')
        && bth_cbt_student_has_subscription_access(
            get_current_user_id()
        )
    )
        ? home_url('/')
        : home_url('/subscribe/');

    wp_safe_redirect($destination);

    exit;
}


add_action(
    'admin_init',
    'bth_cbt_restrict_admin_area'
);
