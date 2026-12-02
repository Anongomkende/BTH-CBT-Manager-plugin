
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get the subscription database table name.
 */
function bth_cbt_get_subscriptions_table() {

    global $wpdb;

    return $wpdb->prefix . 'bth_cbt_subscriptions';
}


/**
 * Create or update the subscription database table.
 *
 * This function is safe to run multiple times.
 * It does not delete existing subscription records.
 */
function bth_cbt_create_subscription_table() {

    global $wpdb;

    $table_name = bth_cbt_get_subscriptions_table();

    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql = "CREATE TABLE $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        plan_name varchar(100) NOT NULL,
        plan_duration int(11) NOT NULL DEFAULT 0,
        amount bigint(20) unsigned NOT NULL DEFAULT 0,
        currency varchar(10) NOT NULL DEFAULT 'NGN',
        status varchar(20) NOT NULL DEFAULT 'pending',
        start_date datetime DEFAULT NULL,
        expiry_date datetime DEFAULT NULL,
        grace_expiry_date datetime DEFAULT NULL,
        payment_provider varchar(50) DEFAULT NULL,
        payment_reference varchar(100) DEFAULT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY payment_reference (payment_reference),
        KEY user_id (user_id),
        KEY status (status),
        KEY expiry_date (expiry_date),
        KEY grace_expiry_date (grace_expiry_date)
    ) $charset_collate;";

    dbDelta( $sql );

    update_option(
        'bth_cbt_subscription_db_version',
        '1.0.0'
    );
}


/**
 * Ensure subscription database exists.
 *
 * This also handles updates when the plugin is
 * already active on a website.
 */
function bth_cbt_check_subscription_database() {

    $installed_version = get_option(
        'bth_cbt_subscription_db_version',
        ''
    );

    if ( '1.0.0' !== $installed_version ) {

        bth_cbt_create_subscription_table();

    }

}

add_action(
    'init',
    'bth_cbt_check_subscription_database',
    1
);


/**
 * Create a subscription record.
 *
 * This function will be used by the payment
 * verification system in a future stage.
 *
 * @param array $data Subscription information.
 * @return int|WP_Error Subscription ID or error.
 */
function bth_cbt_create_subscription_record( $data ) {

    global $wpdb;

    if ( ! is_array( $data ) ) {
        return new WP_Error(
            'invalid_subscription_data',
            'Invalid subscription data.'
        );
    }

    $user_id = isset( $data['user_id'] )
        ? absint( $data['user_id'] )
        : 0;

    $plan_name = isset( $data['plan_name'] )
        ? sanitize_text_field( $data['plan_name'] )
        : '';

    $duration = isset( $data['plan_duration'] )
        ? absint( $data['plan_duration'] )
        : 0;

    $amount = isset( $data['amount'] )
        ? absint( $data['amount'] )
        : 0;

    $currency = isset( $data['currency'] )
        ? sanitize_text_field( $data['currency'] )
        : 'NGN';

    $status = isset( $data['status'] )
        ? sanitize_text_field( $data['status'] )
        : 'pending';

    $allowed_statuses = array(
        'pending',
        'active',
        'expired',
        'cancelled',
    );

    if ( ! in_array( $status, $allowed_statuses, true ) ) {
        $status = 'pending';
    }

    if ( ! $user_id || ! get_user_by( 'id', $user_id ) ) {
        return new WP_Error(
            'invalid_user',
            'The selected student does not exist.'
        );
    }

    if ( empty( $plan_name ) || $duration < 1 ) {
        return new WP_Error(
            'invalid_plan',
            'The subscription plan is invalid.'
        );
    }

    $table_name = bth_cbt_get_subscriptions_table();

    $payment_reference = isset( $data['payment_reference'] )
        ? sanitize_text_field( $data['payment_reference'] )
        : null;

    /*
     * Prevent duplicate payment references.
     */
    if ( ! empty( $payment_reference ) ) {

        $existing_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id
                FROM $table_name
                WHERE payment_reference = %s
                LIMIT 1",
                $payment_reference
            )
        );

        if ( $existing_id ) {
            return new WP_Error(
                'duplicate_payment_reference',
                'This payment reference has already been used.'
            );
        }

    }

    $start_date = isset( $data['start_date'] )
        ? sanitize_text_field( $data['start_date'] )
        : null;

    $expiry_date = isset( $data['expiry_date'] )
        ? sanitize_text_field( $data['expiry_date'] )
        : null;

    $grace_expiry_date = isset( $data['grace_expiry_date'] )
        ? sanitize_text_field( $data['grace_expiry_date'] )
        : null;

    $payment_provider = isset( $data['payment_provider'] )
        ? sanitize_text_field( $data['payment_provider'] )
        : null;

    $result = $wpdb->insert(
        $table_name,
        array(
            'user_id'            => $user_id,
            'plan_name'          => $plan_name,
            'plan_duration'      => $duration,
            'amount'             => $amount,
            'currency'           => $currency,
            'status'             => $status,
            'start_date'         => $start_date,
            'expiry_date'        => $expiry_date,
            'grace_expiry_date'  => $grace_expiry_date,
            'payment_provider'   => $payment_provider,
            'payment_reference'  => $payment_reference,
        ),
        array(
            '%d',
            '%s',
            '%d',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
        )
    );

    if ( false === $result ) {

        return new WP_Error(
            'subscription_insert_failed',
            'The subscription could not be saved.'
        );

    }

    return (int) $wpdb->insert_id;
}


/**
 * Get a subscription by ID.
 */
function bth_cbt_get_subscription( $subscription_id ) {

    global $wpdb;

    $table_name = bth_cbt_get_subscriptions_table();

    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT *
            FROM $table_name
            WHERE id = %d
            LIMIT 1",
            absint( $subscription_id )
        )
    );
}


/**
 * Get a subscription by payment reference.
 */
function bth_cbt_get_subscription_by_reference( $reference ) {

    global $wpdb;

    $table_name = bth_cbt_get_subscriptions_table();

    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT *
            FROM $table_name
            WHERE payment_reference = %s
            LIMIT 1",
            sanitize_text_field( $reference )
        )
    );
}


/**
 * Update a pending subscription using its Paystack reference.
 *
 * @param string $reference Transaction reference.
 * @param array  $data      Fields to update.
 * @return int|false Number of rows updated, or false on database error.
 */
function bth_cbt_update_pending_subscription_by_reference(
    $reference,
    $data
) {

    global $wpdb;

    $allowed_fields = array(
        'status',
        'start_date',
        'expiry_date',
        'grace_expiry_date',
        'updated_at',
    );

    $update_data = array_intersect_key(
        $data,
        array_flip( $allowed_fields )
    );

    if ( empty( $update_data ) ) {
        return false;
    }

    $formats = array();

    foreach ( $update_data as $value ) {
        $formats[] = is_int( $value ) ? '%d' : '%s';
    }

    return $wpdb->update(
        bth_cbt_get_subscriptions_table(),
        $update_data,
        array(
            'payment_reference' => sanitize_text_field( $reference ),
            'status'            => 'pending',
        ),
        $formats,
        array(
            '%s',
            '%s',
        )
    );
}


/**
 * Get the latest subscription for a student.
 */
function bth_cbt_get_student_latest_subscription( $user_id ) {

    global $wpdb;

    $table_name = bth_cbt_get_subscriptions_table();

    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT *
            FROM $table_name
            WHERE user_id = %d
            ORDER BY id DESC
            LIMIT 1",
            absint( $user_id )
        )
    );
}


/**
 * Check whether a student has subscription access.
 *
 * Access remains valid until the grace expiry date.
 */
function bth_cbt_student_has_subscription_access( $user_id ) {

    global $wpdb;

    $user_id = absint( $user_id );

    if ( ! $user_id ) {
        return false;
    }

    $table_name = bth_cbt_get_subscriptions_table();

    $current_time = current_time( 'mysql' );

    $subscription = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT *
            FROM $table_name
            WHERE user_id = %d
            AND status = 'active'
            AND grace_expiry_date >= %s
            ORDER BY grace_expiry_date DESC
            LIMIT 1",
            $user_id,
            $current_time
        )
    );

    return ! empty( $subscription );
}


/**
 * Update a subscription status.
 */
function bth_cbt_update_subscription_status(
    $subscription_id,
    $status
) {

    global $wpdb;

    $allowed_statuses = array(
        'pending',
        'active',
        'expired',
        'cancelled',
    );

    if ( ! in_array( $status, $allowed_statuses, true ) ) {
        return false;
    }

    $table_name = bth_cbt_get_subscriptions_table();

    return $wpdb->update(
        $table_name,
        array(
            'status'     => $status,
            'updated_at' => current_time( 'mysql' ),
        ),
        array(
            'id' => absint( $subscription_id ),
        ),
        array(
            '%s',
            '%s',
        ),
        array(
            '%d',
        )
    );
}
