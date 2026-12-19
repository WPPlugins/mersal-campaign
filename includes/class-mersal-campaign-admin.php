<?php
/**
 * Mersal Campaign — admin UI.
 *
 * Renders the full single-page admin app (sidebar / topbar / pages) using the
 * shared Mersal design system (inline CSS + JS). Campaign create/edit posts to
 * admin-post; settings save through the shared AJAX autosave bar.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mersal_Campaign_Admin {

	/** @var Mersal_Campaign_Core */
	private $core;

	/** @var Mersal_Campaign_Connect */
	private $connect;

	/** @var string Buffered save-bar markup. */
	private $save_bar_html = '';

	/** @var bool Whether we are rendering a page embedded inside the Mersal Suite shell. */
	private $embed = false;

	/** @var bool Whether the embedded CSS/JS assets were already printed this request. */
	private static $suite_assets_printed = false;

	/**
	 * @param Mersal_Campaign_Core    $core    Engine.
	 * @param Mersal_Campaign_Connect $connect Account / gateway.
	 */
	public function __construct( Mersal_Campaign_Core $core, Mersal_Campaign_Connect $connect ) {
		$this->core    = $core;
		$this->connect = $connect;
	}

	/**
	 * Hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'redirect_legacy_menu' ), 1 );
		// When the Suite owns the menu, page=mersal-campaign is unregistered and
		// wp-admin dies 403 BEFORE admin_init — this hook fires just before that
		// wp_die, so legacy links 302 to the suite instead of a dead end.
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_init', array( $this, 'handle_prefs' ) );
		add_action( 'admin_post_mcamp_save_settings', array( $this, 'save_settings' ) );
		add_action( 'wp_ajax_mcamp_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'admin_post_mcamp_save_campaign', array( $this, 'handle_save_campaign' ) );
		add_action( 'wp_ajax_mcamp_admin_pref', array( $this, 'ajax_admin_pref' ) );
		add_action( 'wp_ajax_mcamp_notif_seen', array( $this, 'ajax_notif_seen' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Plumbing                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Register the top-level admin menu.
	 */
	public function register_menu() {
		// Folded into the unified Mersal Suite menu when the Suite SDK is present.
		if ( class_exists( 'Mersal_Suite' ) ) {
			return;
		}
		$icon = plugins_url( 'assets/img/icon.svg', MCAMP_FILE );
		add_menu_page(
			__( 'Mersal Campaign', 'mersal-campaign' ),
			__( 'Mersal Campaign', 'mersal-campaign' ),
			'manage_options',
			MCAMP_MENU_SLUG,
			array( $this, 'render' ),
			$icon,
			58.1
		);
	}

	/**
	 * Map a legacy standalone sub-page id to its Mersal Suite route leaf.
	 *
	 * @param string $page Legacy `mcamp_page` value.
	 * @return string Suite leaf (without the `cm.` prefix).
	 */
	public static function suite_leaf( $page ) {
		$map = array(
			'dashboard' => 'dash',
			'campaigns' => 'campaigns',
			'edit'      => 'edit',
			'sending'   => 'sending',
			'mersal'    => 'connect',
			'logs'      => 'logs',
		);
		return isset( $map[ $page ] ) ? $map[ $page ] : 'dash';
	}

	/**
	 * Redirect legacy `page=mersal-campaign` URLs to the unified Mersal Suite route.
	 */
	public function redirect_legacy_menu() {
		if ( ! class_exists( 'Mersal_Suite' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || MCAMP_MENU_SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['mcamp_page'] ) ? sanitize_key( wp_unslash( $_GET['mcamp_page'] ) ) : 'dashboard';
		if ( 'mersal' === $page && class_exists( 'Mersal_Suite_Account' ) ) {
			$url = Mersal_Suite_Account::connect_url( 'cm' );
		} else {
			$url = Mersal_Suite::instance()->url( 'cm.' . self::suite_leaf( $page ) );
		}
		$passthrough = array( 'motp_tab', 'motp_sync_gateways', 'mcamp_sync_gateways', 'synced', '_wpnonce' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- carries query args over to the new screen; nothing is changed here.
		foreach ( $passthrough as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$val = 'motp_tab' === $key ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				$url = add_query_arg( $key, $val, $url );
			}
		}
		if ( isset( $_GET['id'] ) ) {
			$url = add_query_arg( 'id', absint( $_GET['id'] ), $url );
		}
		// phpcs:enable
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Whether this is our admin screen.
	 *
	 * @return bool
	 */
	private function is_our_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_admin() && isset( $_GET['page'] ) && MCAMP_MENU_SLUG === $_GET['page'];
	}

	/**
	 * Enqueue web fonts on our screen (design CSS/JS print inline in render()).
	 *
	 * @param string $hook Current page hook.
	 */
	public function enqueue( $hook ) {
		if ( ! $this->is_our_screen() && ! $this->is_suite_screen() ) {
			return;
		}
		wp_enqueue_media();
		// Web fonts are bundled with the plugin (includes/suite/assets/fonts).
		wp_enqueue_style( 'mcamp-fonts', MCAMP_URL . 'includes/suite/assets/fonts/fonts.css', array(), MCAMP_VERSION );
	}

	/**
	 * Whether the current request is the unified Mersal Suite screen.
	 *
	 * @return bool
	 */
	private function is_suite_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_admin() && isset( $_GET['page'] ) && 'mersal-suite' === $_GET['page'];
	}

	/**
	 * Print the admin stylesheets where they are needed and queue the icon
	 * swapper and the app script for the footer (once per page).
	 *
	 * @param array $cfg Config exposed as window.MCAMP_ADMIN.
	 */
	private function print_assets( array $cfg ) {
		wp_enqueue_style( 'mcamp-admin', MCAMP_URL . 'assets/css/admin.css', array(), MCAMP_VERSION );
		wp_enqueue_style( 'mcamp-admin-extra', MCAMP_URL . 'assets/css/admin-extra.css', array( 'mcamp-admin' ), MCAMP_VERSION );
		wp_print_styles( array( 'mcamp-admin', 'mcamp-admin-extra' ) );

		wp_register_script( 'mcamp-icons', false, array(), MCAMP_VERSION, true );
		wp_add_inline_script( 'mcamp-icons', Mersal_Campaign_Icons::inline_script() );
		wp_enqueue_script( 'mcamp-admin', MCAMP_URL . 'assets/js/admin.js', array( 'mcamp-icons' ), MCAMP_VERSION, true );
		wp_add_inline_script( 'mcamp-admin', 'window.MCAMP_ADMIN = ' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/**
	 * Attach a page script, buffered from the template that follows it, to the
	 * admin script so it prints in the footer through wp_add_inline_script().
	 *
	 * @param string $js JavaScript source.
	 */
	private function inline_js( $js ) {
		$js = trim( (string) $js );
		if ( '' !== $js ) {
			wp_add_inline_script( 'mcamp-admin', $js );
		}
	}

	/**
	 * Add a body class so the app can take over the content area.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->is_our_screen() ) {
			$classes .= ' mcamp-screen';
		}
		return $classes;
	}

	/**
	 * Current sub-page id.
	 *
	 * @return string
	 */
	private function current_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$p = isset( $_GET['mcamp_page'] ) ? sanitize_key( wp_unslash( $_GET['mcamp_page'] ) ) : 'dashboard';
		return $p ? $p : 'dashboard';
	}

	/**
	 * URL to a sub-page.
	 *
	 * @param string $page Sub-page id.
	 * @return string
	 */
	private function page_url( $page ) {
		if ( $this->embed && class_exists( 'Mersal_Suite' ) ) {
			return Mersal_Suite::instance()->url( 'cm.' . self::suite_leaf( $page ) );
		}
		return admin_url( 'admin.php?page=' . MCAMP_MENU_SLUG . '&mcamp_page=' . $page );
	}

	/* ------------------------------------------------------------------ */
	/* Preferences (lang / dark)                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * One-time light default + pref redirect cleanup.
	 */
	public function handle_prefs() {
		if ( ! $this->is_our_screen() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '1' !== get_option( 'mcamp_light_default_applied' ) ) {
			Mersal_Campaign_Settings::update( array( 'theme' => 'light' ) );
			update_option( 'mcamp_light_default_applied', '1' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['mcamp_pref'] ) ) {
			return;
		}
		check_admin_referer( 'mcamp_pref' );
		wp_safe_redirect( remove_query_arg( array( 'mcamp_pref', 'mcamp_val', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * AJAX: persist language / dark mode.
	 */
	public function ajax_admin_pref() {
		check_ajax_referer( 'mcamp_pref', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$pref = isset( $_POST['pref'] ) ? sanitize_key( wp_unslash( $_POST['pref'] ) ) : '';
		$val  = isset( $_POST['val'] ) ? sanitize_text_field( wp_unslash( $_POST['val'] ) ) : '';
		if ( 'lang' === $pref && in_array( $val, array( 'ar', 'en' ), true ) ) {
			Mersal_Campaign_Settings::update( array( 'lang' => $val ) );
		} elseif ( 'dark' === $pref ) {
			Mersal_Campaign_Settings::update( array( 'dark' => ( '1' === $val ) ? 1 : 0 ) );
		} else {
			wp_send_json_error( array( 'message' => 'invalid' ), 400 );
		}
		$s = Mersal_Campaign_Settings::all();
		wp_send_json_success( array( 'lang' => $s['lang'], 'dark' => ! empty( $s['dark'] ) ) );
	}

	/**
	 * AJAX: clear notification pip (no-op store).
	 */
	public function ajax_notif_seen() {
		check_ajax_referer( 'mcamp_notif', 'nonce' );
		if ( current_user_can( 'manage_options' ) ) {
			update_user_meta( get_current_user_id(), 'mcamp_notif_seen', time() );
		}
		wp_send_json_success();
	}

	/* ------------------------------------------------------------------ */
	/* Save: settings + campaign                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Persist settings (non-AJAX form fallback).
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mersal-campaign' ) );
		}
		check_admin_referer( 'mcamp_save_settings', 'mcamp_nonce' );
		$page = $this->persist_settings();
		wp_safe_redirect( add_query_arg( 'updated', '1', $this->page_url( $page ) ) );
		exit;
	}

	/**
	 * Persist settings via AJAX (autosave bar).
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'mcamp_save_settings', 'mcamp_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$page = $this->persist_settings();
		wp_send_json_success( array( 'page' => $page, 'message' => __( 'Settings saved.', 'mersal-campaign' ) ) );
	}

	/**
	 * Read posted mcamp[] settings and store.
	 *
	 * @return string Sub-page id.
	 */
	private function persist_settings() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller verified the nonce; Mersal_Campaign_Settings::update() sanitizes every field.
		$raw = isset( $_POST['mcamp'] ) && is_array( $_POST['mcamp'] ) ? wp_unslash( $_POST['mcamp'] ) : array();
		Mersal_Campaign_Settings::update( $raw );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$page = isset( $_POST['mcamp_page'] ) ? sanitize_key( wp_unslash( $_POST['mcamp_page'] ) ) : 'sending';
		return $page ? $page : 'sending';
	}

	/**
	 * Handle the campaign create/edit form submit.
	 */
	public function handle_save_campaign() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mersal-campaign' ) );
		}
		check_admin_referer( 'mcamp_save_campaign', 'mcamp_nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$res = $this->core->save_campaign( wp_unslash( $_POST ) );
		if ( ! empty( $res['ok'] ) ) {
			wp_safe_redirect( add_query_arg( 'saved', '1', $this->page_url( 'campaigns' ) ) );
		} else {
			$url = add_query_arg( 'error', rawurlencode( $res['message'] ?? '1' ), $this->page_url( 'edit' ) );
			wp_safe_redirect( $url );
		}
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Shell                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Render the whole admin app.
	 */
	public function render() {
		$s     = Mersal_Campaign_Settings::all();
		$theme = $s['theme'];
		$lang  = $s['lang'];
		$dir   = 'ar' === $lang ? 'rtl' : 'ltr';
		$page  = $this->current_page();
		$dark  = ! empty( $s['dark'] ) ? 'true' : 'false';
		$font  = in_array( $s['ui_font'] ?? 'tajawal', array( 'tajawal', 'cairo', 'system' ), true ) ? $s['ui_font'] : 'tajawal';
		$en    = ( 'en' === $lang );

		$cfg = array(
			'ajax'       => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'mcamp_pref' ),
			'saveNonce'  => wp_create_nonce( 'mcamp_save_settings' ),
			'notifNonce' => wp_create_nonce( 'mcamp_notif' ),
			'shell'      => $this->page_url( $page ),
			'lang'       => $lang,
			'dark'       => ! empty( $s['dark'] ),
			'i18n'       => array(
				'discard' => $en ? 'Discard' : 'تجاهل',
				'save'    => $en ? 'Save changes' : 'حفظ التغييرات',
				'saving'  => $en ? 'Saving…' : 'جاري الحفظ…',
				'saved'   => $en ? 'All changes saved' : 'كل التغييرات محفوظة',
				'unsaved' => $en ? 'You have unsaved changes' : 'لديك تغييرات غير محفوظة',
			),
		);
		$this->print_assets( $cfg );

		echo '<div class="mcamp-app" data-theme="' . esc_attr( $theme ) . '" data-dark="' . esc_attr( $dark ) . '" data-font="' . esc_attr( $font ) . '" dir="' . esc_attr( $dir ) . '" data-collapsed="false">';
		$this->sidebar( $page, $lang );

		echo '<div class="main">';
		$this->topbar( $page, $lang );
		echo '<div class="page scroll">';
		$this->render_page_body( $page, $s, $lang );
		echo '</div></div>'; // .page .main
		echo '</div>'; // .mcamp-app
	}

	/**
	 * Render a single sub-page body (cards/forms only — no shell chrome).
	 *
	 * @param string $page Sub-page id.
	 * @param array  $s    Settings.
	 * @param string $lang Language.
	 */
	private function render_page_body( $page, $s, $lang ) {
		switch ( $page ) {
			case 'campaigns':
				$this->page_campaigns( $lang );
				break;
			case 'edit':
				$this->page_edit( $s, $lang );
				break;
			case 'sending':
				$this->page_sending( $s, $lang );
				break;
			case 'mersal':
				$this->page_mersal( $s, $lang );
				break;
			case 'logs':
				$this->page_logs( $lang );
				break;
			case 'dashboard':
			default:
				$this->page_dashboard( $s, $lang );
		}
	}

	/**
	 * Render a legacy sub-page embedded inside the Mersal Suite shell.
	 *
	 * @param string            $page Standalone sub-page id.
	 * @param Mersal_Suite|null $ctx  Suite context.
	 */
	public function render_suite_page( $page, $ctx = null ) {
		$s    = Mersal_Campaign_Settings::all();
		$lang = ( $ctx && method_exists( $ctx, 'lang' ) ) ? $ctx->lang() : $s['lang'];
		$en   = ( 'en' === $lang );
		$dir  = 'ar' === $lang ? 'rtl' : 'ltr';
		$font = in_array( $s['ui_font'] ?? 'tajawal', array( 'tajawal', 'cairo', 'system' ), true ) ? $s['ui_font'] : 'tajawal';
		$dark = ! empty( $s['dark'] ) ? 'true' : 'false';

		$this->embed = true;

		if ( ! self::$suite_assets_printed ) {
			self::$suite_assets_printed = true;

			$cfg = array(
				'ajax'       => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'mcamp_pref' ),
				'saveNonce'  => wp_create_nonce( 'mcamp_save_settings' ),
				'notifNonce' => wp_create_nonce( 'mcamp_notif' ),
				'shell'      => $ctx ? $ctx->url( 'cm.' . self::suite_leaf( $page ) ) : '',
				'lang'       => $lang,
				'dark'       => ! empty( $s['dark'] ),
				'embedded'   => true,
				'i18n'       => array(
					'discard' => $en ? 'Discard' : 'تجاهل',
					'save'    => $en ? 'Save changes' : 'حفظ التغييرات',
					'saving'  => $en ? 'Saving…' : 'جاري الحفظ…',
					'saved'   => $en ? 'All changes saved' : 'كل التغييرات محفوظة',
					'unsaved' => $en ? 'You have unsaved changes' : 'لديك تغييرات غير محفوظة',
				),
			);
			$this->print_assets( $cfg );
		}

		echo '<div class="mcamp-app mcamp-embed" data-theme="light" data-dark="' . esc_attr( $dark ) . '" data-font="' . esc_attr( $font ) . '" dir="' . esc_attr( $dir ) . '">';
		echo '<div class="page scroll">';
		$this->render_page_body( $page, $s, $lang );
		echo '</div></div>';

		$this->embed = false;
	}

	/**
	 * Sidebar navigation.
	 *
	 * @param string $active Active page id.
	 * @param string $lang   Language.
	 */
	private function sidebar( $active, $lang ) {
		$en  = ( 'en' === $lang );
		$nav = array(
			array(
				'group' => $en ? 'Overview' : 'نظرة عامة',
				'items' => array(
					array( 'id' => 'dashboard', 'icon' => 'dashboard', 'label' => $en ? 'Dashboard' : 'الرئيسية' ),
				),
			),
			array(
				'group' => $en ? 'Campaigns' : 'الحملات',
				'items' => array(
					array( 'id' => 'campaigns', 'icon' => 'campaign', 'label' => $en ? 'All campaigns' : 'كل الحملات' ),
					array( 'id' => 'edit', 'icon' => 'add_circle', 'label' => $en ? 'New campaign' : 'حملة جديدة' ),
				),
			),
			array(
				'group' => $en ? 'Sending channels' : 'قنوات الإرسال',
				'items' => array(
					array( 'id' => 'mersal', 'icon' => 'hub', 'label' => $en ? 'Connect Mersal' : 'ربط حساب مرسال' ),
					array( 'id' => 'sending', 'icon' => 'tune', 'label' => $en ? 'Sending methods' : 'طرق الإرسال' ),
				),
			),
			array(
				'group' => $en ? 'Data' : 'البيانات',
				'items' => array(
					array( 'id' => 'logs', 'icon' => 'list_alt', 'label' => $en ? 'Activity log' : 'سجل النشاط' ),
				),
			),
		);

		echo '<aside class="sidebar">';
		echo '<div class="side-brand"><div class="logo">م</div><div class="name"><b>' . ( $en ? 'Mersal Campaign' : 'مرسال للحملات' ) . '</b><span>' . ( $en ? 'Bulk messaging' : 'الإرسال الجماعي' ) . '</span></div><div class="ver">v' . esc_html( MCAMP_VERSION ) . '</div></div>';
		echo '<nav class="side-nav scroll">';
		foreach ( $nav as $g ) {
			echo '<div><div class="side-group">' . esc_html( $g['group'] ) . '</div>';
			foreach ( $g['items'] as $it ) {
				$is_active = ( $active === $it['id'] );
				$cls       = 'side-link' . ( $is_active ? ' active' : '' );
				echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $this->page_url( $it['id'] ) ) . '"><span class="mi">' . esc_html( $it['icon'] ) . '</span><span>' . esc_html( $it['label'] ) . '</span></a>';
			}
			echo '</div>';
		}
		echo '</nav>';

		$connected = $this->connect->is_connected();
		echo '<div class="side-foot"><a class="side-account" href="' . esc_url( $this->page_url( 'mersal' ) ) . '">';
		if ( $connected ) {
			echo '<div class="av">' . esc_html( $this->connect->account_initials() ) . '</div>';
			$host = wp_parse_url( $this->connect->site_url(), PHP_URL_HOST );
			echo '<div class="info"><b>' . esc_html( $this->connect->account_name() ? $this->connect->account_name() : ( $en ? 'Mersal account' : 'حساب مرسال' ) ) . '</b><span>' . esc_html( $host ? $host : 'mersal.it' ) . ' · ' . ( $en ? 'Connected' : 'متصل' ) . '</span></div>';
		} else {
			echo '<div class="av">م</div><div class="info"><b>' . ( $en ? 'Connect Mersal' : 'ربط حساب مرسال' ) . '</b><span>' . ( $en ? 'Open account settings' : 'افتح صفحة الربط' ) . '</span></div>';
		}
		echo '<div class="dot" style="background:' . ( $connected ? 'var(--success)' : 'var(--fg-3)' ) . ';"></div></a></div>';
		echo '</aside>';
	}

	/**
	 * Topbar with breadcrumbs + lang/dark toggles.
	 *
	 * @param string $page Page id.
	 * @param string $lang Language.
	 */
	private function topbar( $page, $lang ) {
		$en      = ( 'en' === $lang );
		$titles  = $this->page_titles( $lang );
		$meta    = $titles[ $page ] ?? array( $en ? 'Overview' : 'نظرة عامة', $en ? 'Dashboard' : 'الرئيسية' );
		$is_dark = (bool) Mersal_Campaign_Settings::get( 'dark' );
		$brand   = $en ? 'Mersal Campaign' : 'مرسال للحملات';

		echo '<div class="topbar">';
		echo '<button class="icon-btn" data-collapse title="Toggle"><span class="mi">menu_open</span></button>';
		echo '<div class="crumbs"><span>' . esc_html( $brand ) . '</span><span class="mi sep sm">chevron_right</span><span>' . esc_html( $meta[0] ) . '</span><span class="mi sep sm">chevron_right</span><b>' . esc_html( $meta[1] ) . '</b></div>';
		echo '<div class="top-actions">';
		echo '<div class="lang-pill"><span class="mi sm">language</span><button type="button" class="seg ' . ( $en ? 'on' : '' ) . '" data-mcamp-pref-lang="en">EN</button><button type="button" class="seg ' . ( $en ? '' : 'on' ) . '" data-mcamp-pref-lang="ar">عربي</button></div>';
		echo '<button type="button" class="icon-btn" data-mcamp-pref-dark aria-pressed="' . ( $is_dark ? 'true' : 'false' ) . '"><span class="mi">' . ( $is_dark ? 'light_mode' : 'dark_mode' ) . '</span></button>';
		echo '<a class="btn primary" href="' . esc_url( $this->page_url( 'edit' ) ) . '"><span class="mi sm">add</span>' . ( $en ? 'New campaign' : 'حملة جديدة' ) . '</a>';
		echo '</div></div>';
	}

	/**
	 * Breadcrumb titles per page.
	 *
	 * @param string $lang Language.
	 * @return array
	 */
	private function page_titles( $lang ) {
		$en = ( 'en' === $lang );
		return array(
			'dashboard' => array( $en ? 'Overview' : 'نظرة عامة', $en ? 'Dashboard' : 'الرئيسية' ),
			'campaigns' => array( $en ? 'Campaigns' : 'الحملات', $en ? 'All campaigns' : 'كل الحملات' ),
			'edit'      => array( $en ? 'Campaigns' : 'الحملات', $en ? 'New campaign' : 'حملة جديدة' ),
			'mersal'    => array( $en ? 'Sending channels' : 'قنوات الإرسال', $en ? 'Connect Mersal' : 'ربط حساب مرسال' ),
			'sending'   => array( $en ? 'Sending methods' : 'طرق الإرسال', $en ? 'On, off and what each one needs' : 'التشغيل والإيقاف وما تحتاجه كل طريقة' ),
			'logs'      => array( $en ? 'Data' : 'البيانات', $en ? 'Activity log' : 'سجل النشاط' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Page: Dashboard                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Dashboard overview.
	 *
	 * @param array  $s    Settings.
	 * @param string $lang Language.
	 */
	private function page_dashboard( $s, $lang ) {
		$en    = ( 'en' === $lang );
		$ov    = $this->core->get_overview();
		$stats = $this->core->get_stats();
		$log   = $this->core->get_log( 6 );

		$this->page_head(
			$en ? 'Dashboard' : 'الرئيسية',
			$en ? 'A live overview of your bulk messaging activity.' : 'نظرة حيّة على نشاط الإرسال الجماعي.',
			'<a class="btn" href="' . esc_url( $this->page_url( 'campaigns' ) ) . '"><span class="mi sm">campaign</span>' . ( $en ? 'Campaigns' : 'الحملات' ) . '</a><a class="btn primary" href="' . esc_url( $this->page_url( 'edit' ) ) . '"><span class="mi sm">add</span>' . ( $en ? 'New campaign' : 'حملة جديدة' ) . '</a>'
		);

		$connected = $this->connect->is_connected();
		$sub       = $connected ? esc_html( $this->connect->account_email() ) . ' · ' . esc_html( $this->connect->plan_label() ) : ( $en ? 'Connect your Mersal account to send WhatsApp & SMS.' : 'اربط حساب مرسال لإرسال الواتساب والرسائل.' );
		echo '<div class="hero"><div class="inner"><div class="logo">م</div>';
		echo wp_kses( '<div style="flex:1;min-width:200px;"><div style="font-size:16px;font-weight:700;margin-bottom:4px;">' . ( $connected ? ( $en ? 'Connected to Mersal' : 'متّصل بمرسال' ) : ( $en ? 'Mersal Campaign is active' : 'مرسال للحملات مفعّل' ) ) . '</div><div style="font-size:13px;opacity:.9;">' . $sub . '</div></div>', Mersal_Campaign_Kses::allowed() );
		echo '<a class="btn" style="background:rgba(255,255,255,.16);color:#fff;border:1px solid rgba(255,255,255,.24);" href="' . esc_url( $this->page_url( 'mersal' ) ) . '">' . ( $connected ? ( $en ? 'Account' : 'الحساب' ) : ( $en ? 'Connect' : 'ربط' ) ) . '<span class="mi sm">arrow_forward</span></a>';
		echo '</div></div>';

		echo '<div class="grid-4" style="margin-bottom:20px;">';
		$this->stat( 'campaign', 'cyan', $en ? 'Campaigns' : 'الحملات', number_format_i18n( $ov['total'] ) );
		$this->stat( 'bolt', 'green', $en ? 'Active' : 'النشطة', number_format_i18n( $ov['active'] ) );
		$this->stat( 'outgoing_mail', 'violet', $en ? 'Messages sent' : 'رسائل أُرسلت', number_format_i18n( $stats['total'] ) );
		$this->stat( 'schedule', 'amber', $en ? 'Pending' : 'في الانتظار', number_format_i18n( $ov['pending'] ) );
		echo '</div>';

		echo '<div class="card"><div class="card-head"><div class="ico"><span class="mi">history</span></div><div class="t"><b>' . ( $en ? 'Recent activity' : 'آخر النشاط' ) . '</b><span>' . ( $en ? 'Latest sent messages' : 'آخر الرسائل المُرسلة' ) . '</span></div><div class="right"><a class="btn ghost sm" href="' . esc_url( $this->page_url( 'logs' ) ) . '">' . ( $en ? 'View all' : 'الكل' ) . '</a></div></div>';
		if ( empty( $log ) ) {
			$this->empty_state( 'inbox', $en ? 'No activity yet' : 'لا يوجد نشاط بعد', $en ? 'Messages you send will appear here.' : 'الرسائل المُرسلة ستظهر هنا.' );
		} else {
			echo '<table class="table"><thead><tr><th>' . ( $en ? 'Recipient' : 'المستلم' ) . '</th><th>' . ( $en ? 'Channel' : 'القناة' ) . '</th><th>' . ( $en ? 'Campaign' : 'الحملة' ) . '</th><th>' . ( $en ? 'Status' : 'الحالة' ) . '</th><th style="text-align:end;">' . ( $en ? 'Time' : 'الوقت' ) . '</th></tr></thead><tbody>';
			foreach ( $log as $r ) {
				echo wp_kses( '<tr><td>' . esc_html( $r['to'] ) . '</td><td>' . $this->channel_chip( $r['channel'] ) . '</td><td>' . esc_html( $r['campaign'] ?? '' ) . '</td><td>' . $this->status_chip( $r['status'], $en ) . '</td><td style="text-align:end;color:var(--fg-2);font-size:12px;">' . esc_html( $this->ago( $r['time'], $en ) ) . '</td></tr>', Mersal_Campaign_Kses::allowed() );
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Page: Campaigns list                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Campaigns list.
	 *
	 * @param string $lang Language.
	 */
	private function page_campaigns( $lang ) {
		$en   = ( 'en' === $lang );
		$rows = $this->core->get_campaigns();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="banner" style="margin-bottom:18px;"><span class="mi">check_circle</span><div>' . ( $en ? 'Campaign saved.' : 'تم حفظ الحملة.' ) . '</div></div>';
		}

		$this->page_head(
			$en ? 'All campaigns' : 'كل الحملات',
			$en ? 'Manage and monitor your bulk broadcasts.' : 'إدارة ومتابعة حملات الإرسال الجماعي.',
			'<a class="btn primary" href="' . esc_url( $this->page_url( 'edit' ) ) . '"><span class="mi sm">add</span>' . ( $en ? 'New campaign' : 'حملة جديدة' ) . '</a>'
		);

		echo '<div class="card"><div class="card-body" data-mcamp-campaigns data-nonce="' . esc_attr( wp_create_nonce( 'mcamp_campaign' ) ) . '">';
		if ( empty( $rows ) ) {
			$this->empty_state( 'campaign', $en ? 'No campaigns yet' : 'لا توجد حملات بعد', $en ? 'Create your first bulk campaign to get started.' : 'أنشئ أول حملة لتبدأ.' );
		} else {
			echo '<table class="table"><thead><tr><th>' . ( $en ? 'Name' : 'الاسم' ) . '</th><th>' . ( $en ? 'Channel' : 'القناة' ) . '</th><th>' . ( $en ? 'Progress' : 'التقدّم' ) . '</th><th>' . ( $en ? 'Status' : 'الحالة' ) . '</th><th style="text-align:end;">' . ( $en ? 'Actions' : 'إجراءات' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $c ) {
				$done = (int) $c->sent_count + (int) $c->failed_count;
				$pct  = $c->total_count > 0 ? min( 100, (int) round( $done / $c->total_count * 100 ) ) : 0;
				echo '<tr>';
				echo '<td><b>' . esc_html( $c->name ) . '</b></td>';
				echo wp_kses( '<td>' . $this->channel_chip( $c->channel ) . '</td>', Mersal_Campaign_Kses::allowed() );
				echo '<td><div style="display:flex;align-items:center;gap:8px;"><div style="flex:1;min-width:80px;height:6px;background:var(--surface-3);border-radius:999px;overflow:hidden;"><div style="width:' . esc_attr( $pct ) . '%;height:100%;background:var(--accent);"></div></div><span style="font-size:12px;color:var(--fg-2);">' . esc_html( $done ) . '/' . esc_html( $c->total_count ) . '</span></div>';
				if ( ! empty( $c->ab_split ) && (int) $c->ab_split > 0 ) {
					$ab = $this->core->get_ab_stats( $c->id );
					echo '<div class="mcamp-ab-stat" style="margin-top:4px;"><span>A/B</span><span class="ab">A ' . esc_html( $ab['a'] ) . '</span><span class="ab">B ' . esc_html( $ab['b'] ) . '</span></div>';
				}
				echo '</td>';
				echo wp_kses( '<td>' . $this->campaign_status_chip( $c->status, $en ) . '</td>', Mersal_Campaign_Kses::allowed() );
				echo '<td style="text-align:end;white-space:nowrap;">';
				echo '<a class="btn ghost sm" href="' . esc_url( add_query_arg( 'id', $c->id, $this->page_url( 'edit' ) ) ) . '"><span class="mi sm">edit</span></a> ';
				if ( 'active' === $c->status ) {
					echo '<button class="btn ghost sm" type="button" data-mcamp-toggle="1" data-id="' . esc_attr( $c->id ) . '"><span class="mi sm">pause</span></button> ';
				} elseif ( 'paused' === $c->status ) {
					echo '<button class="btn ghost sm" type="button" data-mcamp-toggle="0" data-id="' . esc_attr( $c->id ) . '"><span class="mi sm">play_arrow</span></button> ';
				} elseif ( 'completed' === $c->status ) {
					echo '<button class="btn ghost sm" type="button" data-mcamp-rerun data-id="' . esc_attr( $c->id ) . '"><span class="mi sm">refresh</span></button> ';
				} elseif ( 'risky' === $c->status ) {
					echo '<button class="btn primary sm" type="button" data-mcamp-approve data-id="' . esc_attr( $c->id ) . '" title="' . esc_attr( $en ? 'Approve & send' : 'موافقة وإرسال' ) . '"><span class="mi sm">verified</span>' . ( $en ? 'Approve' : 'موافقة' ) . '</button> ';
				}
				echo '<button class="btn ghost sm" type="button" data-mcamp-duplicate data-id="' . esc_attr( $c->id ) . '" title="' . esc_attr( $en ? 'Duplicate' : 'نسخ' ) . '"><span class="mi sm">content_copy</span></button> ';
				echo '<button class="btn ghost sm" type="button" data-mcamp-delete data-id="' . esc_attr( $c->id ) . '"><span class="mi sm">delete</span></button>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';

		$this->campaigns_list_js();
	}

	/**
	 * Inline JS for the campaigns list actions.
	 */
	private function campaigns_list_js() {
		$ajax = admin_url( 'admin-ajax.php' );
		ob_start();
		?>
		(function(){
			var box = document.querySelector('[data-mcamp-campaigns]');
			if (!box) return;
			var nonce = box.getAttribute('data-nonce');
			var ajax = <?php echo wp_json_encode( $ajax ); ?>;
			function post(action, id, extra){
				var fd = new FormData();
				fd.append('action', action);
				fd.append('nonce', nonce);
				fd.append('id', id);
				if (extra) Object.keys(extra).forEach(function(k){ fd.append(k, extra[k]); });
				return fetch(ajax, { method:'POST', body:fd, credentials:'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(){ window.location.reload(); });
			}
			box.addEventListener('click', function(e){
				var del = e.target.closest('[data-mcamp-delete]');
				if (del){ if (confirm('Delete this campaign?')) post('mcamp_delete_campaign', del.getAttribute('data-id')); return; }
				var tog = e.target.closest('[data-mcamp-toggle]');
				if (tog){ post('mcamp_toggle_campaign', tog.getAttribute('data-id'), { pause: tog.getAttribute('data-mcamp-toggle') }); return; }
				var rer = e.target.closest('[data-mcamp-rerun]');
				if (rer){ if (confirm('Re-run this campaign?')) post('mcamp_rerun_campaign', rer.getAttribute('data-id')); return; }
				var dup = e.target.closest('[data-mcamp-duplicate]');
				if (dup){ post('mcamp_duplicate_campaign', dup.getAttribute('data-id')); return; }
				var apr = e.target.closest('[data-mcamp-approve]');
				if (apr){ if (confirm('Approve and start sending this high-volume campaign?')) post('mcamp_approve_campaign', apr.getAttribute('data-id')); return; }
			});
		})();
		<?php
		$this->inline_js( (string) ob_get_clean() );
	}

	/* ------------------------------------------------------------------ */
	/* Page: Campaign edit / create                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Create / edit campaign form.
	 *
	 * @param array  $s    Settings.
	 * @param string $lang Language.
	 */
	private function page_edit( $s, $lang ) {
		$en = ( 'en' === $lang );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$c  = $id ? $this->core->get_campaign( $id ) : null;

		$val = function ( $prop, $default = '' ) use ( $c ) {
			return $c && isset( $c->$prop ) ? $c->$prop : $default;
		};
		$roles_sel     = $c ? (array) json_decode( $c->target_roles, true ) : array();
		$users_sel     = $c ? (array) json_decode( $c->target_users, true ) : array();
		$countries_sel = $c ? (array) json_decode( $c->billing_countries, true ) : array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only message passed back by our own redirect.
		if ( isset( $_GET['error'] ) ) {
			echo '<div class="banner danger" style="margin-bottom:18px;"><span class="mi">error</span><div>' . esc_html( sanitize_text_field( wp_unslash( $_GET['error'] ) ) ) . '</div></div>';
		}
		// phpcs:enable

		$this->page_head(
			$id ? ( $en ? 'Edit campaign' : 'تعديل الحملة' ) : ( $en ? 'New campaign' : 'حملة جديدة' ),
			$en ? 'Target your audience and craft your message.' : 'استهدف جمهورك واكتب رسالتك.'
		);

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mcamp_save_campaign', 'mcamp_nonce' );
		echo '<input type="hidden" name="action" value="mcamp_save_campaign">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '">';

		$steps = array(
			$en ? 'Channel' : 'القناة',
			$en ? 'Audience' : 'الجمهور',
			$en ? 'Content' : 'المحتوى',
			$en ? 'Schedule' : 'الجدولة',
			$en ? 'Review' : 'مراجعة',
		);
		echo '<div class="mcamp-wiz" data-mcamp-wiz>';
		foreach ( $steps as $i => $label ) {
			echo '<div class="wstep' . ( 0 === $i ? ' active' : '' ) . '" data-go="' . esc_attr( $i + 1 ) . '"><span class="wn">' . esc_html( $i + 1 ) . '</span><span class="wt">' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';

		// ---- Step 1: Channel & name ----
		echo '<div class="mcamp-step" data-step="1">';
		$this->card_open( 'campaign', $en ? 'Channel & name' : 'القناة والاسم', $en ? 'How and what to call this campaign.' : 'وسيلة الإرسال واسم الحملة.' );
		$this->channel_tiles( $val( 'channel', 'whatsapp' ), $en );
		echo '<div style="margin-top:14px;">';
		$this->text_field_raw( 'name', $val( 'name', '' ), $en ? 'Campaign name' : 'اسم الحملة', $en ? 'E.g. Ramadan Sale' : 'مثال: عروض رمضان' );
		echo '</div>';

		// Multi-gateway: pick several WhatsApp/SMS instances to spread the sending load.
		$inst_sel = $c && ! empty( $c->instances ) ? (array) json_decode( $c->instances, true ) : array();
		$gw_opts  = array();
		foreach ( $this->connect->gateways() as $g ) {
			$g     = (array) $g;
			$gtype = strtolower( trim( (string) ( $g['channel'] ?? '' ) . ' ' . (string) ( $g['type'] ?? '' ) ) );
			if ( ! ( $this->connect->gateway_matches_type_public( $gtype, 'whatsapp' )
				|| $this->connect->gateway_matches_type_public( $gtype, 'sms' )
				|| $this->connect->gateway_matches_type_public( $gtype, 'telegram' ) ) ) {
				continue;
			}
			$uid = $g['gateway_identifier'] ?? ( $g['uid'] ?? ( $g['id'] ?? '' ) );
			if ( $uid ) {
				$nm           = ( $g['name'] ?? $uid ) . ( ! empty( $g['address'] ) ? ' — ' . $g['address'] : '' ) . ' [' . strtoupper( $gtype ) . ']';
				$gw_opts[ $uid ] = $nm;
			}
		}
		echo '<div class="field" style="margin-top:14px;"><label>' . esc_html( $en ? 'Sending gateways (optional — pick several to rotate)' : 'بوابات الإرسال (اختياري — اختر أكثر من واحدة للتوزيع)' ) . '</label>';
		if ( $gw_opts ) {
			echo '<select class="select" name="instances[]" multiple size="4">';
			foreach ( $gw_opts as $uid => $nm ) {
				echo '<option value="' . esc_attr( $uid ) . '" ' . ( in_array( (string) $uid, array_map( 'strval', $inst_sel ), true ) ? 'selected' : '' ) . '>' . esc_html( $nm ) . '</option>';
			}
			echo '</select><div class="hint">' . esc_html( $en ? 'Leave empty to use the default gateway from Sending methods.' : 'اتركها فارغة لاستخدام البوابة الافتراضية من صفحة طرق الإرسال.' ) . '</div>';
		} else {
			echo '<div class="hint"><a href="' . esc_url( $this->page_url( 'mersal' ) ) . '">' . esc_html( $en ? 'Connect Mersal & sync gateways to enable multi-gateway sending.' : 'اربط مرسال وزامن البوابات لتفعيل الإرسال متعدد البوابات.' ) . '</a></div>';
		}
		echo '</div>';
		$this->card_close();
		echo '</div>';

		// ---- Step 2: Audience ----
		echo '<div class="mcamp-step" data-step="2" hidden>';
		$this->card_open( 'group', $en ? 'Audience' : 'الجمهور', $en ? 'Pick who receives this campaign.' : 'حدّد من يستلم هذه الحملة.' );
		echo '<div class="grid-2">';
		echo '<div class="field"><label>' . esc_html( $en ? 'User roles' : 'أدوار المستخدمين' ) . '</label><select class="select" name="target_roles[]" multiple size="5">';
		$roles = function_exists( 'get_editable_roles' ) ? get_editable_roles() : array();
		if ( empty( $roles ) ) {
			global $wp_roles;
			$roles = ( $wp_roles && isset( $wp_roles->roles ) ) ? $wp_roles->roles : array();
		}
		foreach ( $roles as $rk => $rd ) {
			$label = isset( $rd['name'] ) ? $rd['name'] : $rk;
			echo '<option value="' . esc_attr( $rk ) . '" ' . ( in_array( $rk, $roles_sel, true ) ? 'selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></div>';
		echo '<div class="field"><label>' . esc_html( $en ? 'Specific users' : 'مستخدمون محدّدون' ) . '</label><select class="select" name="target_users[]" multiple size="5">';
		$users = get_users( array( 'number' => 200, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
		foreach ( $users as $u ) {
			$uid = (int) $u->ID;
			echo '<option value="' . esc_attr( $uid ) . '" ' . ( in_array( $uid, array_map( 'intval', $users_sel ), true ) ? 'selected' : '' ) . '>' . esc_html( $u->display_name . ' (' . $u->user_email . ')' ) . '</option>';
		}
		echo '</select></div>';
		echo '</div>';

		echo '<div class="grid-2">';
		echo '<div class="field"><label>' . esc_html( $en ? 'Billing countries (optional)' : 'دول الفوترة (اختياري)' ) . '</label><select class="select" name="billing_countries[]" multiple size="5">';
		$countries = $this->country_list();
		foreach ( $countries as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '" ' . ( in_array( $code, $countries_sel, true ) ? 'selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></div>';
		echo '<div>';
		$this->switch_row_raw( 'only_with_phone', (bool) $val( 'only_with_phone', (int) ( Mersal_Campaign_Settings::get( 'default_only_with_phone', 1 ) ) ), $en ? 'Only users with a phone' : 'فقط من لديهم رقم هاتف', $en ? 'Skip users without a stored phone number.' : 'تجاهل من ليس لديهم رقم محفوظ.' );
		echo '</div>';
		echo '</div>';

		if ( class_exists( 'WooCommerce' ) ) {
			echo '<div class="grid-2">';
			$this->number_field_raw( 'woo_min_spent', $val( 'woo_min_spent', 0 ), $en ? 'Min. total spent (WooCommerce)' : 'أقل إجمالي إنفاق (ووكومرس)' );
			$this->number_field_raw( 'woo_min_orders', $val( 'woo_min_orders', 0 ), $en ? 'Min. order count' : 'أقل عدد طلبات' );
			echo '</div>';
		}
		echo '<div class="field"><div class="row" style="justify-content:space-between;align-items:center;"><label style="margin:0;">' . esc_html( $en ? 'External recipients (one per line)' : 'مستلمون خارجيون (واحد بكل سطر)' ) . '</label>';
		echo '<label class="btn sm" style="cursor:pointer;"><span class="mi sm">upload_file</span>' . ( $en ? 'Import CSV' : 'استيراد CSV' ) . '<input type="file" accept=".csv,text/csv,text/plain" data-mcamp-csv hidden></label></div>';
		echo '<textarea class="textarea" name="external_recipients" data-mcamp-ext rows="3">' . esc_textarea( $c ? $c->external_recipients : '' ) . '</textarea>';
		echo '<div class="hint" data-mcamp-csv-out></div></div>';
		echo '<div class="mcamp-estimate"><button type="button" class="btn sm" data-mcamp-calc data-nonce="' . esc_attr( wp_create_nonce( 'mcamp_campaign' ) ) . '"><span class="mi sm">groups</span>' . ( $en ? 'Estimate recipients' : 'تقدير المستلمين' ) . '</button> <span class="reach" data-mcamp-calc-out></span></div>';
		$this->card_close();
		echo '</div>';

		// ---- Step 3: Content ----
		echo '<div class="mcamp-step" data-step="3" hidden>';
		$this->card_open( 'edit_note', $en ? 'Message' : 'الرسالة', $en ? 'Personalize with placeholders and preview live.' : 'خصّص بالمتغيرات وشاهد المعاينة الحيّة.' );
		echo '<div class="field email-only" hidden><label>' . esc_html( $en ? 'Email subject' : 'عنوان البريد' ) . '</label><input class="input" type="text" name="email_subject" value="' . esc_attr( $val( 'email_subject', '' ) ) . '"></div>';
		$this->placeholder_toolbar( 'message', $en );
		echo '<div class="mcamp-msg-grid">';
		echo '<div class="mcamp-msg-main">';
		echo '<div class="field"><label>' . esc_html( $en ? 'Message body' : 'نص الرسالة' ) . '</label><textarea class="textarea" name="message" data-mcamp-msg rows="9">' . esc_textarea( $val( 'message', '' ) ) . '</textarea></div>';
		echo '<div class="mcamp-media field"><label>' . esc_html( $en ? 'Media (WhatsApp image/file — optional)' : 'وسائط (صورة/ملف واتساب — اختياري)' ) . '</label><div class="row" style="gap:8px;"><input class="input" type="text" name="media_url" data-mcamp-media value="' . esc_attr( $val( 'media_url', '' ) ) . '" placeholder="https://...">';
		echo '<button type="button" class="btn" data-mcamp-media-pick><span class="mi sm">image</span>' . ( $en ? 'Select' : 'اختيار' ) . '</button></div></div>';
		echo '</div>'; // .mcamp-msg-main
		echo '<div class="mcamp-msg-side">';
		echo '<div class="mcamp-preview wa"><div class="pvh"><span class="mi sm">visibility</span>' . ( $en ? 'Message preview' : 'معاينة الرسالة' ) . '<span class="pv-tag">' . ( $en ? 'Live Demo' : 'معاينة حيّة' ) . '</span></div>';
		echo '<div class="pvb wa-surface"><div class="wa-bubble"><span class="wa-txt" data-mcamp-preview></span><span class="wa-time">' . esc_html( date_i18n( 'H:i' ) ) . ' ✓✓</span></div></div></div>';
		echo '</div>'; // .mcamp-msg-side
		echo '</div>'; // .mcamp-msg-grid
		echo '<div class="mcamp-az" data-mcamp-analyzer hidden></div>';
		$this->card_close();

		// Share a WordPress post / WooCommerce product.
		$this->card_open( 'share', $en ? 'Share post / product (optional)' : 'مشاركة منشور / منتج (اختياري)', $en ? 'Append a formatted post or product block and use its image.' : 'أضِف كتلة منسّقة لمنشور أو منتج واستخدم صورته.' );
		$this->select_field_raw( 'share_type', $val( 'share_type', 'none' ), $en ? 'Share type' : 'نوع المشاركة', array(
			'none'        => $en ? 'None' : 'بدون',
			'wp_post'     => $en ? 'WordPress post / page' : 'منشور / صفحة وردبريس',
			'woo_product' => $en ? 'WooCommerce product' : 'منتج ووكومرس',
		) );
		// Post select.
		echo '<div class="field" data-share-for="wp_post"><label>' . esc_html( $en ? 'Post / page' : 'المنشور / الصفحة' ) . '</label><select class="select" name="share_id_post">';
		echo '<option value="0">—</option>';
		$share_id = (int) $val( 'share_id', 0 );
		foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'numberposts' => 100, 'post_status' => 'publish' ) ) as $p ) {
			echo '<option value="' . esc_attr( $p->ID ) . '" ' . selected( $share_id, $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
		}
		echo '</select></div>';
		// Product select.
		echo '<div class="field" data-share-for="woo_product"><label>' . esc_html( $en ? 'Product' : 'المنتج' ) . '</label><select class="select" name="share_id_product">';
		echo '<option value="0">—</option>';
		if ( function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 100 ) ) as $pr ) {
				echo '<option value="' . esc_attr( $pr->get_id() ) . '" ' . selected( $share_id, $pr->get_id(), false ) . '>' . esc_html( $pr->get_name() ) . '</option>';
			}
		}
		echo '</select></div>';
		echo '<input type="hidden" name="share_id" data-share-id value="' . esc_attr( $share_id ) . '">';
		echo '<div class="grid-2">';
		$this->switch_row_raw( 'share_append', (bool) $val( 'share_append', 1 ), $en ? 'Append to my message' : 'إضافة إلى رسالتي', $en ? 'Off = replace the message with the block.' : 'إيقاف = استبدال الرسالة بالكتلة.' );
		$this->switch_row_raw( 'share_image', (bool) $val( 'share_image', 1 ), $en ? 'Use its featured image' : 'استخدام صورته البارزة', '' );
		echo '</div>';
		$this->card_close();

		// Rotating wordings — the anti-ban companion to the A/B test below. A/B
		// exists to measure two versions; this exists so a burst of hundreds of
		// identical texts never leaves the number in the first place.
		$this->campaign_variants_card( $c, $en );

		// A/B testing.
		$ab_on = ( $c && '' !== trim( wp_strip_all_tags( (string) $val( 'message_b', '' ) ) ) );
		$this->card_open( 'science', $en ? 'A/B test (optional)' : 'اختبار A/B (اختياري)', $en ? 'Send a second variant to a percentage of recipients and compare.' : 'أرسل نسخة ثانية لنسبة من المستلمين وقارن.' );
		echo '<label class="mcamp-switch-row"><span>' . esc_html( $en ? 'Enable variant B' : 'تفعيل النسخة B' ) . '</span><label class="mcamp-switch"><input type="checkbox" data-mcamp-ab ' . checked( $ab_on, true, false ) . '><span></span></label></label>';
		echo '<div class="mcamp-abbox" ' . ( $ab_on ? '' : 'hidden' ) . '>';
		echo '<div class="field"><label>' . esc_html( $en ? 'Split: % of recipients on B' : 'التقسيم: نسبة المستلمين على B' ) . '</label>';
		$split = (int) $val( 'ab_split', 50 );
		$split = $split > 0 ? $split : 50;
		echo '<select class="select" name="ab_split">';
		foreach ( array( 10, 20, 30, 40, 50 ) as $opt ) {
			echo '<option value="' . esc_attr( $opt ) . '" ' . selected( $split, $opt, false ) . '>' . esc_html( $opt . '% B / ' . ( 100 - $opt ) . '% A' ) . '</option>';
		}
		echo '</select></div>';
		echo '<div class="field email-only" hidden><label>' . esc_html( $en ? 'Email subject (B)' : 'عنوان البريد (B)' ) . '</label><input class="input" type="text" name="email_subject_b" value="' . esc_attr( $val( 'email_subject_b', '' ) ) . '"></div>';
		$this->placeholder_toolbar( 'message_b', $en );
		echo '<div class="field"><label>' . esc_html( $en ? 'Message body (B)' : 'نص الرسالة (B)' ) . '</label><textarea class="textarea" name="message_b" rows="5">' . esc_textarea( $val( 'message_b', '' ) ) . '</textarea></div>';
		echo '</div>';
		$this->card_close();
		echo '</div>';

		// ---- Step 4: Schedule ----
		echo '<div class="mcamp-step" data-step="4" hidden>';
		$this->card_open( 'schedule', $en ? 'Scheduling & throttling' : 'الجدولة والتحكم بالسرعة' );
		echo '<div class="grid-2">';
		$start_val = $val( 'start_at', '' );
		$start_val = $start_val ? gmdate( 'Y-m-d\TH:i', strtotime( $start_val ) ) : '';
		$this->text_field_raw( 'start_at', $start_val, $en ? 'Start at (empty = now)' : 'وقت البدء (فارغ = الآن)', '', 'datetime-local' );
		$this->select_field_raw( 'repeat_type', $val( 'repeat_type', 'no_repeat' ), $en ? 'Repeat' : 'التكرار', array(
			'no_repeat' => $en ? 'No repeat' : 'بدون تكرار',
			'daily'     => $en ? 'Daily' : 'يومي',
			'weekly'    => $en ? 'Weekly' : 'أسبوعي',
			'monthly'   => $en ? 'Monthly' : 'شهري',
			'custom'    => $en ? 'Every N days' : 'كل N يوم',
		) );
		echo '</div><div class="grid-3">';
		// A new campaign starts from the safe pace chosen in the setup wizard,
		// rather than from hard-coded numbers the shop never agreed to.
		$d = Mersal_Campaign_Settings::all();
		$this->number_field_raw( 'min_interval', $val( 'min_interval', (int) ( $d['default_min_interval'] ?? 5 ) ), $en ? 'Min delay (sec)' : 'أقل تأخير (ث)' );
		$this->number_field_raw( 'max_interval', $val( 'max_interval', (int) ( $d['default_max_interval'] ?? 12 ) ), $en ? 'Max delay (sec)' : 'أقصى تأخير (ث)' );
		$this->number_field_raw( 'daily_limit', $val( 'daily_limit', (int) ( $d['default_daily_limit'] ?? 0 ) ), $en ? 'Daily limit (0=none)' : 'حد يومي (0=بلا)' );
		echo '</div><div class="grid-3">';
		$this->text_field_raw( 'send_window_start', $val( 'send_window_start', (string) ( $d['default_window_start'] ?? '' ) ), $en ? 'Send window from' : 'نافذة الإرسال من', '', 'time' );
		$this->text_field_raw( 'send_window_end', $val( 'send_window_end', (string) ( $d['default_window_end'] ?? '' ) ), $en ? 'Send window to' : 'نافذة الإرسال إلى', '', 'time' );
		$this->number_field_raw( 'repeat_days', $val( 'repeat_days', 1 ), $en ? 'Repeat every N days' : 'تكرار كل N يوم' );
		echo '</div>';
		echo '<p class="hint" style="margin-top:8px;">' . esc_html( $en ? 'Send window limits sending to certain hours (e.g. 09:00–21:00). Leave empty to send anytime.' : 'نافذة الإرسال تحصر الإرسال في ساعات محددة (مثلاً 09:00–21:00). اتركها فارغة للإرسال في أي وقت.' ) . '</p>';
		$this->card_close();
		echo '</div>';

		// ---- Step 5: Review ----
		echo '<div class="mcamp-step" data-step="5" hidden>';
		$this->card_open( 'fact_check', $en ? 'Review & launch' : 'مراجعة وإطلاق' );
		echo '<div class="mcamp-review" data-mcamp-review></div>';
		echo '<div class="mcamp-testbar"><button type="button" class="btn" data-mcamp-test data-nonce="' . esc_attr( wp_create_nonce( 'mcamp_campaign' ) ) . '"><span class="mi sm">send</span>' . ( $en ? 'Send test to me' : 'إرسال تجربة لي' ) . '</button> <span class="tres" data-mcamp-test-out></span></div>';
		$this->card_close();
		echo '</div>';

		// ---- Wizard nav ----
		echo '<div class="mcamp-wnav">';
		echo '<button type="button" class="btn" data-wiz-back hidden><span class="mi sm">arrow_back</span>' . ( $en ? 'Back' : 'السابق' ) . '</button>';
		echo '<div class="sp"></div>';
		echo '<button type="button" class="btn primary" data-wiz-next>' . ( $en ? 'Next' : 'التالي' ) . '<span class="mi sm">arrow_forward</span></button>';
		echo '<button type="submit" name="save_draft" value="1" class="btn" data-wiz-draft hidden>' . ( $en ? 'Save as draft' : 'حفظ كمسودة' ) . '</button>';
		echo '<button type="submit" class="btn primary" data-wiz-launch hidden><span class="mi sm">rocket_launch</span>' . ( $en ? 'Launch campaign' : 'إطلاق الحملة' ) . '</button>';
		echo '</div>';

		echo '</form>';

		$this->edit_calc_js( $lang );
	}

	/**
	 * Channel selector tiles (radio).
	 *
	 * @param string $current Selected channel.
	 * @param bool   $en      English UI.
	 */
	private function channel_tiles( $current, $en ) {
		$tiles = array(
			'whatsapp' => array( 'chat', 'WhatsApp', $en ? 'WhatsApp Web gateway' : 'بوابة واتساب' ),
			'sms'      => array( 'sms', 'SMS', $en ? 'SMS / Android SIM' : 'رسائل / شريحة' ),
			'email'    => array( 'mail', 'Email', $en ? 'SMTP / Mersal email' : 'بريد SMTP / مرسال' ),
			'telegram' => array( 'telegram', 'Telegram', $en ? 'Bot or your own account' : 'بوت أو حسابك الشخصي' ),
		);
		// Only the methods switched on under Sending methods are offered here:
		// that screen is the single owner of which methods this site uses.
		$allowed = Mersal_Campaign_Settings::enabled_channels();
		// A campaign already saved on a method that has since been switched off
		// keeps its tile, or opening it would silently change what it sends on.
		if ( $current && ! in_array( $current, $allowed, true ) ) {
			$allowed[] = $current;
		}
		$tiles = array_intersect_key( $tiles, array_flip( $allowed ) );
		echo '<div class="mcamp-tiles" data-mcamp-tiles>';
		foreach ( $tiles as $key => $t ) {
			$sel = ( $key === $current ) ? ' sel' : '';
			echo '<label class="mcamp-tile' . esc_attr( $sel ) . '" data-tile="' . esc_attr( $key ) . '">';
			echo '<input type="radio" name="channel" value="' . esc_attr( $key ) . '" ' . checked( $key, $current, false ) . '>';
			echo '<span class="ti"><span class="mi">' . esc_html( $t[0] ) . '</span></span>';
			echo '<span class="tl"><b>' . esc_html( $t[1] ) . '</b><small>' . esc_html( $t[2] ) . '</small></span>';
			echo '<span class="tc mi">check_circle</span>';
			echo '</label>';
		}
		echo '</div>';
	}

	/**
	 * Placeholder insert toolbar bound to a target field.
	 *
	 * @param string $target data-target value of the textarea/input.
	 * @param bool   $en     English UI.
	 */
	/**
	 * The rotating-wordings card on the campaign builder.
	 *
	 * @param object|null $c  Campaign being edited.
	 * @param bool        $en English UI?
	 */
	private function campaign_variants_card( $c, $en ) {
		$core = new Mersal_Campaign_Core();
		$v    = $c ? $core->campaign_variants( $c ) : array( 'list' => array(), 'pick' => 0 );
		$list = $v['list'];
		array_shift( $list ); // Wording 1 is the main body field.
		$mode = $c && ! empty( $c->variant_mode ) ? (string) $c->variant_mode : 'rotate';
		$pick = (int) $v['pick'];

		$this->card_open(
			'shuffle',
			$en ? 'Alternative wordings' : 'صيغ بديلة للرسالة',
			$en
				? 'A campaign is a burst to many numbers at once — exactly the pattern WhatsApp bans for. Add a few wordings and every recipient gets a different one.'
				: 'الحملة تعني دفعة رسائل إلى أرقام كثيرة في وقت واحد — وهذا تحديدًا ما يحظر واتساب بسببه. أضف عدة صيغ ليستقبل كل عميل صيغة مختلفة.'
		);

		echo '<div class="mcamp-var-modes">';
		foreach ( array(
			'rotate' => array( 'repeat', $en ? 'Spread evenly' : 'توزيع بالتساوي', $en ? 'Wordings alternate across the queue' : 'تتوزع الصيغ بالتناوب على قائمة الإرسال' ),
			'random' => array( 'shuffle', $en ? 'Random' : 'عشوائي', $en ? 'Each recipient gets a random wording' : 'يتلقى كل مستلم صيغة عشوائية' ),
			'fixed'  => array( 'push_pin', $en ? 'Pin one' : 'صيغة ثابتة', $en ? 'Send only the wording you choose' : 'أرسل الصيغة التي تختارها وحدها' ),
		) as $mv => $ml ) {
			echo '<label class="mcamp-var-mode' . ( $mode === $mv ? ' is-on' : '' ) . '">';
			echo '<input type="radio" name="variant_mode" value="' . esc_attr( $mv ) . '" ' . checked( $mode, $mv, false ) . ' data-mcamp-var-mode>';
			echo '<span class="mi">' . esc_html( $ml[0] ) . '</span>';
			echo '<b>' . esc_html( $ml[1] ) . '</b><span class="d">' . esc_html( $ml[2] ) . '</span>';
			echo '</label>';
		}
		echo '</div>';

		echo '<div class="mcamp-var is-main"><div class="mcamp-var-top">';
		echo '<b>' . esc_html( $en ? 'Wording 1' : 'الصيغة 1' ) . '</b>';
		echo '<label class="mcamp-var-pin"><input type="radio" name="variant_pick" value="0" ' . checked( $pick, 0, false ) . '> ' . esc_html( $en ? 'Send this one' : 'أرسل هذه' ) . '</label>';
		echo '<span class="mcamp-var-note">' . esc_html( $en ? 'This is the message body above.' : 'هذا هو نص الرسالة الوارد أعلاه.' ) . '</span>';
		echo '</div></div>';

		if ( class_exists( 'Mersal_Suite_Fields' ) ) {
			Mersal_Suite_Fields::message_list(
				array(
					'name'       => 'variants',
					'items'      => $list,
					'title'      => $en ? 'The other wordings' : 'باقي الصيغ',
					'desc'       => $en
						? 'Every recipient in the campaign gets a different one.'
						: 'يتلقى كل مستلم في الحملة صيغة مختلفة.',
					'icon'       => 'shuffle',
					'lang'       => $en ? 'en' : 'ar',
					'rows'       => 4,
					'pin_name'   => 'variant_pick',
					'pin_value'  => $pick,
					'pin_offset' => 1,
					'pin_label'  => $en ? 'Send this one' : 'أرسل هذه',
					'pin_hidden' => ( 'fixed' !== $mode ),
					'add_label'  => $en ? 'Add a wording' : 'إضافة صيغة',
					'hint'       => $en
						? 'Wording 1 is the message body above. Leave this list empty to send only that.'
						: 'الصيغة 1 هي نص الرسالة الوارد أعلاه. اترك هذه القائمة فارغة لإرسالها وحدها.',
				)
			);
		} else {
			// An older sibling plugin's Suite SDK is loaded and has no list editor.
			echo '<div data-mcamp-vars>';
			foreach ( $list as $i => $body ) {
				$n = $i + 1;
				echo '<div class="mcamp-var" data-var-row><div class="mcamp-var-top">';
				echo '<b data-var-n>' . esc_html( ( $en ? 'Wording ' : 'الصيغة ' ) . ( $n + 1 ) ) . '</b>';
				echo '<button type="button" class="btn ghost sm" data-var-del><span class="mi sm">delete</span>' . esc_html( $en ? 'Remove' : 'حذف' ) . '</button>';
				echo '</div><textarea class="textarea" rows="4" name="variants[]">' . esc_textarea( $body ) . '</textarea></div>';
			}
			echo '</div>';
			echo '<button type="button" class="btn" data-mcamp-add-var style="margin-top:10px;"><span class="mi sm">add</span>' . esc_html( $en ? 'Add a wording' : 'إضافة صيغة' ) . '</button>';
		}

		$this->card_close();
		ob_start();
		?>
		(function(){
			// "Pin one" only makes sense in fixed mode; the shared editor starts
			// those controls hidden and this reveals them when the mode changes.
			function syncMode(){
				var m = document.querySelector('[data-mcamp-var-mode]:checked');
				var fixed = m && m.value === 'fixed';
				document.querySelectorAll('[data-ms-pin-wrap], .mcamp-var-pin').forEach(function(el){
					el.style.display = fixed ? '' : 'none';
				});
				document.querySelectorAll('.mcamp-var-mode').forEach(function(el){
					el.classList.toggle('is-on', el.querySelector('input').checked);
				});
			}
			document.querySelectorAll('[data-mcamp-var-mode]').forEach(function(el){
				el.addEventListener('change', syncMode);
			});
			syncMode();
		})();
		<?php
		$this->inline_js( (string) ob_get_clean() );
	}

	private function placeholder_toolbar( $target, $en ) {
		$phs = array(
			'{{name}}'       => $en ? 'Name' : 'الاسم',
			'{{first_name}}' => $en ? 'First name' : 'الاسم الأول',
			'{{email}}'      => $en ? 'Email' : 'البريد الإلكتروني',
			'{{phone}}'      => $en ? 'Phone' : 'الهاتف',
			'{{site_name}}'  => $en ? 'Site' : 'الموقع',
			'{{site_url}}'   => 'URL',
		);
		echo '<div class="mcamp-ph" data-ph-for="' . esc_attr( $target ) . '">';
		echo '<span class="phl">' . esc_html( $en ? 'Insert:' : 'إدراج:' ) . '</span>';
		foreach ( $phs as $code => $label ) {
			echo '<button type="button" class="phb" data-ph="' . esc_attr( $code ) . '">' . esc_html( $label ) . '</button>';
		}
		echo '</div>';
	}

	/**
	 * Inline JS that drives the campaign wizard (steps, tiles, placeholders,
	 * preview, media picker, recipient estimate, test send, review).
	 */
	private function edit_calc_js( $lang = 'ar' ) {
		$en    = ( 'en' === $lang );
		$ajax  = admin_url( 'admin-ajax.php' );
		$brand = trim( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
		$banned = array(
			'free', 'click here', 'buy now', 'order now', 'act now', 'limited time', 'urgent',
			'winner', 'congratulations', 'guarantee', 'risk-free', '100%', 'cash', 'prize', 'cheap', 'discount code',
			'مجانا', 'مجاني', 'مجانًا', 'اضغط هنا', 'اشتري الان', 'اطلب الان', 'عاجل', 'اربح', 'مبروك', 'فرصة لا تعوض', 'خصم حصري',
		);
		$az = array(
			'cat'  => array(
				'compliance' => $en ? 'Anti-Ban & Compliance' : 'مكافحة الحظر والامتثال',
				'structure'  => $en ? 'Structure & Humanity' : 'البنية والطابع البشري',
				'engage'     => $en ? 'Engagement & Technical' : 'التفاعل والتقنية',
			),
			'lbl'  => array(
				'banned'   => $en ? 'Banned terminology' : 'مصطلحات محظورة',
				'optout'   => $en ? 'Opt-out (interaction)' : 'إلغاء الاشتراك (تفاعل)',
				'link'     => $en ? 'Link placement' : 'موضع الروابط',
				'clickbait'=> $en ? 'Clickbait detection' : 'كشف التصيّد (Clickbait)',
				'length'   => $en ? 'Optimal length' : 'الطول الأمثل',
				'read'     => $en ? 'Readability complexity' : 'سهولة القراءة',
				'white'    => $en ? 'Visual structure (white space)' : 'البنية البصرية (مسافات)',
				'rich'     => $en ? 'Rich content (emojis & formatting)' : 'محتوى غني (إيموجي وتنسيق)',
				'perso'    => $en ? 'Personalization intensity' : 'كثافة التخصيص',
				'cta'      => $en ? 'Interaction hook (CTA)' : 'محفّز التفاعل (CTA)',
				'spintax'  => $en ? 'Content diversity (SpinTax)' : 'تنويع المحتوى (SpinTax)',
				'brand'    => $en ? 'Brand signature' : 'توقيع العلامة التجارية',
				'ratio'    => $en ? 'Link vs length ratio' : 'نسبة الروابط للطول',
				'subject'  => $en ? 'Email subject' : 'عنوان البريد',
			),
			'fix'  => array(
				'banned'    => $en ? 'Avoid spam-trigger words (%s) — rephrase to sound natural.' : 'تجنّب كلمات تثير فلاتر السبام (%s) — أعد الصياغة بشكل طبيعي.',
				'optout'    => $en ? 'Add "Reply STOP to unsubscribe" to build sender reputation.' : 'أضف «أرسل STOP لإلغاء الاشتراك» لتحسين سمعة المُرسِل.',
				'link_start'=> $en ? 'Don\'t start with a link — add context first.' : 'لا تبدأ الرسالة برابط — أضف سياقًا أولًا.',
				'link_many' => $en ? 'Too many links — keep to one to avoid spam filters.' : 'روابط كثيرة — اكتفِ برابط واحد لتفادي فلاتر السبام.',
				'clickbait' => $en ? 'Reduce ALL-CAPS / excessive "!" — it looks like spam.' : 'قلّل الأحرف الكبيرة و«!» الزائدة — تبدو كسبام.',
				'short'     => $en ? 'A bit short — add more useful context.' : 'قصيرة بعض الشيء — أضف سياقًا مفيدًا.',
				'long'      => $en ? 'Too long — trim it for better delivery.' : 'طويلة جدًا — اختصرها لتسليم أفضل.',
				'read'      => $en ? 'Long sentences — break them into shorter ones.' : 'جمل طويلة — قسّمها لجمل أقصر.',
				'white'     => $en ? 'Solid text block detected. Add double line breaks between paragraphs.' : 'نص متلاصق — أضف فواصل أسطر مزدوجة بين الفقرات.',
				'rich'      => $en ? 'Add 1–2 emojis to look more human (don\'t overdo it).' : 'أضف ١–٢ إيموجي ليبدو النص بشريًا (بدون مبالغة).',
				'perso'     => $en ? 'Add a placeholder like {{name}} to personalize.' : 'أضف متغيرًا مثل {{name}} للتخصيص.',
				'cta'       => $en ? 'Add a clear call-to-action or a question.' : 'أضف دعوة واضحة لاتخاذ إجراء أو سؤالًا.',
				'spintax'   => $en ? 'Optional: use {Hi|Hello} to vary delivery and avoid duplicates.' : 'اختياري: استخدم {مرحبا|أهلاً} لتنويع الإرسال وتفادي التكرار.',
				'brand'     => $en ? 'Add your store name / signature at the message end.' : 'أضف اسم متجرك / التوقيع في نهاية الرسالة.',
				'ratio'     => $en ? 'Message is mostly links — add real content.' : 'الرسالة أغلبها روابط — أضف محتوى حقيقيًا.',
				'subject'   => $en ? 'Email channel is on but the subject is empty.' : 'قناة البريد مفعّلة بدون عنوان.',
			),
			'ui'   => array(
				'passed' => $en ? 'Passed' : 'ناجحة',
				'issues' => $en ? 'Issues' : 'مشاكل',
				'ms'     => $en ? 'MS ANALYSIS' : 'مللي/تحليل',
				'iss'    => $en ? 'Issues found' : 'توجد مشاكل',
				'ok'     => $en ? 'Success' : 'ممتاز',
				'accept' => $en ? 'Acceptance' : 'القبول',
				'qual'   => $en ? 'message quality' : 'جودة الرسالة',
				'empty'  => $en ? 'Start typing your message to analyze it…' : 'ابدأ كتابة رسالتك ليتم تحليلها…',
			),
		);
		ob_start();
		?>
		(function(){
			var form = document.querySelector('.mcamp-app form[action*="admin-post"]');
			if (!form || !form.querySelector('[data-mcamp-wiz]')) return;
			var ajax = <?php echo wp_json_encode( $ajax ); ?>;
			var steps = Array.prototype.slice.call(form.querySelectorAll('.mcamp-step'));
			var wsteps = Array.prototype.slice.call(form.querySelectorAll('.mcamp-wiz .wstep'));
			var back = form.querySelector('[data-wiz-back]'), next = form.querySelector('[data-wiz-next]');
			var draft = form.querySelector('[data-wiz-draft]'), launch = form.querySelector('[data-wiz-launch]');
			var cur = 1, total = steps.length;

			function show(n){
				cur = Math.max(1, Math.min(total, n));
				steps.forEach(function(s){ s.hidden = (+s.getAttribute('data-step') !== cur); });
				wsteps.forEach(function(w,i){ w.classList.toggle('active', (i+1)===cur); w.classList.toggle('done',(i+1)<cur); });
				back.hidden = cur===1;
				var last = cur===total;
				next.hidden = last; draft.hidden = !last; launch.hidden = !last;
				if (last) buildReview();
				if (cur===3) syncEmailOnly();
				window.scrollTo({top:0,behavior:'smooth'});
			}
			next.addEventListener('click', function(){ show(cur+1); });
			back.addEventListener('click', function(){ show(cur-1); });
			wsteps.forEach(function(w){ w.addEventListener('click', function(){ show(+w.getAttribute('data-go')); }); });

			/* Channel tiles */
			var tiles = form.querySelector('[data-mcamp-tiles]');
			function channel(){ var r = form.querySelector('input[name="channel"]:checked'); return r? r.value : 'whatsapp'; }
			function syncEmailOnly(){
				var on = channel()==='email';
				form.querySelectorAll('.email-only').forEach(function(e){ e.hidden = !on; });
			}
			if (tiles) tiles.addEventListener('change', function(){
				tiles.querySelectorAll('.mcamp-tile').forEach(function(t){ t.classList.toggle('sel', t.querySelector('input').checked); });
				syncEmailOnly(); preview();
			});

			/* Placeholder insert */
			form.querySelectorAll('.mcamp-ph').forEach(function(bar){
				var target = form.querySelector('[name="'+bar.getAttribute('data-ph-for')+'"]');
				bar.querySelectorAll('.phb').forEach(function(b){
					b.addEventListener('click', function(){
						if (!target) return;
						var s=target.selectionStart||target.value.length, e=target.selectionEnd||target.value.length;
						target.value = target.value.slice(0,s)+b.getAttribute('data-ph')+target.value.slice(e);
						target.focus(); preview();
					});
				});
			});

			/* Live preview (debounced) */
			var msg = form.querySelector('[data-mcamp-msg]'), pv = form.querySelector('[data-mcamp-preview]'), pvT;
			function preview(){
				if (!msg || !pv) return;
				clearTimeout(pvT);
				pvT = setTimeout(function(){
					var fd=new FormData(); fd.set('action','mcamp_preview'); fd.set('nonce', '<?php echo esc_js( wp_create_nonce( 'mcamp_campaign' ) ); ?>'); fd.set('message', msg.value);
					fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
						pv.textContent = (res&&res.data)? res.data.preview : msg.value;
					}).catch(function(){ pv.textContent = msg.value; });
				}, 300);
			}
			if (msg) msg.addEventListener('input', preview);

			/* ---- Message acceptance analyzer (anti-ban / structure / engagement) ---- */
			var azBox=form.querySelector('[data-mcamp-analyzer]');
			var AZ=<?php echo wp_json_encode( $az ); ?>;
			var BRAND=<?php echo wp_json_encode( $brand ); ?>;
			var BANNED=<?php echo wp_json_encode( $banned ); ?>;
			function emailOn(){ return channel()==='email'; }
			function smsOn(){ return channel()==='sms'; }
			function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
			function emojiCount(s){ try{ var m=s.match(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u2190-\u21FF\u2B00-\u2BFF\u2700-\u27BF\uFE0F]/gu); return m?m.length:0; }catch(e){ var m2=s.match(/[\u2600-\u27BF\u2190-\u21FF\u2B00-\u2BFF]/g); return m2?m2.length:0; } }

			function azBuild(){
				var raw=msg?msg.value||'':'', text=raw.trim(), L=text.length;
				var urls=text.match(/https?:\/\/\S+/gi)||[];
				var phs=text.match(/\{\{[^}]+\}\}/g)||[];
				var spin=/\{[^{}|]+\|[^{}]+\}/.test(raw);
				var emo=emojiCount(raw);
				var hasBreak=/\n[ \t]*\n/.test(raw);
				var excl=(text.match(/[!！]/g)||[]).length;
				var letters=(text.match(/[A-Za-z]/g)||[]).length;
				var caps=(text.match(/[A-Z]/g)||[]).length;
				var capRatio=letters>10?caps/letters:0;
				var low=text.toLowerCase();
				var hit=BANNED.filter(function(w){ return w && low.indexOf(String(w).toLowerCase())>=0; });
				var sentences=text.split(/[.!؟?\n]+/).filter(function(s){return s.trim().length;});
				var longSent=sentences.filter(function(s){return s.trim().split(/\s+/).length>22;}).length;
				var startsLink=/^\s*https?:\/\//i.test(raw);
				var optout=/(unsubscribe|reply stop|\bstop\b|إلغاء|الغاء|توقف|ايقاف|إيقاف)/i.test(low);
				var cta=/(\?|؟|order|buy|shop|click|register|book|claim|download|visit|call|reply|اطلب|اشتري|تسوق|سجل|احجز|حمّل|حمل|تواصل|راسلنا|اتصل|رد)/i.test(low);
				var brandSig=(BRAND && low.indexOf(BRAND.toLowerCase())>=0)||/\{\{\s*(site_name|site|shop_name|store|store_name|company)\s*\}\}/i.test(text);
				var subEl=form.querySelector('[name="email_subject"]');
				var noSub=emailOn() && subEl && !subEl.value.trim();
				var nonLink=text.replace(/https?:\/\/\S+/gi,'').replace(/\{\{[^}]+\}\}/g,'').trim().length;
				function fmt(s,a){ return String(s).replace('%s', a); }
				var compliance=[
					{ k:'banned', s: hit.length?'fail':'pass', fix: hit.length?fmt(AZ.fix.banned, hit.slice(0,4).join(', ')):'' },
					{ k:'optout', s: optout?'pass':'warn', fix: optout?'':AZ.fix.optout },
					{ k:'link',   s: startsLink?'warn':(urls.length>2?'fail':'pass'), fix: startsLink?AZ.fix.link_start:(urls.length>2?AZ.fix.link_many:'') },
					{ k:'clickbait', s: (capRatio>0.6||excl>=4)?'fail':((capRatio>0.4||excl>=2)?'warn':'pass'), fix: (capRatio>0.4||excl>=2)?AZ.fix.clickbait:'' }
				];
				var structure=[
					{ k:'length', s: L<25?'fail':(L<40||L>900?'warn':'pass'), fix:(L<40)?AZ.fix.short:(L>900?AZ.fix.long:''), note:(L+' / 40–700)') },
					{ k:'read',   s: longSent>=2?'warn':'pass', fix: longSent>=2?AZ.fix.read:'' },
					{ k:'white',  s: (L>200&&!hasBreak)?'warn':'pass', fix:(L>200&&!hasBreak)?AZ.fix.white:'' },
					{ k:'rich',   s: emo>=1?'pass':'warn', fix: emo>=1?'':AZ.fix.rich }
				];
				var engage=[
					{ k:'perso', s: phs.length>=1?'pass':'fail', fix: phs.length>=1?'':AZ.fix.perso },
					{ k:'cta',   s: cta?'pass':'warn', fix: cta?'':AZ.fix.cta },
					{ k:'spintax', s: spin?'pass':'warn', fix: spin?'':AZ.fix.spintax },
					{ k:'brand', s: brandSig?'pass':'warn', fix: brandSig?'':AZ.fix.brand },
					{ k:'ratio', s: (urls.length>0 && nonLink<20)?'fail':'pass', fix:(urls.length>0&&nonLink<20)?AZ.fix.ratio:'' }
				];
				if(noSub){ compliance.push({ k:'subject', s:'fail', fix:AZ.fix.subject }); }
				return [
					{ name:AZ.cat.compliance, items:compliance },
					{ name:AZ.cat.structure,  items:structure },
					{ name:AZ.cat.engage,     items:engage }
				];
			}

			function azRender(){
				if(!azBox||!msg) return;
				var t0=(window.performance&&performance.now)?performance.now():Date.now();
				var raw=(msg.value||'').trim();
				azBox.hidden=false;
				if(!raw){ azBox.innerHTML='<div class="mcamp-az-head"><span style="font-size:13px;color:var(--fg-3)">'+esc(AZ.ui.empty)+'</span></div>'; return; }
				var cats=azBuild(), pass=0, fail=0;
				cats.forEach(function(c){ c.items.forEach(function(it){ if(it.s==='pass') pass++; else fail++; }); });
				var total=pass+fail, score=total?Math.round(pass/total*100):0;
				var color=score>=80?'#16a34a':(score>=55?'#d97706':'#dc2626');
				var t1=(window.performance&&performance.now)?performance.now():Date.now();
				var ms=Math.max(1, Math.round(t1-t0));
				var glyph={pass:'✓',warn:'!',fail:'✕'};
				var head='<div class="mcamp-az-head">'+
					'<div class="mcamp-az-gauge"><div class="g" style="background:'+color+'">'+score+'</div>'+
					'<div class="gl"><b>'+esc(AZ.ui.accept)+'</b><span>'+esc(AZ.ui.qual)+'</span></div></div>'+
					'<div class="mcamp-az-counts"><i class="pass">✓ '+pass+' '+esc(AZ.ui.passed)+'</i><i class="fail">✕ '+fail+' '+esc(AZ.ui.issues)+'</i></div>'+
					'<div class="mcamp-az-ms">'+ms+' '+esc(AZ.ui.ms)+'</div>'+
					'<div class="mcamp-az-bar"><span style="width:'+score+'%;background:'+color+'"></span></div></div>';
				var body=cats.map(function(c){
					var bad=c.items.some(function(it){return it.s!=='pass';});
					var rows=c.items.map(function(it){
						var lbl=AZ.lbl[it.k]||it.k;
						if(it.k==='length' && it.note) lbl=lbl+' ('+it.note;
						var fix=it.fix?('<div class="mcamp-az-fix"><span class="fi">'+(it.s==='fail'?'✕':'💡')+'</span><span>'+esc(it.fix)+'</span></div>'):'';
						return '<div class="mcamp-az-chk '+it.s+'"><div class="row"><span class="ci">'+glyph[it.s]+'</span><span>'+esc(lbl)+'</span></div>'+fix+'</div>';
					}).join('');
					return '<div class="mcamp-az-cat'+(bad?'':' collapsed')+'"><div class="mcamp-az-cat-h" data-az-toggle><span class="chev">▾</span>'+esc(c.name)+'<span class="cbadge '+(bad?'iss':'ok')+'">'+esc(bad?AZ.ui.iss:AZ.ui.ok)+'</span></div><div class="mcamp-az-checks">'+rows+'</div></div>';
				}).join('');
				azBox.innerHTML=head+body;
			}
			azBox && azBox.addEventListener('click', function(e){ var h=e.target.closest('[data-az-toggle]'); if(h) h.parentNode.classList.toggle('collapsed'); });
			var azT; function azRun(){ clearTimeout(azT); azT=setTimeout(azRender, 220); }
			if(msg){ msg.addEventListener('input', azRun); }
			var azSub=form.querySelector('[name="email_subject"]'); if(azSub) azSub.addEventListener('input', azRun);
			if(tiles) tiles.addEventListener('change', azRun);
			azRender();

			/* Media picker */
			var pick = form.querySelector('[data-mcamp-media-pick]'), media = form.querySelector('[data-mcamp-media]');
			if (pick && media) pick.addEventListener('click', function(){
				if (!window.wp || !wp.media){ media.focus(); return; }
				var fr = wp.media({ multiple:false });
				fr.on('select', function(){ var a=fr.state().get('selection').first().toJSON(); media.value=a.url; });
				fr.open();
			});

			/* A/B toggle */
			var abCb = form.querySelector('[data-mcamp-ab]'), abBox = form.querySelector('.mcamp-abbox'), splitSel = form.querySelector('[name="ab_split"]'), msgB = form.querySelector('[name="message_b"]');
			function abSync(){ if(!abBox) return; var on = abCb && abCb.checked; abBox.hidden = !on; if(!on){ if(msgB) msgB.value=''; } }
			if (abCb) abCb.addEventListener('change', abSync);

			/* Share post/product: show the right selector + sync hidden share_id */
			var shareType = form.querySelector('[name="share_type"]'), shareId = form.querySelector('[data-share-id]'),
			    shPost = form.querySelector('[name="share_id_post"]'), shProd = form.querySelector('[name="share_id_product"]');
			function shareSync(){
				if(!shareType) return;
				var t = shareType.value;
				form.querySelectorAll('[data-share-for]').forEach(function(d){ d.style.display = (d.getAttribute('data-share-for')===t)?'':'none'; });
				if(shareId){
					if(t==='wp_post' && shPost) shareId.value = shPost.value;
					else if(t==='woo_product' && shProd) shareId.value = shProd.value;
					else shareId.value = '0';
				}
			}
			if(shareType) shareType.addEventListener('change', shareSync);
			if(shPost) shPost.addEventListener('change', shareSync);
			if(shProd) shProd.addEventListener('change', shareSync);
			shareSync();

			/* CSV import (client-side) — extract first phone/email-looking column */
			var csv = form.querySelector('[data-mcamp-csv]'), ext = form.querySelector('[data-mcamp-ext]'), csvOut = form.querySelector('[data-mcamp-csv-out]');
			if (csv && ext) csv.addEventListener('change', function(){
				var file = csv.files && csv.files[0]; if(!file) return;
				var rd = new FileReader();
				rd.onload = function(){
					var lines = String(rd.result).split(/[\r\n]+/), out = [], rxEmail=/[^\s,;]+@[^\s,;]+\.[^\s,;]+/, rxPhone=/\+?\d[\d\s().-]{6,}\d/;
					lines.forEach(function(ln){
						if(!ln.trim()) return;
						var em = ln.match(rxEmail); if(em){ out.push(em[0].trim()); return; }
						var ph = ln.match(rxPhone); if(ph){ out.push(ph[0].replace(/[^\d+]/g,'')); }
					});
					if(out.length){
						var cur = ext.value.trim();
						ext.value = (cur? cur+'\n':'') + out.join('\n');
						if(csvOut) csvOut.textContent = out.length + ' <?php echo esc_js( 'en' === Mersal_Campaign_Settings::get( 'lang', 'ar' ) ? 'contacts imported' : 'جهة اتصال مستوردة' ); ?>';
					} else if(csvOut){ csvOut.textContent = '0'; }
					csv.value = '';
				};
				rd.readAsText(file);
			});

			/* Recipient estimate */
			var calc = form.querySelector('[data-mcamp-calc]'), calcOut = form.querySelector('[data-mcamp-calc-out]');
			if (calc) calc.addEventListener('click', function(){
				var fd=new FormData(form); fd.set('action','mcamp_calc_recipients'); fd.set('nonce', calc.getAttribute('data-nonce'));
				calcOut.textContent='…';
				fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
					calcOut.textContent = ((res&&res.data?res.data.count:0))+' <?php echo esc_js( 'en' === Mersal_Campaign_Settings::get( 'lang', 'ar' ) ? 'recipients' : 'مستلم' ); ?>';
				}).catch(function(){ calcOut.textContent='—'; });
			});

			/* Test send */
			var test = form.querySelector('[data-mcamp-test]'), testOut = form.querySelector('[data-mcamp-test-out]');
			if (test) test.addEventListener('click', function(){
				test.disabled=true; testOut.textContent='…';
				var fd=new FormData(form); fd.set('action','mcamp_test_campaign'); fd.set('nonce', test.getAttribute('data-nonce'));
				fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
					test.disabled=false; testOut.textContent = (res&&res.data&&res.data.message)? res.data.message : (res&&res.success?'OK':'Error');
				}).catch(function(){ test.disabled=false; testOut.textContent='—'; });
			});

			/* Review summary */
			function buildReview(){
				var box = form.querySelector('[data-mcamp-review]'); if (!box) return;
				function val(n){ var el=form.querySelector('[name="'+n+'"]'); return el? el.value : ''; }
				function multi(n){ var el=form.querySelector('[name="'+n+'"]'); if(!el) return ''; return Array.prototype.slice.call(el.selectedOptions||[]).map(function(o){return o.text;}).join(', '); }
				var rows = [
					['<?php echo esc_js( 'Channel' ); ?>', channel()],
					['<?php echo esc_js( 'Name' ); ?>', val('name')||'—'],
					['<?php echo esc_js( 'Roles' ); ?>', multi('target_roles[]')||'—'],
					['<?php echo esc_js( 'Users' ); ?>', multi('target_users[]')||'—'],
					['<?php echo esc_js( 'Countries' ); ?>', multi('billing_countries[]')||'—'],
					['<?php echo esc_js( 'Start' ); ?>', val('start_at')||'<?php echo esc_js( 'now' ); ?>'],
					['<?php echo esc_js( 'Repeat' ); ?>', val('repeat_type')],
					['<?php echo esc_js( 'Window' ); ?>', (val('send_window_start')&&val('send_window_end'))? (val('send_window_start')+'–'+val('send_window_end')) : '—'],
					['A/B', (abCb&&abCb.checked)? (val('ab_split')+'% B') : '<?php echo esc_js( 'Off' ); ?>']
				];
				box.innerHTML = rows.map(function(r){ return '<div class="rrow"><span>'+r[0]+'</span><b></b></div>'; }).join('');
				box.querySelectorAll('.rrow').forEach(function(d,i){ d.querySelector('b').textContent = rows[i][1]; });
			}

			show(1);
		})();
		<?php
		$this->inline_js( (string) ob_get_clean() );
	}

	/* ------------------------------------------------------------------ */
	/* Page: Sending methods                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Sender / gateway settings.
	 *
	 * @param array  $s    Settings.
	 * @param string $lang Language.
	 */
	private function page_sending( $s, $lang ) {
		$en = ( 'en' === $lang );
		$this->saved_notice( $en );
		$this->page_head(
			$en ? 'Sending methods' : 'طرق الإرسال',
			$en ? 'Switch a method on here and it is ready to use — a method that is off is not offered anywhere else.' : 'شغّل الطريقة من هنا فتصبح جاهزة للاستخدام — والطريقة المتوقفة لا تُعرض في أي مكان آخر.'
		);

		$this->form_open( 'sending' );

		echo '<div class="grid-2" style="align-items:start;">';
		foreach ( $this->method_defs( $en ) as $id => $m ) {
			$on = Mersal_Campaign_Settings::method_on( $id );
			list( $ready, $note ) = $this->method_readiness( $id, $en );
			$this->card_open( $m['icon'], $m['name'], $m['sub'] );
			$this->switch_row(
				'channel_' . $id,
				$on,
				$en ? 'Use ' . $m['name'] : 'استخدام ' . $m['name'],
				$en ? 'Offer this method when sending your campaigns.' : 'إتاحة هذه الطريقة عند إرسال حملاتك.'
			);
			echo '<div class="banner ' . ( $ready ? 'success' : 'warning' ) . '" style="margin-top:10px;"><span class="mi">' . ( $ready ? 'check_circle' : 'info' ) . '</span><div>' . esc_html( $note ) . '</div></div>';
			// The gateway lives on the method's own card: switching a method on
			// and choosing what it sends through is one decision, and "automatic"
			// means there is nothing to choose at all.
			if ( isset( $m['gateway'] ) ) {
				$this->gateway_select( $m['gateway'], $s[ $m['gateway'] ] ?? '', $id, $lang );
			}
			if ( 'email' === $id ) {
				$this->choice_cards( 'email_provider', $s['email_provider'] ?? 'wordpress', $en ? 'Email provider' : 'مزوّد البريد', array(
					'wordpress' => array( 'dns', $en ? 'WordPress / SMTP' : 'وردبريس / SMTP', $en ? 'Send from this server' : 'الإرسال من السيرفر مباشرة' ),
					'mersal'    => array( 'hub', $en ? 'Mersal account' : 'حساب مرسال', $en ? 'Send via your Mersal gateway' : 'الإرسال عبر بوابة مرسال' ),
				) );
				$this->gateway_select( 'email_gateway', $s['email_gateway'] ?? '', 'email', $lang );
				echo '<div class="grid-2">';
				$this->text_field( 'email_from', $s['email_from'] ?? '', $en ? 'From email' : 'بريد المُرسِل', 'noreply@site.com', 'email' );
				$this->text_field( 'email_from_name', $s['email_from_name'] ?? '', $en ? 'From name' : 'اسم المُرسِل' );
				echo '</div>';
			}
			$this->card_close();
		}
		echo '</div>';

		$this->card_open( 'public', $en ? 'Local numbers' : 'الأرقام المحلية' );
		$this->text_field( 'default_country', $s['default_country'] ?? 'EG', $en ? 'Default country (ISO2)' : 'الدولة الافتراضية (ISO2)', 'EG', 'text', $en ? 'A number typed as 0100… is read as belonging to this country. Leave empty to require a country code on every number.' : 'الرقم المكتوب بصيغة 0100… يُقرأ على أنه من هذه الدولة. اتركه فارغًا لاشتراط مفتاح الدولة في كل رقم.' );
		$this->card_close();

		$this->card_open( 'dns', $en ? 'SMTP (optional)' : 'SMTP (اختياري)', $en ? 'Only for the WordPress / SMTP email provider.' : 'يخص مزوّد البريد وردبريس / SMTP فقط.' );
		echo '<div class="grid-2">';
		$this->text_field( 'smtp_host', $s['smtp_host'] ?? '', 'SMTP Host' );
		$this->number_field( 'smtp_port', $s['smtp_port'] ?? 587, 'SMTP Port' );
		echo '</div>';
		$this->choice_cards( 'smtp_enc', $s['smtp_enc'] ?? 'tls', $en ? 'Encryption' : 'التشفير', array(
			'tls'  => array( 'lock', 'TLS', $en ? 'Recommended (port 587)' : 'مُوصى به (منفذ 587)' ),
			'ssl'  => array( 'verified_user', 'SSL', $en ? 'Port 465' : 'منفذ 465' ),
			'none' => array( 'lock_open', $en ? 'None' : 'بدون', $en ? 'Unencrypted' : 'بدون تشفير' ),
		) );
		echo '<div class="grid-2" style="margin-top:12px;">';
		$this->text_field( 'smtp_user', $s['smtp_user'] ?? '', $en ? 'Username' : 'اسم المستخدم' );
		$this->text_field( 'smtp_pass', $s['smtp_pass'] ?? '', $en ? 'Password' : 'كلمة المرور', '', 'password' );
		echo '</div>';
		$this->card_close();

		$this->save_bar( $en );
		$this->form_close();
	}

	/**
	 * The four sending methods, in display order.
	 *
	 * @param bool $en English UI.
	 * @return array
	 */
	private function method_defs( $en ) {
		return array(
			'whatsapp' => array( 'name' => 'WhatsApp', 'icon' => 'chat', 'sub' => $en ? 'Through a WhatsApp number on your Mersal account' : 'عبر رقم واتساب في حساب مرسال', 'gateway' => 'wa_gateway' ),
			'telegram' => array( 'name' => 'Telegram', 'icon' => 'telegram', 'sub' => $en ? 'Through a bot or your own linked Telegram account' : 'عبر بوت أو حساب تيليجرام شخصي مربوط', 'gateway' => 'tg_gateway' ),
			'sms'      => array( 'name' => 'SMS', 'icon' => 'sms', 'sub' => $en ? 'Through an SMS gateway on your Mersal account' : 'عبر بوابة SMS في حساب مرسال', 'gateway' => 'sms_gateway' ),
			'email'    => array( 'name' => $en ? 'Email' : 'البريد', 'icon' => 'mail', 'sub' => $en ? 'Through WordPress, your SMTP server, or Mersal' : 'عبر وردبريس أو خادم SMTP أو مرسال' ),
		);
	}

	/**
	 * Whether a method can actually send, and the one line the card shows —
	 * so the answer to "why did nothing arrive?" is on the switch itself.
	 *
	 * @param string $id Method id.
	 * @param bool   $en English UI.
	 * @return array{0:bool,1:string}
	 */
	private function method_readiness( $id, $en ) {
		if ( 'email' === $id ) {
			return array( true, $en ? 'Ready — e-mail needs no gateway.' : 'جاهزة — البريد لا يحتاج أي بوابة.' );
		}
		if ( ! $this->connect->is_connected() ) {
			return array( false, $en ? 'Link your Mersal account to send on this method.' : 'اربط حساب مرسال لتتمكن من الإرسال بهذه الطريقة.' );
		}
		$has = '' !== (string) $this->connect->first_gateway_uid( $id );
		if ( $has ) {
			return array( true, $en ? 'Ready — sending through your Mersal account.' : 'جاهزة — الإرسال عبر حساب مرسال.' );
		}
		$needs = array(
			'whatsapp' => $en ? 'Your account has no WhatsApp number linked yet.' : 'لا يوجد رقم واتساب مربوط في حسابك بعد.',
			'telegram' => $en ? 'Your account has no Telegram bot or linked account yet.' : 'لا يوجد بوت تيليجرام أو حساب مربوط في حسابك بعد.',
			'sms'      => $en ? 'Your account has no SMS gateway yet.' : 'لا توجد بوابة SMS في حسابك بعد.',
		);
		return array( false, $needs[ $id ] ?? '' );
	}


	/* ------------------------------------------------------------------ */
	/* Page: Connect Mersal                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Mersal account connection.
	 *
	 * @param array  $s    Settings.
	 * @param string $lang Language.
	 */
	private function page_mersal( $s, $lang ) {
		$en        = ( 'en' === $lang );
		$connected = $this->connect->is_connected();
		$this->page_head(
			$en ? 'Connect Mersal' : 'ربط حساب مرسال',
			$en ? 'Link your mersal.it account to send through your gateways.' : 'اربط حساب mersal.it للإرسال عبر بواباتك.'
		);

		// A refusal for want of a subscription is not a retryable error — the
		// customer needs to buy the add-on, so say that and link them to it.
		if ( ! $connected && $this->connect->needs_subscription() ) {
			$this->not_subscribed_banner( $en );
		}

		$this->card_open( 'hub', $en ? 'Account' : 'الحساب' );
		if ( $connected ) {
			echo '<div class="row" style="gap:12px;align-items:center;margin-bottom:14px;"><div class="av" style="width:44px;height:44px;border-radius:12px;background:var(--accent);color:#fff;display:grid;place-items:center;font-weight:700;">' . esc_html( $this->connect->account_initials() ) . '</div>';
			echo '<div><b>' . esc_html( $this->connect->account_name() ) . '</b><div style="color:var(--fg-2);font-size:13px;">' . esc_html( $this->connect->account_email() ) . ' · ' . esc_html( $this->connect->plan_label() ) . '</div></div></div>';
			echo '<div style="display:flex;gap:10px;flex-wrap:wrap;">';
			echo '<a class="btn" href="' . esc_url( $this->connect->sync_gateways_url() ) . '"><span class="mi sm">sync</span>' . ( $en ? 'Sync gateways' : 'مزامنة البوابات' ) . '</a>';
			echo '<a class="btn danger" href="' . esc_url( $this->connect->disconnect_url() ) . '"><span class="mi sm">link_off</span>' . ( $en ? 'Disconnect' : 'فصل' ) . '</a>';
			echo '</div>';
		} else {
			echo '<p style="color:var(--fg-2);margin:0 0 14px;">' . ( $en ? 'You are not connected yet.' : 'لم يتم الربط بعد.' ) . '</p>';
			echo '<a class="btn primary" href="' . esc_url( $this->connect->launch_url() ) . '"><span class="mi sm">login</span>' . ( $en ? 'Connect with Mersal' : 'الربط عبر مرسال' ) . '</a>';
		}
		$this->card_close();

		if ( $connected ) {
			$gws = $this->connect->gateways();
			$this->card_open( 'lan', $en ? 'Your gateways' : 'بواباتك' );
			if ( empty( $gws ) ) {
				$this->empty_state( 'lan', $en ? 'No gateways found' : 'لا توجد بوابات', $en ? 'Add a gateway on mersal.it then click Sync.' : 'أضف بوابة على mersal.it ثم اضغط مزامنة.' );
			} else {
				echo '<table class="table"><thead><tr><th>' . ( $en ? 'Name' : 'الاسم' ) . '</th><th>' . ( $en ? 'Channel' : 'القناة' ) . '</th><th>' . ( $en ? 'Address' : 'العنوان' ) . '</th><th>' . ( $en ? 'Status' : 'الحالة' ) . '</th></tr></thead><tbody>';
				foreach ( $gws as $g ) {
					$g = (array) $g;
					echo '<tr><td>' . esc_html( $g['name'] ?? '' ) . '</td><td>' . esc_html( $g['channel'] ?? $g['type'] ?? '' ) . '</td><td>' . esc_html( $g['address'] ?? '' ) . '</td><td>' . esc_html( $g['status'] ?? '' ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
			$this->card_close();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Page: Logs                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Activity log.
	 *
	 * @param string $lang Language.
	 */
	private function page_logs( $lang ) {
		$en  = ( 'en' === $lang );
		$log = $this->core->get_log( 50 );
		$this->page_head( $en ? 'Activity log' : 'سجل النشاط', $en ? 'The last 50 messages sent.' : 'آخر 50 رسالة أُرسلت.' );
		echo '<div class="card"><div class="card-body">';
		if ( empty( $log ) ) {
			$this->empty_state( 'inbox', $en ? 'No activity yet' : 'لا يوجد نشاط بعد', $en ? 'Messages you send will appear here.' : 'الرسائل المُرسلة ستظهر هنا.' );
		} else {
			echo '<table class="table"><thead><tr><th>' . ( $en ? 'Recipient' : 'المستلم' ) . '</th><th>' . ( $en ? 'Channel' : 'القناة' ) . '</th><th>' . ( $en ? 'Campaign' : 'الحملة' ) . '</th><th>' . ( $en ? 'Status' : 'الحالة' ) . '</th><th style="text-align:end;">' . ( $en ? 'Time' : 'الوقت' ) . '</th></tr></thead><tbody>';
			foreach ( $log as $r ) {
				echo wp_kses( '<tr><td>' . esc_html( $r['to'] ) . '</td><td>' . $this->channel_chip( $r['channel'] ) . '</td><td>' . esc_html( $r['campaign'] ?? '' ) . '</td><td>' . $this->status_chip( $r['status'], $en ) . '</td><td style="text-align:end;color:var(--fg-2);font-size:12px;">' . esc_html( $this->ago( $r['time'], $en ) ) . '</td></tr>', Mersal_Campaign_Kses::allowed() );
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Helpers (UI)                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Country list for the audience picker (ISO2 => label).
	 *
	 * @return array<string,string>
	 */
	private function country_list() {
		if ( class_exists( 'WooCommerce' ) && function_exists( 'WC' ) && WC()->countries ) {
			return WC()->countries->get_countries();
		}
		return array(
			'EG' => 'Egypt', 'SA' => 'Saudi Arabia', 'AE' => 'UAE', 'KW' => 'Kuwait',
			'QA' => 'Qatar', 'BH' => 'Bahrain', 'OM' => 'Oman', 'JO' => 'Jordan',
			'US' => 'United States', 'GB' => 'United Kingdom',
		);
	}

	/**
	 * Campaign status chip.
	 *
	 * @param string $status Status.
	 * @param bool   $en     English.
	 * @return string
	 */
	private function campaign_status_chip( $status, $en ) {
		$map = array(
			'active'    => array( 'success', $en ? 'Active' : 'نشطة' ),
			'paused'    => array( 'warn', $en ? 'Paused' : 'متوقفة' ),
			'completed' => array( 'info', $en ? 'Completed' : 'مكتملة' ),
			'draft'     => array( 'muted', $en ? 'Draft' : 'مسودة' ),
			'risky'     => array( 'warn', $en ? 'Needs approval' : 'بانتظار الموافقة' ),
		);
		$m = $map[ $status ] ?? array( 'muted', $status );
		return '<span class="chip ' . esc_attr( $m[0] ) . '"><span class="dot ' . esc_attr( $m[0] ) . '"></span>' . esc_html( $m[1] ) . '</span>';
	}

	private function page_head( $title, $sub, $actions = '' ) {
		echo '<div class="page-head"><div class="titles"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $sub ) . '</p></div>';
		if ( $actions ) {
			echo wp_kses( '<div class="actions">' . $actions . '</div>', Mersal_Campaign_Kses::allowed() );
		}
		echo '</div>';
	}

	private function card_open( $icon, $title, $subtitle = '' ) {
		echo '<div class="card"><div class="card-head"><div class="ico"><span class="mi">' . esc_html( $icon ) . '</span></div><div class="t"><b>' . esc_html( $title ) . '</b>';
		if ( $subtitle ) {
			echo '<span>' . esc_html( $subtitle ) . '</span>';
		}
		echo '</div></div><div class="card-body">';
	}

	private function card_close() {
		echo '</div></div>';
	}

	private function stat( $icon, $kind, $label, $value ) {
		echo '<div class="stat"><div class="top"><div class="ico ' . esc_attr( $kind ) . '"><span class="mi">' . esc_html( $icon ) . '</span></div><b>' . esc_html( $label ) . '</b></div><div class="val">' . esc_html( $value ) . '</div></div>';
	}

	private function empty_state( $icon, $title, $desc ) {
		echo '<div class="empty"><div class="ico"><span class="mi xl">' . esc_html( $icon ) . '</span></div><b>' . esc_html( $title ) . '</b><span>' . esc_html( $desc ) . '</span></div>';
	}

	private function form_open( $page ) {
		echo '<form class="mcamp-settings-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="mcamp_save_settings">';
		echo '<input type="hidden" name="mcamp_page" value="' . esc_attr( $page ) . '">';
		wp_nonce_field( 'mcamp_save_settings', 'mcamp_nonce' );
	}

	private function form_close() {
		$this->flush_save_bar();
		echo '</form>';
	}

	private function save_bar( $en ) {
		ob_start();
		echo '<div class="savebar is-idle" data-savebar hidden aria-live="polite">';
		echo '<span class="help is-status" data-savebar-status hidden></span>';
		echo '<div class="save-actions"><button type="button" class="btn" data-savebar-discard>' . ( $en ? 'Discard' : 'تجاهل' ) . '</button>';
		echo '<button type="button" class="btn primary" data-savebar-save><span class="mi sm">save</span>' . ( $en ? 'Save changes' : 'حفظ التغييرات' ) . '</button></div></div>';
		$this->save_bar_html = ob_get_clean();
	}

	private function flush_save_bar() {
		if ( ! $this->save_bar_html ) {
			$this->save_bar( 'en' === Mersal_Campaign_Settings::get( 'lang', 'ar' ) );
		}
		echo wp_kses( $this->save_bar_html, Mersal_Campaign_Kses::allowed() );
		$this->save_bar_html = '';
	}

	/**
	 * The "your plan does not include this plugin" state.
	 *
	 * mersal.it refuses the link with plan_upgrade_required when the account has
	 * no subscription for this product. Repeating "linking failed, try again"
	 * would send the customer round the same loop forever, so name the reason
	 * and point at the add-ons store.
	 *
	 * @param bool $en English UI?
	 */
	private function not_subscribed_banner( $en ) {
		$url = 'https://mersal.it/user/addons/?plugin=campaign';
		echo '<div class="card" style="margin-bottom:18px;border-color:var(--warn);">';
		echo '<div class="card-body" style="text-align:center;padding:32px 24px;">';
		echo '<div style="width:56px;height:56px;border-radius:16px;background:var(--warn-soft);color:var(--warn);display:grid;place-items:center;margin:0 auto 14px;"><span class="mi" style="font-size:30px;">lock</span></div>';
		echo '<h3 style="margin:0 0 8px;font-size:17px;color:var(--fg-1);">'
			. esc_html( $en ? 'Your subscription does not include this plugin' : 'اشتراكك الحالي لا يشمل هذه الإضافة' )
			. '</h3>';
		echo '<p style="margin:0 auto 18px;max-width:520px;font-size:13.5px;color:var(--fg-2);line-height:1.8;">'
			. esc_html(
				$en
					? 'mersal.it refused the link because this add-on is not on your account. Subscribe to it, then come back and link the site — nothing you have configured here is lost.'
					: 'رفض mersal.it الربط لأن هذه الإضافة ليست ضمن حسابك. اشترك فيها ثم عد لربط الموقع — وكل ما ضبطته هنا محفوظ كما هو.'
			)
			. '</p>';
		$err = $this->connect->last_connect_error();
		if ( $err ) {
			echo '<p style="margin:0 auto 18px;max-width:520px;font-size:12px;color:var(--fg-3);">' . esc_html( $err ) . '</p>';
		}
		echo '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">';
		echo '<a class="btn primary" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><span class="mi sm">shopping_cart</span>'
			. esc_html( $en ? 'Subscribe now' : 'اشترك الآن' ) . '</a>';
		echo '<a class="btn" href="' . esc_url( $this->connect->launch_url() ) . '"><span class="mi sm">refresh</span>'
			. esc_html( $en ? 'Already subscribed — try linking again' : 'اشتركت بالفعل — جرّب الربط مرة أخرى' ) . '</a>';
		echo '</div></div></div>';
	}

	private function saved_notice( $en ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['updated'] ) && '1' === $_GET['updated'] ) {
			echo '<div class="banner" style="margin-bottom:18px;"><span class="mi">check_circle</span><div>' . ( $en ? 'Settings saved.' : 'تم حفظ الإعدادات.' ) . '</div></div>';
		}
	}

	/* --- mcamp[...] settings fields (autosave bar) --- */

	private function switch_row( $key, $on, $title, $desc ) {
		echo '<div class="toggle-row"><div class="text"><b>' . esc_html( $title ) . '</b><span>' . esc_html( $desc ) . '</span></div>';
		echo '<label class="mcamp-switch"><input type="hidden" name="mcamp[' . esc_attr( $key ) . ']" value="0"><input type="checkbox" name="mcamp[' . esc_attr( $key ) . ']" value="1" ' . checked( $on, true, false ) . '><span></span></label></div>';
	}

	private function number_field( $key, $val, $label, $hint = '' ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><input class="input" type="number" name="mcamp[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '">';
		if ( $hint ) {
			echo '<div class="hint">' . esc_html( $hint ) . '</div>';
		}
		echo '</div>';
	}

	private function text_field( $key, $val, $label, $placeholder = '', $type = 'text', $hint = '' ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><input class="input" type="' . esc_attr( $type ) . '" name="mcamp[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
		if ( $hint ) {
			echo '<div class="hint">' . esc_html( $hint ) . '</div>';
		}
		echo '</div>';
	}

	private function select_field( $key, $val, $label, $options ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><select class="select" name="mcamp[' . esc_attr( $key ) . ']">';
		foreach ( $options as $ov => $ol ) {
			echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $val, $ov, false ) . '>' . esc_html( $ol ) . '</option>';
		}
		echo '</select></div>';
	}

	/**
	 * Gateway picker bound to the connected account.
	 *
	 * @param string $key  Setting key.
	 * @param string $val  Current value.
	 * @param string $type whatsapp|sms|email.
	 * @param string $lang Language.
	 */

	/**
	 * Radio choices rendered as selectable cards (settings pages).
	 *
	 * @param string $key     Settings key (posts as mcamp[key]).
	 * @param string $val     Current value.
	 * @param string $label   Field label.
	 * @param array  $options value => [icon, title, subtitle] (subtitle optional).
	 */
	private function choice_cards( $key, $val, $label, $options ) {
		if ( $label ) {
			echo '<label class="flbl">' . esc_html( $label ) . '</label>';
		}
		echo '<div class="mcamp-choice">';
		foreach ( $options as $ov => $o ) {
			$sel = ( (string) $val === (string) $ov ) ? ' sel' : '';
			echo '<label class="chc' . esc_attr( $sel ) . '">';
			echo '<input type="radio" name="mcamp[' . esc_attr( $key ) . ']" value="' . esc_attr( $ov ) . '" ' . checked( (string) $val, (string) $ov, false ) . '>';
			echo '<span class="ci2"><span class="mi">' . esc_html( $o[0] ) . '</span></span>';
			echo '<span style="min-width:0;"><b>' . esc_html( $o[1] ) . '</b>' . ( ! empty( $o[2] ) ? '<small>' . esc_html( $o[2] ) . '</small>' : '' ) . '</span>';
			echo '<span class="ck"></span>';
			echo '</label>';
		}
		echo '</div>';
	}

	private function gateway_select( $key, $val, $type, $lang ) {
		$en  = ( 'en' === $lang );
		$labels = array(
			'email'    => $en ? 'Email gateway' : 'بوابة البريد',
			'whatsapp' => $en ? 'WhatsApp gateway' : 'بوابة الواتساب',
			'telegram' => $en ? 'Telegram gateway' : 'بوابة تيليجرام',
			'sms'      => $en ? 'SMS gateway' : 'بوابة الرسائل',
		);
		$lbl = $labels[ $type ] ?? $labels['sms'];
		$opts = array();
		foreach ( $this->connect->gateways() as $g ) {
			$g     = (array) $g;
			$gtype = strtolower( trim( (string) ( $g['channel'] ?? '' ) . ' ' . (string) ( $g['type'] ?? '' ) ) );
			if ( '' === $gtype ) {
				$gtype = 'whatsapp';
			}
			if ( ! $this->connect->gateway_matches_type_public( $gtype, $type ) ) {
				continue;
			}
			$uid = $g['gateway_identifier'] ?? ( $g['uid'] ?? ( $g['identifier'] ?? ( $g['id'] ?? '' ) ) );
			if ( $uid ) {
				$label = $g['name'] ?? $uid;
				$addr  = trim( (string) ( $g['address'] ?? '' ) );
				if ( $addr ) {
					$label .= ' — ' . $addr;
				}
				// Which Telegram sender this is, and whether it is Mersal's own
				// bot lent to this account. It matters at the moment of
				// choosing: a bot reaches only people who pressed Start on it,
				// a personal account reaches a phone number.
				if ( ! empty( $g['shared'] ) ) {
					$label .= $en ? ' (Mersal bot)' : ' (بوت مرسال)';
				} elseif ( 'telegram' === $type ) {
					$gt = strtolower( trim( (string) ( $g['type'] ?? '' ) ) );
					if ( 'bot' === $gt ) {
						$label .= $en ? ' (bot)' : ' (بوت)';
					} elseif ( 'account' === $gt ) {
						$label .= $en ? ' (personal account)' : ' (حساب شخصي)';
					}
				}
				$opts[ $uid ] = $label;
			}
		}
		if ( $opts && count( $opts ) <= 8 ) {
			// Few gateways → selectable cards (clearer than a dropdown).
			$icons = array( 'email' => 'mail', 'whatsapp' => 'chat', 'telegram' => 'telegram', 'sms' => 'sms' );
			$icon  = $icons[ $type ] ?? 'sms';
			$cards = array(
				'' => array( 'bolt', $en ? 'Auto' : 'تلقائي', $en ? 'First active gateway' : 'أول بوابة نشطة' ),
			);
			foreach ( $opts as $ov => $ol ) {
				$parts = explode( ' — ', (string) $ol, 2 );
				$cards[ $ov ] = array( $icon, $parts[0], $parts[1] ?? '' );
			}
			$this->choice_cards( $key, $val, $lbl, $cards );
		} elseif ( $opts ) {
			echo '<div class="field"><label>' . esc_html( $lbl ) . '</label><select class="select" name="mcamp[' . esc_attr( $key ) . ']">';
			echo '<option value="">' . esc_html( $en ? 'Auto (active gateway)' : 'تلقائي (أول بوابة نشطة)' ) . '</option>';
			foreach ( $opts as $ov => $ol ) {
				echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $val, $ov, false ) . '>' . esc_html( $ol ) . '</option>';
			}
			echo '</select></div>';
		} else {
			echo '<div class="field"><label>' . esc_html( $lbl ) . '</label><input class="input" type="text" name="mcamp[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '" placeholder="gateway_identifier">';
			if ( ! $this->connect->is_connected() ) {
				echo '<div class="hint"><a href="' . esc_url( $this->page_url( 'mersal' ) ) . '">' . esc_html( $en ? 'Connect Mersal to load your gateways automatically.' : 'اربط مرسال لتحميل بواباتك تلقائيًا.' ) . '</a></div>';
			}
			echo '</div>';
		}
	}

	/* --- raw-name fields for the campaign form (not under mcamp[]) --- */

	private function text_field_raw( $name, $val, $label, $placeholder = '', $type = 'text' ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><input class="input" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $placeholder ) . '"></div>';
	}

	private function number_field_raw( $name, $val, $label ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><input class="input" type="number" step="any" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"></div>';
	}

	private function textarea_field_raw( $name, $val, $label, $rows = 3 ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><textarea class="textarea" name="' . esc_attr( $name ) . '" rows="' . esc_attr( $rows ) . '">' . esc_textarea( $val ) . '</textarea></div>';
	}

	private function select_field_raw( $name, $val, $label, $options ) {
		echo '<div class="field"><label>' . esc_html( $label ) . '</label><select class="select" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $ov => $ol ) {
			echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $val, $ov, false ) . '>' . esc_html( $ol ) . '</option>';
		}
		echo '</select></div>';
	}

	private function switch_row_raw( $name, $on, $title, $desc ) {
		echo '<div class="toggle-row"><div class="text"><b>' . esc_html( $title ) . '</b><span>' . esc_html( $desc ) . '</span></div>';
		echo '<label class="mcamp-switch"><input type="hidden" name="' . esc_attr( $name ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '><span></span></label></div>';
	}

	private function channel_chip( $channel ) {
		$map = array(
			'email'    => array( '#6366f1', 'mail', 'Email' ),
			'whatsapp' => array( '#25D366', 'chat', 'WhatsApp' ),
			'telegram' => array( '#0088cc', 'telegram', 'Telegram' ),
			'sms'      => array( '#0ea5e9', 'sms', 'SMS' ),
		);
		$c = $map[ $channel ] ?? array( '#8a9389', 'help', ucfirst( (string) $channel ) );
		return '<span class="chip" style="background:' . esc_attr( $c[0] ) . '1f;color:' . esc_attr( $c[0] ) . ';"><span class="mi sm">' . esc_html( $c[1] ) . '</span>' . esc_html( $c[2] ) . '</span>';
	}

	private function status_chip( $status, $en ) {
		if ( 'failed' === $status ) {
			return '<span class="chip danger"><span class="dot danger"></span>' . ( $en ? 'Failed' : 'فشل' ) . '</span>';
		}
		return '<span class="chip success"><span class="dot success"></span>' . ( $en ? 'Sent' : 'تم الإرسال' ) . '</span>';
	}

	private function ago( $ts, $en ) {
		$diff = max( 0, time() - (int) $ts );
		if ( $diff < 60 ) {
			return $en ? $diff . 's ago' : 'منذ ' . $diff . ' ث';
		}
		return human_time_diff( $ts, time() ) . ( $en ? ' ago' : '' );
	}
}
