<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Display subscription plans.
 *
 * Shortcode:
 * [bth_cbt_subscription_plans]
 */
function bth_cbt_subscription_plans_shortcode()
{

    $plans = bth_cbt_get_subscription_plans();

    if (empty($plans) || ! is_array($plans)) {

        return '<div class="bth-cbt-subscription-wrapper">
            <p>No subscription plans are currently available.</p>
        </div>';
    }

    ob_start();

?>

    <style>
        /* ==========================================
           BTH CBT SUBSCRIPTION PAGE
           Brand Colours:
           Navy:   #1C4668
           Orange: #F97316
           ========================================== */

        .bth-cbt-subscription-wrapper {

            width: 100%;
            max-width: 1200px;
            margin: 40px auto;
            padding: 45px 25px;
            box-sizing: border-box;

            background: #F3F4F6;

            border-radius: 20px;

            font-family: inherit;

        }


        /* HEADER */

        .bth-cbt-subscription-header {

            text-align: center;
            margin-bottom: 45px;

        }


        .bth-cbt-subscription-header .bth-cbt-subtitle {

            display: inline-block;

            background: #1C4668;
            color: #FFFFFF;

            padding: 9px 20px;

            border-radius: 30px;

            font-size: 13px;
            font-weight: 700;

            letter-spacing: 1px;

            margin-bottom: 20px;

        }


        .bth-cbt-subscription-header h2 {

            font-size: 36px;
            font-weight: 800;

            color: #1C4668;

            margin: 0 0 15px;

            line-height: 1.3;

        }


        .bth-cbt-subscription-header p {

            font-size: 16px;

            color: #64748B;

            max-width: 700px;

            margin: 0 auto;

            line-height: 1.8;

        }


        /* PLANS GRID */

        .bth-cbt-plans-grid {

            display: grid;

            grid-template-columns:
                repeat(auto-fit,
                    minmax(240px, 1fr));

            gap: 25px;

            align-items: stretch;

        }


        /* PLAN CARD */

        .bth-cbt-plan-card {

            position: relative;

            display: flex;
            flex-direction: column;

            background: #FFFFFF;

            border: 1px solid #DCE3E8;

            border-radius: 18px;

            padding: 30px;

            box-shadow:
                0 5px 20px rgba(28, 70, 104, 0.05);

            transition:
                transform 0.25s ease,
                box-shadow 0.25s ease,
                border-color 0.25s ease;

            box-sizing: border-box;

        }


        .bth-cbt-plan-card:hover {

            transform: translateY(-6px);

            box-shadow:
                0 15px 35px rgba(28, 70, 104, 0.12);

            border-color: #1C4668;

        }


        /* RECOMMENDED PLAN */

        .bth-cbt-plan-card.bth-cbt-featured {

            border: 2px solid #F97316;

            box-shadow:
                0 10px 30px rgba(249, 115, 22, 0.10);

        }


        .bth-cbt-plan-card.bth-cbt-featured:hover {

            box-shadow:
                0 18px 40px rgba(249, 115, 22, 0.16);

        }


        .bth-cbt-featured-badge {

            display: inline-block;

            background: #F97316;
            color: #FFFFFF;

            padding: 8px 15px;

            border-radius: 30px;

            font-size: 11px;
            font-weight: 800;

            letter-spacing: 0.6px;

            margin-bottom: 22px;

            width: fit-content;

        }


        /* PLAN TITLE */

        .bth-cbt-plan-card h3 {

            color: #1C4668;

            font-size: 23px;
            font-weight: 800;

            margin: 0 0 10px;

            line-height: 1.4;

        }


        /* DURATION */

        .bth-cbt-plan-duration {

            color: #64748B;

            font-size: 14px;

            margin: 0 0 25px;

        }


        /* PRICE */

        .bth-cbt-plan-price {

            color: #1C4668;

            font-size: 34px;
            font-weight: 800;

            margin: 0 0 8px;

            line-height: 1.2;

            overflow-wrap: anywhere;

        }


        .bth-cbt-featured .bth-cbt-plan-price {

            color: #F97316;

        }


        .bth-cbt-plan-price-period {

            color: #64748B;

            font-size: 13px;

            margin-bottom: 25px;

        }


        /* DIVIDER */

        .bth-cbt-plan-divider {

            border: 0;

            border-top: 1px solid #E2E8F0;

            margin: 20px 0 25px;

        }


        /* BENEFITS */

        .bth-cbt-plan-benefits {

            list-style: none !important;

            padding: 0 !important;

            margin: 0 0 30px !important;

        }


        .bth-cbt-plan-benefits li {

            display: flex;

            align-items: flex-start;

            gap: 12px;

            color: #475569;

            font-size: 14px;

            line-height: 1.7;

            margin-bottom: 15px;

            list-style: none !important;

        }


        .bth-cbt-plan-benefits li::before {

            content: "✓";

            display: flex;

            align-items: center;
            justify-content: center;

            background: #E8F0F5;
            color: #1C4668;

            width: 22px;
            height: 22px;

            min-width: 22px;

            border-radius: 50%;

            font-weight: 800;
            font-size: 12px;

            margin-top: 1px;

        }


        .bth-cbt-featured .bth-cbt-plan-benefits li::before {

            background: #FFF0E5;
            color: #F97316;

        }


        /* FORM */

        .bth-cbt-plan-card form {

            margin-top: auto;

        }


        /* SUBSCRIBE BUTTON */

        .bth-cbt-subscribe-button {

            display: block;

            width: 100%;

            padding: 15px 20px;

            background: #1C4668;
            color: #FFFFFF !important;

            border: 2px solid #1C4668;

            border-radius: 9px;

            font-size: 15px;
            font-weight: 700;

            text-align: center;

            cursor: pointer;

            transition:
                background 0.2s ease,
                border-color 0.2s ease,
                transform 0.2s ease;

        }


        .bth-cbt-subscribe-button:hover {

            background: #153650;
            border-color: #153650;

            color: #FFFFFF !important;

            transform: translateY(-1px);

        }


        /* FEATURED BUTTON */

        .bth-cbt-featured .bth-cbt-subscribe-button {

            background: #F97316;
            border-color: #F97316;

        }


        .bth-cbt-featured .bth-cbt-subscribe-button:hover {

            background: #EA580C;
            border-color: #EA580C;

        }


        /* LOGIN NOTICE */

        .bth-cbt-subscription-notice {

            max-width: 650px;

            margin: 30px auto;

            padding: 35px;

            background: #FFFFFF;

            border: 1px solid #DCE3E8;

            border-radius: 16px;

            text-align: center;

            box-shadow:
                0 5px 20px rgba(28, 70, 104, 0.05);

        }


        .bth-cbt-subscription-notice h3 {

            color: #1C4668;

            font-size: 22px;

            margin: 0 0 12px;

        }


        .bth-cbt-subscription-notice p {

            color: #64748B;

            margin: 0 0 25px;

            line-height: 1.7;

        }


        .bth-cbt-login-button {

            display: inline-block;

            background: #1C4668;
            color: #FFFFFF !important;

            padding: 13px 25px;

            border-radius: 9px;

            text-decoration: none !important;

            font-weight: 700;

            transition: background 0.2s ease;

        }


        .bth-cbt-login-button:hover {

            background: #153650;

            color: #FFFFFF !important;

        }


        /* FOOTER */

        .bth-cbt-subscription-footer {

            text-align: center;

            color: #64748B;

            font-size: 13px;

            margin-top: 40px;

            padding-top: 25px;

            border-top: 1px solid #DCE3E8;

        }


        .bth-cbt-subscription-footer p {

            margin: 5px 0;

        }


        /* RESPONSIVE DESIGN */

        @media screen and (max-width: 768px) {


            .bth-cbt-subscription-wrapper {

                padding: 30px 15px;

                margin: 20px auto;

                border-radius: 14px;

            }


            .bth-cbt-subscription-header {

                margin-bottom: 30px;

            }


            .bth-cbt-subscription-header h2 {

                font-size: 28px;

            }


            .bth-cbt-subscription-header p {

                font-size: 15px;

            }


            .bth-cbt-plans-grid {

                grid-template-columns: 1fr;

                gap: 20px;

            }


            .bth-cbt-plan-card {

                padding: 25px;

            }


            .bth-cbt-plan-price {

                font-size: 32px;

            }


        }


        @media screen and (max-width: 480px) {


            .bth-cbt-subscription-wrapper {

                padding: 25px 12px;

            }


            .bth-cbt-subscription-header h2 {

                font-size: 25px;

            }


            .bth-cbt-plan-card h3 {

                font-size: 21px;

            }


            .bth-cbt-plan-price {

                font-size: 29px;

            }


        }
    </style>


    <div class="bth-cbt-subscription-wrapper">


        <!-- HEADER -->

        <div class="bth-cbt-subscription-header">

            <span class="bth-cbt-subtitle">
                BTH CBT ACCESS
            </span>


            <h2>
                Choose Your Subscription
            </h2>


            <p>

                Get access to our CBT examination platform
                and practice with confidence.

                Choose the subscription plan that works
                best for you.

            </p>

        </div>


        <!-- SUBSCRIPTION PLANS -->

        <div class="bth-cbt-plans-grid">


            <?php foreach ($plans as $plan_key => $plan) : ?>


                <?php

                if (empty($plan['enabled'])) {
                    continue;
                }


                $plan_name = isset($plan['name'])
                    ? $plan['name']
                    : 'Subscription Plan';


                $plan_duration = isset($plan['duration'])
                    ? absint($plan['duration'])
                    : 0;


                $plan_price = isset($plan['price'])
                    ? (float) $plan['price']
                    : 0;


                if (
                    $plan_price <= 0
                    || $plan_duration <= 0
                ) {

                    continue;
                }


                /*
                 * Highlight the 90-day plan.
                 */
                $is_featured = (90 === $plan_duration);


                ?>


                <div class="bth-cbt-plan-card <?php

                                                echo $is_featured
                                                    ? 'bth-cbt-featured'
                                                    : '';

                                                ?>">


                    <?php if ($is_featured) : ?>


                        <span class="bth-cbt-featured-badge">

                            RECOMMENDED

                        </span>


                    <?php endif; ?>


                    <h3>

                        <?php echo esc_html($plan_name); ?>

                    </h3>


                    <p class="bth-cbt-plan-duration">

                        <?php echo esc_html($plan_duration); ?>

                        <?php

                        echo esc_html(
                            1 === $plan_duration
                                ? 'Day Access'
                                : 'Days Access'
                        );

                        ?>

                    </p>


                    <p class="bth-cbt-plan-price">

                        ₦<?php echo esc_html(
                                number_format(
                                    $plan_price,
                                    2
                                )
                            ); ?>

                    </p>


                    <div class="bth-cbt-plan-price-period">

                        <?php echo esc_html($plan_duration); ?>

                        days of access

                    </div>


                    <hr class="bth-cbt-plan-divider">


                    <ul class="bth-cbt-plan-benefits">


                        <li>

                            Access to CBT examination platform

                        </li>


                        <li>

                            Practice examination questions

                        </li>


                        <li>

                            Access during your subscription period

                        </li>


                        <li>

                            Study and improve your examination preparation

                        </li>


                    </ul>


                    <?php if (is_user_logged_in()) : ?>


                        <form method="post"

                            action="<?php echo esc_url(
                                        admin_url('admin-post.php')
                                    ); ?>">


                            <input

                                type="hidden"

                                name="action"

                                value="bth_cbt_start_subscription_payment">


                            <input

                                type="hidden"

                                name="plan_key"

                                value="<?php echo esc_attr(
                                            (string) $plan_key
                                        ); ?>">


                            <?php

                            wp_nonce_field(
                                'bth_cbt_start_subscription_payment'
                            );

                            ?>


                            <button

                                type="submit"

                                class="bth-cbt-subscribe-button">

                                Subscribe Now →

                            </button>


                        </form>


                    <?php else : ?>


                        <a

                            class="bth-cbt-login-button"

                            href="<?php echo esc_url(
                                        wp_login_url(get_permalink())
                                    ); ?>">

                            Login to Subscribe

                        </a>


                    <?php endif; ?>


                </div>


            <?php endforeach; ?>


        </div>


        <!-- FOOTER -->

        <div class="bth-cbt-subscription-footer">


            <p>

                Your subscription gives you access
                for the selected duration.

            </p>


            <p>

                Boki Technology Hub | CBT Examination Platform

            </p>


        </div>


    </div>


<?php


    return ob_get_clean();
}


add_shortcode(

    'bth_cbt_subscription_plans',

    'bth_cbt_subscription_plans_shortcode'

);


/**
 * Start subscription payment.
 */
function bth_cbt_start_subscription_payment()
{


    if (! is_user_logged_in()) {

        wp_die(
            'Please log in to subscribe.'
        );
    }


    check_admin_referer(

        'bth_cbt_start_subscription_payment'

    );


    $user_id = get_current_user_id();


    $user = get_userdata($user_id);


    if (! $user) {

        wp_die(
            'Student account not found.'
        );
    }


    /*
     * Accept numeric plan keys including 0.
     */
    $plan_key = isset($_POST['plan_key'])

        ? sanitize_text_field(
            wp_unslash($_POST['plan_key'])
        )

        : '';


    $plans = bth_cbt_get_subscription_plans();


    if (

        '' === $plan_key

        || ! is_array($plans)

        || ! array_key_exists(
            $plan_key,
            $plans
        )

    ) {


        wp_die(

            'Invalid subscription plan selected.'

        );
    }


    $plan = $plans[$plan_key];


    if (empty($plan['enabled'])) {


        wp_die(

            'This subscription plan is currently unavailable.'

        );
    }


    $plan_name = sanitize_text_field(

        $plan['name']

    );


    $plan_duration = absint(

        $plan['duration']

    );


    $plan_price = (float) $plan['price'];


    if (

        $plan_duration <= 0

        || $plan_price <= 0

    ) {


        wp_die(

            'Invalid subscription plan configuration.'

        );
    }


    /*
     * Generate transaction reference.
     */
    $reference = 'BTHCBT_' . strtoupper(

        wp_generate_password(
            16,
            false,
            false
        )

    );


    /*
     * Paystack callback URL.
     */
    $callback_url = add_query_arg(

        array(

            'action' => 'bth_cbt_paystack_callback',

        ),

        admin_url('admin-post.php')

    );


    /*
     * Transaction metadata.
     */
    $metadata = array(

        'user_id'       => $user_id,

        'plan_key'      => $plan_key,

        'plan_name'     => $plan_name,

        'plan_duration' => $plan_duration,


        'custom_fields' => array(


            array(

                'display_name'  => 'Student ID',

                'variable_name' => 'student_id',

                'value'         => $user_id,

            ),


            array(

                'display_name'  => 'Subscription Plan',

                'variable_name' => 'subscription_plan',

                'value'         => $plan_name,

            ),


        ),

    );


    /*
     * Save transaction context locally before leaving for Paystack.
     * The callback can then identify the student and plan even if
     * Paystack does not return custom metadata in its verification data.
     */
    $pending_subscription_id = bth_cbt_create_subscription_record(
        array(
            'user_id'          => $user_id,
            'plan_name'        => $plan_name,
            'plan_duration'    => $plan_duration,
            'amount'           => $plan_price,
            'currency'         => 'NGN',
            'status'           => 'pending',
            'payment_provider' => 'paystack',
            'payment_reference' => $reference,
        )
    );

    if (
        is_wp_error($pending_subscription_id)
        || ! $pending_subscription_id
    ) {
        wp_die(
            'We could not save your subscription checkout. Please try again.'
        );
    }


    /*
     * Initialize Paystack transaction.
     */
    $response = bth_cbt_paystack_initialize_transaction(

        $user->user_email,

        $plan_price,

        $reference,

        $callback_url,

        $metadata

    );


    if (is_wp_error($response)) {

        wp_die(

            esc_html(

                $response->get_error_message()

            )

        );
    }


    /*
     * Confirm authorization URL.
     */
    if (
        empty($response['data']['authorization_url'])
    ) {

        wp_die(
            'Paystack did not return a checkout URL.'
        );
    }


    /*
     * Redirect to Paystack checkout.
     */
    wp_redirect(
        esc_url_raw(
            $response['data']['authorization_url']
        )
    );


    exit;
}


add_action(

    'admin_post_bth_cbt_start_subscription_payment',

    'bth_cbt_start_subscription_payment'

);
