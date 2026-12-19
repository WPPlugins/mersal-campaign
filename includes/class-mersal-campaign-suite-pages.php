<?php
/**
 * Mersal Campaign — Mersal Suite screens.
 *
 * Renders the new-design Campaign screens inside the shared Suite shell, wired
 * to the real Mersal_Campaign_Core (campaigns + queue tables, A/B variants,
 * recurring automation, stats & log). Saving reuses the plugin's own AJAX.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campaign screens for the Suite.
 */
class Mersal_Campaign_Suite_Pages {

	/** @var bool */
	private static $js_printed = false;

	/**
	 * Route => callback map.
	 *
	 * @return array
	 */
	public static function routes() {
		$self   = array( __CLASS__, 'dispatch' );
		$map    = array();
		$leaves = array(
			// Native new-design Suite screens.
			'dash', 'builder', 'ab', 'auto', 'analytics',
			// Full standalone screens mirrored into the Suite.
			'campaigns', 'edit', 'sending', 'connect', 'logs',
		);
		foreach ( $leaves as $r ) {
			$map[ 'cm.' . $r ] = $self;
		}
		return $map;
	}

	/**
	 * Map a Suite route leaf to the legacy standalone sub-page it embeds.
	 *
	 * @param string $leaf Suite leaf (after `cm.`).
	 * @return string|null Standalone sub-page id, or null for native screens.
	 */
	private static function embed_page_for( $leaf ) {
		$map = array(
			'campaigns' => 'campaigns',
			'edit'      => 'edit',
			'sending'   => 'sending',
			'connect'   => 'mersal',
			'logs'      => 'logs',
		);
		return isset( $map[ $leaf ] ) ? $map[ $leaf ] : null;
	}

	/**
	 * Shared Mersal_Campaign_Admin instance to embed the full standalone pages.
	 *
	 * @return Mersal_Campaign_Admin
	 */
	private static function admin() {
		static $admin = null;
		if ( null === $admin ) {
			$core    = new Mersal_Campaign_Core();
			$connect = new Mersal_Campaign_Connect();
			$admin   = new Mersal_Campaign_Admin( $core, $connect );
		}
		return $admin;
	}

	/**
	 * Hook filters.
	 */
	public static function init() {
		add_filter( 'mersal_suite_hub_stats', array( __CLASS__, 'hub_stats' ) );
		add_filter( 'mersal_suite_hub_activity', array( __CLASS__, 'hub_activity' ) );
		add_filter( 'mersal_suite_plugin_stat', array( __CLASS__, 'plugin_stat' ), 10, 2 );
	}

	/** @return Mersal_Campaign_Core */
	private static function core() {
		return new Mersal_Campaign_Core();
	}

	/* ------------------------------------------------------------------ */
	/* Suite filters                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Hub stats.
	 *
	 * @param array $stats Stats.
	 * @return array
	 */
	public static function hub_stats( $stats ) {
		$ar = 'ar' === Mersal_Suite::instance()->lang();
		$ov = self::core()->get_overview();
		$stats[] = array( 'label' => $ar ? 'حملات نشطة' : 'Live campaigns', 'val' => number_format_i18n( $ov['active'] ), 'icon' => 'campaign', 'tone' => 'hi' );
		return $stats;
	}

	/**
	 * Hub activity.
	 *
	 * @param array $activity Activity.
	 * @return array
	 */
	public static function hub_activity( $activity ) {
		$ar = 'ar' === Mersal_Suite::instance()->lang();
		foreach ( self::core()->get_log( 3 ) as $row ) {
			$ok = 'failed' !== ( $row['status'] ?? '' );
			$activity[] = array(
				'icon' => 'campaign',
				'tone' => $ok ? 'hi' : 'danger',
				'txt'  => sprintf( $ar ? 'حملة «%1$s» عبر %2$s إلى %3$s' : 'Campaign "%1$s" via %2$s to %3$s', $row['campaign'] ?? '', ucfirst( $row['channel'] ?? '' ), $row['to'] ?? '' ),
				'time' => isset( $row['time'] ) ? human_time_diff( $row['time'] ) . ( $ar ? '' : ' ago' ) : '',
			);
		}
		return $activity;
	}

	/**
	 * Plugin card stat.
	 *
	 * @param string $stat Stat.
	 * @param string $id   Plugin id.
	 * @return string
	 */
	public static function plugin_stat( $stat, $id ) {
		if ( 'cm' !== $id ) {
			return $stat;
		}
		$ar = 'ar' === Mersal_Suite::instance()->lang();
		$ov = self::core()->get_overview();
		return sprintf( $ar ? '%d حملة قيد التشغيل' : '%d live campaigns', $ov['active'] );
	}

	/* ------------------------------------------------------------------ */
	/* Dispatch                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Render a campaign route.
	 *
	 * @param Mersal_Suite $ctx Context.
	 */
	public static function dispatch( $ctx ) {
		$leaf = substr( $ctx->route(), 3 ); // after 'cm.'
		$ar   = 'ar' === $ctx->lang();
		wp_register_script( 'mcamp-suite-pages', MCAMP_URL . 'assets/js/suite-pages.js', array(), MCAMP_VERSION, true );
		wp_add_inline_script(
			'mcamp-suite-pages',
			'window.MCAMP_SUITE = ' . wp_json_encode(
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'mcamp_campaign' ),
					'lang'  => $ctx->lang(),
				)
			) . ';',
			'before'
		);

		// Full standalone screens mirrored into the Suite shell.
		$embed = self::embed_page_for( $leaf );
		if ( null !== $embed ) {
			self::admin()->render_suite_page( $embed, $ctx );
			return;
		}

		switch ( $leaf ) {
			case 'dash':
				self::page_dash( $ctx, $ar );
				break;
			case 'builder':
				self::page_builder( $ctx, $ar );
				break;
			case 'ab':
				self::page_ab( $ctx, $ar );
				break;
			case 'auto':
				self::page_auto( $ctx, $ar );
				break;
			case 'analytics':
				self::page_analytics( $ctx, $ar );
				break;
		}
		self::print_js();
	}

	/**
	 * Status chip colours/label for a campaign status.
	 *
	 * @param string $st Status.
	 * @param bool   $ar Arabic.
	 * @return array [bg,fg,label]
	 */
	private static function status_chip( $st, $ar ) {
		switch ( $st ) {
			case 'active':
				return array( 'var(--accent-soft)', 'var(--accent)', $ar ? 'نشطة' : 'Live' );
			case 'risky':
				return array( 'var(--warn-soft)', 'var(--warn)', $ar ? 'بانتظار الموافقة' : 'Needs approval' );
			case 'completed':
			case 'done':
				return array( 'var(--info-soft)', 'var(--info)', $ar ? 'مكتملة' : 'Completed' );
			case 'paused':
				return array( 'var(--warn-soft)', 'var(--warn)', $ar ? 'متوقفة' : 'Paused' );
			default:
				return array( 'var(--surface-3)', 'var(--fg-3)', $ar ? 'مسودة' : 'Draft' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Dashboard                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Campaigns dashboard.
	 *
	 * @param Mersal_Suite $ctx Context.
	 * @param bool         $ar  Arabic.
	 */
	private static function page_dash( $ctx, $ar ) {
		$ctx->page_head( $ar ? 'لوحة الحملات' : 'Campaigns Dashboard', $ar ? 'حملاتك ومعدلاتها' : 'Your campaigns & their rates' );
		$core = self::core();
		$ov   = $core->get_overview();
		$st   = $core->get_stats();
		$cards = array(
			array( $ar ? 'حملات نشطة' : 'Live campaigns', number_format_i18n( $ov['active'] ), 'campaign', 'hi' ),
			array( $ar ? 'إجمالي الإرسال' : 'Total sent', number_format_i18n( $ov['sent'] ), 'send', 'accent' ),
			array( $ar ? 'في الطابور' : 'Queued', number_format_i18n( $ov['pending'] ), 'schedule', 'info' ),
			array( $ar ? 'أُرسل اليوم' : 'Sent today', number_format_i18n( $st['today'] ), 'today', 'violet' ),
		);
		echo '<div style="display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:13px;">';
		foreach ( $cards as $c ) {
			list( $bg, $fg ) = $ctx->tone( $c[3] );
			echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:13px; box-shadow:var(--shadow);">';
			echo '<div style="width:32px; height:32px; border-radius:11px; display:grid; place-items:center; background:' . esc_attr( $bg ) . '; color:' . esc_attr( $fg ) . ';"><span class="msym fill" style="font-size:20px;">' . esc_html( $c[2] ) . '</span></div>';
			echo '<div style="font-size:19px; font-weight:800; margin-top:13px; color:var(--fg-1);">' . esc_html( $c[1] ) . '</div>';
			echo '<div style="font-size:12px; color:var(--fg-2); margin-top:2px;">' . esc_html( $c[0] ) . '</div></div>';
		}
		echo '</div>';

		echo '<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px;"><h3 style="font-size:14px; font-weight:800; margin:0; color:var(--fg-1);">' . esc_html( $ar ? 'حملاتك' : 'Your campaigns' ) . '</h3>';
		echo '<a href="' . esc_url( $ctx->url( 'cm.builder' ) ) . '" style="display:inline-flex; align-items:center; gap:7px; background:var(--hi); color:#fff; border:none; border-radius:11px; padding:10px 16px; font-weight:800; font-size:13px; cursor:pointer;"><span class="msym fill" style="font-size:18px;">add</span>' . esc_html( $ar ? 'حملة جديدة' : 'New campaign' ) . '</a></div>';

		echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; overflow:hidden; box-shadow:var(--shadow);">';
		echo '<div style="display:grid; grid-template-columns:2.4fr 1fr 1fr 1fr 1fr; gap:10px; padding:13px 18px; background:var(--surface-3); font-size:11.5px; font-weight:800; color:var(--fg-2); border-bottom:1px solid var(--border);">';
		echo '<span>' . esc_html( $ar ? 'الحملة' : 'Campaign' ) . '</span><span>' . esc_html( $ar ? 'القناة' : 'Channel' ) . '</span><span>' . esc_html( $ar ? 'الوصول' : 'Reach' ) . '</span><span>' . esc_html( $ar ? 'أُرسل' : 'Sent' ) . '</span><span>' . esc_html( $ar ? 'فشل' : 'Failed' ) . '</span></div>';
		$camps = $core->get_campaigns();
		if ( empty( $camps ) ) {
			echo '<div style="padding:30px 18px; text-align:center; font-size:13px; color:var(--fg-3);">' . esc_html( $ar ? 'لا توجد حملات بعد — أنشئ أول حملة.' : 'No campaigns yet — create your first.' ) . '</div>';
		}
		foreach ( $camps as $c ) {
			list( $sbg, $sfg, $sl ) = self::status_chip( $c->status, $ar );
			echo '<div style="display:grid; grid-template-columns:2.4fr 1fr 1fr 1fr 1fr; gap:10px; padding:15px 18px; font-size:13px; color:var(--fg-1); border-bottom:1px solid var(--border); align-items:center;">';
			echo '<span style="display:flex; align-items:center; gap:10px;"><span style="font-weight:700;">' . esc_html( $c->name ) . '</span><span style="font-size:10px; font-weight:700; padding:2px 8px; border-radius:99px; background:' . esc_attr( $sbg ) . '; color:' . esc_attr( $sfg ) . ';">' . esc_html( $sl ) . '</span></span>';
			echo '<span style="color:var(--fg-2);">' . esc_html( ucfirst( $c->channel ) ) . '</span>';
			echo '<span style="color:var(--fg-2);">' . esc_html( number_format_i18n( (int) $c->total_count ) ) . '</span>';
			echo '<span style="font-weight:700;">' . esc_html( number_format_i18n( (int) $c->sent_count ) ) . '</span>';
			echo '<span style="font-weight:700; color:' . ( (int) $c->failed_count > 0 ? 'var(--danger)' : 'var(--fg-2)' ) . ';">' . esc_html( number_format_i18n( (int) $c->failed_count ) ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Builder (wizard)                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Campaign builder wizard.
	 *
	 * @param Mersal_Suite $ctx Context.
	 * @param bool         $ar  Arabic.
	 */
	private static function page_builder( $ctx, $ar ) {
		$msg_def = $ar ? '🎉 خصم ٣٠٪ على كل التشكيلة لمدة ٤٨ ساعة فقط! تسوّق الآن من ' . $ctx->store_name() . '. الكود: SALE30' : '🎉 30% off everything for 48 hours only! Shop now at ' . $ctx->store_name() . '. Code: SALE30';
		$steps   = array(
			array( 'groups', $ar ? 'الجمهور' : 'Audience' ),
			array( 'edit_note', $ar ? 'الرسالة' : 'Message' ),
			array( 'schedule', $ar ? 'الجدولة' : 'Schedule' ),
			array( 'fact_check', $ar ? 'المراجعة' : 'Review' ),
		);
		echo '<div data-cm-wizard style="max-width:860px; margin:0 auto;">';

		// Stepper.
		echo '<div data-cm-stepper style="display:flex; align-items:center; margin-bottom:26px;">';
		foreach ( $steps as $i => $s ) {
			$n = $i + 1;
			echo '<div style="display:flex; align-items:center; flex:1;">';
			echo '<div data-cm-stepdot="' . esc_attr( (string) $n ) . '" style="display:flex; flex-direction:column; align-items:center; gap:7px; cursor:pointer;">';
			$cb = ( 1 === $n ) ? 'var(--accent)' : 'var(--surface-3)';
			$cf = ( 1 === $n ) ? '#fff' : 'var(--fg-3)';
			$cbd = ( 1 === $n ) ? 'var(--accent)' : 'var(--border-strong)';
			echo '<div data-cm-circle style="width:42px; height:42px; border-radius:13px; display:grid; place-items:center; background:' . esc_attr( $cb ) . '; color:' . esc_attr( $cf ) . '; border:2px solid ' . esc_attr( $cbd ) . ';"><span class="msym fill" style="font-size:21px;">' . esc_html( $s[0] ) . '</span></div>';
			echo '<span data-cm-steplabel style="font-size:12px; font-weight:700; color:' . ( 1 === $n ? 'var(--fg-1)' : 'var(--fg-3)' ) . ';">' . esc_html( $s[1] ) . '</span>';
			echo '</div>';
			if ( $n < 4 ) {
				echo '<div data-cm-line style="flex:1; height:2px; background:var(--border-strong); margin:0 6px; margin-bottom:24px;"></div>';
			}
			echo '</div>';
		}
		echo '</div>';

		echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:18px; padding:28px; box-shadow:var(--shadow); min-height:380px;">';

		// Step 1: audience.
		echo '<div data-cm-step="1">';
		echo '<h3 style="font-size:17px; font-weight:800; margin:0 0 5px; color:var(--fg-1);">' . esc_html( $ar ? 'من يستقبل هذه الحملة؟' : 'Who receives this campaign?' ) . '</h3>';
		echo '<p style="margin:0 0 20px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'اختر شريحة جمهور' : 'Pick an audience' ) . '</p>';
		echo '<div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">';
		$auds = array(
			array( 'all', 'public', $ar ? 'كل العملاء' : 'All customers' ),
			array( 'phone', 'chat', $ar ? 'لديهم رقم هاتف' : 'Customers with phone' ),
			array( 'vip', 'workspace_premium', $ar ? 'عملاء VIP (أنفقوا أكثر)' : 'VIP customers' ),
			array( 'subscribers', 'group', $ar ? 'المشتركون' : 'Subscribers' ),
		);
		foreach ( $auds as $i => $a ) {
			$sel = ( 0 === $i );
			echo '<div data-cm-aud="' . esc_attr( $a[0] ) . '" data-sel="' . ( $sel ? '1' : '0' ) . '" style="display:flex; align-items:center; gap:13px; padding:16px; border-radius:11px; cursor:pointer; border:1.5px solid ' . ( $sel ? 'var(--accent)' : 'var(--border)' ) . '; background:' . ( $sel ? 'var(--accent-soft)' : 'var(--surface)' ) . '; position:relative;">';
			echo '<div style="width:42px; height:42px; border-radius:12px; display:grid; place-items:center; background:var(--accent-soft); color:var(--accent); flex:0 0 42px;"><span class="msym fill" style="font-size:22px;">' . esc_html( $a[1] ) . '</span></div>';
			echo '<div style="flex:1;"><b style="font-size:14px; color:var(--fg-1);">' . esc_html( $a[2] ) . '</b><div style="font-size:12px; color:var(--fg-3);"><span data-cm-audcount="' . esc_attr( $a[0] ) . '">…</span> ' . esc_html( $ar ? 'عميل' : 'customers' ) . '</div></div>';
			echo '<span class="msym fill" data-cm-audcheck style="font-size:22px; color:var(--accent); display:' . ( $sel ? 'flex' : 'none' ) . ';">check_circle</span>';
			echo '</div>';
		}
		echo '</div></div>';

		// Step 2: message.
		echo '<div data-cm-step="2" style="display:none;">';
		echo '<h3 style="font-size:17px; font-weight:800; margin:0 0 5px; color:var(--fg-1);">' . esc_html( $ar ? 'صمّم رسالتك' : 'Compose your message' ) . '</h3>';
		echo '<p style="margin:0 0 20px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'اختر القناة واكتب المحتوى' : 'Choose a channel and write content' ) . '</p>';
		echo '<label style="display:block; font-size:12.5px; font-weight:700; color:var(--fg-2); margin-bottom:9px;">' . esc_html( $ar ? 'القناة' : 'Channel' ) . '</label>';
		echo '<div style="display:flex; gap:9px; margin-bottom:13px;">';
		$chs = array( 'whatsapp' => array( 'chat', 'WhatsApp' ), 'email' => array( 'mail', $ar ? 'البريد' : 'Email' ), 'sms' => array( 'sms', 'SMS' ), 'telegram' => array( 'send', 'Telegram' ) );
		// Sending methods decides which methods this site uses; a method that is
		// off is not offered here either.
		$chs = array_intersect_key( $chs, array_flip( Mersal_Campaign_Settings::enabled_channels() ) );
		$f = true;
		foreach ( $chs as $cid => $cm ) {
			$sel = $f; $f = false;
			echo '<button type="button" data-cm-ch="' . esc_attr( $cid ) . '" data-sel="' . ( $sel ? '1' : '0' ) . '" style="display:inline-flex; align-items:center; gap:7px; padding:10px 16px; border-radius:11px; font-size:13px; font-weight:700; cursor:pointer; border:1.5px solid ' . ( $sel ? 'var(--accent)' : 'var(--border)' ) . '; background:' . ( $sel ? 'var(--accent)' : 'var(--surface-3)' ) . '; color:' . ( $sel ? '#fff' : 'var(--fg-2)' ) . ';"><span class="msym fill" style="font-size:18px;">' . esc_html( $cm[0] ) . '</span>' . esc_html( $cm[1] ) . '</button>';
		}
		echo '</div>';
		echo '<label style="display:block; font-size:12.5px; font-weight:700; color:var(--fg-2); margin-bottom:9px;">' . esc_html( $ar ? 'محتوى الرسالة' : 'Message content' ) . '</label>';
		echo '<textarea data-cm-message style="width:100%; min-height:130px; padding:14px; border-radius:12px; border:1px solid var(--border); background:var(--surface-3); color:var(--fg-1); font-size:13.5px; line-height:1.7; resize:vertical;">' . esc_textarea( $msg_def ) . '</textarea>';
		echo '<div style="display:flex; gap:7px; flex-wrap:wrap; margin-top:12px;">';
		foreach ( array( '{{customer_name}}', '{{site_name}}' ) as $v ) {
			echo '<span data-cm-var="' . esc_attr( $v ) . '" style="font-size:11.5px; font-weight:600; padding:4px 10px; border-radius:8px; background:var(--accent-soft); color:var(--accent); cursor:pointer; font-family:Inter,monospace; direction:ltr;">' . esc_html( $v ) . '</span>';
		}
		echo '</div></div>';

		// Step 3: schedule.
		echo '<div data-cm-step="3" style="display:none;">';
		echo '<h3 style="font-size:17px; font-weight:800; margin:0 0 5px; color:var(--fg-1);">' . esc_html( $ar ? 'متى تنطلق الحملة؟' : 'When should it go out?' ) . '</h3>';
		echo '<p style="margin:0 0 20px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'أرسل الآن أو جدول لوقت محدد' : 'Send now or schedule' ) . '</p>';
		echo '<div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:13px;">';
		foreach ( array( array( 'now', 'send', $ar ? 'إرسال فوري' : 'Send now' ), array( 'schedule', 'schedule', $ar ? 'جدولة لاحقاً' : 'Schedule later' ) ) as $i => $w ) {
			$sel = ( 0 === $i );
			echo '<div data-cm-when="' . esc_attr( $w[0] ) . '" data-sel="' . ( $sel ? '1' : '0' ) . '" style="display:flex; align-items:center; gap:13px; padding:13px; border-radius:11px; cursor:pointer; border:1.5px solid ' . ( $sel ? 'var(--accent)' : 'var(--border)' ) . '; background:' . ( $sel ? 'var(--accent-soft)' : 'var(--surface)' ) . ';">';
			echo '<div style="width:42px; height:42px; border-radius:12px; display:grid; place-items:center; background:var(--accent-soft); color:var(--accent); flex:0 0 42px;"><span class="msym fill" style="font-size:22px;">' . esc_html( $w[1] ) . '</span></div><b style="font-size:14px; color:var(--fg-1);">' . esc_html( $w[2] ) . '</b></div>';
		}
		echo '</div>';
		echo '<div data-cm-schedfields style="display:none; grid-template-columns:1fr 1fr; gap:10px;">';
		echo '<div><label style="display:block; font-size:12.5px; font-weight:700; color:var(--fg-2); margin-bottom:8px;">' . esc_html( $ar ? 'التاريخ' : 'Date' ) . '</label><input type="date" data-cm-date style="width:100%; padding:11px 13px; border-radius:10px; border:1px solid var(--border); background:var(--surface-3); color:var(--fg-1); font-size:13px;"></div>';
		echo '<div><label style="display:block; font-size:12.5px; font-weight:700; color:var(--fg-2); margin-bottom:8px;">' . esc_html( $ar ? 'الوقت' : 'Time' ) . '</label><input type="time" data-cm-time style="width:100%; padding:11px 13px; border-radius:10px; border:1px solid var(--border); background:var(--surface-3); color:var(--fg-1); font-size:13px;"></div>';
		echo '</div></div>';

		// Step 4: review.
		echo '<div data-cm-step="4" style="display:none;">';
		echo '<h3 style="font-size:17px; font-weight:800; margin:0 0 5px; color:var(--fg-1);">' . esc_html( $ar ? 'مراجعة قبل الإطلاق' : 'Review before launch' ) . '</h3>';
		echo '<p style="margin:0 0 20px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'تأكد من كل التفاصيل' : 'Confirm every detail' ) . '</p>';
		echo '<div style="display:flex; flex-direction:column; gap:11px;">';
		echo '<div style="display:flex; align-items:center; gap:13px; padding:15px; border-radius:13px; background:var(--surface-3); border:1px solid var(--border);"><div style="width:40px; height:40px; border-radius:11px; display:grid; place-items:center; background:var(--accent-soft); color:var(--accent); flex:0 0 40px;"><span class="msym fill" style="font-size:21px;">groups</span></div><div style="flex:1;"><div style="font-size:11.5px; color:var(--fg-3);">' . esc_html( $ar ? 'الجمهور' : 'Audience' ) . '</div><b data-cm-rev-aud style="font-size:14px; color:var(--fg-1);">—</b></div><span data-cm-rev-reach style="font-size:13px; font-weight:800; color:var(--accent);">…</span></div>';
		echo '<div style="display:flex; align-items:center; gap:13px; padding:15px; border-radius:13px; background:var(--surface-3); border:1px solid var(--border);"><div style="width:40px; height:40px; border-radius:11px; display:grid; place-items:center; background:var(--info-soft); color:var(--info); flex:0 0 40px;"><span class="msym fill" style="font-size:21px;">send</span></div><div style="flex:1;"><div style="font-size:11.5px; color:var(--fg-3);">' . esc_html( $ar ? 'القناة والتوقيت' : 'Channel & timing' ) . '</div><b data-cm-rev-meta style="font-size:14px; color:var(--fg-1);">—</b></div></div>';
		echo '<div style="padding:16px; border-radius:13px; background:var(--accent-soft); border:1px solid var(--accent);"><div style="font-size:12px; color:var(--accent-2); font-weight:700; margin-bottom:6px;">' . esc_html( $ar ? 'محتوى الرسالة' : 'Message content' ) . '</div><div data-cm-rev-msg style="font-size:13px; color:var(--fg-1); line-height:1.7; white-space:pre-line;"></div></div>';
		echo '</div></div>';

		// Nav buttons.
		echo '<div style="display:flex; align-items:center; justify-content:space-between; margin-top:26px; padding-top:20px; border-top:1px solid var(--border);">';
		echo '<button type="button" data-cm-back style="display:inline-flex; align-items:center; gap:6px; background:transparent; color:var(--fg-2); border:1px solid var(--border); border-radius:11px; padding:11px 18px; font-weight:700; font-size:13.5px; cursor:pointer;"><span class="msym" style="font-size:18px;">' . esc_html( $ar ? 'chevron_right' : 'chevron_left' ) . '</span>' . esc_html( $ar ? 'السابق' : 'Back' ) . '</button>';
		echo '<button type="button" data-cm-next style="display:inline-flex; align-items:center; gap:7px; background:var(--accent); color:#fff; border:none; border-radius:11px; padding:11px 22px; font-weight:800; font-size:13.5px; cursor:pointer;">' . esc_html( $ar ? 'التالي' : 'Next' ) . '</button>';
		echo '</div>';

		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ */
	/* A/B testing                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * A/B testing screen (real per-variant sent counts).
	 *
	 * @param Mersal_Suite $ctx Context.
	 * @param bool         $ar  Arabic.
	 */
	private static function page_ab( $ctx, $ar ) {
		$ctx->page_head( $ar ? 'اختبار A/B' : 'A/B Testing', $ar ? 'قارن نسختين من نفس الحملة' : 'Compare two versions of a campaign' );
		$core = self::core();
		$ab   = null;
		foreach ( $core->get_campaigns() as $c ) {
			if ( (int) $c->ab_split > 0 && '' !== trim( (string) $c->message_b ) ) {
				$ab = $c;
				break;
			}
		}
		if ( ! $ab ) {
			echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:48px; box-shadow:var(--shadow); text-align:center;">';
			echo '<div style="width:56px; height:56px; border-radius:12px; background:var(--hi-soft); color:var(--hi); display:grid; place-items:center; margin:0 auto 16px;"><span class="msym fill" style="font-size:23px;">science</span></div>';
			echo '<h3 style="margin:0 0 6px; font-size:16px; color:var(--fg-1);">' . esc_html( $ar ? 'لا يوجد اختبار A/B بعد' : 'No A/B test yet' ) . '</h3>';
			echo '<p style="margin:0 0 11px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'أنشئ حملة وأضف نسخة B لتبدأ المقارنة.' : 'Create a campaign with a variant B to start comparing.' ) . '</p>';
			echo '<a href="' . esc_url( $ctx->url( 'cm.builder' ) ) . '" style="display:inline-flex; align-items:center; gap:7px; background:var(--accent); color:#fff; border-radius:11px; padding:11px 18px; font-weight:800; font-size:13px;"><span class="msym fill" style="font-size:18px;">add</span>' . esc_html( $ar ? 'إنشاء حملة' : 'Create campaign' ) . '</a></div>';
			return;
		}
		$stats = $core->get_ab_stats( (int) $ab->id );
		$winner = $stats['a'] >= $stats['b'] ? 'A' : 'B';
		echo '<div style="margin-bottom:14px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'الحملة: ' : 'Campaign: ' ) . '<b style="color:var(--fg-1);">' . esc_html( $ab->name ) . '</b></div>';
		echo '<div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">';
		$variants = array(
			array( 'A', (string) $ab->message, $stats['a'] ),
			array( 'B', (string) $ab->message_b, $stats['b'] ),
		);
		foreach ( $variants as $v ) {
			$is_win = ( $v[0] === $winner );
			echo '<div style="background:var(--surface); border:1.5px solid ' . ( $is_win ? 'var(--accent)' : 'var(--border)' ) . '; border-radius:12px; padding:22px; box-shadow:var(--shadow); position:relative;">';
			echo '<div style="display:flex; align-items:center; gap:10px; margin-bottom:16px;"><div style="width:40px; height:40px; border-radius:12px; background:var(--accent); color:#fff; display:grid; place-items:center; font-size:18px; font-weight:800;">' . esc_html( $v[0] ) . '</div><span style="font-size:13px; font-weight:700; color:var(--fg-2);">' . esc_html( $ar ? 'النسخة ' : 'Variant ' ) . esc_html( $v[0] ) . '</span>';
			if ( $is_win ) {
				echo '<span style="margin-inline-start:auto; display:inline-flex; align-items:center; gap:4px; font-size:11px; font-weight:800; padding:4px 11px; border-radius:99px; background:var(--accent); color:#fff;"><span class="msym fill" style="font-size:15px;">emoji_events</span>' . esc_html( $ar ? 'الأكثر إرسالاً' : 'Most sent' ) . '</span>';
			}
			echo '</div>';
			echo '<div style="padding:14px; border-radius:12px; background:var(--surface-3); border:1px solid var(--border); font-size:13.5px; color:var(--fg-1); margin-bottom:18px; min-height:60px; white-space:pre-line;">' . esc_html( wp_trim_words( wp_strip_all_tags( $v[1] ), 30 ) ) . '</div>';
			echo '<div style="text-align:center; padding:14px; border-radius:12px; background:var(--surface-3);"><div style="font-size:24px; font-weight:800; color:var(--accent);">' . esc_html( number_format_i18n( $v[2] ) ) . '</div><div style="font-size:11.5px; color:var(--fg-3); margin-top:2px;">' . esc_html( $ar ? 'تم الإرسال' : 'Sent' ) . '</div></div>';
			echo '</div>';
		}
		echo '</div>';
		echo '<p style="margin:14px 2px 0; font-size:11.5px; color:var(--fg-3);">' . esc_html( $ar ? 'ملاحظة: تتبّع الفتح/النقر يتطلب تتبّع روابط — المتاح حالياً عدد الإرسال لكل نسخة.' : 'Note: open/click tracking needs link tracking — sent-per-variant is shown.' ) . '</p>';
	}

	/* ------------------------------------------------------------------ */
	/* Automations (recurring campaigns)                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Automations = recurring campaigns.
	 *
	 * @param Mersal_Suite $ctx Context.
	 * @param bool         $ar  Arabic.
	 */
	private static function page_auto( $ctx, $ar ) {
		$ctx->page_head( $ar ? 'الأتمتة' : 'Automations', $ar ? 'حملات متكررة تنطلق تلقائياً حسب جدول' : 'Recurring campaigns that fire on a schedule' );
		$core    = self::core();
		$repeats = array();
		foreach ( $core->get_campaigns() as $c ) {
			if ( 'no_repeat' !== $c->repeat_type ) {
				$repeats[] = $c;
			}
		}
		$labels = array(
			'daily'   => $ar ? 'يومياً' : 'Daily',
			'weekly'  => $ar ? 'أسبوعياً' : 'Weekly',
			'monthly' => $ar ? 'شهرياً' : 'Monthly',
			'custom'  => $ar ? 'مخصص' : 'Custom',
		);
		if ( empty( $repeats ) ) {
			echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:48px; box-shadow:var(--shadow); text-align:center;">';
			echo '<div style="width:56px; height:56px; border-radius:12px; background:var(--accent-soft); color:var(--accent); display:grid; place-items:center; margin:0 auto 16px;"><span class="msym fill" style="font-size:23px;">account_tree</span></div>';
			echo '<h3 style="margin:0 0 6px; font-size:16px; color:var(--fg-1);">' . esc_html( $ar ? 'لا توجد أتمتة بعد' : 'No automations yet' ) . '</h3>';
			echo '<p style="margin:0 0 11px; font-size:13px; color:var(--fg-2);">' . esc_html( $ar ? 'أنشئ حملة واختر تكراراً (يومي/أسبوعي/شهري) لتعمل تلقائياً.' : 'Create a campaign with a repeat schedule to automate it.' ) . '</p>';
			echo '<a href="' . esc_url( $ctx->url( 'cm.builder' ) ) . '" style="display:inline-flex; align-items:center; gap:7px; background:var(--accent); color:#fff; border-radius:11px; padding:11px 18px; font-weight:800; font-size:13px;"><span class="msym fill" style="font-size:18px;">add</span>' . esc_html( $ar ? 'إنشاء حملة' : 'Create campaign' ) . '</a></div>';
			return;
		}
		echo '<div style="display:flex; flex-direction:column; gap:12px;">';
		foreach ( $repeats as $c ) {
			list( $sbg, $sfg, $sl ) = self::status_chip( $c->status, $ar );
			$rl = $labels[ $c->repeat_type ] ?? $c->repeat_type;
			echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:13px; box-shadow:var(--shadow); display:flex; align-items:center; gap:16px;">';
			echo '<div style="width:48px; height:48px; border-radius:11px; display:grid; place-items:center; background:var(--hi-soft); color:var(--hi); flex:0 0 48px;"><span class="msym fill" style="font-size:20px;">autorenew</span></div>';
			echo '<div style="flex:1; min-width:0;"><div style="display:flex; align-items:center; gap:9px;"><b style="font-size:15px; color:var(--fg-1);">' . esc_html( $c->name ) . '</b><span style="font-size:10px; font-weight:700; padding:2px 8px; border-radius:99px; background:' . esc_attr( $sbg ) . '; color:' . esc_attr( $sfg ) . ';">' . esc_html( $sl ) . '</span></div>';
			echo '<div style="font-size:12px; color:var(--fg-3); margin-top:5px;">' . esc_html( ucfirst( $c->channel ) ) . ' · ' . esc_html( $rl ) . ' · ' . esc_html( $ar ? 'التالي: ' : 'Next: ' ) . esc_html( $c->next_run ? mysql2date( 'Y-m-d H:i', $c->next_run ) : '—' ) . '</div></div>';
			echo '<div style="text-align:center;"><div style="font-size:18px; font-weight:800; color:var(--fg-1);">' . esc_html( number_format_i18n( (int) $c->sent_count ) ) . '</div><div style="font-size:11px; color:var(--fg-3);">' . esc_html( $ar ? 'أُرسل' : 'Sent' ) . '</div></div>';
			echo '</div>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Analytics (funnel from real counts)                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Campaign analytics.
	 *
	 * @param Mersal_Suite $ctx Context.
	 * @param bool         $ar  Arabic.
	 */
	private static function page_analytics( $ctx, $ar ) {
		$ctx->page_head( $ar ? 'تحليلات الحملات' : 'Campaign analytics', $ar ? 'مسار التحويل والإرسال' : 'Funnel & delivery' );
		$core = self::core();
		$ov   = $core->get_overview();
		$st   = $core->get_stats();
		$cards = array(
			array( $ar ? 'إجمالي الحملات' : 'Total campaigns', number_format_i18n( $ov['total'] ), 'campaign', 'hi' ),
			array( $ar ? 'حملات نشطة' : 'Live', number_format_i18n( $ov['active'] ), 'bolt', 'accent' ),
			array( $ar ? 'إجمالي الإرسال' : 'Total sent', number_format_i18n( $ov['sent'] ), 'send', 'info' ),
			array( $ar ? 'فشل' : 'Failed', number_format_i18n( $ov['failed'] ), 'error', 'violet' ),
		);
		echo '<div style="display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:18px;">';
		foreach ( $cards as $c ) {
			list( $bg, $fg ) = $ctx->tone( $c[3] );
			echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:13px; box-shadow:var(--shadow);">';
			echo '<div style="width:32px; height:32px; border-radius:11px; display:grid; place-items:center; background:' . esc_attr( $bg ) . '; color:' . esc_attr( $fg ) . ';"><span class="msym fill" style="font-size:20px;">' . esc_html( $c[2] ) . '</span></div>';
			echo '<div style="font-size:19px; font-weight:800; margin-top:13px; color:var(--fg-1);">' . esc_html( $c[1] ) . '</div>';
			echo '<div style="font-size:12px; color:var(--fg-2); margin-top:2px;">' . esc_html( $c[0] ) . '</div></div>';
		}
		echo '</div>';

		$recipients = $ov['sent'] + $ov['pending'] + $ov['failed'];
		$max        = max( 1, $recipients );
		$funnel     = array(
			array( $ar ? 'المستلمون' : 'Recipients', $recipients, 'var(--info)' ),
			array( $ar ? 'تم الإرسال' : 'Sent', $ov['sent'], 'var(--accent)' ),
			array( $ar ? 'في الطابور' : 'Queued', $ov['pending'], 'var(--violet)' ),
			array( $ar ? 'فشل' : 'Failed', $ov['failed'], 'var(--hi)' ),
		);
		echo '<div style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:22px; box-shadow:var(--shadow);">';
		echo '<h3 style="font-size:13.5px; font-weight:800; margin:0 0 20px; color:var(--fg-1);">' . esc_html( $ar ? 'مسار الإرسال' : 'Delivery funnel' ) . '</h3>';
		echo '<div style="display:flex; flex-direction:column; gap:13px;">';
		foreach ( $funnel as $f ) {
			$pct = (int) round( $f[1] / $max * 100 );
			echo '<div><div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px;"><span style="font-weight:700; color:var(--fg-1);">' . esc_html( $f[0] ) . '</span><span style="color:var(--fg-2);">' . esc_html( number_format_i18n( $f[1] ) ) . ' · ' . esc_html( $pct ) . '%</span></div>';
			echo '<div style="height:30px; border-radius:9px; background:var(--surface-3); overflow:hidden;"><div style="height:100%; width:' . esc_attr( max( 2, $pct ) ) . '%; background:' . esc_attr( $f[2] ) . '; border-radius:9px; display:flex; align-items:center; padding-inline-start:12px; color:#fff; font-size:12px; font-weight:700;">' . esc_html( number_format_i18n( $f[1] ) ) . '</div></div></div>';
		}
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ */
	/* JS                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Print the campaign page JS (once).
	 */
	private static function print_js() {
		if ( self::$js_printed ) {
			return;
		}
		self::$js_printed = true;
		wp_enqueue_script( 'mcamp-suite-pages' );
	}
}
