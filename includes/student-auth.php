<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * BTH CBT Front-end Student Authentication.
 *
 * Shortcodes:
 * - [bth_cbt_login]   Front-end login form.
 * - [bth_cbt_signup]  Front-end student registration form.
 *
 * Both forms post back to the page that renders them. Submissions are
 * processed on template_redirect (before any output is sent) and the
 * visitor is redirected, so the Post/Redirect/Get pattern is respected
 * and forms are never resubmitted by refreshing the page.
 */


/**
 * Build a safe local return URL from the current request.
 *
 * @return string
 */
function bth_cbt_get_auth_return_url() {

    if ( is_singular() ) {

        $permalink = get_permalink();

        if ( $permalink ) {
            return $permalink;
        }

    }

    return home_url( '/' );

}


/**
 * Redirect after processing an authentication form.
 *
 * @param string $url    Destination URL (must be local).
 * @param string $error  Optional error code.
 * @param string $notice Optional success notice code.
 *
 * @return void
 */
function bth_cbt_redirect_after_auth( $url, $error = '', $notice = '' ) {

    $args = array();

    if ( ! empty( $error ) ) {
        $args['bth_cbt_error'] = $error;
    }

    if ( ! empty( $notice ) ) {
        $args['bth_cbt_notice'] = $notice;
    }

    if ( ! empty( $args ) ) {
        $url = add_query_arg( $args, $url );
    }

    wp_safe_redirect( $url );

    exit;

}


/**
 * Resolve the message to display above an authentication form.
 *
 * @return array {
 *     @type string $type    Message type: '', 'error' or 'success'.
 *     @type string $message Message text.
 * }
 */
function bth_cbt_get_auth_notice() {

    $error = isset( $_GET['bth_cbt_error'] )
        ? sanitize_key( wp_unslash( $_GET['bth_cbt_error'] ) )
        : '';

    $notice = isset( $_GET['bth_cbt_notice'] )
        ? sanitize_key( wp_unslash( $_GET['bth_cbt_notice'] ) )
        : '';

    $errors = array(
        'security'            => 'Security check failed. Please try again.',
        'missing_fields'      => 'Please complete all required fields.',
        'invalid_login'       => 'Invalid email/username or password. Please try again.',
        'invalid_email'       => 'Please enter a valid email address.',
        'password_mismatch'   => 'The two passwords do not match.',
        'weak_password'       => 'Your password must be at least 8 characters long.',
        'email_exists'        => 'An account with this email already exists. Please log in.',
        'registration_failed' => 'We could not create your account. Please try again.',
        'spam'                => 'Your submission could not be processed.',
    );

    if ( ! empty( $error ) && isset( $errors[ $error ] ) ) {
        return array(
            'type'    => 'error',
            'message' => $errors[ $error ],
        );
    }

    $notices = array(
        'registered' => 'Account created successfully. You can now log in.',
        'logged_out' => 'You have been logged out.',
    );

    if ( ! empty( $notice ) && isset( $notices[ $notice ] ) ) {
        return array(
            'type'    => 'success',
            'message' => $notices[ $notice ],
        );
    }

    return array(
        'type'    => '',
        'message' => '',
    );

}


/**
 * Generate a unique username from an email address.
 *
 * @param string $email Valid email address.
 *
 * @return string
 */
function bth_cbt_generate_username( $email ) {

    $parts = explode( '@', $email );

    $base = sanitize_user( $parts[0], true );

    if ( empty( $base ) ) {
        $base = 'student';
    }

    $base = substr( $base, 0, 40 );

    $username = $base;
    $suffix   = 1;

    while ( username_exists( $username ) ) {

        $username = $base . $suffix;
        $suffix++;

        if ( $suffix > 100 ) {
            $username = $base . wp_generate_password( 4, false, false );
            break;
        }

    }

    return $username;

}


/**
 * Process a login submission.
 *
 * @param string $return_url        Page that rendered the form.
 * @param string $explicit_redirect Optional validated success destination.
 *
 * @return void
 */
function bth_cbt_process_login( $return_url, $explicit_redirect ) {

    $login = isset( $_POST['bth_cbt_user_login'] )
        ? sanitize_text_field(
            wp_unslash( $_POST['bth_cbt_user_login'] )
        )
        : '';

    /*
     * Passwords must never be sanitized.
     */
    $password = isset( $_POST['bth_cbt_user_password'] )
        ? (string) wp_unslash( $_POST['bth_cbt_user_password'] )
        : '';

    $remember = ! empty( $_POST['bth_cbt_remember'] );

    if ( '' === $login || '' === $password ) {
        bth_cbt_redirect_after_auth( $return_url, 'missing_fields' );
    }

    $user = wp_signon(
        array(
            'user_login'    => $login,
            'user_password' => $password,
            'remember'      => $remember,
        ),
        is_ssl()
    );

    /*
     * Report a single generic error to avoid account enumeration.
     */
    if ( is_wp_error( $user ) ) {
        bth_cbt_redirect_after_auth( $return_url, 'invalid_login' );
    }

    if ( ! empty( $explicit_redirect ) ) {
        wp_safe_redirect( $explicit_redirect );
        exit;
    }

    /*
     * Reuse the shared routing filter so admins keep the dashboard
     * while students land on the CBT platform or the plans page.
     */
    $redirect = apply_filters( 'login_redirect', '', '', $user );

    if ( empty( $redirect ) ) {
        $redirect = $return_url;
    }

    wp_safe_redirect( $redirect );

    exit;

}


/**
 * Process a signup submission.
 *
 * @param string $return_url Page that rendered the form.
 *
 * @return void
 */
function bth_cbt_process_signup( $return_url ) {

    /*
     * Honeypot: real users never see or fill this field.
     */
    if ( ! empty( $_POST['bth_cbt_website'] ) ) {
        bth_cbt_redirect_after_auth( $return_url, 'spam' );
    }

    $name = isset( $_POST['bth_cbt_full_name'] )
        ? sanitize_text_field(
            wp_unslash( $_POST['bth_cbt_full_name'] )
        )
        : '';

    $email = isset( $_POST['bth_cbt_email'] )
        ? sanitize_email( wp_unslash( $_POST['bth_cbt_email'] ) )
        : '';

    $password = isset( $_POST['bth_cbt_password'] )
        ? (string) wp_unslash( $_POST['bth_cbt_password'] )
        : '';

    $confirm = isset( $_POST['bth_cbt_password_confirm'] )
        ? (string) wp_unslash( $_POST['bth_cbt_password_confirm'] )
        : '';

    if (
        '' === $name
        || '' === $email
        || '' === $password
        || '' === $confirm
    ) {
        bth_cbt_redirect_after_auth( $return_url, 'missing_fields' );
    }

    if ( ! is_email( $email ) ) {
        bth_cbt_redirect_after_auth( $return_url, 'invalid_email' );
    }

    if ( strlen( $password ) < 8 ) {
        bth_cbt_redirect_after_auth( $return_url, 'weak_password' );
    }

    if ( $password !== $confirm ) {
        bth_cbt_redirect_after_auth( $return_url, 'password_mismatch' );
    }

    if ( email_exists( $email ) ) {
        bth_cbt_redirect_after_auth( $return_url, 'email_exists' );
    }

    $user_id = wp_insert_user(
        array(
            'user_login'   => bth_cbt_generate_username( $email ),
            'user_email'   => $email,
            'user_pass'    => $password,
            'display_name' => $name,
            'first_name'   => $name,
            'role'         => 'subscriber',
        )
    );

    if ( is_wp_error( $user_id ) ) {
        bth_cbt_redirect_after_auth( $return_url, 'registration_failed' );
    }

    /*
     * Log the new student in and route them: a fresh account has no
     * subscription, so the shared filter sends them to the plans page.
     */
    wp_set_current_user( $user_id );
    wp_set_auth_cookie( $user_id, true, is_ssl() );

    $user = get_userdata( $user_id );

    $redirect = apply_filters( 'login_redirect', '', '', $user );

    if ( empty( $redirect ) ) {
        $redirect = $return_url;
    }

    wp_safe_redirect( $redirect );

    exit;

}


/**
 * Handle login and signup submissions on the front end.
 *
 * Runs on template_redirect so redirects happen before output.
 *
 * @return void
 */
function bth_cbt_process_auth_forms() {

    if ( empty( $_POST['bth_cbt_auth_action'] ) ) {
        return;
    }

    $action = sanitize_key(
        wp_unslash( $_POST['bth_cbt_auth_action'] )
    );

    if ( ! in_array( $action, array( 'login', 'signup' ), true ) ) {
        return;
    }

    /*
     * Return URL is always validated against the local host.
     */
    $return_url = isset( $_POST['bth_cbt_return'] )
        ? wp_validate_redirect(
            wp_unslash( $_POST['bth_cbt_return'] ),
            home_url( '/' )
        )
        : home_url( '/' );

    $explicit_redirect = isset( $_POST['bth_cbt_redirect'] )
        ? wp_validate_redirect(
            wp_unslash( $_POST['bth_cbt_redirect'] ),
            ''
        )
        : '';

    /*
     * Verify the request nonce before doing anything else.
     */
    if (
        empty( $_POST['bth_cbt_auth_nonce'] )
        || ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash( $_POST['bth_cbt_auth_nonce'] )
            ),
            'bth_cbt_auth'
        )
    ) {
        bth_cbt_redirect_after_auth( $return_url, 'security' );
    }

    if ( 'signup' === $action ) {
        bth_cbt_process_signup( $return_url );
    }

    bth_cbt_process_login( $return_url, $explicit_redirect );

}


add_action(
    'template_redirect',
    'bth_cbt_process_auth_forms'
);


/**
 * Print the shared authentication styles once per request.
 *
 * @return void
 */
function bth_cbt_print_auth_styles() {

    static $printed = false;

    if ( $printed ) {
        return;
    }

    $printed = true;

    ?>

    <style>

        .bth-cbt-auth-wrapper {
            max-width: 460px;
            margin: 40px auto;
            padding: 0 16px;
            box-sizing: border-box;
        }

        .bth-cbt-auth-card {
            background: #FFFFFF;
            border: 1px solid #DCE3E8;
            border-radius: 16px;
            padding: 35px 30px;
            box-shadow: 0 10px 30px rgba(28, 70, 104, 0.08);
        }

        .bth-cbt-auth-title {
            margin: 0 0 25px;
            color: #1C4668;
            font-size: 26px;
            font-weight: 800;
            text-align: center;
        }

        .bth-cbt-auth-message {
            border-radius: 9px;
            padding: 14px 18px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.6;
        }

        .bth-cbt-auth-message.error {
            background: #FEE2E2;
            color: #991B1B;
            border-left: 4px solid #DC2626;
        }

        .bth-cbt-auth-message.success {
            background: #DCFCE7;
            color: #166534;
            border-left: 4px solid #16A34A;
        }

        .bth-cbt-auth-field {
            margin: 0 0 18px;
        }

        .bth-cbt-auth-field label {
            display: block;
            margin-bottom: 7px;
            color: #1C4668;
            font-size: 14px;
            font-weight: 600;
        }

        .bth-cbt-auth-field input[type="text"],
        .bth-cbt-auth-field input[type="email"],
        .bth-cbt-auth-field input[type="password"] {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #CBD5E1;
            border-radius: 9px;
            font-size: 15px;
            box-sizing: border-box;
        }

        .bth-cbt-auth-field input:focus {
            outline: none;
            border-color: #1C4668;
            box-shadow: 0 0 0 2px rgba(28, 70, 104, 0.15);
        }

        .bth-cbt-auth-remember label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            margin: 0;
        }

        .bth-cbt-auth-submit {
            width: 100%;
            background: #F97316;
            color: #FFFFFF;
            border: none;
            border-radius: 9px;
            padding: 15px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .bth-cbt-auth-submit:hover {
            background: #EA580C;
        }

        .bth-cbt-auth-links {
            margin-top: 22px;
            text-align: center;
            font-size: 14px;
            color: #64748B;
        }

        .bth-cbt-auth-links a {
            color: #1C4668;
            font-weight: 700;
            text-decoration: none;
        }

        .bth-cbt-auth-links a:hover {
            color: #F97316;
        }

        /* Honeypot field: hidden from humans, reachable by bots. */
        .bth-cbt-auth-hp {
            position: absolute;
            left: -9999px;
            width: 1px;
            height: 1px;
            overflow: hidden;
        }

    </style>

    <?php

}


/**
 * Render the login shortcode.
 *
 * [bth_cbt_login redirect="/dashboard/" title="Student Login" button="Log In"]
 *
 * @param array $atts Shortcode attributes.
 *
 * @return string
 */
function bth_cbt_login_shortcode( $atts ) {

    $atts = shortcode_atts(
        array(
            'redirect' => '',
            'title'    => 'Student Login',
            'button'   => 'Log In',
        ),
        $atts,
        'bth_cbt_login'
    );

    $return_url = bth_cbt_get_auth_return_url();

    ob_start();

    bth_cbt_print_auth_styles();

    ?>

    <div class="bth-cbt-auth-wrapper">

        <div class="bth-cbt-auth-card">

            <?php if ( is_user_logged_in() ) : ?>

                <?php
                $current_user = wp_get_current_user();
                ?>

                <h2 class="bth-cbt-auth-title">
                    <?php echo esc_html( $atts['title'] ); ?>
                </h2>

                <div class="bth-cbt-auth-message success">
                    You are already logged in as
                    <strong>
                        <?php echo esc_html( $current_user->display_name ); ?>
                    </strong>.
                </div>

                <p class="bth-cbt-auth-links">
                    <a href="<?php echo esc_url( home_url( '/' ) ); ?>">
                        Continue to CBT
                    </a>
                    &nbsp;|&nbsp;
                    <a href="<?php echo esc_url( wp_logout_url( $return_url ) ); ?>">
                        Log out
                    </a>
                </p>

            <?php else : ?>

                <h2 class="bth-cbt-auth-title">
                    <?php echo esc_html( $atts['title'] ); ?>
                </h2>

                <?php
                $notice = bth_cbt_get_auth_notice();

                if ( ! empty( $notice['message'] ) ) :
                    ?>

                    <div class="bth-cbt-auth-message
                        <?php echo esc_attr( $notice['type'] ); ?>">

                        <?php echo esc_html( $notice['message'] ); ?>

                    </div>

                <?php endif; ?>

                <form method="post"
                    action="<?php echo esc_url( $return_url ); ?>">

                    <input type="hidden"
                        name="bth_cbt_auth_action"
                        value="login">

                    <input type="hidden"
                        name="bth_cbt_return"
                        value="<?php echo esc_url( $return_url ); ?>">

                    <?php if ( ! empty( $atts['redirect'] ) ) : ?>

                        <input type="hidden"
                            name="bth_cbt_redirect"
                            value="<?php echo esc_url( $atts['redirect'] ); ?>">

                    <?php endif; ?>

                    <input type="hidden"
                        name="bth_cbt_auth_nonce"
                        value="<?php echo esc_attr(
                            wp_create_nonce( 'bth_cbt_auth' )
                        ); ?>">

                    <p class="bth-cbt-auth-field">
                        <label for="bth-cbt-login-user">
                            Email or Username
                        </label>
                        <input type="text"
                            id="bth-cbt-login-user"
                            name="bth_cbt_user_login"
                            autocomplete="username"
                            required>
                    </p>

                    <p class="bth-cbt-auth-field">
                        <label for="bth-cbt-login-pass">
                            Password
                        </label>
                        <input type="password"
                            id="bth-cbt-login-pass"
                            name="bth_cbt_user_password"
                            autocomplete="current-password"
                            required>
                    </p>

                    <p class="bth-cbt-auth-field bth-cbt-auth-remember">
                        <label>
                            <input type="checkbox"
                                name="bth_cbt_remember"
                                value="1">
                            Remember me
                        </label>
                    </p>

                    <button type="submit" class="bth-cbt-auth-submit">
                        <?php echo esc_html( $atts['button'] ); ?>
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

    <?php

    return ob_get_clean();

}


add_shortcode(
    'bth_cbt_login',
    'bth_cbt_login_shortcode'
);


/**
 * Render the signup shortcode.
 *
 * [bth_cbt_signup title="Create your account" button="Create Account"]
 *
 * @param array $atts Shortcode attributes.
 *
 * @return string
 */
function bth_cbt_signup_shortcode( $atts ) {

    $atts = shortcode_atts(
        array(
            'title'  => 'Create your account',
            'button' => 'Create Account',
        ),
        $atts,
        'bth_cbt_signup'
    );

    $return_url = bth_cbt_get_auth_return_url();

    ob_start();

    bth_cbt_print_auth_styles();

    ?>

    <div class="bth-cbt-auth-wrapper">

        <div class="bth-cbt-auth-card">

            <h2 class="bth-cbt-auth-title">
                <?php echo esc_html( $atts['title'] ); ?>
            </h2>

            <?php if ( is_user_logged_in() ) : ?>

                <div class="bth-cbt-auth-message success">
                    You already have an account and are logged in.
                </div>

                <p class="bth-cbt-auth-links">
                    <a href="<?php echo esc_url( home_url( '/' ) ); ?>">
                        Continue to CBT
                    </a>
                </p>

            <?php else : ?>

                <?php
                $notice = bth_cbt_get_auth_notice();

                if ( ! empty( $notice['message'] ) ) :
                    ?>

                    <div class="bth-cbt-auth-message
                        <?php echo esc_attr( $notice['type'] ); ?>">

                        <?php echo esc_html( $notice['message'] ); ?>

                    </div>

                <?php endif; ?>

                <form method="post"
                    action="<?php echo esc_url( $return_url ); ?>">

                    <input type="hidden"
                        name="bth_cbt_auth_action"
                        value="signup">

                    <input type="hidden"
                        name="bth_cbt_return"
                        value="<?php echo esc_url( $return_url ); ?>">

                    <input type="hidden"
                        name="bth_cbt_auth_nonce"
                        value="<?php echo esc_attr(
                            wp_create_nonce( 'bth_cbt_auth' )
                        ); ?>">

                    <p class="bth-cbt-auth-hp" aria-hidden="true">
                        <label>
                            Website
                            <input type="text"
                                name="bth_cbt_website"
                                tabindex="-1"
                                autocomplete="off">
                        </label>
                    </p>

                    <p class="bth-cbt-auth-field">
                        <label for="bth-cbt-signup-name">
                            Full Name
                        </label>
                        <input type="text"
                            id="bth-cbt-signup-name"
                            name="bth_cbt_full_name"
                            autocomplete="name"
                            required>
                    </p>

                    <p class="bth-cbt-auth-field">
                        <label for="bth-cbt-signup-email">
                            Email Address
                        </label>
                        <input type="email"
                            id="bth-cbt-signup-email"
                            name="bth_cbt_email"
                            autocomplete="email"
                            required>
                    </p>

                    <p class="bth-cbt-auth-field">
                        <label for="bth-cbt-signup-pass">
                            Password
                        </label>
                        <input type="password"
                            id="bth-cbt-signup-pass"
                            name="bth_cbt_password"
                            autocomplete="new-password"
                            minlength="8"
                            required>
                    </p>

                    <p class="bth-cbt-auth-field">
                        <label for="bth-cbt-signup-pass2">
                            Confirm Password
                        </label>
                        <input type="password"
                            id="bth-cbt-signup-pass2"
                            name="bth_cbt_password_confirm"
                            autocomplete="new-password"
                            minlength="8"
                            required>
                    </p>

                    <button type="submit" class="bth-cbt-auth-submit">
                        <?php echo esc_html( $atts['button'] ); ?>
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

    <?php

    return ob_get_clean();

}


add_shortcode(
    'bth_cbt_signup',
    'bth_cbt_signup_shortcode'
);
