<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Register Paystack Settings submenu.
 */
function bth_cbt_register_paystack_settings_menu() {

    add_submenu_page(
        'bth-cbt-manager',
        'Paystack Settings',
        'Paystack',
        'manage_options',
        'bth-cbt-paystack-settings',
        'bth_cbt_render_paystack_settings'
    );
}

add_action(
    'admin_menu',
    'bth_cbt_register_paystack_settings_menu'
);


/**
 * Save Paystack settings.
 */
function bth_cbt_save_paystack_settings() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to manage Paystack settings.' );
    }

    check_admin_referer( 'bth_cbt_save_paystack_settings' );

    $secret_key = isset( $_POST['paystack_secret_key'] )
        ? sanitize_text_field(
            wp_unslash( $_POST['paystack_secret_key'] )
        )
        : '';

    $secret_key = trim( $secret_key );

    update_option(
        'bth_cbt_paystack_secret_key',
        $secret_key
    );

    wp_redirect(
        add_query_arg(
            array(
                'page'    => 'bth-cbt-paystack-settings',
                'updated' => 'true',
            ),
            admin_url( 'admin.php' )
        )
    );

    exit;
}

add_action(
    'admin_post_bth_cbt_save_paystack_settings',
    'bth_cbt_save_paystack_settings'
);


/**
 * Render Paystack settings page.
 */
function bth_cbt_render_paystack_settings() {

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $constant_set = defined( 'BTH_CBT_PAYSTACK_SECRET_KEY' )
        && ! empty( BTH_CBT_PAYSTACK_SECRET_KEY );

    $stored_key = get_option( 'bth_cbt_paystack_secret_key', '' );
    $status     = function_exists( 'bth_cbt_paystack_get_configuration_status' )
        ? bth_cbt_paystack_get_configuration_status()
        : 'not_configured';

    ?>

    <div class="wrap">

        <h1>Paystack Settings</h1>

        <?php if ( isset( $_GET['updated'] ) ) : ?>

            <div class="notice notice-success is-dismissible">
                <p><strong>Settings saved.</strong></p>
            </div>

        <?php endif; ?>

        <?php if ( $constant_set ) : ?>

            <div class="notice notice-warning">
                <p>
                    <strong>Constant override active.</strong>
                    The constant <code>BTH_CBT_PAYSTACK_SECRET_KEY</code> is
                    defined in <code>wp-config.php</code> and takes precedence
                    over the value saved below. To use this settings page,
                    remove that line from <code>wp-config.php</code>.
                </p>
            </div>

        <?php endif; ?>

        <hr>

        <h2>Configuration Status</h2>

        <?php if ( 'test_mode' === $status ) : ?>

            <div class="notice notice-success inline">
                <p><strong>Test Mode Active</strong> &mdash; payments go through Paystack&rsquo;s sandbox.</p>
            </div>

        <?php elseif ( 'live_mode' === $status ) : ?>

            <div class="notice notice-warning inline">
                <p><strong>Live Mode Active</strong> &mdash; real payments will be charged.</p>
            </div>

        <?php elseif ( 'not_configured' === $status ) : ?>

            <div class="notice notice-error inline">
                <p><strong>Paystack is not configured.</strong> Enter your secret key below and save.</p>
            </div>

        <?php else : ?>

            <div class="notice notice-error inline">
                <p><strong>Invalid API key format.</strong> Paystack secret keys start with <code>sk_test_</code> or <code>sk_live_</code>.</p>
            </div>

        <?php endif; ?>

        <br>

        <h2>API Keys</h2>

        <p>
            Enter your Paystack secret key. Get one from your
            <a href="https://dashboard.paystack.com/#/settings/developers"
                target="_blank" rel="noopener noreferrer">
                Paystack dashboard
            </a>.
            Use a <code>sk_test_</code> key for testing,
            and a <code>sk_live_</code> key for real payments.
        </p>

        <form method="post"
            action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">

            <input type="hidden"
                name="action"
                value="bth_cbt_save_paystack_settings">

            <?php
            wp_nonce_field( 'bth_cbt_save_paystack_settings' );
            ?>

            <table class="form-table" role="presentation">

                <tr>
                    <th scope="row">
                        <label for="paystack_secret_key">Secret Key</label>
                    </th>
                    <td>
                        <input
                            type="password"
                            id="paystack_secret_key"
                            name="paystack_secret_key"
                            value="<?php echo esc_attr( $stored_key ); ?>"
                            class="regular-text"
                            autocomplete="off"
                            spellcheck="false"
                        >
                        <p class="description">
                            The secret key is stored in your WordPress database
                            and never exposed on the front end.
                        </p>
                    </td>
                </tr>

            </table>

            <?php submit_button( 'Save Settings' ); ?>

        </form>

        <hr>

        <p>
            <a href="<?php echo esc_url(
                admin_url( 'admin.php?page=bth-cbt-paystack-test' )
            ); ?>">
                Run a connection test &rarr;
            </a>
        </p>

    </div>

    <?php
}
