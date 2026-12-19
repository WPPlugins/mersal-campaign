<?php
/**
 * Settings store for Mersal Campaign.
 *
 * One option array (`mcamp_settings`) holds the whole config. Static helpers
 * provide typed access with sane defaults so the rest of the plugin never has
 * to think about missing keys.
 *
 * 1.x: this class began as a copy of Mersal OTP's and carried its whole
 * sign-in surface — login methods, sessions, OTP rules, Google, captcha,
 * IP/country/disposable blocking — none of which this plugin ever read. Those
 * keys are gone; what is left is what the screens actually save.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mersal_Campaign_Settings {

	const OPTION = 'mcamp_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Appearance (admin shell).
			'theme'             => 'light',   // green | cyan | light (Quiet Light = default).
			'lang'              => 'ar',      // ar | en — admin UI language.
			'dark'              => 0,         // Admin dashboard dark mode (topbar toggle).
			'ui_font'           => 'tajawal', // Any key in self::font_registry().

			// Sending methods. The Sending methods screen is the one place these
			// are switched on or off, and a method that is off is not offered
			// anywhere else — it disappears from every channel picker. All four
			// ship on: e-mail works with no gateway at all, and the other three
			// say on their card what they still need.
			'channel_whatsapp'  => 1,
			'channel_telegram'  => 1,
			'channel_sms'       => 1,
			'channel_email'     => 1,

			// Gateways (uid pulled from the connected Mersal account; empty =
			// pick the account's active gateway of that kind automatically, so
			// switching a method on needs no second choice).
			'wa_gateway'        => '',
			'sms_gateway'       => '',
			'tg_gateway'        => '',

			// Local numbers are read as belonging to this country: a number
			// typed 0100… becomes +20100… before it is sent. Emptying it means
			// only numbers already carrying a country code can be messaged.
			'default_country'   => 'EG',     // ISO2.

			// E-mail delivery.
			'email_from_name'   => '',        // empty -> site name.
			'email_from'        => '',        // empty -> WP default.
			'email_provider'    => 'wordpress', // wordpress | mersal.
			'email_gateway'     => '',        // mersal.it email gateway uid (optional).
			'smtp_host'         => '',
			'smtp_port'         => 587,
			'smtp_enc'          => 'tls',     // tls | ssl | none.
			'smtp_user'         => '',
			'smtp_pass'         => '',

			// Campaign defaults set by the setup wizard.
			'default_min_interval'    => 5,    // seconds between two sends.
			'default_max_interval'    => 12,   // upper bound of the random gap.
			'default_daily_limit'     => 200,  // 0 = no ceiling (risky).
			'default_window_start'    => '10:00',
			'default_window_end'      => '21:00',
			'default_verified_only'   => 0,
			'default_only_with_phone' => 1,
			'campaign_blocklist'      => '',   // numbers that must never be messaged.
		);
	}

	/**
	 * Settings revision this build expects. Bump it alongside a new branch in
	 * maybe_upgrade() whenever an existing install needs a one-time change.
	 */
	const REV = 1;

	/**
	 * One-time upgrade of an existing install's stored settings.
	 *
	 * seed_defaults() stores the whole defaults array, so a default changed
	 * after install never reaches a site on its own. Revision 1 switches the
	 * four sending methods on (they had no meaning before this release) and
	 * drops the inherited sign-in and blocking keys, which nothing read.
	 */
	public static function maybe_upgrade() {
		$rev = (int) get_option( 'mcamp_settings_rev', 0 );
		if ( $rev >= self::REV ) {
			return;
		}
		$saved = get_option( self::OPTION, false );
		if ( is_array( $saved ) ) {
			if ( $rev < 1 ) {
				foreach ( array( 'channel_whatsapp', 'channel_telegram', 'channel_sms', 'channel_email' ) as $ch ) {
					$saved[ $ch ] = 1;
				}
				$defaults = self::defaults();
				foreach ( array_keys( $saved ) as $key ) {
					if ( ! array_key_exists( $key, $defaults ) ) {
						unset( $saved[ $key ] );
					}
				}
			}
			update_option( self::OPTION, $saved );
		}
		update_option( 'mcamp_settings_rev', self::REV, false );
	}

	/**
	 * Get the full settings array, merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Optional fallback if key missing.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $fallback;
	}

	/**
	 * Persist a (sanitised) settings array, merging over what already exists.
	 *
	 * @param array $new Raw incoming values.
	 * @return array The stored settings.
	 */
	public static function update( array $new ) {
		$current = self::all();
		$merged  = array_merge( $current, self::sanitize( $new ) );
		update_option( self::OPTION, $merged );
		return $merged;
	}

	/**
	 * Seed defaults on activation (without clobbering existing config).
	 */
	public static function seed_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
			// A fresh install already carries this build's defaults.
			update_option( 'mcamp_settings_rev', self::REV, false );
		}
	}

	/**
	 * Is a sending method switched on?
	 *
	 * @param string $channel whatsapp|telegram|sms|email.
	 * @return bool
	 */
	public static function method_on( $channel ) {
		return (bool) self::get( 'channel_' . sanitize_key( $channel ), 0 );
	}

	/**
	 * The sending methods that are switched on, in display order.
	 *
	 * Filtered through `mcamp_enabled_channels`, which Connect uses to drop a
	 * method the account cannot actually send on.
	 *
	 * @return string[]
	 */
	public static function enabled_channels() {
		$channels = array();
		foreach ( array( 'whatsapp', 'telegram', 'sms', 'email' ) as $ch ) {
			if ( self::method_on( $ch ) ) {
				$channels[] = $ch;
			}
		}
		$channels = (array) apply_filters( 'mcamp_enabled_channels', $channels );
		if ( empty( $channels ) ) {
			$channels[] = 'email'; // never leave the site with nothing.
		}
		return array_values( $channels );
	}

	/**
	 * Sanitise an incoming settings array. Only known keys are kept.
	 *
	 * @param array $in Raw values.
	 * @return array
	 */
	public static function sanitize( array $in ) {
		$out = array();

		// Enums.
		if ( isset( $in['theme'] ) ) {
			$out['theme'] = in_array( $in['theme'], array( 'green', 'cyan', 'light' ), true ) ? $in['theme'] : 'light';
		}
		if ( isset( $in['lang'] ) ) {
			$out['lang'] = in_array( $in['lang'], array( 'ar', 'en' ), true ) ? $in['lang'] : 'ar';
		}
		if ( isset( $in['ui_font'] ) ) {
			$font           = sanitize_key( $in['ui_font'] );
			$out['ui_font'] = array_key_exists( $font, self::font_registry() ) ? $font : 'tajawal';
		}
		if ( isset( $in['email_provider'] ) ) {
			$out['email_provider'] = in_array( $in['email_provider'], array( 'wordpress', 'mersal' ), true ) ? $in['email_provider'] : 'wordpress';
		}
		if ( isset( $in['smtp_enc'] ) ) {
			$out['smtp_enc'] = in_array( $in['smtp_enc'], array( 'tls', 'ssl', 'none' ), true ) ? $in['smtp_enc'] : 'tls';
		}

		// Booleans.
		foreach ( array(
			'dark',
			'channel_whatsapp', 'channel_telegram', 'channel_sms', 'channel_email',
			'default_verified_only', 'default_only_with_phone',
		) as $bool_key ) {
			if ( array_key_exists( $bool_key, $in ) ) {
				$out[ $bool_key ] = empty( $in[ $bool_key ] ) ? 0 : 1;
			}
		}

		// Plain text / keys.
		foreach ( array( 'email_from_name', 'email_gateway', 'wa_gateway', 'sms_gateway', 'tg_gateway', 'smtp_host', 'smtp_user', 'default_country', 'default_window_start', 'default_window_end' ) as $tk ) {
			if ( isset( $in[ $tk ] ) ) {
				$out[ $tk ] = sanitize_text_field( $in[ $tk ] );
			}
		}
		// SMTP password — preserve special characters that sanitize_text_field would strip.
		if ( isset( $in['smtp_pass'] ) ) {
			$out['smtp_pass'] = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_unslash( $in['smtp_pass'] ) );
		}
		if ( isset( $in['email_from'] ) ) {
			$out['email_from'] = $in['email_from'] ? sanitize_email( $in['email_from'] ) : '';
		}
		if ( isset( $in['smtp_port'] ) ) {
			$out['smtp_port'] = max( 1, min( 65535, (int) $in['smtp_port'] ) );
		}

		// Campaign defaults set by the setup wizard.
		foreach ( array( 'default_min_interval', 'default_max_interval', 'default_daily_limit' ) as $ik ) {
			if ( isset( $in[ $ik ] ) ) {
				$out[ $ik ] = max( 0, (int) $in[ $ik ] );
			}
		}
		foreach ( array( 'default_window_start', 'default_window_end' ) as $tk ) {
			if ( isset( $in[ $tk ] ) ) {
				$v          = trim( (string) $in[ $tk ] );
				$out[ $tk ] = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : '';
			}
		}
		if ( isset( $in['campaign_blocklist'] ) ) {
			$out['campaign_blocklist'] = sanitize_textarea_field( $in['campaign_blocklist'] );
		}

		return $out;
	}

	/**
	 * The WhatsApp message style used when sending (always the plain body on
	 * this plugin — the interactive styles belong to Mersal OTP's sign-in).
	 *
	 * @return string
	 */
	public static function wa_style() {
		return 'standard';
	}

	/**
	 * Available admin/form UI fonts (key => label). Self-contained so the
	 * settings store has no dependency on a frontend class.
	 *
	 * @return array<string,string>
	 */
	public static function font_registry() {
		return array(
			'tajawal' => 'Tajawal',
			'cairo'   => 'Cairo',
			'system'  => 'System',
		);
	}

	/**
	 * Default "Interactive List" interface design per language.
	 *
	 * Mirrors the Wawp List Interface Design fields. Rendered as styled
	 * WhatsApp text (native list buttons are deprecated for non-business
	 * accounts), so placeholders like {{otp}} / {{site_name}} are supported.
	 *
	 * @param string $lang ar|en.
	 * @return array<string,string>
	 */
	public static function whatsapp_list_defaults( $lang = 'en' ) {
		$ar   = 'ar' === $lang;
		$site = '{{site_name}}';

		if ( $ar ) {
			return array(
				'title'       => 'تأكيد آمن',
				'desc'        => "رُصدت محاولة دخول على {$site}. هل تؤكّد أنها منك؟",
				'item1_title' => 'أنا — تابع الدخول',
				'item1_desc'  => 'أنا من يسجّل الدخول الآن',
				'item2_title' => 'ليس أنا',
				'item2_desc'  => 'تجاهل هذه الرسالة ولا تشاركها',
				'button'      => 'تأكيد الدخول',
				'footer'      => "حماية الدخول عبر {$site}",
			);
		}

		return array(
			'title'       => 'Secure Verification',
			'desc'        => "A login attempt on {$site} was detected. Is it you?",
			'item1_title' => "It's me — continue",
			'item1_desc'  => "I'm signing in right now",
			'item2_title' => "It wasn't me",
			'item2_desc'  => 'Ignore this message — do not share it',
			'button'      => 'Verify Now',
			'footer'      => "Secure authentication via {$site}",
		);
	}

	/**
	 * Resolved List Interface Design (saved values, falling back to localized
	 * defaults for any empty field).
	 *
	 * @return array<string,string> Keys: title, desc, item1_title, item1_desc,
	 *                              item2_title, item2_desc, button, footer.
	 */
	public static function whatsapp_list_config() {
		$lang     = 'en' === self::get( 'lang', 'ar' ) ? 'en' : 'ar';
		$defaults = self::whatsapp_list_defaults( $lang );
		$map      = array(
			'title'       => 'wa_list_title',
			'desc'        => 'wa_list_desc',
			'item1_title' => 'wa_list_item1_title',
			'item1_desc'  => 'wa_list_item1_desc',
			'item2_title' => 'wa_list_item2_title',
			'item2_desc'  => 'wa_list_item2_desc',
			'button'      => 'wa_list_button',
			'footer'      => 'wa_list_footer',
		);
		$out = array();
		foreach ( $map as $field => $key ) {
			$val          = (string) self::get( $key, '' );
			$out[ $field ] = '' !== trim( $val ) ? $val : $defaults[ $field ];
		}
		return $out;
	}
}
