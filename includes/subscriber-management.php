
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Register Subscribers submenu.
 */
function bth_cbt_register_subscribers_menu() {

    add_submenu_page(
        'bth-cbt-manager',
        'Subscribers',
        'Subscribers',
        'manage_options',
        'bth-cbt-subscribers',
        'bth_cbt_render_subscribers_page'
    );

}

add_action(
    'admin_menu',
    'bth_cbt_register_subscribers_menu',
    10
);


/**
 * Get subscription counts.
 */
function bth_cbt_get_subscription_counts() {

    global $wpdb;

    $table_name = bth_cbt_get_subscriptions_table();

    $counts = array();

    $statuses = array(
        'active',
        'pending',
        'expired',
        'cancelled',
    );

    foreach ( $statuses as $status ) {

        $counts[ $status ] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM $table_name
                WHERE status = %s",
                $status
            )
        );

    }

    $counts['total'] = array_sum( $counts );

    return $counts;
}


/**
 * Format subscription status.
 */
function bth_cbt_format_subscription_status( $status ) {

    $labels = array(
        'active'    => 'Active',
        'pending'   => 'Pending',
        'expired'   => 'Expired',
        'cancelled' => 'Cancelled',
    );

    return isset( $labels[ $status ] )
        ? $labels[ $status ]
        : ucfirst( $status );
}


/**
 * Render Subscribers management page.
 */
function bth_cbt_render_subscribers_page() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            'You do not have permission to access this page.'
        );
    }

    global $wpdb;

    $table_name = bth_cbt_get_subscriptions_table();

    $users_table = $wpdb->users;

    $counts = bth_cbt_get_subscription_counts();

    /*
     * Search and filter.
     */
    $search = isset( $_GET['search'] )
        ? sanitize_text_field(
            wp_unslash( $_GET['search'] )
        )
        : '';

    $status = isset( $_GET['status'] )
        ? sanitize_text_field(
            wp_unslash( $_GET['status'] )
        )
        : '';

    $allowed_statuses = array(
        'active',
        'pending',
        'expired',
        'cancelled',
    );

    if (
        ! empty( $status ) &&
        ! in_array( $status, $allowed_statuses, true )
    ) {
        $status = '';
    }


    /*
     * Pagination.
     */
    $per_page = 20;

    $current_page = isset( $_GET['paged'] )
        ? max(
            1,
            absint( $_GET['paged'] )
        )
        : 1;

    $offset = ( $current_page - 1 ) * $per_page;


    /*
     * Build query conditions.
     */
    $where = array(
        '1=1',
    );

    $query_values = array();

    if ( ! empty( $status ) ) {

        $where[] = 's.status = %s';

        $query_values[] = $status;

    }

    if ( ! empty( $search ) ) {

        $where[] = '(
            u.display_name LIKE %s
            OR u.user_email LIKE %s
            OR s.plan_name LIKE %s
        )';

        $search_term = '%' . $wpdb->esc_like( $search ) . '%';

        $query_values[] = $search_term;
        $query_values[] = $search_term;
        $query_values[] = $search_term;

    }

    $where_sql = implode(
        ' AND ',
        $where
    );


    /*
     * Get total matching records.
     */
    $count_sql = "
        SELECT COUNT(*)
        FROM $table_name s
        LEFT JOIN $users_table u
            ON s.user_id = u.ID
        WHERE $where_sql
    ";

    if ( ! empty( $query_values ) ) {

        $total_items = (int) $wpdb->get_var(
            $wpdb->prepare(
                $count_sql,
                $query_values
            )
        );

    } else {

        $total_items = (int) $wpdb->get_var(
            $count_sql
        );

    }


    /*
     * Get subscription records.
     */
    $records_sql = "
        SELECT
            s.*,
            u.display_name,
            u.user_email
        FROM $table_name s
        LEFT JOIN $users_table u
            ON s.user_id = u.ID
        WHERE $where_sql
        ORDER BY s.created_at DESC
        LIMIT %d OFFSET %d
    ";

    $records_values = $query_values;

    $records_values[] = $per_page;
    $records_values[] = $offset;

    $records = $wpdb->get_results(
        $wpdb->prepare(
            $records_sql,
            $records_values
        )
    );


    $total_pages = (int) ceil(
        $total_items / $per_page
    );


    ?>

    <div class="wrap">

        <h1>Subscribers</h1>

        <p>
            View and monitor student subscription records.
        </p>


        <!-- Subscription statistics -->

        <div style="
            display:grid;
            grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
            gap:15px;
            margin:20px 0;
        ">

            <?php

            $stat_cards = array(
                'total'     => 'Total Subscriptions',
                'active'    => 'Active',
                'pending'   => 'Pending',
                'expired'   => 'Expired',
                'cancelled' => 'Cancelled',
            );

            foreach ( $stat_cards as $key => $label ) :

                ?>

                <div style="
                    background:#fff;
                    border:1px solid #dcdcde;
                    padding:18px;
                    border-radius:5px;
                ">

                    <div style="
                        color:#646970;
                        margin-bottom:8px;
                    ">

                        <?php echo esc_html( $label ); ?>

                    </div>

                    <strong style="
                        font-size:24px;
                    ">

                        <?php echo esc_html( $counts[ $key ] ); ?>

                    </strong>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- Search and filters -->

        <form
            method="get"
            style="margin:20px 0;"
        >

            <input
                type="hidden"
                name="page"
                value="bth-cbt-subscribers"
            >

            <input
                type="search"
                name="search"
                value="<?php echo esc_attr( $search ); ?>"
                placeholder="Search student or plan..."
            >

            <select name="status">

                <option value="">
                    All Statuses
                </option>

                <?php foreach ( $allowed_statuses as $status_option ) : ?>

                    <option
                        value="<?php echo esc_attr( $status_option ); ?>"
                        <?php selected( $status, $status_option ); ?>
                    >

                        <?php
                        echo esc_html(
                            bth_cbt_format_subscription_status(
                                $status_option
                            )
                        );
                        ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button
                type="submit"
                class="button"
            >
                Filter
            </button>

            <a
                href="<?php echo esc_url(
                    admin_url(
                        'admin.php?page=bth-cbt-subscribers'
                    )
                ); ?>"
                class="button"
            >
                Reset
            </a>

        </form>


        <!-- Subscribers table -->

        <table class="widefat striped">

            <thead>

                <tr>

                    <th>Student</th>
                    <th>Plan</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Start Date</th>
                    <th>Expiry Date</th>
                    <th>Grace Expiry</th>
                    <th>Payment Reference</th>

                </tr>

            </thead>

            <tbody>

                <?php if ( ! empty( $records ) ) : ?>

                    <?php foreach ( $records as $record ) : ?>

                        <tr>

                            <td>

                                <strong>

                                    <?php
                                    echo esc_html(
                                        $record->display_name
                                            ? $record->display_name
                                            : 'Unknown Student'
                                    );
                                    ?>

                                </strong>

                                <br>

                                <small>

                                    <?php
                                    echo esc_html(
                                        $record->user_email
                                            ? $record->user_email
                                            : 'User account unavailable'
                                    );
                                    ?>

                                </small>

                            </td>


                            <td>

                                <?php
                                echo esc_html(
                                    $record->plan_name
                                );
                                ?>

                                <br>

                                <small>

                                    <?php
                                    echo esc_html(
                                        $record->plan_duration
                                    );
                                    ?>

                                    days

                                </small>

                            </td>


                            <td>

                                <?php
                                echo esc_html(
                                    $record->currency
                                );
                                ?>

                                <?php
                                echo esc_html(
                                    number_format(
                                        (float) $record->amount
                                    )
                                );
                                ?>

                            </td>


                            <td>

                                <?php
                                $status_label =
                                    bth_cbt_format_subscription_status(
                                        $record->status
                                    );

                                ?>

                                <span>

                                    <?php
                                    echo esc_html(
                                        $status_label
                                    );
                                    ?>

                                </span>

                            </td>


                            <td>

                                <?php
                                echo esc_html(
                                    $record->start_date
                                        ? wp_date(
                                            'M j, Y',
                                            strtotime(
                                                $record->start_date
                                            )
                                        )
                                        : '—'
                                );
                                ?>

                            </td>


                            <td>

                                <?php
                                echo esc_html(
                                    $record->expiry_date
                                        ? wp_date(
                                            'M j, Y',
                                            strtotime(
                                                $record->expiry_date
                                            )
                                        )
                                        : '—'
                                );
                                ?>

                            </td>


                            <td>

                                <?php
                                echo esc_html(
                                    $record->grace_expiry_date
                                        ? wp_date(
                                            'M j, Y',
                                            strtotime(
                                                $record->grace_expiry_date
                                            )
                                        )
                                        : '—'
                                );
                                ?>

                            </td>


                            <td>

                                <?php
                                echo esc_html(
                                    $record->payment_reference
                                        ? $record->payment_reference
                                        : '—'
                                );
                                ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else : ?>

                    <tr>

                        <td colspan="8">

                            No subscription records found.

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>


        <!-- Pagination -->

        <?php if ( $total_pages > 1 ) : ?>

            <div style="margin-top:20px;">

                <?php

                echo wp_kses_post(
                    paginate_links(
                        array(
                            'base' => add_query_arg(
                                'paged',
                                '%#%'
                            ),
                            'format' => '',
                            'current' => $current_page,
                            'total' => $total_pages,
                            'prev_text' => '&laquo; Previous',
                            'next_text' => 'Next &raquo;',
                        )
                    )
                );

                ?>

            </div>

        <?php endif; ?>


        <p style="margin-top:15px;">

            Showing

            <?php
            echo esc_html(
                count( $records )
            );
            ?>

            of

            <?php
            echo esc_html(
                $total_items
            );
            ?>

            subscription records.

        </p>

    </div>

    <?php

}
