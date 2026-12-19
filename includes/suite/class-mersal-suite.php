<?php
/**
 * Mersal Suite — shared admin shell for the Mersal plugin family.
 *
 * This class is shipped *inside every Mersal plugin* so each one keeps working
 * standalone. A tiny version-aware loader (suite-loader.php) makes sure only the
 * newest copy is ever loaded, and every active Mersal plugin registers itself
 * into the shared registry. The Suite then renders ONE unified admin experience
 * (the dark-green sidebar + topbar + suite switcher + hub) and dispatches each
 * route to the plugin that owns it.
 *
 * @package Mersal_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Mersal_Suite' ) ) {
	return;
}

require_once __DIR__ . '/suite-shell.php';
require_once __DIR__ . '/suite-system.php';
require_once __DIR__ . '/class-mersal-suite-catalog.php';
require_once __DIR__ . '/class-mersal-suite-account.php';
require_once __DIR__ . '/class-mersal-suite-wizard.php';
require_once __DIR__ . '/class-mersal-suite-fields.php';

/**
 * The shared Suite controller.
 */
class Mersal_Suite {

	use Mersal_Suite_Shell;
	use Mersal_Suite_System;

	const VERSION   = '1.10.0';
	const MENU_SLUG = 'mersal-suite';
	const PREFS_KEY = 'mersal_suite_prefs';
	const OPT_KEY   = 'mersal_suite_settings';

	/** @var Mersal_Suite|null */
	private static $instance = null;

	/** @var array<string,array> Registered plugin descriptors keyed by id. */
	private $plugins = array();

	/** @var bool Whether the admin hooks have been wired. */
	private $booted = false;

	/**
	 * Route keys of the submenu entries, in menu order.
	 *
	 * @var string[]
	 */
	private $menu_targets = array();

	/**
	 * Singleton accessor.
	 *
	 * @return Mersal_Suite
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register a Mersal plugin into the Suite.
	 *
	 * @param array $args {
	 *     @type string   $id            Short id, e.g. 'otp', 'nt', 'cm', 'sm'.
	 *     @type array    $name          ['ar'=>..,'en'=>..] display name.
	 *     @type array    $sub           ['ar'=>..,'en'=>..] tagline.
	 *     @type string   $icon          Material Symbols icon name.
	 *     @type string   $accent        Hex accent colour.
	 *     @type string   $version       Plugin version string.
	 *     @type string   $brand_icon    URL of the square brand mark (optional).
	 *     @type int      $order         Sort order (lower = earlier).
	 *     @type array    $nav           Sidebar nav groups (see navForPlugin format).
	 *     @type array    $routes        Map of route => callable( Mersal_Suite $ctx ).
	 *     @type string   $default_route Route opened when the plugin is picked.
	 * }
	 */
	public static function register( array $args ) {
		if ( empty( $args['id'] ) ) {
			return;
		}
		$suite = self::instance();
		$defaults = array(
			'id'            => '',
			'name'          => array( 'ar' => '', 'en' => '' ),
			'sub'           => array( 'ar' => '', 'en' => '' ),
			'icon'          => 'extension',
			'accent'        => '#0f7a4a',
			'version'       => '1.0.0',
			'brand_icon'    => '',
			'order'         => 50,
			'nav'           => array(),
			'routes'        => array(),
			'default_route' => $args['id'] . '.dash',
		);
		$suite->plugins[ $args['id'] ] = wp_parse_args( $args, $defaults );
		$suite->boot();
	}

	/**
	 * Wire the admin hooks (idempotent — runs once across all plugins).
	 */
	public function boot() {
		if ( $this->booted || ! is_admin() ) {
			return;
		}
		$this->booted = true;
		Mersal_Suite_Account::init();
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'wp_ajax_mersal_suite_pref', array( $this, 'ajax_pref' ) );
		add_action( 'wp_ajax_mersal_suite_toggle', array( $this, 'ajax_toggle' ) );
		add_action( 'wp_ajax_mersal_suite_save', array( $this, 'ajax_save' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Sorted list of registered plugins.
	 *
	 * @return array
	 */
	public function plugins() {
		$p = $this->plugins;
		uasort(
			$p,
			static function ( $a, $b ) {
				return (int) $a['order'] <=> (int) $b['order'];
			}
		);
		return $p;
	}

	/**
	 * Current language ('ar' | 'en').
	 *
	 * @return string
	 */
	public function lang() {
		$prefs = $this->prefs();
		return 'en' === $prefs['lang'] ? 'en' : 'ar';
	}

	/**
	 * Whether dark mode is on.
	 *
	 * @return bool
	 */
	public function is_dark() {
		$prefs = $this->prefs();
		return ! empty( $prefs['dark'] );
	}

	/**
	 * Read the shared UI prefs (per-user).
	 *
	 * @return array{lang:string,dark:bool}
	 */
	public function prefs() {
		$prefs = get_user_meta( get_current_user_id(), self::PREFS_KEY, true );
		if ( ! is_array( $prefs ) ) {
			$prefs = array();
		}
		return wp_parse_args(
			$prefs,
			array(
				'lang' => 'ar',
				'dark' => false,
			)
		);
	}

	/**
	 * Pick the localized value from an ['ar'=>..,'en'=>..] array (or a scalar).
	 *
	 * @param mixed $val Value.
	 * @return string
	 */
	public function L( $val ) {
		if ( is_array( $val ) ) {
			$lang = $this->lang();
			return isset( $val[ $lang ] ) ? (string) $val[ $lang ] : (string) ( $val['ar'] ?? reset( $val ) );
		}
		return (string) $val;
	}

	/**
	 * Current route id (e.g. 'hub', 'otp.channels').
	 *
	 * @return string
	 */
	public function route() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$r = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : '';
		$r = preg_replace( '/[^a-z0-9._-]/', '', strtolower( $r ) );
		if ( '' === $r ) {
			$r = 'hub';
		}
		return $r;
	}

	/**
	 * Plugin id that owns the current route ('suite' for hub/system).
	 *
	 * @param string|null $route Route override.
	 * @return string
	 */
	public function current_plugin( $route = null ) {
		$route = null === $route ? $this->route() : $route;
		foreach ( array_keys( $this->plugins ) as $id ) {
			if ( 0 === strpos( $route, $id . '.' ) ) {
				return $id;
			}
		}
		return 'suite';
	}

	/**
	 * Build a URL to a Suite route.
	 *
	 * @param string $route Route id.
	 * @return string
	 */
	public function url( $route = 'hub' ) {
		return admin_url( 'admin.php?page=' . self::MENU_SLUG . '&route=' . rawurlencode( $route ) );
	}

	/**
	 * Are we on the Suite admin screen?
	 *
	 * @return bool
	 */
	private function is_our_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
		return is_admin() && isset( $_GET['page'] ) && self::MENU_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * URL of a shipped Suite asset.
	 *
	 * @param string $rel Relative path under includes/suite/.
	 * @return string
	 */
	public static function asset_url( $rel ) {
		return plugins_url( ltrim( $rel, '/' ), __FILE__ );
	}

	/**
	 * Print a Suite stylesheet right where it is needed (once per page).
	 *
	 * @param string $handle Style handle.
	 * @param string $rel    Path under includes/suite/.
	 */
	public static function print_style( $handle, $rel ) {
		if ( wp_style_is( $handle, 'done' ) ) {
			return;
		}
		wp_enqueue_style( $handle, self::asset_url( $rel ), array(), self::VERSION );
		wp_print_styles( array( $handle ) );
	}

	/**
	 * Queue a Suite script for the footer, with optional data printed before it.
	 *
	 * @param string $handle Script handle.
	 * @param string $rel    Path under includes/suite/.
	 * @param string $before Inline JavaScript to print before the script.
	 */
	public static function enqueue_script( $handle, $rel, $before = '' ) {
		if ( wp_script_is( $handle, 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( $handle, self::asset_url( $rel ), array(), self::VERSION, true );
		if ( '' !== $before ) {
			wp_add_inline_script( $handle, $before, 'before' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* WP plumbing                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Register the Mersal Plugins admin menu + submenus.
	 */
	public function register_menu() {
		$ar    = 'ar' === $this->lang();
		$title = $ar ? 'إضافات مرسال' : 'Mersal Plugins';
		add_menu_page(
			$title,
			$title,
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' ),
			$this->menu_icon(),
			58
		);

		$subs = array(
			array( 'hub', $ar ? 'مرسال سويت' : 'Mersal Suite' ),
			array( 'otp', $ar ? 'مرسال OTP' : 'Mersal OTP' ),
			array( 'nt', $ar ? 'مرسال للإشعارات' : 'Mersal Notifications' ),
			array( 'cm', $ar ? 'مرسال للحملات' : 'Mersal Campaigns' ),
			array( 'sm', $ar ? 'مرسال SMTP Pool' : 'Mersal SMTP Pool' ),
		);
		// Only plugins that are actually installed get a menu entry.
		$subs = array_values(
			array_filter(
				$subs,
				function ( $sub ) {
					return 'hub' === $sub[0] || isset( $this->plugins[ $sub[0] ] );
				}
			)
		);
		$this->menu_targets = wp_list_pluck( $subs, 0 );
		foreach ( $subs as $sub ) {
			add_submenu_page(
				self::MENU_SLUG,
				$sub[1],
				$sub[1],
				'manage_options',
				self::MENU_SLUG,
				array( $this, 'render' )
			);
		}
		add_action( 'admin_menu', array( $this, 'patch_submenu_links' ), 1000 );
	}

	/**
	 * Point each submenu item at its Suite route (or activate/download).
	 */
	public function patch_submenu_links() {
		global $submenu;
		if ( ! isset( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}
		$targets = $this->menu_targets;
		foreach ( $submenu[ self::MENU_SLUG ] as $i => &$row ) {
			if ( ! isset( $targets[ $i ] ) ) {
				continue;
			}
			$key = $targets[ $i ];
			if ( 'hub' === $key ) {
				$row[2] = 'admin.php?page=' . self::MENU_SLUG . '&route=hub';
			} elseif ( class_exists( 'Mersal_Suite_Catalog' ) ) {
				$row[2] = Mersal_Suite_Catalog::resolve_url( $key );
				if ( Mersal_Suite_Catalog::is_active( $key ) ) {
					$def  = Mersal_Suite_Catalog::meta( $key, $this );
					$leaf = $def ? $def['default_route'] : $key . '.dash';
					$row[2] = 'admin.php?page=' . self::MENU_SLUG . '&route=' . rawurlencode( $leaf );
				}
			}
		}
		unset( $row );
	}

	/**
	 * Admin menu icon (shipped brand mark).
	 *
	 * @return string
	 */
	private function menu_icon() {
		$png         = __DIR__ . '/assets/mersal-plugins-icon.png';
		$svg         = __DIR__ . '/assets/mersal-plugins-icon.svg';
		$plugin_file = defined( 'MCAMP_FILE' ) ? MCAMP_FILE : dirname( dirname( __DIR__ ) ) . '/mersal-campaign.php';
		if ( file_exists( $png ) ) {
			return plugins_url( 'includes/suite/assets/mersal-plugins-icon.png', $plugin_file );
		}
		if ( file_exists( $svg ) ) {
			// Big (traced) SVGs go by URL — inlining them as base64 bloats
			// every admin page; small marks stay inline to save a request.
			if ( filesize( $svg ) > 4096 ) {
				return plugins_url( 'includes/suite/assets/mersal-plugins-icon.svg', $plugin_file );
			}
			$raw = (string) file_get_contents( $svg );
			return 'data:image/svg+xml;base64,' . base64_encode( $raw );
		}
		$fallback = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#a7aaad"><path d="M12 2 3 7v10l9 5 9-5V7l-9-5zm0 2.3 6.5 3.6L12 11.5 5.5 7.9 12 4.3zM5 9.3l6 3.3v6.8l-6-3.3V9.3zm14 0v6.8l-6 3.3v-6.8l6-3.3z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $fallback );
	}

	/**
	 * Body class so the CSS can take over the canvas.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->is_our_screen() ) {
			$classes .= ' mersal-suite-screen';
		}
		return $classes;
	}

	/**
	 * Enqueue the web fonts on our screen (CSS/JS print inline in render()).
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( ! $this->is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'mersal-suite-fonts', self::asset_url( 'assets/fonts/fonts.css' ), array(), self::VERSION );
		wp_enqueue_style( 'mersal-suite', self::asset_url( 'assets/suite.css' ), array( 'mersal-suite-fonts' ), self::VERSION );
		wp_enqueue_script( 'mersal-suite', self::asset_url( 'assets/suite.js' ), array(), self::VERSION, true );
		$cfg = array(
			'ajax'      => admin_url( 'admin-ajax.php' ),
			'prefNonce' => wp_create_nonce( 'mersal_suite_pref' ),
			'saveNonce' => wp_create_nonce( 'mersal_suite_save' ),
			'lang'      => $this->lang(),
			'dark'      => $this->is_dark(),
		);
		wp_add_inline_script( 'mersal-suite', 'window.MERSAL_SUITE = ' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Persist a UI preference (lang / dark).
	 */
	public function ajax_pref() {
		check_ajax_referer( 'mersal_suite_pref', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$prefs = $this->prefs();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		if ( isset( $_POST['lang'] ) ) {
			$prefs['lang'] = 'en' === sanitize_key( wp_unslash( $_POST['lang'] ) ) ? 'en' : 'ar';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		if ( isset( $_POST['dark'] ) ) {
			$dark          = sanitize_key( wp_unslash( $_POST['dark'] ) );
			$prefs['dark'] = '1' === $dark || 'true' === $dark;
		}
		update_user_meta( get_current_user_id(), self::PREFS_KEY, $prefs );
		wp_send_json_success( $prefs );
	}

	/**
	 * Toggle a boolean option (used by integration / general-toggle switches the
	 * SDK owns; plugins handle their own toggles via their own endpoints).
	 */
	public function ajax_toggle() {
		check_ajax_referer( 'mersal_suite_save', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => 'bad key' ), 400 );
		}
		$opts = $this->settings();
		$opts[ $key ] = empty( $opts[ $key ] );
		update_option( self::OPT_KEY, $opts );
		/** Let plugins react to a Suite-owned toggle. */
		do_action( 'mersal_suite_toggled', $key, $opts[ $key ] );
		wp_send_json_success( array( 'key' => $key, 'on' => $opts[ $key ] ) );
	}

	/**
	 * Persist Suite-level general settings (sender identity etc.).
	 */
	public function ajax_save() {
		check_ajax_referer( 'mersal_suite_save', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$raw  = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_text_field' ) : array();
		$opts = $this->settings();
		foreach ( $raw as $k => $v ) {
			$opts[ sanitize_key( $k ) ] = sanitize_text_field( $v );
		}
		update_option( self::OPT_KEY, $opts );
		do_action( 'mersal_suite_settings_saved', $opts );
		wp_send_json_success( $opts );
	}

	/**
	 * Read Suite-level settings.
	 *
	 * @return array
	 */
	public function settings() {
		$o = get_option( self::OPT_KEY, array() );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Read a Suite toggle/option with a default.
	 *
	 * @param string $key Option key.
	 * @param mixed  $def Default.
	 * @return mixed
	 */
	public function opt( $key, $def = false ) {
		$o = $this->settings();
		return array_key_exists( $key, $o ) ? $o[ $key ] : $def;
	}

	/* ------------------------------------------------------------------ */
	/* Render                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Render the whole unified admin app.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'mersal-campaign' ) );
		}
		$ar    = 'ar' === $this->lang();
		$dir   = $ar ? 'rtl' : 'ltr';
		$dark  = $this->is_dark() ? 'true' : 'false';
		$route = $this->route();
		$cur   = $this->current_plugin( $route );

		echo '<div class="mersal-suite-app" data-dark="' . esc_attr( $dark ) . '" dir="' . esc_attr( $dir ) . '">';
		$this->sidebar( $route, $cur );
		echo '<div style="display:flex; flex-direction:column; min-width:0;">';
		$this->topbar( $route, $cur );
		echo '<main style="flex:1; padding:24px 28px 56px; min-width:0;"><div style="max-width:1180px; margin:0 auto;">';
		$this->dispatch( $route, $cur );
		echo '</div></main>';
		echo '</div>'; // main col
		echo '</div>'; // app

	}

	/**
	 * Dispatch a route to its renderer.
	 *
	 * @param string $route Route id.
	 * @param string $cur   Current plugin id.
	 */
	private function dispatch( $route, $cur ) {
		$system = array( 'integrations', 'settings', 'billing' );
		if ( 'hub' === $route ) {
			$this->page_hub();
			return;
		}
		if ( in_array( $route, $system, true ) ) {
			$this->system_page( $route );
			return;
		}
		if ( isset( $this->plugins[ $cur ]['routes'][ $route ] ) && is_callable( $this->plugins[ $cur ]['routes'][ $route ] ) ) {
			call_user_func( $this->plugins[ $cur ]['routes'][ $route ], $this );
			return;
		}
		$this->page_placeholder( $route );
	}
}
