<?php

/**
 * Plugin Name: BTH CBT Manager
 * Description: Computer-Based Testing management system for Boki Technology Hub.
 * Version: 1.0.0
 * Author: Boki Technology Hub
 * Text Domain: bth-cbt-manager
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Define plugin constants.
 */
define('BTH_CBT_VERSION', '1.0.0');
define('BTH_CBT_PATH', plugin_dir_path(__FILE__));
define('BTH_CBT_URL', plugin_dir_url(__FILE__));

/**
 * Load plugin modules.
 */
require_once BTH_CBT_PATH . 'includes/exam-management.php';
require_once BTH_CBT_PATH . 'includes/topic-management.php';
require_once BTH_CBT_PATH . 'includes/question-bank.php';
require_once BTH_CBT_PATH . 'includes/question-settings.php';
require_once BTH_CBT_PATH . 'includes/ai-topic-classification.php';
require_once BTH_CBT_PATH . 'includes/import-questions.php';
require_once BTH_CBT_PATH . 'includes/question-parser.php';
require_once BTH_CBT_PATH . 'includes/question-review.php';
require_once BTH_CBT_PATH . 'includes/question-review-dashboard.php';
require_once BTH_CBT_PATH . 'includes/subscription-management.php';
require_once BTH_CBT_PATH . 'includes/subscription-database.php';
require_once BTH_CBT_PATH . 'includes/subscriber-management.php';
require_once BTH_CBT_PATH . 'includes/paystack-integration.php';
require_once BTH_CBT_PATH . 'includes/paystack-settings.php';
require_once BTH_CBT_PATH . 'includes/subscription-checkout.php';
require_once BTH_CBT_PATH . 'includes/payment-verification.php';
require_once BTH_CBT_PATH . 'includes/subscription-status.php';
require_once BTH_CBT_PATH . 'includes/subscription-access.php';
require_once BTH_CBT_PATH . 'includes/student-auth.php';
require_once BTH_CBT_PATH . 'includes/student-study.php';
require_once BTH_CBT_PATH . 'includes/student-account-bar.php';
require_once BTH_CBT_PATH . 'includes/student-examination.php';
require_once BTH_CBT_PATH . 'includes/question-import-handler.php';

/**
 * Register admin menu.
 *
 * Priority 9 ensures the parent menu is registered
 * before submenu pages registered at priority 10.
 */
function bth_cbt_register_admin_menu()
{

    add_menu_page(
        'BTH CBT Manager',
        'BTH CBT',
        'manage_options',
        'bth-cbt-manager',
        'bth_cbt_dashboard_page',
        'dashicons-welcome-learn-more',
        25
    );
}

add_action(
    'admin_menu',
    'bth_cbt_register_admin_menu',
    9
);


/**
 * Display CBT dashboard.
 */
function bth_cbt_dashboard_page()
{

?>

    <div class="wrap">

        <h1>BTH CBT Manager</h1>

        <p>
            Welcome to the Boki Technology Hub CBT Management System.
        </p>

        <hr>

        <h2>System Status</h2>

        <p>Plugin successfully installed and activated.</p>

    </div>

<?php

}
