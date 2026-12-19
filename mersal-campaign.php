<?php
/**
 * Plugin Name: Mersal Campaign
 * Plugin URI:  https://mersal.it/apps#wordpress
 * Description: Bulk WhatsApp, Telegram, SMS and email marketing campaigns for WordPress and WooCommerce: audience filters, scheduling, A/B tests and throttled sending.
 * Version:     1.6.2
 * Author:      Mersal
 * Author URI:  https://mersal.it
 * License:     GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: mersal-campaign
 * Domain Path: /languages
 * Requires at least: 6.3
 * Requires PHP: 7.4
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MCAMP_VERSION', '1.6.2' );
define( 'MCAMP_FILE', __FILE__ );
define( 'MCAMP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCAMP_URL', plugin_dir_url( __FILE__ ) );
define( 'MCAMP_MENU_SLUG', 'mersal-campaign' );

require_once MCAMP_DIR . 'includes/class-mersal-campaign-settings.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-icons.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-kses.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-security.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-connect.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-core.php';

// Admin-only: loaded only in wp-admin to reduce front-end memory.
if ( is_admin() ) {
	require_once MCAMP_DIR . 'includes/class-mersal-campaign-admin.php';
}

// ---- Mersal Suite: shared unified dashboard (works standalone too) ----
require_once MCAMP_DIR . 'includes/suite/suite-loader.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-suite-pages.php';
require_once MCAMP_DIR . 'includes/class-mersal-campaign-wizard.php';
mersal_suite_register_sdk( '1.10.0', MCAMP_DIR . 'includes/suite/class-mersal-suite.php' );
// Stored settings predate any default changed since install — bring them
// up to this build's revision before anything reads them.
add_action( 'plugins_loaded', array( 'Mersal_Campaign_Settings', 'maybe_upgrade' ), 1 );
add_action( 'plugins_loaded', 'mcamp_register_suite', 6 );

/**
 * Register Mersal Campaign into the Mersal Suite shell.
 */
function mcamp_register_suite() {
	if ( ! class_exists( 'Mersal_Suite' ) ) {
		return;
	}
	Mersal_Campaign_Suite_Pages::init();
	Mersal_Campaign_Wizard::init();
	Mersal_Suite::register(
		array(
			'id'            => 'cm',
			'name'          => array( 'ar' => 'مرسال للحملات', 'en' => 'Mersal Campaigns' ),
			'sub'           => array( 'ar' => 'تسويق وحملات', 'en' => 'Marketing campaigns' ),
			'icon'          => 'campaign',
			'accent'        => '#ea7c39',
			'version'       => MCAMP_VERSION,
			'order'         => 30,
			'default_route' => 'cm.dash',
			'routes'        => array_merge( Mersal_Campaign_Suite_Pages::routes(), Mersal_Suite_Wizard::route_map( 'cm' ) ),
			'nav'           => array(
				array( array( 'ar' => 'نظرة عامة', 'en' => 'Overview' ), array(
					array( 'cm.wizard', array( 'ar' => 'معالج الإعداد', 'en' => 'Setup wizard' ), 'auto_fix_high', Mersal_Suite_Wizard::is_done( 'cm' ) ? array() : array( 'dot' => true ) ),
					array( 'cm.dash', array( 'ar' => 'لوحة التحكم', 'en' => 'Dashboard' ), 'monitoring' ),
					array( 'cm.analytics', array( 'ar' => 'التحليلات', 'en' => 'Analytics' ), 'insights' ),
				) ),
				array( array( 'ar' => 'الحملات', 'en' => 'Campaigns' ), array(
					array( 'cm.campaigns', array( 'ar' => 'كل الحملات', 'en' => 'All campaigns' ), 'campaign' ),
					array( 'cm.edit', array( 'ar' => 'حملة جديدة', 'en' => 'New campaign' ), 'add_circle' ),
					array( 'cm.builder', array( 'ar' => 'إنشاء سريع', 'en' => 'Quick builder' ), 'auto_awesome' ),
					array( 'cm.ab', array( 'ar' => 'اختبار A/B', 'en' => 'A/B Testing' ), 'science' ),
				) ),
				array( array( 'ar' => 'الأتمتة', 'en' => 'Automation' ), array(
					array( 'cm.auto', array( 'ar' => 'الأتمتة', 'en' => 'Automations' ), 'account_tree' ),
				) ),
				array( array( 'ar' => 'قنوات الإرسال', 'en' => 'Sending channels' ), array(
					// The one place a sending method is switched on or off.
					array( 'cm.sending', array( 'ar' => 'طرق الإرسال', 'en' => 'Sending methods' ), 'tune' ),
					array( 'cm.connect', array( 'ar' => 'ربط مرسال', 'en' => 'Mersal account' ), 'link' ),
				) ),
				array( array( 'ar' => 'البيانات', 'en' => 'Data' ), array(
					array( 'cm.logs', array( 'ar' => 'سجل النشاط', 'en' => 'Activity log' ), 'receipt_long' ),
				) ),
			),
		)
	);
}

/**
 * Boot the plugin once all plugins are loaded.
 */
function mcamp_boot() {
	// Mersal account connection (SSO + WhatsApp/SMS/Email sending gateway).
	$connect = new Mersal_Campaign_Connect();
	$connect->init();

	// Campaign engine: tables, queue, cron sender, AJAX endpoints.
	$core = new Mersal_Campaign_Core( $connect );
	$core->init();

	if ( is_admin() ) {
		$admin = new Mersal_Campaign_Admin( $core, $connect );
		$admin->init();

		// Feed the linked Mersal account's notifications into the shared Suite
		// bell (nothing is fetched before an account is linked). The bell de-dupes by id, so several Mersal
		// plugins fetching the same broadcast list only show each item once.
		add_filter(
			'mersal_suite_notifications',
			static function ( $items ) use ( $connect ) {
				return array_merge( is_array( $items ) ? $items : array(), $connect->suite_bell_items() );
			}
		);
	}
}
add_action( 'plugins_loaded', 'mcamp_boot' );

/**
 * Apply the custom SMTP override to wp_mail when an SMTP host is configured.
 *
 * @param PHPMailer\PHPMailer\PHPMailer|object $phpmailer Mailer instance.
 */
add_action(
	'phpmailer_init',
	function ( $phpmailer ) {
		$host = Mersal_Campaign_Settings::get( 'smtp_host' );
		if ( ! $host ) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = $host;
		$phpmailer->Port       = (int) Mersal_Campaign_Settings::get( 'smtp_port', 587 );
		$enc                   = Mersal_Campaign_Settings::get( 'smtp_enc', 'tls' );
		$phpmailer->SMTPSecure = ( 'none' === $enc ) ? '' : $enc;
		$user                  = Mersal_Campaign_Settings::get( 'smtp_user' );
		$pass                  = Mersal_Campaign_Settings::get( 'smtp_pass' );
		if ( $user ) {
			$phpmailer->SMTPAuth = true;
			$phpmailer->Username = $user;
			$phpmailer->Password = $pass;
		}
		$from = Mersal_Campaign_Settings::get( 'email_from' );
		if ( $from && is_email( $from ) ) {
			$name = Mersal_Campaign_Settings::get( 'email_from_name' );
			$phpmailer->setFrom( $from, $name ? $name : get_bloginfo( 'name' ), false );
		}
	}
);

/**
 * Register a 1-minute cron schedule for the campaign queue processor.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
add_filter(
	'cron_schedules',
	function ( $schedules ) {
		if ( ! isset( $schedules['mcamp_minute'] ) ) {
			$schedules['mcamp_minute'] = array(
				'interval' => 60,
				'display'  => __( 'Every minute (Mersal Campaign)', 'mersal-campaign' ),
			);
		}
		return $schedules;
	}
);

/**
 * Activation: create tables, seed defaults, schedule the recurring sender.
 */
register_activation_hook(
	__FILE__,
	function () {
		Mersal_Campaign_Settings::seed_defaults();
		Mersal_Campaign_Core::install_tables();
		add_option( 'mcamp_activated_at', time() );
		if ( class_exists( 'Mersal_Suite_Wizard' ) ) {
			Mersal_Suite_Wizard::arm_first_run( 'cm' );
		} else {
			// The SDK loads on plugins_loaded, which has already fired by the
			// time an activation hook runs on a fresh install — set the flag by
			// hand so the first admin page load still opens the wizard.
			update_option( 'mersal_suite_wizard_launch', 'cm', false );
		}
		if ( ! wp_next_scheduled( 'mcamp_cron_send' ) ) {
			wp_schedule_event( time() + 60, 'mcamp_minute', 'mcamp_cron_send' );
		}
	}
);

/**
 * Deactivation: clear the recurring sender.
 */
register_deactivation_hook(
	__FILE__,
	function () {
		$ts = wp_next_scheduled( 'mcamp_cron_send' );
		if ( $ts ) {
			wp_unschedule_event( $ts, 'mcamp_cron_send' );
		}
		wp_clear_scheduled_hook( 'mcamp_cron_send' );
		// …and the background gateway refresh. It is re-scheduled on the next
		// `init` while the plugin is active, so nothing has to restore it.
		if ( class_exists( 'Mersal_Campaign_Connect' ) ) {
			wp_clear_scheduled_hook( Mersal_Campaign_Connect::CRON_SYNC );
		}
	}
);
