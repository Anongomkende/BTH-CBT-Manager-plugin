
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Verify a Paystack transaction.
 *
 * @param string $reference Transaction reference.
 *
 * @return array|WP_Error
 */
function bth_cbt_paystack_verify_transaction( $reference ) {

    $reference = sanitize_text_field( $reference );

    if ( empty( $reference ) ) {
        return new WP_Error(
            'missing_reference',
            'Transaction reference is missing.'
        );
    }

    return bth_cbt_paystack_api_request(
        'transaction/verify/' . rawurlencode( $reference ),
        'GET'
    );
}


/**
 * Display a subscription payment result.
 *
 * @param string $title   Result title.
 * @param string $message Result message.
 */
function bth_cbt_payment_result_page( $title, $message ) {

    wp_die(
        '<div style="max-width:600px;margin:60px auto;padding:30px;
        font-family:Arial,sans-serif;text-align:center;
        border:1px solid #ddd;border-radius:10px;">

        <h1>' . esc_html( $title ) . '</h1>

        <p>' . esc_html( $message ) . '</p>

        <p>
            <a href="' . esc_url( home_url( '/' ) ) . '">
            Return to Website
            </a>
        </p>

        </div>',
        esc_html( $title ),
        array(
            'response' => 200,
        )
    );
}


/**
 * Handle Paystack subscription callback.
 */
function bth_cbt_handle_paystack_callback() {

    if ( empty( $_GET['reference'] ) ) {

        bth_cbt_payment_result_page(
            'Payment Reference Missing',
            'We could not find your payment reference. Please contact support if you completed a payment.'
        );

    }

    $reference = sanitize_text_field(
        wp_unslash( $_GET['reference'] )
    );

    /*
     * Check whether this payment has already been processed.
     */
    $existing_subscription = bth_cbt_get_subscription_by_reference(
        $reference
    );

    if ( $existing_subscription ) {

        bth_cbt_payment_result_page(
            'Subscription Already Activated',
            'This payment has already been processed. Your subscription record exists.'
        );

    }

    /*
     * Verify transaction directly with Paystack.
     */
    $verification = bth_cbt_paystack_verify_transaction(
        $reference
    );

    if ( is_wp_error( $verification ) ) {

        bth_cbt_payment_result_page(
            'Payment Verification Failed',
            'We could not verify your payment at this time. Please contact support before making another payment.'
        );

    }

    if (
        empty( $verification['status'] )
        || empty( $verification['data'] )
    ) {

        bth_cbt_payment_result_page(
            'Payment Verification Failed',
            'Paystack did not return a valid verification response.'
        );

    }

    $transaction = $verification['data'];

    /*
     * Confirm transaction success.
     */
    if (
        ! isset( $transaction['status'] )
        || 'success' !== $transaction['status']
    ) {

        bth_cbt_payment_result_page(
            'Payment Not Successful',
            'Your transaction was not completed successfully. No subscription has been activated.'
        );

    }

    /*
     * Confirm transaction reference.
     */
    if (
        empty( $transaction['reference'] )
        || $transaction['reference'] !== $reference
    ) {

        bth_cbt_payment_result_page(
            'Invalid Transaction',
            'The transaction reference could not be confirmed.'
        );

    }

    /*
     * Confirm currency.
     */
    if (
        empty( $transaction['currency'] )
        || 'NGN' !== strtoupper( $transaction['currency'] )
    ) {

        bth_cbt_payment_result_page(
            'Invalid Currency',
            'The transaction currency does not match our subscription system.'
        );

    }

    /*
     * Retrieve transaction metadata.
     */
    $metadata = isset( $transaction['metadata'] )
        ? $transaction['metadata']
        : array();

    if ( ! is_array( $metadata ) ) {
        $metadata = array();
    }

    $user_id = isset( $metadata['user_id'] )
        ? absint( $metadata['user_id'] )
        : 0;

    $plan_key = isset( $metadata['plan_key'] )
        ? sanitize_text_field( $metadata['plan_key'] )
        : '';

    if ( ! $user_id || empty( $plan_key ) ) {

        bth_cbt_payment_result_page(
            'Transaction Information Missing',
            'We could not identify the student or subscription plan associated with this transaction.'
        );

    }

    /*
     * Confirm student account exists.
     */
    $user = get_userdata( $user_id );

    if ( ! $user ) {

        bth_cbt_payment_result_page(
            'Student Account Not Found',
            'The student account associated with this transaction could not be found.'
        );

    }

    /*
     * Retrieve the plan from the server-side settings.
     */
    $plans = bth_cbt_get_subscription_plans();

    if (
        ! isset( $plans[ $plan_key ] )
        || empty( $plans[ $plan_key ]['enabled'] )
    ) {

        bth_cbt_payment_result_page(
            'Subscription Plan Invalid',
            'The subscription plan associated with this payment is no longer available.'
        );

    }

    $plan = $plans[ $plan_key ];

    $plan_name = sanitize_text_field(
        $plan['name']
    );

    $plan_duration = absint(
        $plan['duration']
    );

    $plan_price = (float) $plan['price'];

    /*
     * Verify the actual amount paid.
     */
    $expected_amount = bth_cbt_paystack_convert_to_kobo(
        $plan_price
    );

    if (
        ! isset( $transaction['amount'] )
        || (int) $transaction['amount'] !== $expected_amount
    ) {

        bth_cbt_payment_result_page(
            'Payment Amount Mismatch',
            'The amount paid does not match the subscription plan. Please contact support.'
        );

    }

    /*
     * Confirm customer email.
     */
    if (
        empty( $transaction['customer']['email'] )
        || strtolower( $transaction['customer']['email'] )
            !== strtolower( $user->user_email )
    ) {

        bth_cbt_payment_result_page(
            'Customer Verification Failed',
            'The payment email does not match the student account.'
        );

    }

    /*
     * Calculate subscription dates.
     */
    $start_timestamp = current_time( 'timestamp', true );

    $expiry_timestamp = strtotime(
        '+' . $plan_duration . ' days',
        $start_timestamp
    );

    $grace_period = bth_cbt_get_subscription_grace_period();

    $grace_expiry_timestamp = strtotime(
        '+' . absint( $grace_period ) . ' days',
        $expiry_timestamp
    );

    $start_date = wp_date(
        'Y-m-d H:i:s',
        $start_timestamp
    );

    $expiry_date = wp_date(
        'Y-m-d H:i:s',
        $expiry_timestamp
    );

    $grace_expiry_date = wp_date(
        'Y-m-d H:i:s',
        $grace_expiry_timestamp
    );

    /*
     * Create subscription record.
     */
    $subscription_data = array(
        'user_id'            => $user_id,
        'plan_name'          => $plan_name,
        'plan_duration'      => $plan_duration,
        'amount'              => $plan_price,
        'currency'            => 'NGN',
        'status'              => 'active',
        'start_date'          => $start_date,
        'expiry_date'         => $expiry_date,
        'grace_expiry_date'   => $grace_expiry_date,
        'payment_provider'    => 'paystack',
        'payment_reference'   => $reference,
    );

    $subscription_id = bth_cbt_create_subscription_record(
        $subscription_data
    );

    if ( is_wp_error( $subscription_id ) || ! $subscription_id ) {

        bth_cbt_payment_result_page(
            'Subscription Activation Failed',
            'Your payment was verified, but we could not create your subscription record. Please contact support with your payment reference.'
        );

    }

    /*
     * Successful payment and subscription activation.
     */
    bth_cbt_payment_result_page(
        'Subscription Activated!',
        'Your payment was successful. Your ' . $plan_name . ' subscription has been activated.'
    );

}


/*
 * Register callback for logged-in and logged-out visitors.
 */
add_action(
    'admin_post_bth_cbt_paystack_callback',
    'bth_cbt_handle_paystack_callback'
);

add_action(
    'admin_post_nopriv_bth_cbt_paystack_callback',
    'bth_cbt_handle_paystack_callback'
);
