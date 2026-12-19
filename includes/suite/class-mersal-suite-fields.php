<?php
/**
 * Mersal Suite — shared settings fields.
 *
 * One properly-built editor for "a list of message wordings", used by every
 * Mersal plugin so the three of them look and behave the same.
 *
 * It replaces the arrangement these lists started life with: a single textarea
 * where wordings were separated by blank lines. That asked the shop to keep an
 * invisible convention in their head, gave no way to reorder or count anything,
 * and silently merged two wordings the moment somebody deleted a blank line.
 *
 * Like the rest of the Suite SDK this file ships inside every plugin and only
 * the newest copy is ever loaded.
 *
 * @package Mersal_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Mersal_Suite_Fields' ) ) {
	return;
}

/**
 * Shared settings fields.
 */
class Mersal_Suite_Fields {

	/** @var bool Whether the stylesheet and behaviour have been printed. */
	private static $printed = false;

	/**
	 * Render a message-list editor.
	 *
	 * @param array $args {
	 *     @type string $name         POST name; each row posts as `name[]`.
	 *     @type array  $items        Current wordings.
	 *     @type array  $defaults     The shipped set, offered as "restore".
	 *     @type string $title        Card title.
	 *     @type string $desc         Card subtitle.
	 *     @type string $icon         Material Symbols name.
	 *     @type string $hint         Footnote under the list.
	 *     @type string $lang         'ar' | 'en'.
	 *     @type int    $rows         Textarea rows.
	 *     @type array  $placeholders token => label chips that insert at the cursor.
	 *     @type string $pin_name     Optional radio name, to mark one wording as the one to use.
	 *     @type int    $pin_value    Currently pinned index.
	 *     @type int    $pin_offset   What index the first row counts as (default 0).
	 *     @type string $pin_label    Label on the pin control.
	 *     @type bool   $pin_hidden   Start the pin controls hidden (a mode switch reveals them).
	 *     @type int    $max          Most wordings allowed.
	 *     @type string $add_label    Label on the add button.
	 * }
	 */
	public static function message_list( array $args ) {
		$a = wp_parse_args(
			$args,
			array(
				'name'         => '',
				'items'        => array(),
				'defaults'     => array(),
				'title'        => '',
				'desc'         => '',
				'icon'         => 'forum',
				'hint'         => '',
				'lang'         => 'ar',
				'rows'         => 3,
				'placeholders' => array(),
				'pin_name'     => '',
				'pin_value'    => 0,
				'pin_offset'   => 0,
				'pin_label'    => '',
				'pin_hidden'   => false,
				'max'          => 20,
				'add_label'    => '',
			)
		);

		if ( '' === $a['name'] ) {
			return;
		}

		$ar    = 'ar' === $a['lang'];
		$items = array_values( array_filter( array_map( 'strval', (array) $a['items'] ), 'strlen' ) );
		if ( empty( $items ) ) {
			$items = array_values( (array) $a['defaults'] );
		}

		$uid = 'msl' . substr( md5( $a['name'] ), 0, 8 );
		$t   = self::strings( $ar );

		self::print_assets();
		?>
		<div class="ms-list" data-ms-list="<?php echo esc_attr( $uid ); ?>"
			data-ms-name="<?php echo esc_attr( $a['name'] ); ?>"
			data-ms-rows="<?php echo (int) $a['rows']; ?>"
			data-ms-max="<?php echo (int) $a['max']; ?>"
			data-ms-pin="<?php echo esc_attr( $a['pin_name'] ); ?>"
			data-ms-pin-offset="<?php echo (int) $a['pin_offset']; ?>"
			data-ms-confirm="<?php echo esc_attr( $t['confirm'] ); ?>">

			<div class="ms-list-head">
				<div class="ms-list-ico"><span class="mi msym"><?php echo esc_html( $a['icon'] ); ?></span></div>
				<div class="ms-list-t">
					<b><?php echo esc_html( $a['title'] ); ?></b>
					<?php if ( $a['desc'] ) : ?><span><?php echo esc_html( $a['desc'] ); ?></span><?php endif; ?>
				</div>
				<span class="ms-list-count" data-ms-count><?php echo esc_html( sprintf( $t['count'], count( $items ) ) ); ?></span>
			</div>

			<?php if ( ! empty( $a['placeholders'] ) ) : ?>
				<div class="ms-list-chips">
					<span class="ms-chips-l"><?php echo esc_html( $t['insert'] ); ?></span>
					<?php foreach ( $a['placeholders'] as $code => $label ) : ?>
						<button type="button" class="ms-chip" data-ms-chip="<?php echo esc_attr( $code ); ?>" title="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( trim( (string) $code, '{}' ) ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="ms-list-rows" data-ms-rows-box>
				<?php foreach ( $items as $i => $body ) : ?>
					<?php
					self::row(
						$a,
						$i,
						$body,
						$t,
						count( $items )
					);
					?>
				<?php endforeach; ?>
			</div>

			<div class="ms-list-empty" data-ms-empty<?php echo $items ? ' hidden' : ''; ?>>
				<span class="mi msym">inbox</span>
				<span><?php echo esc_html( $t['empty'] ); ?></span>
			</div>

			<div class="ms-list-foot">
				<button type="button" class="ms-btn primary" data-ms-add>
					<span class="mi msym">add</span><?php echo esc_html( $a['add_label'] ? $a['add_label'] : $t['add'] ); ?>
				</button>
				<?php if ( ! empty( $a['defaults'] ) ) : ?>
					<button type="button" class="ms-btn" data-ms-restore
						data-ms-defaults="<?php echo esc_attr( wp_json_encode( array_values( (array) $a['defaults'] ) ) ); ?>">
						<span class="mi msym">restart_alt</span><?php echo esc_html( $t['restore'] ); ?>
					</button>
				<?php endif; ?>
			</div>

			<?php if ( $a['hint'] ) : ?>
				<p class="ms-list-hint"><?php echo esc_html( $a['hint'] ); ?></p>
			<?php endif; ?>

			<?php
			// An empty list must still post something, or "delete them all" would
			// read as "field absent" and the sanitiser would keep the old values.
			?>
			<input type="hidden" name="<?php echo esc_attr( $a['name'] ); ?>[__present]" value="1">
		</div>
		<?php
	}

	/**
	 * One wording row.
	 *
	 * @param array  $a     Field args.
	 * @param int    $i     Index.
	 * @param string $body  Wording.
	 * @param array  $t     Strings.
	 * @param int    $total Row count.
	 */
	private static function row( array $a, $i, $body, array $t, $total ) {
		$pin_idx = (int) $a['pin_offset'] + (int) $i;
		?>
		<div class="ms-row" data-ms-row>
			<div class="ms-row-top">
				<span class="ms-row-n" data-ms-n><?php echo esc_html( sprintf( $t['nth'], $i + 1 ) ); ?></span>

				<?php if ( $a['pin_name'] ) : ?>
					<label class="ms-row-pin" data-ms-pin-wrap<?php echo $a['pin_hidden'] ? ' style="display:none;"' : ''; ?>>
						<input type="radio" name="<?php echo esc_attr( $a['pin_name'] ); ?>" value="<?php echo esc_attr( $pin_idx ); ?>" <?php checked( (int) $a['pin_value'], $pin_idx ); ?>>
						<span><?php echo esc_html( $a['pin_label'] ? $a['pin_label'] : $t['pin'] ); ?></span>
					</label>
				<?php endif; ?>

				<div class="ms-row-tools">
					<button type="button" class="ms-icon" data-ms-up title="<?php echo esc_attr( $t['up'] ); ?>"><span class="mi msym">arrow_upward</span></button>
					<button type="button" class="ms-icon" data-ms-down title="<?php echo esc_attr( $t['down'] ); ?>"><span class="mi msym">arrow_downward</span></button>
					<button type="button" class="ms-icon danger" data-ms-del title="<?php echo esc_attr( $t['remove'] ); ?>"><span class="mi msym">delete</span></button>
				</div>
			</div>
			<textarea class="ms-row-ta" rows="<?php echo (int) $a['rows']; ?>" name="<?php echo esc_attr( $a['name'] ); ?>[]" placeholder="<?php echo esc_attr( $t['ph'] ); ?>"><?php echo esc_textarea( $body ); ?></textarea>
		</div>
		<?php
	}

	/**
	 * UI strings.
	 *
	 * @param bool $ar Arabic?
	 * @return array<string,string>
	 */
	private static function strings( $ar ) {
		return $ar
			? array(
				'count'   => '%d صيغة',
				'nth'     => 'الصيغة %d',
				'add'     => 'إضافة صيغة',
				'restore' => 'استعادة الصيغ الجاهزة',
				'remove'  => 'حذف',
				'up'      => 'تحريك لأعلى',
				'down'    => 'تحريك لأسفل',
				'pin'     => 'استخدم هذه',
				'empty'   => 'لا توجد صيغ بعد — أضف واحدة أو استعِد الصيغ الجاهزة.',
				'ph'      => 'اكتب نص الرسالة…',
				'insert'  => 'إدراج:',
				'confirm' => 'استبدال كل الصيغ بالصيغ الجاهزة؟',
			)
			: array(
				'count'   => '%d wordings',
				'nth'     => 'Wording %d',
				'add'     => 'Add a wording',
				'restore' => 'Restore the ready-made set',
				'remove'  => 'Remove',
				'up'      => 'Move up',
				'down'    => 'Move down',
				'pin'     => 'Use this one',
				'empty'   => 'No wordings yet — add one, or restore the ready-made set.',
				'ph'      => 'Write the message…',
				'insert'  => 'Insert:',
				'confirm' => 'Replace every wording with the ready-made set?',
			);
	}

	/**
	 * Print the stylesheet and behaviour once per page.
	 */
	private static function print_assets() {
		if ( self::$printed ) {
			return;
		}
		self::$printed = true;
		Mersal_Suite::print_style( 'mersal-suite-fields', 'assets/fields.css' );
		Mersal_Suite::enqueue_script( 'mersal-suite-fields', 'assets/fields.js' );
	}
}
