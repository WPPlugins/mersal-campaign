<?php
/**
 * Phone and IP helpers.
 *
 * This class was copied from Mersal OTP and brought its whole sign-in guard
 * with it — rate limits, captcha, IP/country/disposable/VPN blocking. None of
 * it was ever called here (nothing in this plugin verifies a code), so it was
 * removed rather than left looking like protection. What remains is what the
 * plugin uses: normalising a phone number and reading the visitor's IP.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mersal_Campaign_Security {


	/**
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		// Forwarding headers are client-controllable, so they are not read by
		// default; a site genuinely behind a fixed proxy can supply the real
		// address with this filter.
		$ip = (string) apply_filters( 'mersal_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
	}

	/**
	 * ISO2 country → international dialing prefix (digits, no +).
	 *
	 * @param string $iso Two-letter ISO code.
	 * @return string
	 */
	public static function iso_to_dial( $iso ) {
		$iso = strtoupper( sanitize_key( $iso ) );
		if ( strlen( $iso ) !== 2 ) {
			return '';
		}
		foreach ( self::dialing_prefix_map() as $prefix => $code ) {
			if ( $code === $iso ) {
				return $prefix;
			}
		}
		// Common fallbacks not present in the (security-oriented) prefix map.
		$extra = array(
			'EG' => '20', 'SA' => '966', 'AE' => '971', 'KW' => '965', 'QA' => '974',
			'BH' => '973', 'OM' => '968', 'JO' => '962', 'LB' => '961', 'PS' => '970',
			'MA' => '212', 'DZ' => '213', 'TN' => '216', 'TR' => '90', 'US' => '1',
			'GB' => '44', 'DE' => '49', 'FR' => '33', 'IT' => '39', 'ES' => '34',
		);
		return isset( $extra[ $iso ] ) ? $extra[ $iso ] : '';
	}

	/**
	 * Normalise a phone to E.164 digits (no +), applying the default country
	 * for local numbers when configured.
	 *
	 * @param string $raw Raw phone input.
	 * @return string
	 */
	public static function normalize_phone( $raw ) {
		$raw    = trim( (string) $raw );
		$had_plus = ( '' !== $raw && '+' === $raw[0] );
		$digits = preg_replace( '/\D/', '', $raw );
		if ( '' === $digits ) {
			return '';
		}
		// 00-prefixed international form → drop the 00.
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			return $digits;
		}
		if ( $had_plus ) {
			return $digits;
		}
		$default = strtoupper( (string) Mersal_Campaign_Settings::get( 'default_country', '' ) );
		$dial    = $default ? self::iso_to_dial( $default ) : '';
		if ( $dial ) {
			// Local trunk form (leading 0) → swap for the country dial code.
			if ( 0 === strpos( $digits, '0' ) ) {
				return $dial . ltrim( $digits, '0' );
			}
			// Already starts with the dial code → keep as-is.
			if ( 0 === strpos( $digits, $dial ) ) {
				return $digits;
			}
			// A bare national number (no country code detected) → prepend dial code.
			if ( '' === self::phone_country_iso( $digits ) ) {
				return $dial . $digits;
			}
		}
		return $digits;
	}

	/**
	 * @param string $phone Digits only.
	 * @return string ISO code or empty.
	 */
	public static function phone_country_iso( $phone ) {
		$phone = preg_replace( '/\D/', '', (string) $phone );
		if ( '' === $phone ) {
			return '';
		}
		$map = self::dialing_prefix_map();
		$keys = array_keys( $map );
		usort(
			$keys,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $keys as $prefix ) {
			if ( 0 === strpos( $phone, $prefix ) ) {
				return $map[ $prefix ];
			}
		}
		return '';
	}

	/**
	 * @return array<string, string> Prefix => ISO.
	 */
	private static function dialing_prefix_map() {
		return array(
			'20'   => 'EG',
			'966'  => 'SA',
			'971'  => 'AE',
			'964'  => 'IQ',
			'963'  => 'SY',
			'98'   => 'IR',
			'7'    => 'RU',
			'86'   => 'CN',
			'850'  => 'KP',
			'53'   => 'CU',
			'375'  => 'BY',
			'58'   => 'VE',
			'93'   => 'AF',
			'218'  => 'LY',
			'249'  => 'SD',
			'967'  => 'YE',
			'1'    => 'US',
			'44'   => 'GB',
			'91'   => 'IN',
			'92'   => 'PK',
		);
	}
}
