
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

    if (
        $existing_subscription
        && 'active' === $existing_subscription->status
    ) {

        bth_cbt_payment_result_page(
            'Subscription Already Activated',
            'This payment has already been processed. Your subscription record exists.'
        );

    }

    if (
        $existing_subscription
        && 'pending' !== $existing_subscription->status
    ) {

        bth_cbt_payment_result_page(
            'Payment Already Processed',
            'This payment reference has already been used. Please contact support if your subscription is not active.'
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

    $user_id       = 0;
    $plan_key      = '';
    $plan_name     = '';
    $plan_duration = 0;
    $plan_price    = 0;

    /*
     * Prefer the transaction record saved locally before checkout.
     */
    if ( $existing_subscription ) {

        $user_id       = absint( $existing_subscription->user_id );
        $plan_name     = sanitize_text_field(
            $existing_subscription->plan_name
        );
        $plan_duration = absint(
            $existing_subscription->plan_duration
        );
        $plan_price    = (float) $existing_subscription->amount;

    } else {

        /*
         * Compatibility path for transactions started before local
         * pending records were created.
         */
        $user_id = isset( $metadata['user_id'] )
            ? absint( $metadata['user_id'] )
            : 0;

        $plan_key = isset( $metadata['plan_key'] )
            ? sanitize_text_field( $metadata['plan_key'] )
            : '';

        $plans = bth_cbt_get_subscription_plans();

        if (
            $user_id
            && '' !== $plan_key
            && isset( $plans[ $plan_key ] )
        ) {
            $plan_name = sanitize_text_field(
                $plans[ $plan_key ]['name']
            );
            $plan_duration = absint(
                $plans[ $plan_key ]['duration']
            );
            $plan_price = (float) $plans[ $plan_key ]['price'];
        }

        /*
         * Older transactions may not include custom metadata. Recover
         * only when verified email and amount identify one account and
         * exactly one configured plan.
         */
        if ( ! $user_id || '' === $plan_name || ! $plan_duration ) {

            $customer_email = isset( $transaction['customer']['email'] )
                ? sanitize_email( $transaction['customer']['email'] )
                : '';

            $customer = $customer_email
                ? get_user_by( 'email', $customer_email )
                : false;

            $matching_plans = array();
            $paid_amount    = isset( $transaction['amount'] )
                ? (int) $transaction['amount']
                : 0;

            foreach ( $plans as $candidate_key => $candidate_plan ) {

                if ( empty( $candidate_plan['enabled'] ) ) {
                    continue;
                }

                $candidate_amount = bth_cbt_paystack_convert_to_kobo(
                    $candidate_plan['price']
                );

                if ( $paid_amount === $candidate_amount ) {
                    $matching_plans[ $candidate_key ] = $candidate_plan;
                }
            }

            if ( $customer && 1 === count( $matching_plans ) ) {

                $user_id = absint( $customer->ID );
                $plan    = reset( $matching_plans );

                $plan_name = sanitize_text_field( $plan['name'] );
                $plan_duration = absint( $plan['duration'] );
                $plan_price = (float) $plan['price'];
            }
        }

    }

    if (
        ! $user_id
        || '' === $plan_name
        || $plan_duration < 1
        || $plan_price <= 0
    ) {

        bth_cbt_payment_result_page(
            'Transaction Information Missing',
            'We verified this payment but could not safely match it to one student and subscription plan. Contact support with Paystack reference: '
                . $reference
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
    if ( $existing_subscription ) {

        $updated = bth_cbt_update_pending_subscription_by_reference(
            $reference,
            array(
                'status'            => 'active',
                'start_date'        => $start_date,
                'expiry_date'       => $expiry_date,
                'grace_expiry_date' => $grace_expiry_date,
                'updated_at'        => current_time( 'mysql' ),
            )
        );

        $subscription_id = ( false !== $updated && $updated > 0 )
            ? (int) $existing_subscription->id
            : 0;

        if ( ! $subscription_id ) {
            $latest_subscription = bth_cbt_get_subscription_by_reference(
                $reference
            );

            if (
                $latest_subscription
                && 'active' === $latest_subscription->status
            ) {
                $subscription_id = (int) $latest_subscription->id;
            }
        }

    } else {

        $subscription_data = array(
            'user_id'          => $user_id,
            'plan_name'        => $plan_name,
            'plan_duration'    => $plan_duration,
            'amount'           => $plan_price,
            'currency'         => 'NGN',
            'status'           => 'active',
            'start_date'       => $start_date,
            'expiry_date'      => $expiry_date,
            'grace_expiry_date'=> $grace_expiry_date,
            'payment_provider' => 'paystack',
            'payment_reference'=> $reference,
        );

        $subscription_id = bth_cbt_create_subscription_record(
            $subscription_data
        );

    }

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
