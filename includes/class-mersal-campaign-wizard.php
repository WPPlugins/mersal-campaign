<?php
/**
 * Mersal Campaigns — setup wizard definition.
 *
 * The chrome, the account step, the not-subscribed gate and the saving all live
 * in the shared Suite SDK (class-mersal-suite-wizard.php). This file only says
 * what Mersal Campaigns needs asked: which gateway sends, how fast it is allowed
 * to send, when it may send, and who it is allowed to reach.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Campaigns wizard with the Suite.
 */
class Mersal_Campaign_Wizard {

	/**
	 * Register with the shared wizard.
	 */
	public static function init() {
		if ( ! class_exists( 'Mersal_Suite_Wizard' ) ) {
			return;
		}

		Mersal_Suite_Wizard::register(
			array(
				'id'           => 'cm',
				'title'        => array( 'ar' => 'مرسال للحملات', 'en' => 'Mersal Campaigns' ),
				'icon'         => 'campaign',
				'accent'       => '#ea7c39',
				'app'          => 'campaign',
				'field'        => 'mcamp',
				'save'         => array( 'Mersal_Campaign_Settings', 'update' ),
				'finish'       => 'cm.dash',
				'intro'        => self::intro(),
				'account'      => self::account(),
				'steps'        => self::steps(),
				'finish_links' => array(
					array(
						'route' => 'cm.edit',
						'icon'  => 'add_circle',
						'title' => array( 'ar' => 'حملة جديدة', 'en' => 'New campaign' ),
						'text'  => array( 'ar' => 'ابدأ أول حملة ليك خطوة بخطوة.', 'en' => 'Start your first campaign step by step.' ),
					),
					array(
						'route' => 'cm.builder',
						'icon'  => 'auto_awesome',
						'title' => array( 'ar' => 'إنشاء سريع', 'en' => 'Quick builder' ),
						'text'  => array( 'ar' => 'حملة جاهزة في أقل من دقيقة.', 'en' => 'A ready campaign in under a minute.' ),
					),
					array(
						'route' => 'cm.campaigns',
						'icon'  => 'campaign',
						'title' => array( 'ar' => 'كل الحملات', 'en' => 'All campaigns' ),
						'text'  => array( 'ar' => 'تابع ما يُرسل الآن ونتائجه.', 'en' => 'Watch what is sending right now and how it lands.' ),
					),
					array(
						'route' => 'cm.analytics',
						'icon'  => 'insights',
						'title' => array( 'ar' => 'التحليلات', 'en' => 'Analytics' ),
						'text'  => array( 'ar' => 'من فتح، ومن ردّ، ومن تحوّل إلى عميل.', 'en' => 'Who opened, who replied, who converted.' ),
					),
				),
			)
		);
	}

	/**
	 * Welcome-screen copy.
	 *
	 * @return array
	 */
	private static function intro() {
		return array(
			'minutes' => 4,
			'lead'    => array(
				'ar' => 'يرسل مرسال للحملات رسائل تسويقية إلى عملائك عبر واتساب والرسائل النصية والبريد الإلكتروني — بشرائح دقيقة، وجدولة، وسرعة محسوبة تحافظ على رقمك. ويضبط هذا المعالج الأساسيات التي تفرّق بين حملة ناجحة ورقم محظور.',
				'en' => 'Mersal Campaigns sends marketing messages to your customers over WhatsApp, SMS and e-mail — precise segments, scheduling, and a measured pace that protects your number. This wizard sets the basics that separate a campaign that works from a number that gets banned.',
			),
			'points'  => array(
				array(
					'icon'  => 'groups',
					'title' => array( 'ar' => 'شرائح دقيقة', 'en' => 'Precise segments' ),
					'text'  => array( 'ar' => 'اختار حسب الشراء والدولة واللغة وحالة الطلب.', 'en' => 'Target by purchase history, country, language and order status.' ),
				),
				array(
					'icon'  => 'speed',
					'title' => array( 'ar' => 'سرعة محسوبة', 'en' => 'A measured pace' ),
					'text'  => array( 'ar' => 'فواصل عشوائية وحد يومي كي يبدو الإرسال طبيعيًا.', 'en' => 'Random gaps and a daily ceiling so the sending looks human.' ),
				),
				array(
					'icon'  => 'shuffle',
					'title' => array( 'ar' => 'صيغ متعددة للرسالة', 'en' => 'Several wordings per message' ),
					'text'  => array( 'ar' => 'يتلقى كل عميل صيغة مختلفة بدلًا من نص واحد متكرر.', 'en' => 'Every recipient gets a different wording instead of one repeated text.' ),
				),
				array(
					'icon'  => 'science',
					'title' => array( 'ar' => 'اختبار A/B', 'en' => 'A/B testing' ),
					'text'  => array( 'ar' => 'قارن نسختين واعرف أيهما يحقق نتيجة أفضل.', 'en' => 'Compare two versions and learn which one performs.' ),
				),
			),
		);
	}

	/**
	 * Account-step callbacks.
	 *
	 * @return array
	 */
	private static function account() {
		$connect = static function () {
			static $c = null;
			if ( null === $c ) {
				$c = new Mersal_Campaign_Connect();
			}
			return $c;
		};

		return array(
			'is_connected'       => static function () use ( $connect ) {
				return $connect()->is_connected();
			},
			'name'               => static function () use ( $connect ) {
				return $connect()->account_name();
			},
			'email'              => static function () use ( $connect ) {
				return $connect()->account_email();
			},
			'plan'               => static function () use ( $connect ) {
				return $connect()->plan_label();
			},
			'error'              => static function () use ( $connect ) {
				return $connect()->last_connect_error();
			},
			'needs_subscription' => static function () use ( $connect ) {
				return ! $connect()->is_connected() && $connect()->needs_subscription();
			},
			'connect_url'        => static function () use ( $connect ) {
				return $connect()->launch_url();
			},
			'sync_url'           => static function () use ( $connect ) {
				return $connect()->sync_gateways_url();
			},
		);
	}

	/**
	 * The settings steps.
	 *
	 * @return array
	 */
	private static function steps() {
		return array(
			array(
				'id'     => 'gateways',
				'icon'   => 'router',
				'title'  => array( 'ar' => 'البوابات', 'en' => 'Gateways' ),
				'sub'    => array( 'ar' => 'ما الذي يرسل حملاتك', 'en' => 'What sends your campaigns' ),
				'render' => array( __CLASS__, 'step_gateways' ),
			),
			array(
				'id'     => 'pace',
				'icon'   => 'speed',
				'title'  => array( 'ar' => 'سرعة الإرسال', 'en' => 'Sending pace' ),
				'sub'    => array( 'ar' => 'أهم خطوة تحمي رقمك من الحظر', 'en' => 'The single most important step for keeping your number' ),
				'render' => array( __CLASS__, 'step_pace' ),
			),
			array(
				'id'     => 'consent',
				'icon'   => 'verified_user',
				'title'  => array( 'ar' => 'مين تبعتلهم', 'en' => 'Who you may message' ),
				'sub'    => array( 'ar' => 'قواعد بسيطة توفّر عليك شكاوى كثيرة', 'en' => 'Simple rules that save you a lot of complaints' ),
				'render' => array( __CLASS__, 'step_consent' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Step renderers                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Gateway pickers.
	 *
	 * @param Mersal_Suite        $ctx Suite context.
	 * @param Mersal_Suite_Wizard $f   Field helpers.
	 */
	public static function step_gateways( $ctx, $f ) {
		$s       = Mersal_Campaign_Settings::all();
		$ar      = 'ar' === $ctx->lang();
		$connect = new Mersal_Campaign_Connect();
		$gws     = $connect->gateways();

		$wa  = array( '' => $ar ? 'اختيار تلقائي (أول بوابة متاحة)' : 'Pick automatically (first available)' );
		$sms = $wa;
		$wa_count = 0;
		foreach ( $gws as $g ) {
			$label = $g['name'] . ( ! empty( $g['address'] ) ? ' — ' . $g['address'] : '' );
			if ( $connect->gateway_matches_type_public( $g['channel'], 'whatsapp' ) ) {
				$wa[ $g['uid'] ] = $label;
				++$wa_count;
			}
			if ( $connect->gateway_matches_type_public( $g['channel'], 'sms' ) ) {
				$sms[ $g['uid'] ] = $label;
			}
		}

		$f->select( 'mcamp[wa_gateway]', $s['wa_gateway'] ?? '', $ar ? 'بوابة الواتساب' : 'WhatsApp gateway', $wa );
		$f->select( 'mcamp[sms_gateway]', $s['sms_gateway'] ?? '', $ar ? 'بوابة الـSMS' : 'SMS gateway', $sms );

		if ( $wa_count > 1 ) {
			$f->note(
				$ar ? 'لديك أكثر من بوابة واتساب — ويمكنك اختيار عدة بوابات في الحملة نفسها فيتوزّع الإرسال بينها، وهذا يخفّف الضغط على رقم واحد.' : 'You have more than one WhatsApp gateway — a campaign can use several at once and spread the load, which takes the pressure off any single number.',
				'hub'
			);
		} elseif ( $wa_count === 0 ) {
			$f->note(
				$ar ? 'لا توجد بوابة واتساب على حسابك حتى الآن. اربط واحدة من mersal.it ثم عد واضغط «تحديث البيانات» في خطوة الحساب.' : 'No WhatsApp gateway on your account yet. Connect one on mersal.it, then come back and hit Refresh on the account step.',
				'warning'
			);
		}
	}

	/**
	 * Throttling and the send window.
	 *
	 * @param Mersal_Suite        $ctx Suite context.
	 * @param Mersal_Suite_Wizard $f   Field helpers.
	 */
	public static function step_pace( $ctx, $f ) {
		$s  = Mersal_Campaign_Settings::all();
		$ar = 'ar' === $ctx->lang();

		$f->note(
			$ar ? 'تُحظر الأرقام عند الإرسال بسرعة ثابتة وبكميات كبيرة. وتصبح هذه القيم الافتراضية لكل حملة جديدة، ويمكنك تغييرها لحملة بعينها.' : 'Numbers get banned for sending fast, steadily and in bulk. These become the default for every new campaign, and any single campaign can override them.',
			'health_and_safety'
		);

		$f->grid();
		$f->select(
			'mcamp[default_min_interval]',
			$s['default_min_interval'] ?? 5,
			$ar ? 'أقل فاصل بين رسالتين (ثانية)' : 'Minimum gap between messages (seconds)',
			array( 3 => '3', 5 => '5', 10 => '10', 20 => '20', 30 => '30' )
		);
		$f->select(
			'mcamp[default_max_interval]',
			$s['default_max_interval'] ?? 12,
			$ar ? 'أكبر فاصل بين رسالتين (ثانية)' : 'Maximum gap between messages (seconds)',
			array( 8 => '8', 12 => '12', 25 => '25', 45 => '45', 90 => '90' ),
			$ar ? 'يختار مرسال رقمًا عشوائيًا بين الحدّين لكل رسالة — فالفاصل الثابت هو ما يبدو آليًا.' : 'Mersal picks a random gap between the two for every message — a fixed rhythm is what looks automated.'
		);
		$f->grid( false );

		$f->select(
			'mcamp[default_daily_limit]',
			$s['default_daily_limit'] ?? 200,
			$ar ? 'أقصى عدد رسايل في اليوم' : 'Daily ceiling',
			array(
				50   => $ar ? '50 رسالة (رقم جديد)' : '50 messages (a new number)',
				150  => $ar ? '150 رسالة' : '150 messages',
				200  => $ar ? '200 رسالة (موصى به)' : '200 messages (recommended)',
				500  => $ar ? '500 رسالة (رقم قديم وموثوق)' : '500 messages (an aged, trusted number)',
				1000 => $ar ? '1000 رسالة' : '1000 messages',
				0    => $ar ? 'بدون حد (خطر)' : 'No ceiling (risky)',
			),
			$ar ? 'إذا كان الرقم جديدًا على الواتساب، فابدأ بـ50 وزد العدد تدريجيًا على مدار أسبوعين.' : 'If the number is new to WhatsApp, start at 50 and raise it gradually over a fortnight.'
		);

		$f->grid();
		$f->text( 'mcamp[default_window_start]', $s['default_window_start'] ?? '10:00', $ar ? 'ابدأ الإرسال الساعة' : 'Start sending at', 'HH:MM', 'time' );
		$f->text( 'mcamp[default_window_end]', $s['default_window_end'] ?? '21:00', $ar ? 'وقّف الإرسال الساعة' : 'Stop sending at', 'HH:MM', 'time' );
		$f->grid( false );

		$f->note(
			$ar ? 'الإرسال ليلًا يرفع الشكاوى والبلاغات كثيرًا، والبلاغات هي السبب الأول للحظر.' : 'Sending overnight drives complaints, and complaints are the number one cause of a ban.',
			'bedtime'
		);
	}

	/**
	 * Consent-ish guardrails.
	 *
	 * @param Mersal_Suite        $ctx Suite context.
	 * @param Mersal_Suite_Wizard $f   Field helpers.
	 */
	public static function step_consent( $ctx, $f ) {
		$s  = Mersal_Campaign_Settings::all();
		$ar = 'ar' === $ctx->lang();

		$f->toggle( 'mcamp[default_verified_only]', $s['default_verified_only'] ?? 0, $ar ? 'الأرقام المتحقق منها فقط' : 'Verified numbers only', $ar ? 'العملاء الذين أكّدوا رقمهم برمز من قبل — وهم الأقل احتمالًا للإبلاغ عنك.' : 'Customers who confirmed their number with a code — the least likely to report you.' );
		$f->toggle( 'mcamp[default_only_with_phone]', $s['default_only_with_phone'] ?? 1, $ar ? 'تخطّي من ليس لديهم رقم' : 'Skip contacts with no number', $ar ? 'يمنع محاولات إرسال فاشلة تستهلك من رصيدك.' : 'Avoids failed attempts that still cost you credit.' );

		echo '<div class="msw-field"><label>' . esc_html( $ar ? 'أرقام ممنوع الإرسال ليها (رقم في كل سطر)' : 'Never message these numbers (one per line)' ) . '</label>';
		echo '<textarea class="msw-input" rows="4" dir="ltr" name="mcamp[campaign_blocklist]" placeholder="20100000000">' . esc_textarea( $s['campaign_blocklist'] ?? '' ) . '</textarea>';
		echo '<small>' . esc_html( $ar ? 'ضع هنا كل من طلب عدم استقبال الرسائل. واحترام هذا الطلب يحمي رقمك أكثر من أي إعداد آخر.' : 'Put anyone who asked to stop hearing from you here. Honouring that protects your number more than any other setting.' ) . '</small></div>';

		$f->note(
			$ar ? 'اجعل في كل حملة طريقة سهلة للإيقاف — فجملة مثل «للإيقاف اكتب: إيقاف» تقلّل البلاغات كثيرًا.' : 'Give every campaign an easy way out — a line like "reply STOP to opt out" cuts reports sharply.',
			'do_not_disturb_on'
		);
	}
}
