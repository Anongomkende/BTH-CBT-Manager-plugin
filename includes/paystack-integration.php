
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * BTH CBT Paystack Integration
 *
 * Handles secure communication with Paystack.
 *
 * The secret key may be provided in two ways, in order of precedence:
 *   1. The BTH_CBT_PAYSTACK_SECRET_KEY constant in wp-config.php.
 *   2. The bth_cbt_paystack_secret_key option (set via BTH CBT > Paystack).
 */


/**
 * Check whether Paystack is configured.
 */
function bth_cbt_paystack_is_configured() {

    if ( defined( 'BTH_CBT_PAYSTACK_SECRET_KEY' )
        && ! empty( BTH_CBT_PAYSTACK_SECRET_KEY )
    ) {
        return true;
    }

    $option = get_option( 'bth_cbt_paystack_secret_key', '' );

    return ! empty( $option );
}


/**
 * Get the Paystack secret key.
 *
 * Constant takes precedence over the stored option.
 */
function bth_cbt_paystack_get_secret_key() {

    if ( defined( 'BTH_CBT_PAYSTACK_SECRET_KEY' )
        && ! empty( BTH_CBT_PAYSTACK_SECRET_KEY )
    ) {
        return BTH_CBT_PAYSTACK_SECRET_KEY;
    }

    $option = get_option( 'bth_cbt_paystack_secret_key', '' );

    if ( ! empty( $option ) ) {
        return $option;
    }

    return '';
}


/**
 * Make a request to the Paystack API.
 *
 * @param string $endpoint API endpoint.
 * @param string $method   HTTP method.
 * @param array  $body     Request body.
 *
 * @return array|WP_Error
 */
function bth_cbt_paystack_api_request(
    $endpoint,
    $method = 'GET',
    $body = array()
) {

    $secret_key = bth_cbt_paystack_get_secret_key();

    if ( empty( $secret_key ) ) {

        return new WP_Error(
            'paystack_not_configured',
            'Paystack has not been configured.'
        );

    }

    $url = 'https://api.paystack.co/' . ltrim(
        $endpoint,
        '/'
    );

    $args = array(
        'method'      => strtoupper( $method ),
        'timeout'     => 30,
        'redirection' => 0,
        'headers'     => array(
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ),
    );

    if ( ! empty( $body ) ) {

        $args['body'] = wp_json_encode( $body );

    }

    $response = wp_remote_request(
        $url,
        $args
    );

    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $http_code = wp_remote_retrieve_response_code(
        $response
    );

    $response_body = wp_remote_retrieve_body(
        $response
    );

    $decoded = json_decode(
        $response_body,
        true
    );

    if ( ! is_array( $decoded ) ) {

        return new WP_Error(
            'paystack_invalid_response',
            'Paystack returned an invalid response.'
        );

    }

    if (
        $http_code < 200
        || $http_code >= 300
        || empty( $decoded['status'] )
    ) {

        $message = isset( $decoded['message'] )
            ? sanitize_text_field(
                $decoded['message']
            )
            : 'Paystack request failed.';

        return new WP_Error(
            'paystack_api_error',
            $message
        );

    }

    return $decoded;
}


/**
 * Convert Nigerian Naira to Kobo.
 *
 * Example:
 * ₦2,000 becomes 200000.
 *
 * @param float $amount Amount in Naira.
 *
 * @return int
 */
function bth_cbt_paystack_convert_to_kobo( $amount ) {

    return (int) round(
        (float) $amount * 100
    );

}


/**
 * Initialize a Paystack transaction.
 *
 * This function prepares the transaction and returns
 * the authorization URL for the checkout process.
 *
 * @param string $email        Customer email.
 * @param float  $amount       Amount in Naira.
 * @param string $reference    Transaction reference.
 * @param string $callback_url Callback URL.
 * @param array  $metadata     Transaction metadata.
 *
 * @return array|WP_Error
 */
function bth_cbt_paystack_initialize_transaction(
    $email,
    $amount,
    $reference,
    $callback_url,
    $metadata = array()
) {

    if ( ! bth_cbt_paystack_is_configured() ) {

        return new WP_Error(
            'paystack_not_configured',
            'Paystack has not been configured.'
        );

    }

    $email = sanitize_email( $email );

    $reference = sanitize_text_field(
        $reference
    );

    $amount = (float) $amount;

    if ( ! is_email( $email ) ) {

        return new WP_Error(
            'invalid_customer_email',
            'A valid customer email address is required.'
        );

    }

    if ( $amount <= 0 ) {

        return new WP_Error(
            'invalid_transaction_amount',
            'The transaction amount must be greater than zero.'
        );

    }

    if ( empty( $reference ) ) {

        return new WP_Error(
            'invalid_transaction_reference',
            'A transaction reference is required.'
        );

    }

    $body = array(
        'email'        => $email,
        'amount'       => bth_cbt_paystack_convert_to_kobo(
            $amount
        ),
        'currency'     => 'NGN',
        'reference'    => $reference,
        'callback_url' => esc_url_raw(
            $callback_url
        ),
        'metadata'     => $metadata,
    );

    /*
     * Send transaction initialization request.
     */
    $response = bth_cbt_paystack_api_request(
        'transaction/initialize',
        'POST',
        $body
    );

    if ( is_wp_error( $response ) ) {
        return $response;
    }

    /*
     * Confirm authorization URL exists.
     */
    if (
        empty( $response['data']['authorization_url'] )
    ) {

        return new WP_Error(
            'paystack_missing_authorization_url',
            'Paystack did not return a checkout URL.'
        );

    }

    return $response;

}


/**
 * Display Paystack configuration status.
 */
function bth_cbt_paystack_get_configuration_status() {

    if ( ! bth_cbt_paystack_is_configured() ) {
        return 'not_configured';
    }

    $secret_key = bth_cbt_paystack_get_secret_key();

    if ( strpos( $secret_key, 'sk_test_' ) === 0 ) {
        return 'test_mode';
    }

    if ( strpos( $secret_key, 'sk_live_' ) === 0 ) {
        return 'live_mode';
    }

    return 'invalid_key';
}


/**
 * Render Paystack Connection Test page.
 */
function bth_cbt_paystack_test_page() {

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    ?>

    <div class="wrap">

        <h1>Paystack Connection Test</h1>

        <p>
            Test the connection between your BTH CBT plugin
            and Paystack.
        </p>

        <?php

        // Display test results.
        if ( isset( $_GET['test_result'] ) ) {

            $result = sanitize_text_field(
                wp_unslash( $_GET['test_result'] )
            );

            if ( 'success' === $result ) {

                echo '<div class="notice notice-success is-dismissible">';
                echo '<p><strong>Connection Successful!</strong> ';
                echo 'Your Paystack API connection is working correctly.</p>';
                echo '</div>';

            } elseif ( 'failed' === $result ) {

                echo '<div class="notice notice-error">';
                echo '<p><strong>Connection Failed!</strong> ';
                echo 'Paystack could not complete the API request.</p>';
                echo '</div>';

            } elseif ( 'not_configured' === $result ) {

                echo '<div class="notice notice-warning">';
                echo '<p><strong>Paystack Not Configured!</strong> ';
                echo 'Please enter your secret key under ';
                echo '<a href="' . esc_url(
                    admin_url( 'admin.php?page=bth-cbt-paystack-settings' )
                ) . '">BTH CBT &rarr; Paystack</a>.';
                echo '</p>';
                echo '</div>';

            } elseif ( 'invalid_key' === $result ) {

                echo '<div class="notice notice-error">';
                echo '<p><strong>Invalid API Key Format!</strong> ';
                echo 'Please check your Paystack secret key.</p>';
                echo '</div>';

            }

        }

        ?>

        <hr>

        <h2>Configuration Status</h2>

        <?php

        $status = bth_cbt_paystack_get_configuration_status();

        if ( 'test_mode' === $status ) {

            echo '<div class="notice notice-success inline">';
            echo '<p><strong>Test Mode Active</strong></p>';
            echo '</div>';

        } elseif ( 'live_mode' === $status ) {

            echo '<div class="notice notice-warning inline">';
            echo '<p><strong>Live Mode Active</strong></p>';
            echo '</div>';

        } elseif ( 'not_configured' === $status ) {

            echo '<div class="notice notice-error inline">';
            echo '<p><strong>Paystack is not configured.</strong></p>';
            echo '</div>';

        } else {

            echo '<div class="notice notice-error inline">';
            echo '<p><strong>Invalid API key format.</strong></p>';
            echo '</div>';

        }

        ?>

        <br>

        <h2>Connection Test</h2>

        <p>
            Click the button below to send a read-only request
            to Paystack. This will not initiate a payment.
        </p>

        <form method="post"
            action="<?php echo esc_url(
                admin_url( 'admin-post.php' )
            ); ?>">

            <input
                type="hidden"
                name="action"
                value="bth_cbt_test_paystack_connection"
            >

            <?php
            wp_nonce_field(
                'bth_cbt_test_paystack_connection'
            );
            ?>

            <button type="submit" class="button button-primary">
                Test Paystack Connection
            </button>

        </form>

    </div>

    <?php
}

add_action(
    'admin_menu',
    'bth_cbt_register_paystack_test_menu',
    10
);


/**
 * Register Paystack test submenu.
 */
function bth_cbt_register_paystack_test_menu() {

    add_submenu_page(
        'bth-cbt-manager',
        'Paystack Connection Test',
        'Paystack Test',
        'manage_options',
        'bth-cbt-paystack-test',
        'bth_cbt_paystack_test_page'
    );

}


/**
 * Handle Paystack connection test.
 */
function bth_cbt_handle_paystack_connection_test() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You are not allowed to perform this action.' );
    }

    check_admin_referer(
        'bth_cbt_test_paystack_connection'
    );

    $result = 'failed';

    if ( ! bth_cbt_paystack_is_configured() ) {

        $result = 'not_configured';

    } else {

        $status = bth_cbt_paystack_get_configuration_status();

        if ( 'invalid_key' === $status ) {

            $result = 'invalid_key';

        } else {

            $response = bth_cbt_paystack_api_request(
                'balance',
                'GET'
            );

            if (
                ! is_wp_error( $response )
                && isset( $response['status'] )
                && true === $response['status']
            ) {

                $result = 'success';

            } else {

                $result = 'failed';

            }

        }

    }

    $redirect_url = add_query_arg(
        array(
            'page'        => 'bth-cbt-paystack-test',
            'test_result' => $result,
        ),
        admin_url( 'admin.php' )
    );

    wp_safe_redirect(
        $redirect_url
    );

    exit;
}

add_action(
    'admin_post_bth_cbt_test_paystack_connection',
    'bth_cbt_handle_paystack_connection_test'
);
