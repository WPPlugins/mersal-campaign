<?php
/**
 * The HTML the plugin's own markup builders may print.
 *
 * Some table cells and chips are assembled by helper methods that return a
 * string. Every such string is printed through wp_kses() with the list below,
 * so whatever a builder returns, only these tags and attributes reach the page:
 *
 *     echo wp_kses( $this->channel_chip( $c ), Mersal_Campaign_Kses::allowed() );
 *
 * Inline styles go through core's own CSS rules unchanged; this class adds no
 * filters.
 *
 * @package Mersal_Campaign
 */

defined( 'ABSPATH' ) || exit;

class Mersal_Campaign_Kses {

	/** @var array|null */
	private static $tags = null;

	/**
	 * Allowed tags and attributes, for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed() {
		if ( null === self::$tags ) {
			self::$tags = self::build();
		}
		return self::$tags;
	}

	/**
	 * @return array
	 */
	private static function build() {
		$global = array(
			'class'            => true,
			'id'               => true,
			'style'            => true,
			'title'            => true,
			'role'             => true,
			'dir'              => true,
			'lang'             => true,
			'hidden'           => true,
			'tabindex'         => true,
			'draggable'        => true,
			'data-*'           => true,
			'aria-hidden'      => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'aria-live'        => true,
			'aria-modal'       => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-pressed'     => true,
			'aria-selected'    => true,
			'aria-checked'     => true,
			'aria-current'     => true,
			'aria-disabled'    => true,
			'aria-haspopup'    => true,
			'aria-busy'        => true,
			'aria-invalid'     => true,
			'aria-required'    => true,
			'aria-valuenow'    => true,
			'aria-valuemin'    => true,
			'aria-valuemax'    => true,
		);

		$plain = array(
			'abbr', 'article', 'aside', 'b', 'bdi', 'bdo', 'blockquote', 'br', 'caption', 'code', 'dd', 'del',
			'details', 'div', 'dl', 'dt', 'em', 'fieldset', 'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3',
			'h4', 'h5', 'h6', 'header', 'hr', 'i', 'ins', 'kbd', 'legend', 'li', 'main', 'mark', 'nav', 'ol',
			'p', 'pre', 's', 'section', 'small', 'span', 'strong', 'sub', 'summary', 'sup', 'tbody', 'tfoot',
			'thead', 'tr', 'u', 'ul',
		);

		$tags = array();
		foreach ( $plain as $tag ) {
			$tags[ $tag ] = $global;
		}

		$tags['details']  = $global + array( 'open' => true );
		$tags['ol']       = $global + array( 'start' => true, 'reversed' => true, 'type' => true );
		$tags['table']    = $global + array( 'cellpadding' => true, 'cellspacing' => true, 'border' => true, 'width' => true );
		$tags['td']       = $global + array( 'colspan' => true, 'rowspan' => true, 'headers' => true, 'width' => true, 'align' => true );
		$tags['th']       = $tags['td'] + array( 'scope' => true );
		$tags['col']      = $global + array( 'span' => true, 'width' => true );
		$tags['colgroup'] = $tags['col'];
		$tags['a']        = $global + array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true, 'hreflang' => true );
		$tags['img']      = $global + array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true, 'decoding' => true, 'srcset' => true, 'sizes' => true );
		$tags['time']     = $global + array( 'datetime' => true );
		$tags['progress'] = $global + array( 'value' => true, 'max' => true );
		$tags['meter']    = $global + array( 'value' => true, 'min' => true, 'max' => true, 'low' => true, 'high' => true, 'optimum' => true );

		// Forms: settings screens, the sign-in card, verification panels.
		$field = array(
			'name'         => true,
			'value'        => true,
			'disabled'     => true,
			'readonly'     => true,
			'required'     => true,
			'form'         => true,
			'autocomplete' => true,
			'autofocus'    => true,
			'spellcheck'   => true,
		);
		$tags['form']     = $global + array( 'action' => true, 'method' => true, 'enctype' => true, 'novalidate' => true, 'autocomplete' => true, 'name' => true, 'target' => true, 'accept-charset' => true );
		$tags['label']    = $global + array( 'for' => true );
		$tags['output']   = $global + array( 'for' => true, 'name' => true );
		$tags['input']    = $global + $field + array(
			'type'        => true,
			'placeholder' => true,
			'checked'     => true,
			'min'         => true,
			'max'         => true,
			'step'        => true,
			'minlength'   => true,
			'maxlength'   => true,
			'size'        => true,
			'pattern'     => true,
			'inputmode'   => true,
			'accept'      => true,
			'multiple'    => true,
			'list'        => true,
			'enterkeyhint' => true,
		);
		$tags['textarea'] = $global + $field + array( 'placeholder' => true, 'rows' => true, 'cols' => true, 'minlength' => true, 'maxlength' => true, 'wrap' => true );
		$tags['select']   = $global + $field + array( 'multiple' => true, 'size' => true );
		$tags['option']   = $global + array( 'value' => true, 'selected' => true, 'disabled' => true, 'label' => true );
		$tags['optgroup'] = $global + array( 'label' => true, 'disabled' => true );
		$tags['datalist'] = $global;
		$tags['button']   = $global + $field + array( 'type' => true );

		// Inline SVG icons, QR codes and the Google logo.
		$paint = array(
			'fill'              => true,
			'fill-rule'         => true,
			'fill-opacity'      => true,
			'clip-rule'         => true,
			'clip-path'         => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-dasharray'  => true,
			'stroke-dashoffset' => true,
			'stroke-opacity'    => true,
			'opacity'           => true,
			'transform'         => true,
			'shape-rendering'   => true,
			'vector-effect'     => true,
		);
		$tags['svg']      = $global + $paint + array(
			'xmlns'               => true,
			'xmlns:xlink'         => true,
			'viewbox'             => true,
			'width'               => true,
			'height'              => true,
			'x'                   => true,
			'y'                   => true,
			'focusable'           => true,
			'preserveaspectratio' => true,
			'version'             => true,
		);
		$tags['g']        = $global + $paint;
		$tags['path']     = $global + $paint + array( 'd' => true, 'pathlength' => true );
		$tags['circle']   = $global + $paint + array( 'cx' => true, 'cy' => true, 'r' => true );
		$tags['ellipse']  = $global + $paint + array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true );
		$tags['rect']     = $global + $paint + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true );
		$tags['line']     = $global + $paint + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true );
		$tags['polyline'] = $global + $paint + array( 'points' => true );
		$tags['polygon']  = $tags['polyline'];
		$tags['text']     = $global + $paint + array( 'x' => true, 'y' => true, 'dx' => true, 'dy' => true, 'text-anchor' => true, 'font-size' => true, 'font-weight' => true, 'font-family' => true );
		$tags['tspan']    = $tags['text'];
		$tags['defs']     = $global;
		$tags['title']    = $global;
		$tags['clippath'] = $global + array( 'clippathunits' => true );
		$tags['mask']     = $global + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'maskunits' => true );
		$gradient         = $global + array( 'gradientunits' => true, 'gradienttransform' => true, 'spreadmethod' => true );
		$tags['lineargradient'] = $gradient + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true );
		$tags['radialgradient'] = $gradient + array( 'cx' => true, 'cy' => true, 'r' => true, 'fx' => true, 'fy' => true );
		$tags['stop']     = $global + array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true );
		$tags['use']      = $global + $paint + array( 'href' => true, 'xlink:href' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true );

		return $tags;
	}
}
