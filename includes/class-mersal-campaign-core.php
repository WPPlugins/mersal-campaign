<?php
/**
 * Mersal Campaign — engine.
 *
 * Bulk marketing campaigns over WhatsApp / SMS / Email. Stores campaigns and a
 * per-recipient send queue in two custom tables, builds the audience from WP
 * roles / users / WooCommerce segments / external numbers, and drains the queue
 * on a throttled WP-cron tick — delivering each message through the connected
 * Mersal account (the same gateway the Connect class wires up).
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mersal_Campaign_Core {

	const STATS_OPTION = 'mcamp_stats';
	const LOG_OPTION   = 'mcamp_log';

	/**
	 * @var Mersal_Campaign_Connect|null Sending gateway / account.
	 */
	private $connect = null;

	/**
	 * @param Mersal_Campaign_Connect|null $connect Connect service.
	 */
	public function __construct( $connect = null ) {
		$this->connect = $connect;
	}

	/**
	 * Wire hooks.
	 */
	public function init() {
		add_action( 'mcamp_cron_send', array( $this, 'cron_send' ) );

		// Safety net: ensure the recurring queue processor is scheduled even if the
		// plugin was updated without re-activation.
		add_action( 'init', array( $this, 'maybe_schedule_cron' ) );

		// AJAX endpoints (admin only).
		add_action( 'wp_ajax_mcamp_save_campaign', array( $this, 'ajax_save_campaign' ) );
		add_action( 'wp_ajax_mcamp_delete_campaign', array( $this, 'ajax_delete_campaign' ) );
		add_action( 'wp_ajax_mcamp_toggle_campaign', array( $this, 'ajax_toggle_campaign' ) );
		add_action( 'wp_ajax_mcamp_rerun_campaign', array( $this, 'ajax_rerun_campaign' ) );
		add_action( 'wp_ajax_mcamp_calc_recipients', array( $this, 'ajax_calc_recipients' ) );
		add_action( 'wp_ajax_mcamp_duplicate_campaign', array( $this, 'ajax_duplicate_campaign' ) );
		add_action( 'wp_ajax_mcamp_test_campaign', array( $this, 'ajax_test_campaign' ) );
		add_action( 'wp_ajax_mcamp_preview', array( $this, 'ajax_preview' ) );
		add_action( 'wp_ajax_mcamp_approve_campaign', array( $this, 'ajax_approve_campaign' ) );

		// Make sure tables exist (covers updates where activation didn't run).
		if ( is_admin() ) {
			$this->maybe_install_tables();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Tables                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Campaigns table name.
	 *
	 * @return string
	 */
	public static function camp_table() {
		global $wpdb;
		return $wpdb->prefix . 'mcamp_campaigns';
	}

	/**
	 * Queue table name.
	 *
	 * @return string
	 */
	public static function queue_table() {
		global $wpdb;
		return $wpdb->prefix . 'mcamp_queue';
	}

	/**
	 * Create / upgrade the plugin tables.
	 */
	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$camp    = self::camp_table();
		$queue   = self::queue_table();

		$sql1 = "CREATE TABLE {$camp} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL DEFAULT '',
			channel VARCHAR(20) NOT NULL DEFAULT 'whatsapp',
			message LONGTEXT NULL,
			message_b LONGTEXT NULL,
			variants LONGTEXT NULL,
			variant_mode VARCHAR(10) NOT NULL DEFAULT 'rotate',
			email_subject VARCHAR(255) NOT NULL DEFAULT '',
			email_subject_b VARCHAR(255) NOT NULL DEFAULT '',
			ab_split INT NOT NULL DEFAULT 0,
			media_url VARCHAR(500) NOT NULL DEFAULT '',
			share_type VARCHAR(20) NOT NULL DEFAULT 'none',
			share_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			share_append TINYINT(1) NOT NULL DEFAULT 1,
			share_image TINYINT(1) NOT NULL DEFAULT 1,
			instances TEXT NULL,
			target_roles TEXT NULL,
			target_users LONGTEXT NULL,
			external_recipients LONGTEXT NULL,
			billing_countries TEXT NULL,
			only_with_phone TINYINT(1) NOT NULL DEFAULT 0,
			woo_min_spent DECIMAL(12,2) NOT NULL DEFAULT 0,
			woo_min_orders INT NOT NULL DEFAULT 0,
			start_at DATETIME NULL,
			repeat_type VARCHAR(20) NOT NULL DEFAULT 'no_repeat',
			repeat_days INT NOT NULL DEFAULT 1,
			min_interval INT NOT NULL DEFAULT 5,
			max_interval INT NOT NULL DEFAULT 12,
			daily_limit INT NOT NULL DEFAULT 0,
			send_window_start VARCHAR(5) NOT NULL DEFAULT '',
			send_window_end VARCHAR(5) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'draft',
			total_count INT NOT NULL DEFAULT 0,
			sent_count INT NOT NULL DEFAULT 0,
			failed_count INT NOT NULL DEFAULT 0,
			next_run DATETIME NULL,
			created_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY status (status),
			KEY next_run (next_run)
		) {$charset};";

		$sql2 = "CREATE TABLE {$queue} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			campaign_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			recipient VARCHAR(191) NOT NULL DEFAULT '',
			variant VARCHAR(1) NOT NULL DEFAULT 'a',
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			retry_count INT NOT NULL DEFAULT 0,
			sent_at DATETIME NULL,
			last_error VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY (id),
			KEY campaign_id (campaign_id),
			KEY status (status)
		) {$charset};";

		dbDelta( $sql1 );
		dbDelta( $sql2 );
		update_option( 'mcamp_db_version', '1.5.0' );
	}

	/**
	 * Ensure the recurring queue processor event is scheduled.
	 */
	public function maybe_schedule_cron() {
		if ( ! wp_next_scheduled( 'mcamp_cron_send' ) ) {
			wp_schedule_event( time() + 60, 'mcamp_minute', 'mcamp_cron_send' );
		}
	}

	/**
	 * Lazily create tables if missing (e.g. plugin updated without re-activation).
	 */
	public function maybe_install_tables() {
		if ( '1.5.0' === get_option( 'mcamp_db_version' ) ) {
			return;
		}
		self::install_tables();
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * AJAX: create / update a campaign.
	 */
	public function ajax_save_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$res = $this->save_campaign( wp_unslash( $_POST ) );
		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( array( 'message' => $res['message'] ?? __( 'Could not save the campaign.', 'mersal-campaign' ) ) );
	}

	/**
	 * AJAX: delete a campaign + its queue.
	 */
	public function ajax_delete_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id ) {
			$this->delete_campaign( $id );
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: pause / resume a campaign.
	 */
	public function ajax_toggle_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$pause = isset( $_POST['pause'] ) ? absint( $_POST['pause'] ) : 0;
		if ( $id ) {
			$this->toggle_campaign( $id, $pause );
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: re-run a finished campaign.
	 */
	public function ajax_rerun_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id ) {
			$this->rerun_campaign( $id );
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: approve a high-volume ("risky") campaign so it starts sending.
	 */
	public function ajax_approve_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id ) {
			$this->approve_campaign( $id );
		}
		wp_send_json_success();
	}

	/**
	 * Flip a risky campaign to active and start sending.
	 *
	 * @param int $id Campaign ID.
	 */
	public function approve_campaign( $id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
			self::camp_table(),
			array( 'status' => 'active', 'next_run' => current_time( 'mysql' ) ),
			array( 'id' => $id, 'status' => 'risky' )
		);
		$this->cron_send( $id, true );
	}

	/**
	 * AJAX: estimate the recipient count for the chosen filters.
	 */
	public function ajax_calc_recipients() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$data       = $this->read_campaign_input( wp_unslash( $_POST ) );
		$recipients = $this->build_recipients( $data );
		wp_send_json_success( array( 'count' => count( $recipients ) ) );
	}

	/**
	 * AJAX: live message preview with placeholders resolved for the current user.
	 */
	public function ajax_preview() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$msg = isset( $_POST['message'] ) ? wp_kses_post( wp_unslash( $_POST['message'] ) ) : '';
		wp_send_json_success( array( 'preview' => $this->parse_placeholders( $msg, get_current_user_id() ) ) );
	}

	/**
	 * AJAX: duplicate a campaign as a draft.
	 */
	public function ajax_duplicate_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id ) {
			$this->duplicate_campaign( $id );
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: send one test message to the current admin via the campaign's channel.
	 */
	public function ajax_test_campaign() {
		check_ajax_referer( 'mcamp_campaign', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mersal-campaign' ) ), 403 );
		}
		$data    = $this->read_campaign_input( wp_unslash( $_POST ) );
		$user    = wp_get_current_user();
		$channel = $data['channel'];
		if ( 'email' === $channel ) {
			$to = $user->user_email;
		} elseif ( 'telegram' === $channel ) {
			$to = $this->find_telegram( $user->ID );
			$to = $to ? $to : $this->find_phone( $user->ID );
		} else {
			$to = $this->find_phone( $user->ID );
		}
		if ( ! $to ) {
			wp_send_json_error( array( 'message' => __( 'Your account has no phone/email to receive the test.', 'mersal-campaign' ) ) );
		}
		$camp = (object) array(
			'channel'       => $channel,
			'message'       => $data['message'],
			'email_subject' => $data['email_subject'],
			'media_url'     => $data['media_url'],
		);
		$item = (object) array( 'user_id' => $user->ID, 'recipient' => $to );
		$ok   = $this->send_one( $camp, $item );
		if ( $ok ) {
			wp_send_json_success( array( 'message' => __( 'Test sent.', 'mersal-campaign' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Could not send the test. Check your Mersal connection & gateway.', 'mersal-campaign' ) ) );
	}

	/**
	 * Clone a campaign into a fresh draft (no queue).
	 *
	 * @param int $id Source campaign ID.
	 */
	public function duplicate_campaign( $id ) {
		global $wpdb;
		$src = $this->get_campaign( $id );
		if ( ! $src ) {
			return;
		}
		$row = (array) $src;
		unset( $row['id'] );
		$row['name']         = $src->name . ' (copy)';
		$row['status']       = 'draft';
		$row['total_count']  = 0;
		$row['sent_count']   = 0;
		$row['failed_count'] = 0;
		$row['next_run']     = null;
		$row['created_at']   = current_time( 'mysql' );
		$wpdb->insert( self::camp_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
	}

	/* ------------------------------------------------------------------ */
	/* Campaign persistence                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Normalise raw POST into a clean campaign data array.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	private function read_campaign_input( array $in ) {
		$channel = isset( $in['channel'] ) ? sanitize_key( $in['channel'] ) : 'whatsapp';
		if ( ! in_array( $channel, array( 'whatsapp', 'sms', 'email', 'telegram' ), true ) ) {
			$channel = 'whatsapp';
		}
		$repeat = isset( $in['repeat_type'] ) ? sanitize_key( $in['repeat_type'] ) : 'no_repeat';
		if ( ! in_array( $repeat, array( 'no_repeat', 'daily', 'weekly', 'monthly', 'custom' ), true ) ) {
			$repeat = 'no_repeat';
		}

		return array(
			'id'                  => isset( $in['id'] ) ? absint( $in['id'] ) : 0,
			'name'                => sanitize_text_field( $in['name'] ?? '' ),
			'channel'             => $channel,
			'message'             => isset( $in['message'] ) ? wp_kses_post( $in['message'] ) : '',
			'message_b'           => isset( $in['message_b'] ) ? wp_kses_post( $in['message_b'] ) : '',
			'variants'            => $this->clean_variants( $in['variants'] ?? array() ),
			'variant_mode'        => in_array( (string) ( $in['variant_mode'] ?? 'rotate' ), array( 'rotate', 'random', 'fixed' ), true ) ? (string) ( $in['variant_mode'] ?? 'rotate' ) : 'rotate',
			'variant_pick'        => max( 0, (int) ( $in['variant_pick'] ?? 0 ) ),
			'email_subject'       => sanitize_text_field( $in['email_subject'] ?? '' ),
			'email_subject_b'     => sanitize_text_field( $in['email_subject_b'] ?? '' ),
			'ab_split'            => isset( $in['ab_split'] ) ? max( 0, min( 100, (int) $in['ab_split'] ) ) : 0,
			'share_type'          => in_array( $in['share_type'] ?? 'none', array( 'none', 'wp_post', 'woo_product' ), true ) ? ( $in['share_type'] ?? 'none' ) : 'none',
			'share_id'            => isset( $in['share_id'] ) ? max( 0, (int) $in['share_id'] ) : 0,
			'share_append'        => empty( $in['share_append'] ) ? 0 : 1,
			'share_image'         => empty( $in['share_image'] ) ? 0 : 1,
			'instances'           => isset( $in['instances'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', (array) $in['instances'] ) ) ) : array(),
			'media_url'           => esc_url_raw( $in['media_url'] ?? '' ),
			'target_roles'        => isset( $in['target_roles'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $in['target_roles'] ) ) ) : array(),
			'target_users'        => isset( $in['target_users'] ) ? array_values( array_filter( array_map( 'absint', (array) $in['target_users'] ) ) ) : array(),
			'external_recipients' => sanitize_textarea_field( $in['external_recipients'] ?? '' ),
			'billing_countries'   => isset( $in['billing_countries'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', (array) $in['billing_countries'] ) ) ) : array(),
			'only_with_phone'     => empty( $in['only_with_phone'] ) ? 0 : 1,
			'woo_min_spent'       => isset( $in['woo_min_spent'] ) ? max( 0, (float) $in['woo_min_spent'] ) : 0,
			'woo_min_orders'      => isset( $in['woo_min_orders'] ) ? max( 0, (int) $in['woo_min_orders'] ) : 0,
			'purchased_products'  => isset( $in['purchased_products'] ) ? array_values( array_filter( array_map( 'absint', (array) $in['purchased_products'] ) ) ) : array(),
			'filter_order_status' => isset( $in['filter_order_status'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $in['filter_order_status'] ) ) ) : array(),
			'filter_language'     => sanitize_text_field( $in['filter_language'] ?? '' ),
			'verified_phone_only' => empty( $in['verified_phone_only'] ) ? 0 : 1,
			'start_at'            => sanitize_text_field( $in['start_at'] ?? '' ),
			'repeat_type'         => $repeat,
			'repeat_days'         => isset( $in['repeat_days'] ) ? max( 1, (int) $in['repeat_days'] ) : 1,
			'min_interval'        => isset( $in['min_interval'] ) ? max( 1, (int) $in['min_interval'] ) : 5,
			'max_interval'        => isset( $in['max_interval'] ) ? max( 1, (int) $in['max_interval'] ) : 12,
			'daily_limit'         => isset( $in['daily_limit'] ) ? max( 0, (int) $in['daily_limit'] ) : 0,
			'send_window_start'   => $this->clean_time( $in['send_window_start'] ?? '' ),
			'send_window_end'     => $this->clean_time( $in['send_window_end'] ?? '' ),
			'save_draft'          => ! empty( $in['save_draft'] ),
		);
	}

	/**
	 * Clean the extra wordings posted with a campaign.
	 *
	 * @param mixed $in Raw variants.
	 * @return array<int,string>
	 */
	private function clean_variants( $in ) {
		$out = array();
		// The shared list editor posts a marker alongside the rows so that
		// deleting every wording still reaches us as "an empty list" rather than
		// as "field absent". It is not a wording.
		if ( is_array( $in ) ) {
			unset( $in['__present'] );
		}
		foreach ( (array) $in as $v ) {
			if ( ! is_scalar( $v ) ) {
				continue;
			}
			$v = wp_kses_post( (string) $v );
			if ( '' === trim( wp_strip_all_tags( $v ) ) ) {
				continue;
			}
			$out[] = $v;
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 20 );
	}

	/**
	 * Every wording a campaign can send, main body first.
	 *
	 * @param object $camp Campaign row.
	 * @return array{list:array<int,string>,pick:int}
	 */
	public function campaign_variants( $camp ) {
		$raw = isset( $camp->variants ) && '' !== (string) $camp->variants ? json_decode( (string) $camp->variants, true ) : null;
		$list = ( is_array( $raw ) && ! empty( $raw['list'] ) && is_array( $raw['list'] ) )
			? array_values( array_filter( $raw['list'] ) )
			: array();
		if ( empty( $list ) ) {
			$list = array( (string) ( $camp->message ?? '' ) );
		}
		return array(
			'list' => $list,
			'pick' => is_array( $raw ) ? max( 0, (int) ( $raw['pick'] ?? 0 ) ) : 0,
		);
	}

	/**
	 * Choose the wording for one recipient.
	 *
	 * A campaign is a burst to many numbers at once, which is exactly the shape
	 * WhatsApp bans for. Spreading several wordings across the queue makes the
	 * burst look like ordinary conversation instead of one broadcast.
	 *
	 * The queue-row id drives the rotation, so it is stable: a retry of the same
	 * recipient re-sends the same wording rather than a new one.
	 *
	 * @param object $camp Campaign row.
	 * @param object $item Queue row.
	 * @return string
	 */
	private function pick_campaign_variant( $camp, $item ) {
		$v     = $this->campaign_variants( $camp );
		$list  = $v['list'];
		$count = count( $list );
		if ( $count < 2 ) {
			return (string) $list[0];
		}

		$mode = (string) ( $camp->variant_mode ?? 'rotate' );
		if ( 'fixed' === $mode ) {
			return (string) ( $list[ $v['pick'] ] ?? $list[0] );
		}
		if ( 'random' === $mode ) {
			return (string) $list[ wp_rand( 0, $count - 1 ) ];
		}
		return (string) $list[ ( (int) $item->id ) % $count ];
	}

	/**
	 * Validate an HH:MM time string (empty allowed).
	 *
	 * @param string $v Raw value.
	 * @return string
	 */
	private function clean_time( $v ) {
		$v = trim( (string) $v );
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : '';
	}

	/**
	 * Save (insert or update) a campaign and (re)build its send queue.
	 *
	 * @param array $in Raw POST data.
	 * @return array { ok:bool, id?:int, count?:int, message?:string }
	 */
	public function save_campaign( array $in ) {
		global $wpdb;
		$data = $this->read_campaign_input( $in );

		if ( '' === $data['name'] ) {
			$data['name'] = __( 'Untitled campaign', 'mersal-campaign' );
		}
		if ( '' === trim( wp_strip_all_tags( $data['message'] ) ) ) {
			return array( 'ok' => false, 'message' => __( 'The message body is required.', 'mersal-campaign' ) );
		}

		// Sending methods owns which methods this site uses. A draft may be kept
		// on a method that is off (switching it back on revives the draft), but
		// a campaign cannot be launched on one.
		if ( empty( $data['save_draft'] ) && ! in_array( $data['channel'], Mersal_Campaign_Settings::enabled_channels(), true ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'That sending method is switched off. Turn it on under Sending methods, or pick another method.', 'mersal-campaign' ),
			);
		}

		$recipients = $this->build_recipients( $data );
		$total      = count( $recipients );

		$status = 'draft';
		if ( ! $data['save_draft'] && $total > 0 ) {
			// High-volume guard: a large blast with no daily limit is flagged "risky"
			// and waits for explicit approval before sending.
			$threshold = (int) apply_filters( 'mcamp_risky_threshold', 500 );
			$is_risky  = ( $total > $threshold && (int) $data['daily_limit'] <= 0 );
			$status    = $is_risky ? 'risky' : 'active';
		}

		$start = current_time( 'mysql' );
		if ( '' !== $data['start_at'] ) {
			$ts = strtotime( $data['start_at'] );
			if ( $ts ) {
				$start = gmdate( 'Y-m-d H:i:s', $ts );
			}
		}

		$row = array(
			'name'                => $data['name'],
			'channel'             => $data['channel'],
			'message'             => $data['message'],
			'message_b'           => $data['message_b'],
			// The main body is always wording 1, so the two can never drift apart.
			'variants'            => wp_json_encode(
				array(
					'list' => array_merge( array( $data['message'] ), $data['variants'] ),
					'pick' => $data['variant_pick'],
				)
			),
			'variant_mode'        => $data['variant_mode'],
			'email_subject'       => $data['email_subject'],
			'email_subject_b'     => $data['email_subject_b'],
			'ab_split'            => ( '' !== trim( wp_strip_all_tags( $data['message_b'] ) ) ) ? $data['ab_split'] : 0,
			'share_type'          => $data['share_type'],
			'share_id'            => $data['share_id'],
			'share_append'        => $data['share_append'],
			'share_image'         => $data['share_image'],
			'instances'           => wp_json_encode( $data['instances'] ),
			'media_url'           => $data['media_url'],
			'target_roles'        => wp_json_encode( $data['target_roles'] ),
			'target_users'        => wp_json_encode( $data['target_users'] ),
			'external_recipients' => $data['external_recipients'],
			'billing_countries'   => wp_json_encode( $data['billing_countries'] ),
			'only_with_phone'     => $data['only_with_phone'],
			'woo_min_spent'       => $data['woo_min_spent'],
			'woo_min_orders'      => $data['woo_min_orders'],
			'start_at'            => $start,
			'repeat_type'         => $data['repeat_type'],
			'repeat_days'         => $data['repeat_days'],
			'min_interval'        => $data['min_interval'],
			'max_interval'        => max( $data['min_interval'], $data['max_interval'] ),
			'daily_limit'         => $data['daily_limit'],
			'send_window_start'   => $data['send_window_start'],
			'send_window_end'     => $data['send_window_end'],
			'status'              => $status,
			'total_count'         => $total,
			'next_run'            => ( 'active' === $status ) ? $start : null,
		);

		if ( $data['id'] > 0 ) {
			$row['sent_count']   = 0;
			$row['failed_count'] = 0;
			$wpdb->update( self::camp_table(), $row, array( 'id' => $data['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
			$cid = $data['id'];
			$wpdb->delete( self::queue_table(), array( 'campaign_id' => $cid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		} else {
			$row['created_at'] = current_time( 'mysql' );
			$wpdb->insert( self::camp_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
			$cid = (int) $wpdb->insert_id;
		}

		if ( ! $cid ) {
			return array( 'ok' => false, 'message' => __( 'Database error while saving.', 'mersal-campaign' ) );
		}

		// Build the queue for active or risky-pending campaigns.
		if ( 'active' === $status || 'risky' === $status ) {
			$split = (int) $row['ab_split']; // % of recipients that get variant B.
			foreach ( $recipients as $r ) {
				$variant = ( $split > 0 && wp_rand( 1, 100 ) <= $split ) ? 'b' : 'a';
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
					self::queue_table(),
					array(
						'campaign_id' => $cid,
						'user_id'     => (int) ( $r['user_id'] ?? 0 ),
						'recipient'   => $r['recipient'],
						'variant'     => $variant,
						'status'      => 'pending',
					)
				);
			}
			// Only auto-send active campaigns; risky ones wait for approval.
			if ( 'active' === $status ) {
				$this->cron_send( $cid, true );
			}
		}

		return array( 'ok' => true, 'id' => $cid, 'count' => $total, 'status' => $status );
	}

	/**
	 * Delete a campaign and its queue rows.
	 *
	 * @param int $id Campaign ID.
	 */
	public function delete_campaign( $id ) {
		global $wpdb;
		$wpdb->delete( self::camp_table(), array( 'id' => $id ) );  // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$wpdb->delete( self::queue_table(), array( 'campaign_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
	}

	/**
	 * Pause (1) or resume (0) a campaign.
	 *
	 * @param int $id    Campaign ID.
	 * @param int $pause 1 to pause, 0 to resume.
	 */
	public function toggle_campaign( $id, $pause ) {
		global $wpdb;
		if ( $pause ) {
			$wpdb->update( self::camp_table(), array( 'status' => 'paused' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		} else {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
				self::camp_table(),
				array( 'status' => 'active', 'next_run' => current_time( 'mysql' ) ),
				array( 'id' => $id )
			);
			$this->cron_send( $id, true );
		}
	}

	/**
	 * Reset a campaign's queue so it sends again.
	 *
	 * @param int $id Campaign ID.
	 */
	public function rerun_campaign( $id ) {
		global $wpdb;
		$queue = self::queue_table();
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status='pending', retry_count=0, sent_at=NULL, last_error='' WHERE campaign_id=%d", $queue, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
			self::camp_table(),
			array( 'status' => 'active', 'sent_count' => 0, 'failed_count' => 0, 'next_run' => current_time( 'mysql' ) ),
			array( 'id' => $id )
		);
		$this->cron_send( $id, true );
	}

	/* ------------------------------------------------------------------ */
	/* Audience building                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * A user's Telegram chat ID or @username, when the shop keeps one.
	 *
	 * WordPress and WooCommerce collect no such field, so this is only ever
	 * filled by the shop — a profile field, an import, another plugin. Without
	 * it the phone number is used, which a personal-account gateway can reach.
	 *
	 * @param int $uid User ID.
	 * @return string
	 */
	private function find_telegram( $uid ) {
		$uid = (int) $uid;
		if ( $uid <= 0 ) {
			return '';
		}
		$keys = apply_filters( 'mcamp_telegram_meta_keys', array( 'mcamp_telegram', 'mnotif_telegram', 'mersal_telegram_chat_id', 'telegram_chat_id', 'telegram_username', 'telegram' ) );
		foreach ( $keys as $k ) {
			$v = trim( (string) get_user_meta( $uid, $k, true ) );
			if ( '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	/**
	 * Resolve the final recipient list for a campaign data set.
	 *
	 * @param array $data Clean campaign data.
	 * @return array<int,array{user_id:int,recipient:string}>
	 */
	public function build_recipients( array $data ) {
		$is_email = ( 'email' === $data['channel'] );
		$uids     = $this->merge_roles_users( $data['target_roles'], $data['target_users'] );
		$uids     = $this->filter_billing_countries( $uids, $data['billing_countries'] );
		$uids     = $this->filter_woo_segments( $uids, (float) $data['woo_min_spent'], (int) $data['woo_min_orders'] );
		$uids     = $this->filter_purchased_products( $uids, $data['purchased_products'] );
		$uids     = $this->filter_order_status( $uids, $data['filter_order_status'] );
		$uids     = $this->filter_user_language( $uids, $data['filter_language'] );
		$verified_only = ! empty( $data['verified_phone_only'] )
			|| ( ! isset( $data['verified_phone_only'] ) && Mersal_Campaign_Settings::get( 'default_verified_only', 0 ) );
		if ( $verified_only ) {
			$uids = $this->filter_verified_phone( $uids );
		}

		$out  = array();
		$seen = array();
		// Anyone who asked to stop hearing from the shop is dropped before the
		// queue is built, so a blocked number can never be reached even by a
		// campaign that was drafted before they opted out.
		$blocked = $this->blocklist();

		foreach ( $uids as $uid ) {
			if ( $is_email ) {
				$user = get_userdata( $uid );
				$to   = ( $user && is_email( $user->user_email ) ) ? $user->user_email : '';
			} elseif ( 'telegram' === $data['channel'] ) {
				// A saved chat ID is the only address a *bot* gateway can use;
				// the phone is the fallback, and it works because a personal
				// account gateway messages numbers directly.
				$to = $this->find_telegram( $uid );
				if ( '' === $to ) {
					$to = $this->find_phone( $uid );
				}
				if ( $data['only_with_phone'] && '' === $to ) {
					continue;
				}
			} else {
				$to = $this->find_phone( $uid );
				if ( $data['only_with_phone'] && '' === $to ) {
					continue;
				}
			}
			if ( '' === $to || isset( $seen[ $to ] ) || $this->is_blocked( $to, $blocked ) ) {
				continue;
			}
			$seen[ $to ] = 1;
			$out[]       = array( 'user_id' => (int) $uid, 'recipient' => $to );
		}

		// External recipients (one per line).
		if ( '' !== trim( $data['external_recipients'] ) ) {
			foreach ( preg_split( '/[\r\n,]+/', $data['external_recipients'] ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				if ( $is_email ) {
					$to = is_email( $line ) ? sanitize_email( $line ) : '';
				} elseif ( 'telegram' === $data['channel'] && ! preg_match( '/^\+?\d[\d\s\-()]*$/', $line ) ) {
					// @username or a chat ID pasted into the list: normalising it
					// as a phone number would empty it.
					$to = sanitize_text_field( $line );
				} else {
					$to = Mersal_Campaign_Security::normalize_phone( $line );
				}
				if ( '' === $to || isset( $seen[ $to ] ) || $this->is_blocked( $to, $blocked ) ) {
					continue;
				}
				$seen[ $to ] = 1;
				$out[]       = array( 'user_id' => 0, 'recipient' => $to );
			}
		}

		return $out;
	}

	/**
	 * Numbers and addresses the shop must never message, normalised for matching.
	 *
	 * @return array<string,bool>
	 */
	private function blocklist() {
		$raw = (string) Mersal_Campaign_Settings::get( 'campaign_blocklist', '' );
		$out = array();
		foreach ( preg_split( '/[\r\n,]+/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$out[ strtolower( $line ) ] = true;
			// Phone numbers are written a dozen ways; match on the digits too.
			$digits = preg_replace( '/\D+/', '', $line );
			if ( '' !== $digits ) {
				$out[ $digits ] = true;
			}
		}
		return $out;
	}

	/**
	 * Is this recipient on the blocklist?
	 *
	 * @param string $to      Phone or e-mail.
	 * @param array  $blocked Prepared blocklist.
	 * @return bool
	 */
	private function is_blocked( $to, array $blocked ) {
		if ( empty( $blocked ) ) {
			return false;
		}
		if ( isset( $blocked[ strtolower( $to ) ] ) ) {
			return true;
		}
		$digits = preg_replace( '/\D+/', '', (string) $to );
		return '' !== $digits && isset( $blocked[ $digits ] );
	}

	/**
	 * Merge role members + explicit user IDs into a unique ID list.
	 *
	 * @param array $roles Role keys.
	 * @param array $users User IDs.
	 * @return array<int>
	 */
	private function merge_roles_users( $roles, $users ) {
		$uids = is_array( $users ) ? array_map( 'intval', $users ) : array();
		if ( ! empty( $roles ) ) {
			foreach ( $roles as $role ) {
				$in_role = get_users( array( 'role' => $role, 'fields' => 'ID' ) );
				if ( is_array( $in_role ) ) {
					$uids = array_merge( $uids, array_map( 'intval', $in_role ) );
				}
			}
		}
		return array_values( array_unique( $uids ) );
	}

	/**
	 * Keep users whose billing country is in the allow list.
	 *
	 * @param array $uids      User IDs.
	 * @param array $countries ISO2 codes.
	 * @return array<int>
	 */
	private function filter_billing_countries( $uids, $countries ) {
		if ( empty( $countries ) ) {
			return $uids;
		}
		return array_values(
			array_filter(
				$uids,
				function ( $uid ) use ( $countries ) {
					return in_array( get_user_meta( $uid, 'billing_country', true ), $countries, true );
				}
			)
		);
	}

	/**
	 * Filter users by WooCommerce lifetime spend / order count.
	 *
	 * @param array $uids   User IDs.
	 * @param float $spent  Minimum total spent.
	 * @param int   $orders Minimum order count.
	 * @return array<int>
	 */
	private function filter_woo_segments( $uids, $spent, $orders ) {
		if ( empty( $uids ) || ( $spent <= 0 && $orders <= 0 ) || ! class_exists( 'WooCommerce' ) ) {
			return $uids;
		}
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_customer_lookup';
		$stats  = $wpdb->prefix . 'wc_order_stats';
		$pass   = array();
		foreach ( array_chunk( array_map( 'absint', $uids ), 1000 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- WooCommerce analytics tables have no API for lifetime totals; $in holds only %d placeholders, one per user id.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT cl.user_id, COALESCE(SUM(os.total_sales),0) total_spent, COUNT(os.order_id) order_count
					 FROM %i cl
					 LEFT JOIN %i os ON os.customer_id = cl.customer_id
					 AND os.status NOT IN ('wc-cancelled','wc-refunded','wc-failed')
					 WHERE cl.user_id IN ($in)
					 GROUP BY cl.user_id",
					array_merge( array( $lookup, $stats ), $chunk )
				),
				ARRAY_A
			);
			// phpcs:enable
			if ( $rows ) {
				foreach ( $rows as $r ) {
					$ok_spent  = ( $spent <= 0 || (float) $r['total_spent'] >= $spent );
					$ok_orders = ( $orders <= 0 || (int) $r['order_count'] >= $orders );
					if ( $ok_spent && $ok_orders ) {
						$pass[] = (int) $r['user_id'];
					}
				}
			}
		}
		return array_values( array_intersect( array_map( 'intval', $uids ), $pass ) );
	}

	/**
	 * Filter users who have purchased specific products.
	 *
	 * @param array $uids      User IDs.
	 * @param array $product_ids Product IDs to filter by.
	 * @return array<int>
	 */
	private function filter_purchased_products( $uids, $product_ids ) {
		if ( empty( $uids ) || empty( $product_ids ) || ! class_exists( 'WooCommerce' ) ) {
			return $uids;
		}
		$wanted = array_flip( array_map( 'absint', $product_ids ) );
		$pass   = array();
		foreach ( array_chunk( array_map( 'absint', $uids ), 200 ) as $chunk ) {
			$orders = wc_get_orders(
				array(
					'customer' => $chunk,
					'limit'    => -1,
				)
			);
			foreach ( $orders as $order ) {
				if ( ! is_a( $order, 'WC_Order' ) ) {
					continue;
				}
				foreach ( $order->get_items() as $item ) {
					if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
						continue;
					}
					if ( isset( $wanted[ (int) $item->get_product_id() ] ) || isset( $wanted[ (int) $item->get_variation_id() ] ) ) {
						$pass[] = (int) $order->get_customer_id();
						break;
					}
				}
			}
		}
		return array_values( array_unique( array_intersect( array_map( 'intval', $uids ), $pass ) ) );
	}

	/**
	 * Filter users who have orders with specific statuses.
	 *
	 * @param array $uids    User IDs.
	 * @param array $statuses Order status slugs (without wc- prefix).
	 * @return array<int>
	 */
	private function filter_order_status( $uids, $statuses ) {
		if ( empty( $uids ) || empty( $statuses ) || ! class_exists( 'WooCommerce' ) ) {
			return $uids;
		}
		$statuses = array_values( array_filter( array_map( 'sanitize_key', (array) $statuses ) ) );
		if ( empty( $statuses ) ) {
			return $uids;
		}
		$pass = array();
		foreach ( array_chunk( array_map( 'absint', $uids ), 200 ) as $chunk ) {
			$orders = wc_get_orders(
				array(
					'customer' => $chunk,
					'status'   => $statuses,
					'limit'    => -1,
				)
			);
			foreach ( $orders as $order ) {
				if ( is_a( $order, 'WC_Order' ) ) {
					$pass[] = (int) $order->get_customer_id();
				}
			}
		}
		return array_values( array_unique( array_intersect( array_map( 'intval', $uids ), $pass ) ) );
	}

	/**
	 * Filter users by their WordPress profile language.
	 *
	 * @param array  $uids    User IDs.
	 * @param string $lang    Two-letter locale code (e.g. 'ar', 'en').
	 * @return array<int>
	 */
	private function filter_user_language( $uids, $lang ) {
		if ( empty( $uids ) || '' === $lang ) {
			return $uids;
		}
		return array_values(
			array_filter(
				$uids,
				function ( $uid ) use ( $lang ) {
					$locale = get_user_locale( $uid );
					return substr( $locale, 0, 2 ) === $lang;
				}
			)
		);
	}

	/**
	 * Filter users who have a verified phone number.
	 *
	 * @param array $uids User IDs.
	 * @return array<int>
	 */
	private function filter_verified_phone( $uids ) {
		if ( empty( $uids ) ) {
			return $uids;
		}
		return array_values(
			array_filter(
				$uids,
				function ( $uid ) {
					$verified = get_user_meta( $uid, 'motp_phone_verified', true );
					return ! empty( $verified );
				}
			)
		);
	}

	/**
	 * Best-effort phone lookup for a user (normalised to E.164 digits).
	 *
	 * @param int $uid User ID.
	 * @return string
	 */
	private function find_phone( $uid ) {
		$keys = apply_filters( 'mcamp_phone_meta_keys', array( 'mcamp_phone', 'motp_phone', 'mersal_user_phone', 'billing_phone', 'phone' ) );
		foreach ( $keys as $k ) {
			$v = get_user_meta( $uid, $k, true );
			if ( $v ) {
				return Mersal_Campaign_Security::normalize_phone( $v );
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Sending                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Drain pending queue items for active campaigns (throttled).
	 *
	 * @param int|null $only_cid Restrict to a single campaign.
	 * @param bool     $inline   When true (called from an admin request such as
	 *                           save / resume), send only one message with no
	 *                           sleeping so the HTTP response never hangs — the
	 *                           rest drain on the every-minute WP-cron tick.
	 */
	public function cron_send( $only_cid = null, $inline = false ) {
		global $wpdb;
		$camp_t  = self::camp_table();
		$queue_t = self::queue_table();
		$now     = current_time( 'mysql' );

		// Give the queue processor room when running on cron (not the web request).
		if ( ! $inline && function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- the cron sender waits between messages (the throttle the user sets).
		}

		if ( $only_cid ) {
			$camps = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d AND status='active'", $camp_t, $only_cid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		} else {
			$camps = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status='active' AND (next_run IS NULL OR next_run<=%s)", $camp_t, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		}
		if ( empty( $camps ) ) {
			return;
		}

		foreach ( $camps as $camp ) {
			// Respect the optional daily send window (quiet hours).
			if ( ! $this->in_send_window( $camp ) ) {
				continue;
			}

			$lock = 'mcamp_lock_' . $camp->id;
			if ( get_transient( $lock ) ) {
				continue;
			}
			set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

			// Per-tick batch: keep the PHP process short. Inline (admin request)
			// sends exactly one message and never sleeps. On cron, bound the total
			// time spent sleeping so the request can't time out.
			$min = max( 1, (int) $camp->min_interval );
			$max = max( $min, (int) $camp->max_interval );
			if ( $inline ) {
				$batch = 1;
			} elseif ( $min > 10 || $max > 20 ) {
				$batch = 1;
			} elseif ( $max > 5 ) {
				$batch = 3;
			} else {
				$batch = 8;
			}

			// Honour the daily cap.
			if ( $camp->daily_limit > 0 ) {
				$today = gmdate( 'Y-m-d 00:00:00' );
				$sent  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id=%d AND status='sent' AND sent_at>=%s", $queue_t, $camp->id, $today ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
				if ( $sent >= (int) $camp->daily_limit ) {
					delete_transient( $lock );
					continue;
				}
				$batch = min( $batch, (int) $camp->daily_limit - $sent );
			}

			$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE campaign_id=%d AND status='pending' AND retry_count<3 ORDER BY id ASC LIMIT %d", $queue_t, $camp->id, $batch ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.

			if ( empty( $items ) ) {
				$this->finish_or_repeat( $camp );
				delete_transient( $lock );
				continue;
			}

			foreach ( $items as $i => $item ) {
				if ( $i > 0 && ! $inline ) {
					$sleep = wp_rand( $min, $max );
					if ( $sleep > 0 ) {
						sleep( $sleep );
					}
				}
				// Bail if the campaign got paused mid-batch.
				$still = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM %i WHERE id=%d", $camp_t, $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
				if ( 'active' !== $still ) {
					break;
				}

				$ok = $this->send_one( $camp, $item );
				if ( $ok ) {
					$wpdb->update( $queue_t, array( 'status' => 'sent', 'sent_at' => current_time( 'mysql' ), 'retry_count' => $item->retry_count + 1 ), array( 'id' => $item->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
					$wpdb->query( $wpdb->prepare( "UPDATE %i SET sent_count=sent_count+1 WHERE id=%d", $camp_t, $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
					$this->bump_stats();
					$this->log( $camp->channel, $item->recipient, 'sent', $camp->name );
				} else {
					$wpdb->update( $queue_t, array( 'status' => 'error', 'retry_count' => $item->retry_count + 1, 'last_error' => 'send failed' ), array( 'id' => $item->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
					$wpdb->query( $wpdb->prepare( "UPDATE %i SET failed_count=failed_count+1 WHERE id=%d", $camp_t, $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
					$this->log( $camp->channel, $item->recipient, 'failed', $camp->name );
				}
			}

			delete_transient( $lock );
			$this->finish_or_repeat( $camp );
		}
	}

	/**
	 * Whether the current site-local time is inside the campaign's send window.
	 * Empty window = always allowed. Supports overnight windows (e.g. 22:00–06:00).
	 *
	 * @param object $camp Campaign row.
	 * @return bool
	 */
	private function in_send_window( $camp ) {
		$start = isset( $camp->send_window_start ) ? (string) $camp->send_window_start : '';
		$end   = isset( $camp->send_window_end ) ? (string) $camp->send_window_end : '';
		if ( '' === $start || '' === $end || $start === $end ) {
			return true;
		}
		$now = (int) current_time( 'Hi' );          // e.g. 1330 for 13:30.
		$s   = (int) str_replace( ':', '', $start );
		$e   = (int) str_replace( ':', '', $end );
		if ( $s <= $e ) {
			return $now >= $s && $now <= $e;
		}
		// Overnight window.
		return $now >= $s || $now <= $e;
	}

	/**
	 * Deliver a single queue item through the connected Mersal account.
	 *
	 * @param object $camp Campaign row.
	 * @param object $item Queue row.
	 * @return bool
	 */
	private function send_one( $camp, $item ) {
		// Pick the A/B variant body for this recipient.
		$variant   = ( isset( $item->variant ) && 'b' === $item->variant ) ? 'b' : 'a';
		// The A/B test still owns variant B when one is set; otherwise the body is
		// drawn from the campaign's rotating wordings.
		$body      = ( 'b' === $variant && ! empty( $camp->message_b ) )
			? $camp->message_b
			: $this->pick_campaign_variant( $camp, $item );
		$subject_t = ( 'b' === $variant && ! empty( $camp->email_subject_b ) ) ? $camp->email_subject_b : $camp->email_subject;

		// Optional post/product sharing: append a formatted block + pull featured image.
		$share_media = '';
		if ( isset( $camp->share_type ) && 'none' !== $camp->share_type && ! empty( $camp->share_id ) ) {
			$shared = $this->resolve_share( $camp, ( 'email' === $camp->channel ) );
			if ( '' !== $shared['text'] ) {
				$body = ( ! empty( $camp->share_append ) && '' !== trim( wp_strip_all_tags( $body ) ) )
					? $body . ( ( 'email' === $camp->channel ) ? '<br><br>' : "\n\n" ) . $shared['text']
					: $shared['text'];
			}
			if ( ! empty( $camp->share_image ) && $shared['image'] ) {
				$share_media = $shared['image'];
			}
		}

		$message = $this->parse_placeholders( $body, (int) $item->user_id );

		// Resolve the media URL (explicit field or the shared post/product image).
		$media = $share_media ? $share_media : (string) ( $camp->media_url ?? '' );

		// Pick a gateway from the campaign's selected instances (round-robin) so a
		// single campaign can spread its sends across several WhatsApp/SMS gateways.
		$gateway = '';
		$insts   = ( isset( $camp->instances ) && '' !== $camp->instances ) ? json_decode( $camp->instances, true ) : array();
		if ( is_array( $insts ) && ! empty( $insts ) ) {
			$gateway = (string) $insts[ ( (int) $item->id ) % count( $insts ) ];
		}

		switch ( $camp->channel ) {
			case 'email':
				$subject = $this->parse_placeholders( $subject_t ? $subject_t : get_bloginfo( 'name' ), (int) $item->user_id );
				$headers = array( 'Content-Type: text/html; charset=UTF-8' );
				$html    = wpautop( $message );
				if ( $media ) {
					$html = '<p><img src="' . esc_url( $media ) . '" alt="" style="max-width:100%;height:auto;border-radius:8px;"></p>' . $html;
				}
				$gateway = apply_filters( 'mcamp_send_email', null, $item->recipient, $subject, $html, $headers );
				if ( is_array( $gateway ) && isset( $gateway['ok'] ) ) {
					return (bool) $gateway['ok'];
				}
				return (bool) wp_mail( $item->recipient, $subject, $html, $headers );

			case 'sms':
				$res = apply_filters( 'mcamp_send_sms', null, $item->recipient, $message, '', $gateway );
				return is_array( $res ) && ! empty( $res['ok'] );

			case 'telegram':
				$tg  = $media ? ( $message . "\n" . $media ) : $message;
				$res = apply_filters( 'mcamp_send_telegram', null, $item->recipient, $tg, '', $gateway );
				return is_array( $res ) && ! empty( $res['ok'] );

			case 'whatsapp':
			default:
				// The Mersal WhatsApp gateway sends text; append the media URL so the
				// recipient still receives the image (WhatsApp shows a link preview).
				$wa  = $media ? ( $message . "\n" . $media ) : $message;
				$res = apply_filters( 'mcamp_send_whatsapp', null, $item->recipient, $wa, '', $gateway );
				return is_array( $res ) && ! empty( $res['ok'] );
		}
	}

	/**
	 * Build the shared post/product text block + image for a campaign.
	 *
	 * @param object $camp     Campaign row.
	 * @param bool   $is_email Whether the channel is email (HTML vs WhatsApp markdown).
	 * @return array{text:string,image:string}
	 */
	private function resolve_share( $camp, $is_email ) {
		$id    = (int) $camp->share_id;
		$text  = '';
		$image = '';
		$nl    = $is_email ? '<br>' : "\n";

		if ( 'wp_post' === $camp->share_type ) {
			$post = get_post( $id );
			if ( $post && 'publish' === $post->post_status ) {
				$title   = $post->post_title;
				$excerpt = wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : wp_trim_words( $post->post_content, 30 ) );
				$link    = get_permalink( $id );
				$text    = ( $is_email ? '<strong>' . esc_html( $title ) . '</strong>' : '*' . $title . '*' );
				if ( $excerpt ) {
					$text .= $nl . $excerpt;
				}
				if ( $link ) {
					$text .= $nl . ( $is_email ? '<a href="' . esc_url( $link ) . '">' . esc_html( $link ) . '</a>' : $link );
				}
				$image = get_the_post_thumbnail_url( $id, 'large' );
			}
		} elseif ( 'woo_product' === $camp->share_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$title = $product->get_name();
				$price = html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ) );
				$desc  = wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : wp_trim_words( $product->get_description(), 30 ) );
				$link  = get_permalink( $id );
				$text  = ( $is_email ? '<strong>' . esc_html( $title ) . '</strong>' : '*' . $title . '*' );
				if ( $price ) {
					$text .= $nl . $price;
				}
				if ( $desc ) {
					$text .= $nl . $desc;
				}
				if ( $link ) {
					$text .= $nl . ( $is_email ? '<a href="' . esc_url( $link ) . '">' . esc_html( $link ) . '</a>' : $link );
				}
				$image = get_the_post_thumbnail_url( $id, 'large' );
			}
		}
		return array( 'text' => $text, 'image' => $image ? $image : '' );
	}

	/**
	 * Mark a campaign complete, or re-queue it for the next repeat cycle.
	 *
	 * @param object $camp Campaign row.
	 */
	private function finish_or_repeat( $camp ) {
		global $wpdb;
		$camp_t  = self::camp_table();
		$queue_t = self::queue_table();

		$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id=%d AND status='pending' AND retry_count<3", $queue_t, $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		if ( $remaining > 0 ) {
			return;
		}
		// Exhausted retries become failed so they don't linger.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status='failed' WHERE campaign_id=%d AND status='pending' AND retry_count>=3", $queue_t, $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.

		if ( 'no_repeat' !== $camp->repeat_type ) {
			$map      = array(
				'daily'   => DAY_IN_SECONDS,
				'weekly'  => WEEK_IN_SECONDS,
				'monthly' => 30 * DAY_IN_SECONDS,
				'custom'  => max( 1, (int) $camp->repeat_days ) * DAY_IN_SECONDS,
			);
			$interval = $map[ $camp->repeat_type ] ?? DAY_IN_SECONDS;
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status='pending', retry_count=0, sent_at=NULL, last_error='' WHERE campaign_id=%d", $queue_t, $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
				$camp_t,
				array( 'status' => 'active', 'sent_count' => 0, 'failed_count' => 0, 'next_run' => gmdate( 'Y-m-d H:i:s', time() + $interval ) ),
				array( 'id' => $camp->id )
			);
		} else {
			$wpdb->update( $camp_t, array( 'status' => 'completed', 'next_run' => null ), array( 'id' => $camp->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		}
	}

	/**
	 * Replace personalisation placeholders in a message.
	 *
	 * @param string $template Message template.
	 * @param int    $uid      Recipient user ID (0 for external).
	 * @return string
	 */
	public function parse_placeholders( $template, $uid = 0 ) {
		$first = $last = $name = $email = $phone = '';
		if ( $uid > 0 ) {
			$u = get_userdata( $uid );
			if ( $u ) {
				$first = get_user_meta( $uid, 'first_name', true );
				$last  = get_user_meta( $uid, 'last_name', true );
				$name  = $u->display_name;
				$email = $u->user_email;
				$phone = $this->find_phone( $uid );
			}
		}
		$rep = array(
			'{{first_name}}' => $first,
			'{{last_name}}'  => $last,
			'{{name}}'       => $name ? $name : trim( $first . ' ' . $last ),
			'{{email}}'      => $email,
			'{{phone}}'      => $phone,
			'{{site_name}}'  => get_bloginfo( 'name' ),
			'{{site_url}}'   => home_url(),
		);
		return strtr( (string) $template, $rep );
	}

	/* ------------------------------------------------------------------ */
	/* Data for the admin UI                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * All campaigns, newest first.
	 *
	 * @return array<object>
	 */
	public function get_campaigns() {
		global $wpdb;
		$t = self::camp_table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY id DESC", $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
	}

	/**
	 * Sent counts per A/B variant for a campaign.
	 *
	 * @param int $id Campaign ID.
	 * @return array{a:int,b:int}
	 */
	public function get_ab_stats( $id ) {
		global $wpdb;
		$t = self::queue_table();
		$a = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id=%d AND variant='a' AND status='sent'", $t, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$b = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id=%d AND variant='b' AND status='sent'", $t, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		return array( 'a' => $a, 'b' => $b );
	}

	/**
	 * One campaign row.
	 *
	 * @param int $id Campaign ID.
	 * @return object|null
	 */
	public function get_campaign( $id ) {
		global $wpdb;
		$t = self::camp_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d", $t, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
	}

	/**
	 * Snapshot stats for the dashboard.
	 *
	 * @return array
	 */
	public function get_overview() {
		global $wpdb;
		$camp_t  = self::camp_table();
		$queue_t = self::queue_table();
		$total   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $camp_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$active  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status='active'", $camp_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$sent    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status='sent'", $queue_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status='pending'", $queue_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$failed  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('error','failed')", $queue_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		return compact( 'total', 'active', 'sent', 'pending', 'failed' );
	}

	/**
	 * Increment the "messages sent" counters (total + today).
	 */
	private function bump_stats() {
		$stats = get_option( self::STATS_OPTION, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$today = current_time( 'Y-m-d' );
		if ( ( $stats['today_date'] ?? '' ) !== $today ) {
			$stats['today_date']  = $today;
			$stats['today_count'] = 0;
		}
		$stats['today_count'] = (int) ( $stats['today_count'] ?? 0 ) + 1;
		$stats['total']       = (int) ( $stats['total'] ?? 0 ) + 1;
		update_option( self::STATS_OPTION, $stats, false );
	}

	/**
	 * Read the stats counters.
	 *
	 * @return array{total:int,today:int}
	 */
	public function get_stats() {
		$stats = get_option( self::STATS_OPTION, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$today = current_time( 'Y-m-d' );
		return array(
			'total' => (int) ( $stats['total'] ?? 0 ),
			'today' => ( ( $stats['today_date'] ?? '' ) === $today ) ? (int) ( $stats['today_count'] ?? 0 ) : 0,
		);
	}

	/**
	 * Append to the rolling activity log (capped at 50).
	 *
	 * @param string $channel   Channel.
	 * @param string $recipient Phone / email.
	 * @param string $status    sent|failed.
	 * @param string $campaign  Campaign name.
	 */
	private function log( $channel, $recipient, $status, $campaign = '' ) {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'     => time(),
				'channel'  => $channel,
				'to'       => $this->mask( $recipient ),
				'status'   => $status,
				'campaign' => $campaign,
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, 50 ), false );
	}

	/**
	 * Read the recent activity log.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public function get_log( $limit = 8 ) {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		return array_slice( $log, 0, $limit );
	}

	/**
	 * Mask a recipient for display.
	 *
	 * @param string $v Phone or email.
	 * @return string
	 */
	private function mask( $v ) {
		if ( false !== strpos( $v, '@' ) ) {
			list( $l, $d ) = explode( '@', $v, 2 );
			$l = strlen( $l ) > 2 ? substr( $l, 0, 2 ) . '***' : $l;
			return $l . '@' . $d;
		}
		$len = strlen( $v );
		return $len <= 4 ? $v : substr( $v, 0, 3 ) . str_repeat( '*', max( 0, $len - 6 ) ) . substr( $v, -3 );
	}
}
