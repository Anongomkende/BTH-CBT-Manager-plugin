
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * BTH CBT Student Subscription Status.
 *
 * Shortcode:
 * [bth_cbt_subscription_status]
 */


/**
 * Format subscription date.
 */
function bth_cbt_format_subscription_date( $date ) {

    if ( empty( $date ) ) {
        return 'Not available';
    }

    $timestamp = strtotime( $date );

    if ( ! $timestamp ) {
        return 'Not available';
    }

    return wp_date(
        get_option( 'date_format' ),
        $timestamp
    );

}


/**
 * Display student subscription status.
 */
function bth_cbt_subscription_status_shortcode() {

    if ( ! is_user_logged_in() ) {

        $login_url = wp_login_url(
            get_permalink()
        );

        ob_start();

        ?>

        <div class="bth-cbt-status-wrapper">

            <div class="bth-cbt-status-message">

                <h2>Student Subscription</h2>

                <p>
                    Please log in to view your subscription status.
                </p>

                <a
                    class="bth-cbt-status-button"
                    href="<?php echo esc_url( $login_url ); ?>"
                >
                    Login to Your Account
                </a>

            </div>

        </div>

        <?php

        return ob_get_clean();

    }


    $user_id = get_current_user_id();

    $subscription = bth_cbt_get_student_latest_subscription(
        $user_id
    );


    if ( empty( $subscription ) ) {

        ob_start();

        ?>

        <div class="bth-cbt-status-wrapper">

            <div class="bth-cbt-status-header">

                <span class="bth-cbt-status-label">
                    BTH CBT ACCESS
                </span>

                <h2>My Subscription</h2>

                <p>
                    Manage your access to the BTH CBT examination platform.
                </p>

            </div>


            <div class="bth-cbt-status-card">

                <div class="bth-cbt-status-icon">
                    !
                </div>

                <h3>No Subscription Found</h3>

                <p>
                    You currently do not have an active subscription.
                    Choose a plan to access the CBT examination platform.
                </p>

                <a
                    class="bth-cbt-status-button"
                    href="<?php echo esc_url(
                        home_url( '/subscribe/' )
                    ); ?>"
                >
                    View Subscription Plans
                </a>

            </div>

        </div>

        <?php

        return ob_get_clean();

    }


    /*
     * Support both array and object database results.
     */
    if ( is_object( $subscription ) ) {

        $subscription = get_object_vars(
            $subscription
        );

    }


    if ( ! is_array( $subscription ) ) {

        return '<p>Unable to retrieve subscription information.</p>';

    }


    $plan_name = isset( $subscription['plan_name'] )
        ? $subscription['plan_name']
        : 'Subscription Plan';


    $start_date = isset( $subscription['start_date'] )
        ? $subscription['start_date']
        : '';


    $expiry_date = isset( $subscription['expiry_date'] )
        ? $subscription['expiry_date']
        : '';


    $grace_expiry_date = isset(
        $subscription['grace_expiry_date']
    )
        ? $subscription['grace_expiry_date']
        : '';


    $payment_reference = isset(
        $subscription['payment_reference']
    )
        ? $subscription['payment_reference']
        : '';


    $amount = isset( $subscription['amount'] )
        ? (float) $subscription['amount']
        : 0;


    $currency = isset( $subscription['currency'] )
        ? $subscription['currency']
        : 'NGN';


    $subscription_status = isset(
        $subscription['status']
    )
        ? strtolower(
            sanitize_text_field(
                $subscription['status']
            )
        )
        : 'unknown';


    /*
     * Determine access status.
     */
    $current_timestamp = current_time(
        'timestamp',
        true
    );


    $expiry_timestamp = ! empty( $expiry_date )
        ? strtotime( $expiry_date )
        : false;


    $grace_timestamp = ! empty( $grace_expiry_date )
        ? strtotime( $grace_expiry_date )
        : false;


    $start_timestamp = ! empty( $start_date )
        ? strtotime( $start_date )
        : false;


    $status_label = 'Expired';

    $status_class = 'expired';

    $status_message = 'Your subscription has expired.';


    if (
        'active' === $subscription_status
        && $start_timestamp
        && $start_timestamp > $current_timestamp
    ) {

        $status_label = 'Upcoming';

        $status_class = 'upcoming';

        $status_message = 'Your subscription will begin soon.';

    } elseif (
        'active' === $subscription_status
        && $expiry_timestamp
        && $expiry_timestamp >= $current_timestamp
    ) {

        $status_label = 'Active';

        $status_class = 'active';

        $status_message = 'Your subscription is active.';

    } elseif (
        $expiry_timestamp
        && $expiry_timestamp < $current_timestamp
        && $grace_timestamp
        && $grace_timestamp >= $current_timestamp
    ) {

        $status_label = 'Grace Period';

        $status_class = 'grace';

        $status_message = 'Your subscription has expired, but you are currently within your grace period.';

    } else {

        $status_label = 'Expired';

        $status_class = 'expired';

        $status_message = 'Your subscription has expired. Renew to continue accessing the CBT platform.';

    }


    /*
     * Calculate remaining days.
     */
    $remaining_days = 0;


    if (
        'active' === $status_class
        && $expiry_timestamp
    ) {

        $remaining_days = max(
            0,
            (int) ceil(
                (
                    $expiry_timestamp
                    - $current_timestamp
                ) / DAY_IN_SECONDS
            )
        );

    } elseif (
        'grace' === $status_class
        && $grace_timestamp
    ) {

        $remaining_days = max(
            0,
            (int) ceil(
                (
                    $grace_timestamp
                    - $current_timestamp
                ) / DAY_IN_SECONDS
            )
        );

    }


    /*
     * Format currency.
     */
    $formatted_amount = number_format(
        $amount,
        2
    );


    ob_start();

    ?>


    <style>


        .bth-cbt-status-wrapper {

            max-width: 1000px;

            margin: 40px auto;

            padding: 35px 20px;

            background: #F3F4F6;

            border-radius: 18px;

            box-sizing: border-box;

        }


        .bth-cbt-status-header {

            text-align: center;

            margin-bottom: 35px;

        }


        .bth-cbt-status-label {

            display: inline-block;

            background: #1C4668;

            color: #FFFFFF;

            padding: 8px 18px;

            border-radius: 30px;

            font-size: 12px;

            font-weight: 700;

            letter-spacing: 1px;

            margin-bottom: 15px;

        }


        .bth-cbt-status-header h2 {

            color: #1C4668;

            font-size: 32px;

            font-weight: 800;

            margin: 0 0 12px;

        }


        .bth-cbt-status-header p {

            color: #64748B;

            font-size: 15px;

            line-height: 1.7;

        }


        .bth-cbt-status-card {

            background: #FFFFFF;

            border: 1px solid #DCE3E8;

            border-radius: 18px;

            padding: 35px;

            box-shadow:
                0 8px 30px rgba(
                    28,
                    70,
                    104,
                    0.06
                );

        }


        .bth-cbt-status-top {

            display: flex;

            justify-content: space-between;

            align-items: center;

            flex-wrap: wrap;

            gap: 15px;

            padding-bottom: 25px;

            border-bottom: 1px solid #E2E8F0;

        }


        .bth-cbt-status-top h3 {

            color: #1C4668;

            font-size: 24px;

            font-weight: 800;

            margin: 0;

        }


        .bth-cbt-status-badge {

            display: inline-block;

            padding: 9px 18px;

            border-radius: 30px;

            font-size: 13px;

            font-weight: 700;

        }


        .bth-cbt-status-badge.active {

            background: #DCFCE7;

            color: #166534;

        }


        .bth-cbt-status-badge.grace {

            background: #FFF7ED;

            color: #C2410C;

        }


        .bth-cbt-status-badge.expired {

            background: #FEE2E2;

            color: #991B1B;

        }


        .bth-cbt-status-badge.upcoming {

            background: #DBEAFE;

            color: #1D4ED8;

        }


        .bth-cbt-status-message {

            color: #64748B;

            font-size: 14px;

            margin-top: 15px;

            line-height: 1.7;

        }


        .bth-cbt-status-details {

            display: grid;

            grid-template-columns:
                repeat(
                    auto-fit,
                    minmax(200px, 1fr)
                );

            gap: 20px;

            margin-top: 30px;

        }


        .bth-cbt-status-detail {

            background: #F8FAFC;

            border: 1px solid #E2E8F0;

            border-radius: 12px;

            padding: 22px;

        }


        .bth-cbt-status-detail-label {

            color: #64748B;

            font-size: 13px;

            margin-bottom: 10px;

        }


        .bth-cbt-status-detail-value {

            color: #1C4668;

            font-size: 20px;

            font-weight: 700;

            overflow-wrap: anywhere;

        }


        .bth-cbt-status-detail-value.small {

            font-size: 14px;

        }


        .bth-cbt-status-remaining {

            margin-top: 25px;

            background: #E8F0F5;

            border-left: 4px solid #1C4668;

            padding: 18px 20px;

            border-radius: 8px;

            color: #1C4668;

            font-weight: 600;

        }


        .bth-cbt-status-actions {

            margin-top: 30px;

            display: flex;

            flex-wrap: wrap;

            gap: 15px;

        }


        .bth-cbt-status-button {

            display: inline-block;

            background: #F97316;

            color: #FFFFFF !important;

            padding: 14px 25px;

            border-radius: 9px;

            font-weight: 700;

            text-decoration: none !important;

            text-align: center;

            transition: background 0.2s ease;

        }


        .bth-cbt-status-button:hover {

            background: #EA580C;

            color: #FFFFFF !important;

        }


        .bth-cbt-status-button.secondary {

            background: #1C4668;

        }


        .bth-cbt-status-button.secondary:hover {

            background: #153650;

        }


        @media screen and (max-width: 600px) {


            .bth-cbt-status-wrapper {

                padding: 25px 12px;

                margin: 20px auto;

            }


            .bth-cbt-status-card {

                padding: 22px;

            }


            .bth-cbt-status-header h2 {

                font-size: 26px;

            }


            .bth-cbt-status-top h3 {

                font-size: 21px;

            }


            .bth-cbt-status-details {

                grid-template-columns: 1fr;

            }


            .bth-cbt-status-actions {

                flex-direction: column;

            }


            .bth-cbt-status-button {

                width: 100%;

                box-sizing: border-box;

            }


        }


    </style>


    <div class="bth-cbt-status-wrapper">


        <div class="bth-cbt-status-header">


            <span class="bth-cbt-status-label">

                BTH CBT ACCESS

            </span>


            <h2>

                My Subscription

            </h2>


            <p>

                View your current subscription
                and examination platform access.

            </p>


        </div>


        <div class="bth-cbt-status-card">


            <div class="bth-cbt-status-top">


                <h3>

                    <?php echo esc_html( $plan_name ); ?>

                </h3>


                <span class="bth-cbt-status-badge
                    <?php echo esc_attr( $status_class ); ?>">

                    <?php echo esc_html( $status_label ); ?>

                </span>


            </div>


            <p class="bth-cbt-status-message">

                <?php echo esc_html( $status_message ); ?>

            </p>


            <div class="bth-cbt-status-details">


                <div class="bth-cbt-status-detail">


                    <div class="bth-cbt-status-detail-label">

                        Subscription Plan

                    </div>


                    <div class="bth-cbt-status-detail-value">

                        <?php echo esc_html( $plan_name ); ?>

                    </div>


                </div>


                <div class="bth-cbt-status-detail">


                    <div class="bth-cbt-status-detail-label">

                        Amount Paid

                    </div>


                    <div class="bth-cbt-status-detail-value">

                        <?php echo esc_html( $currency ); ?>

                        <?php echo esc_html( $formatted_amount ); ?>

                    </div>


                </div>


                <div class="bth-cbt-status-detail">


                    <div class="bth-cbt-status-detail-label">

                        Start Date

                    </div>


                    <div class="bth-cbt-status-detail-value">

                        <?php echo esc_html(
                            bth_cbt_format_subscription_date(
                                $start_date
                            )
                        ); ?>

                    </div>


                </div>


                <div class="bth-cbt-status-detail">


                    <div class="bth-cbt-status-detail-label">

                        Expiry Date

                    </div>


                    <div class="bth-cbt-status-detail-value">

                        <?php echo esc_html(
                            bth_cbt_format_subscription_date(
                                $expiry_date
                            )
                        ); ?>

                    </div>


                </div>


                <?php if ( ! empty( $grace_expiry_date ) ) : ?>


                    <div class="bth-cbt-status-detail">


                        <div class="bth-cbt-status-detail-label">

                            Grace Period Ends

                        </div>


                        <div class="bth-cbt-status-detail-value">

                            <?php echo esc_html(
                                bth_cbt_format_subscription_date(
                                    $grace_expiry_date
                                )
                            ); ?>

                        </div>


                    </div>


                <?php endif; ?>


                <?php if ( ! empty( $payment_reference ) ) : ?>


                    <div class="bth-cbt-status-detail">


                        <div class="bth-cbt-status-detail-label">

                            Payment Reference

                        </div>


                        <div class="bth-cbt-status-detail-value small">

                            <?php echo esc_html(
                                $payment_reference
                            ); ?>

                        </div>


                    </div>


                <?php endif; ?>


            </div>


            <?php if ( $remaining_days > 0 ) : ?>


                <div class="bth-cbt-status-remaining">


                    <?php if ( 'active' === $status_class ) : ?>


                        <?php echo esc_html(
                            $remaining_days
                        ); ?>


                        days of access remaining.


                    <?php elseif ( 'grace' === $status_class ) : ?>


                        <?php echo esc_html(
                            $remaining_days
                        ); ?>


                        days remaining in your grace period.


                    <?php endif; ?>


                </div>


            <?php endif; ?>


            <div class="bth-cbt-status-actions">


                <?php if ( 'active' === $status_class ) : ?>


                    <a

                        href="<?php echo esc_url(
                            home_url( '/' )
                        ); ?>"

                        class="bth-cbt-status-button secondary"

                    >

                        Continue to CBT

                    </a>


                <?php else : ?>


                    <a

                        href="<?php echo esc_url(
                            home_url( '/subscribe/' )
                        ); ?>"

                        class="bth-cbt-status-button"

                    >

                        Renew Subscription

                    </a>


                <?php endif; ?>


                <a

                    href="<?php echo esc_url(
                        home_url( '/subscribe/' )
                    ); ?>"

                    class="bth-cbt-status-button secondary"

                >

                    View Plans

                </a>


            </div>


        </div>


    </div>


    <?php


    return ob_get_clean();

}


add_shortcode(

    'bth_cbt_subscription_status',

    'bth_cbt_subscription_status_shortcode'

);
