
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Default subscription plans.
 */
function bth_cbt_get_default_subscription_plans() {

    return array(
        array(
            'name'       => '1 Month',
            'duration'   => 30,
            'price'      => 2000,
            'enabled'    => 1,
        ),
        array(
            'name'       => '3 Months',
            'duration'   => 90,
            'price'      => 5000,
            'enabled'    => 1,
        ),
        array(
            'name'       => '6 Months',
            'duration'   => 180,
            'price'      => 9000,
            'enabled'    => 1,
        ),
        array(
            'name'       => '1 Year',
            'duration'   => 365,
            'price'      => 15000,
            'enabled'    => 1,
        ),
    );
}


/**
 * Get subscription plans.
 */
function bth_cbt_get_subscription_plans() {

    $plans = get_option(
        'bth_cbt_subscription_plans',
        bth_cbt_get_default_subscription_plans()
    );

    if ( ! is_array( $plans ) ) {
        return bth_cbt_get_default_subscription_plans();
    }

    return $plans;
}


/**
 * Get subscription grace period.
 */
function bth_cbt_get_subscription_grace_period() {

    return absint(
        get_option(
            'bth_cbt_subscription_grace_period',
            3
        )
    );
}


/**
 * Register Subscription Settings submenu.
 */
function bth_cbt_register_subscription_settings_menu() {

    add_submenu_page(
        'bth-cbt-manager',
        'Subscription Settings',
        'Subscriptions',
        'manage_options',
        'bth-cbt-subscriptions',
        'bth_cbt_render_subscription_settings'
    );
}

add_action(
    'admin_menu',
    'bth_cbt_register_subscription_settings_menu'
);


/**
 * Save subscription settings.
 */
function bth_cbt_save_subscription_settings() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to manage subscriptions.' );
    }

    check_admin_referer( 'bth_cbt_save_subscription_settings' );

    $plans = array();

    if (
        isset( $_POST['plans'] ) &&
        is_array( $_POST['plans'] )
    ) {

        foreach ( $_POST['plans'] as $plan ) {

            if ( ! is_array( $plan ) ) {
                continue;
            }

            $name = isset( $plan['name'] )
                ? sanitize_text_field( $plan['name'] )
                : '';

            $duration = isset( $plan['duration'] )
                ? absint( $plan['duration'] )
                : 0;

            $price = isset( $plan['price'] )
                ? absint( $plan['price'] )
                : 0;

            $enabled = isset( $plan['enabled'] )
                ? 1
                : 0;

            if ( empty( $name ) || $duration < 1 ) {
                continue;
            }

            $plans[] = array(
                'name'     => $name,
                'duration' => $duration,
                'price'    => $price,
                'enabled'  => $enabled,
            );
        }
    }

    update_option(
        'bth_cbt_subscription_plans',
        $plans
    );

    $grace_period = isset( $_POST['grace_period'] )
        ? absint( $_POST['grace_period'] )
        : 0;

    update_option(
        'bth_cbt_subscription_grace_period',
        $grace_period
    );

    wp_redirect(
        add_query_arg(
            array(
                'page'    => 'bth-cbt-subscriptions',
                'updated'  => 'true',
            ),
            admin_url( 'admin.php' )
        )
    );

    exit;
}

add_action(
    'admin_post_bth_cbt_save_subscription_settings',
    'bth_cbt_save_subscription_settings'
);


/**
 * Render Subscription Settings page.
 */
function bth_cbt_render_subscription_settings() {

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $plans = bth_cbt_get_subscription_plans();

    $grace_period = bth_cbt_get_subscription_grace_period();

    ?>

    <div class="wrap">

        <h1>Subscription Settings</h1>

        <p>
            Manage subscription plans, pricing, duration,
            and the grace period for student access.
        </p>

        <?php if ( isset( $_GET['updated'] ) ) : ?>

            <div class="notice notice-success is-dismissible">
                <p>
                    Subscription settings saved successfully.
                </p>
            </div>

        <?php endif; ?>


        <form
            method="post"
            action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
        >

            <input
                type="hidden"
                name="action"
                value="bth_cbt_save_subscription_settings"
            >

            <?php
            wp_nonce_field(
                'bth_cbt_save_subscription_settings'
            );
            ?>


            <h2>Subscription Plans</h2>

            <table class="widefat striped">

                <thead>

                    <tr>
                        <th>Plan Name</th>
                        <th>Duration (Days)</th>
                        <th>Price (₦)</th>
                        <th>Available</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ( $plans as $index => $plan ) : ?>

                        <tr>

                            <td>

                                <input
                                    type="text"
                                    name="plans[<?php echo esc_attr( $index ); ?>][name]"
                                    value="<?php echo esc_attr( $plan['name'] ); ?>"
                                    class="regular-text"
                                >

                            </td>

                            <td>

                                <input
                                    type="number"
                                    name="plans[<?php echo esc_attr( $index ); ?>][duration]"
                                    value="<?php echo esc_attr( $plan['duration'] ); ?>"
                                    min="1"
                                    class="small-text"
                                >

                            </td>

                            <td>

                                <input
                                    type="number"
                                    name="plans[<?php echo esc_attr( $index ); ?>][price]"
                                    value="<?php echo esc_attr( $plan['price'] ); ?>"
                                    min="0"
                                    step="1"
                                    class="small-text"
                                >

                            </td>

                            <td>

                                <label>

                                    <input
                                        type="checkbox"
                                        name="plans[<?php echo esc_attr( $index ); ?>][enabled]"
                                        value="1"
                                        <?php checked(
                                            ! empty( $plan['enabled'] )
                                        ); ?>
                                    >

                                    Enabled

                                </label>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>


            <h2 style="margin-top:30px;">
                Grace Period
            </h2>

            <table class="form-table">

                <tr>

                    <th scope="row">

                        <label for="grace_period">
                            Grace Period (Days)
                        </label>

                    </th>

                    <td>

                        <input
                            type="number"
                            id="grace_period"
                            name="grace_period"
                            value="<?php echo esc_attr( $grace_period ); ?>"
                            min="0"
                            max="30"
                            class="small-text"
                        >

                        <p class="description">

                            Number of days students can continue
                            accessing the CBT platform after
                            their subscription expires.

                        </p>

                    </td>

                </tr>

            </table>


            <?php submit_button( 'Save Subscription Settings' ); ?>

        </form>

    </div>

    <?php
}
