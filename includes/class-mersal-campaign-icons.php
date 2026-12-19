<?php
/**
 * Inline SVG icon set + a tiny swap script.
 *
 * The design uses Material Symbols (an icon FONT loaded from Google Fonts).
 * On many servers that font is blocked/unavailable, so icons render as their
 * literal names ("dashboard", "menu_open", …). To make the plugin bulletproof
 * we ship the icons as inline SVGs and swap them in with a small inline script
 * (no external dependency, works offline).
 *
 * Markup stays `<span class="mi">name</span>`; the script replaces the text
 * with the matching SVG. `window.MCAMPicons.set(el,name)` lets JS swap icons.
 *
 * @package Mersal_Campaign
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mersal_Campaign_Icons {

	/**
	 * name => inner SVG markup (drawn on a 0 0 24 24 grid, stroke = currentColor).
	 *
	 * @return array
	 */
	public static function map() {
		return array(
			'dashboard'              => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
			'tune'                   => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
			'mail'                   => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 5L2 7"/>',
			'alternate_email'        => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 5L2 7"/>',
			'mark_email_unread'      => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 5L2 7"/><circle cx="19" cy="5" r="3" fill="currentColor" stroke="none"/>',
			'outgoing_mail'          => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
			'smartphone'             => '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
			'g_translate'            => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
			'language'               => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
			'pin'                    => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
			'qr_code_2'              => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><line x1="14" y1="14" x2="14" y2="17.5"/><line x1="17.5" y1="14" x2="21" y2="14"/><line x1="17.5" y1="17.5" x2="21" y2="17.5"/><line x1="14" y1="21" x2="17.5" y2="21"/><line x1="21" y1="17.5" x2="21" y2="21"/>',
			'hub'                    => '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="4" r="1.6"/><circle cx="4" cy="18" r="1.6"/><circle cx="20" cy="18" r="1.6"/><line x1="12" y1="7" x2="12" y2="9"/><line x1="10" y1="14" x2="5.6" y2="16.6"/><line x1="14" y1="14" x2="18.4" y2="16.6"/>',
			'chat'                   => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/>',
			'sms'                    => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/><line x1="8.5" y1="11" x2="8.51" y2="11"/><line x1="12" y1="11" x2="12.01" y2="11"/><line x1="15.5" y1="11" x2="15.51" y2="11"/>',
			'list_alt'               => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
			'shield'                 => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
			'verified_user'          => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
			'verified'               => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
			'palette'                => '<circle cx="13.5" cy="6.5" r="1.3"/><circle cx="17.5" cy="10.5" r="1.3"/><circle cx="8.5" cy="7.5" r="1.3"/><circle cx="6.5" cy="12.5" r="1.3"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.4-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.4c2.5 0 4.6-2 4.6-4.6C22 6 17.5 2 12 2z"/>',
			'brush'                  => '<path d="M9.06 11.9l8.07-8.06a2.85 2.85 0 1 1 4.03 4.03l-8.06 8.08"/><path d="M7.07 14.94c-1.66 0-3 1.35-3 3.02 0 1.33-2.5 1.52-2 2.02 1.08 1.1 2.49 2.02 4 2.02 2.2 0 4-1.8 4-4.04a3.01 3.01 0 0 0-3-3.02z"/>',
			'search'                 => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
			'menu_open'              => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="15" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
			'chevron_right'          => '<polyline points="9 18 15 12 9 6"/>',
			'arrow_forward'          => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
			'arrow_back'             => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
			'dark_mode'              => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
			'light_mode'             => '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',
			'help'                   => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
			'bolt'                   => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
			'download'               => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
			'history'                => '<path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l4 2"/>',
			'rocket_launch'          => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/>',
			'code_blocks'            => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
			'construction'           => '<path d="M14.7 6.3a4 4 0 0 0-5.6 5.6l-6.4 6.4a2 2 0 1 0 2.8 2.8l6.4-6.4a4 4 0 0 0 5.6-5.6l-2.6 2.6-2.1-.5-.5-2.1z"/>',
			'info'                   => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
			'save'                   => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
			'check'                  => '<polyline points="20 6 9 17 4 12"/>',
			'check_circle'           => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
			'radio_button_unchecked' => '<circle cx="12" cy="12" r="9"/>',
			'inbox'                  => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
			'group'                  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'alt_route'              => '<circle cx="6" cy="19" r="2.5"/><circle cx="18" cy="5" r="2.5"/><path d="M6 16.5V9a4 4 0 0 1 4-4h4"/><path d="m14 8 3-3-3-3"/>',
			'edit'                   => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z"/>',
			// Telegram's paper plane, stroked to match the rest of the set.
			'telegram'               => '<path d="M21.5 4.5 2.8 11.4c-.8.3-.8 1.4 0 1.7l4.6 1.6 1.7 5c.2.7 1.1.9 1.6.3l2.4-2.7 4.6 3.4c.6.4 1.4.1 1.6-.6l3.1-14.4c.2-.8-.6-1.5-1.4-1.2Z"/><path d="m7.4 14.7 11-8.2-8.3 9.6"/>',
			'send'                   => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
			'refresh'                => '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
			'schedule'               => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
			'person'                 => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			'error'                  => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
			'add'                    => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
			'auto_awesome'           => '<path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8L12 3z"/><path d="M19 14l.7 1.8 1.8.7-1.8.7L19 19l-.7-1.8-1.8-.7 1.8-.7L19 14z"/>',
			'badge'                  => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M5.5 16.5a3.5 3.5 0 0 1 7 0"/><line x1="15" y1="9" x2="18" y2="9"/><line x1="15" y1="13" x2="18" y2="13"/>',
			'block'                  => '<circle cx="12" cy="12" r="9"/><line x1="5.6" y1="5.6" x2="18.4" y2="18.4"/>',
			'campaign'               => '<path d="M3 11v2a1 1 0 0 0 1 1h2.5l5 3.5v-13L6.5 10H4a1 1 0 0 0-1 1z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 6a9 9 0 0 1 0 12"/>',
			'checklist'              => '<polyline points="3 6 4.2 7.2 6.5 4.8"/><polyline points="3 17 4.2 18.2 6.5 15.8"/><line x1="10" y1="6" x2="21" y2="6"/><line x1="10" y1="12" x2="21" y2="12"/><line x1="10" y1="17" x2="21" y2="17"/>',
			'dialpad'                => '<circle cx="6" cy="6" r="1.3" fill="currentColor" stroke="none"/><circle cx="12" cy="6" r="1.3" fill="currentColor" stroke="none"/><circle cx="18" cy="6" r="1.3" fill="currentColor" stroke="none"/><circle cx="6" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="18" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="6" cy="18" r="1.3" fill="currentColor" stroke="none"/><circle cx="12" cy="18" r="1.3" fill="currentColor" stroke="none"/><circle cx="18" cy="18" r="1.3" fill="currentColor" stroke="none"/><circle cx="12" cy="22" r="1.3" fill="currentColor" stroke="none"/>',
			'expand_more'            => '<polyline points="6 9 12 15 18 9"/>',
			'height'                 => '<line x1="12" y1="3" x2="12" y2="21"/><polyline points="8 7 12 3 16 7"/><polyline points="8 17 12 21 16 17"/>',
			'how_to_vote'            => '<path d="M3 14h18v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z"/><path d="M7.2 14 8 5l8.8 1.5-1 7.5"/><polyline points="10.5 8.5 12 10 15 6.5"/>',
			'image'                  => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
			'insights'               => '<path d="M4 4v16h16"/><polyline points="7 14 10.5 9.5 13.5 12.5 17.5 6.5"/>',
			'link'                   => '<path d="M10 13a5 5 0 0 0 7.07 0l2.83-2.83a5 5 0 0 0-7.07-7.07L11 4.93"/><path d="M14 11a5 5 0 0 0-7.07 0L4.1 13.83a5 5 0 0 0 7.07 7.07L12.95 19.6"/>',
			'link_off'               => '<path d="M9 17H7.5a5 5 0 0 1 0-10H9"/><path d="M15 7h1.5a5 5 0 0 1 3.6 8.5"/><line x1="8.5" y1="12" x2="13" y2="12"/><line x1="3" y1="3" x2="21" y2="21"/>',
			'local_fire_department'  => '<path d="M12 2C9 6 7 8.5 7 12.5a5 5 0 0 0 10 0c0-1.7-.6-3.1-1.6-4.3.2 1.3-.5 2.3-1.4 2.3 1-2.9-.5-6.2-2-8.5z"/>',
			'login'                  => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>',
			'lock_reset'             => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.5-2"/><path d="M12 14.5v2l1.5 1"/>',
			'open_in_new'            => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
			'payments'               => '<rect x="2" y="7" width="15" height="10" rx="2"/><line x1="2" y1="11" x2="17" y2="11"/><path d="M7 21h13a2 2 0 0 0 2-2V9"/>',
			'person_add'             => '<path d="M14 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="8" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="16" y1="11" x2="22" y2="11"/>',
			'play_arrow'             => '<polygon points="7 4 20 12 7 20 7 4"/>',
			'public'                 => '<circle cx="12" cy="12" r="9"/><line x1="3" y1="12" x2="21" y2="12"/><path d="M12 3a14 14 0 0 1 3.6 9A14 14 0 0 1 12 21a14 14 0 0 1-3.6-9A14 14 0 0 1 12 3z"/>',
			'shopping_basket'        => '<path d="M3 10h18l-1.7 9.4a1 1 0 0 1-1 .6H5.7a1 1 0 0 1-1-.6L3 10z"/><path d="M8 10l2-6m6 6-2-6"/><line x1="10" y1="13.5" x2="10" y2="16.5"/><line x1="14" y1="13.5" x2="14" y2="16.5"/>',
			'shopping_cart'          => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h2l2.4 12.2a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 2-1.6L22.5 7H6"/>',
			'speed'                  => '<path d="M4 16a8 8 0 1 1 16 0"/><line x1="12" y1="16" x2="16" y2="9.5"/><circle cx="12" cy="16" r="1.3" fill="currentColor" stroke="none"/>',
			'sync'                   => '<polyline points="21 4 21 10 15 10"/><path d="M21 10A9 9 0 0 0 6 6.3L3 9"/><polyline points="3 20 3 14 9 14"/><path d="M3 14a9 9 0 0 0 15 3.7L21 15"/>',
			'text_fields'            => '<path d="M4 7V5h16v2"/><line x1="12" y1="5" x2="12" y2="19"/><line x1="9" y1="19" x2="15" y2="19"/>',
			'upload'                 => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 9 12 4 17 9"/><line x1="12" y1="4" x2="12" y2="16"/>',
			'warning'                => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h16.9a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
			'web'                    => '<rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><circle cx="6" cy="6.5" r="0.6" fill="currentColor" stroke="none"/><circle cx="8.5" cy="6.5" r="0.6" fill="currentColor" stroke="none"/>',
			'workspace_premium'      => '<circle cx="12" cy="9" r="6"/><polyline points="8.5 13.8 7 22 12 19.3 17 22 15.5 13.8"/><polyline points="9.5 9 11 10.5 14.5 7"/>',
			'account_circle'         => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="3"/><path d="M6.5 18.5a5.5 5.5 0 0 1 11 0"/>',
			'auto_mode'              => '<circle cx="12" cy="12" r="3"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>',
			'autorenew'              => '<polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L1 14"/>',
			'celebration'            => '<path d="M8 2l1.5 3.5L13 7l-3.5 1.5L8 12 6.5 8.5 3 7l3.5-1.5L8 2z"/><path d="M16 4l1 2 2 1-2 1-1 2-1-2-2-1 2-1 1-2z"/><path d="M18 14l.8 1.8 1.8.8-1.8.8L18 19l-.8-1.8-1.8-.8 1.8-.8L18 14z"/><line x1="5" y1="18" x2="19" y2="18"/>',
			'chevron_left'           => '<polyline points="15 18 9 12 15 6"/>',
			'contactless'            => '<path d="M4 14a8 8 0 0 1 16 0"/><path d="M7 14a5 5 0 0 1 10 0"/><path d="M10 14a2 2 0 0 1 4 0"/><circle cx="12" cy="14" r="0.8" fill="currentColor" stroke="none"/>',
			'credit_card'            => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><line x1="6" y1="15" x2="10" y2="15"/>',
			'devices'                => '<rect x="2" y="6" width="14" height="12" rx="2"/><rect x="8" y="3" width="14" height="10" rx="2"/><line x1="9" y1="16" x2="9.01" y2="16"/>',
			'dns'                    => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
			'extension'              => '<path d="M12 2a3 3 0 0 0-3 3v1H7a3 3 0 0 0 0 6h2v1a3 3 0 0 0 6 0v-1h2a3 3 0 0 0 0-6h-2V5a3 3 0 0 0-3-3z"/>',
			'flag'                   => '<path d="M4 4v16"/><path d="M4 4h11l-2 3 2 3H4"/>',
			'format_align_left'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="15" y2="12"/><line x1="3" y1="18" x2="18" y2="18"/>',
			'format_align_right'     => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="9" y1="12" x2="21" y2="12"/><line x1="6" y1="18" x2="21" y2="18"/>',
			'forum'                  => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/><path d="M8 10h8M8 14h5"/>',
			'local_shipping'         => '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7v-6z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
			'lock'                   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
			'logout'                 => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
			'my_location'            => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="9"/>',
			'phone_iphone'           => '<rect x="6" y="2" width="12" height="20" rx="2.5"/><line x1="12" y1="18" x2="12.01" y2="18"/><line x1="10" y1="5" x2="14" y2="5"/>',
			'rule'                   => '<path d="M4 4h16v4H4z"/><path d="M4 10h10v4H4z"/><path d="M4 16h6v4H4z"/><polyline points="17 11 19 13 23 9"/>',
			'swap_horiz'             => '<polyline points="8 7 3 12 8 17"/><polyline points="16 7 21 12 16 17"/><line x1="3" y1="12" x2="21" y2="12"/>',
			'system_update_alt'      => '<path d="M12 3v10"/><polyline points="8 9 12 13 16 9"/><path d="M5 21h14a2 2 0 0 0 2-2v-4H3v4a2 2 0 0 0 2 2z"/>',
			'toggle_on'              => '<rect x="2" y="7" width="20" height="10" rx="5"/><circle cx="16" cy="12" r="3" fill="currentColor" stroke="none"/>',
			'wallet'                 => '<path d="M3 7h15a3 3 0 0 1 3 3v1H6a3 3 0 0 0 0 6h15v1a3 3 0 0 1-3 3H3z"/><circle cx="17" cy="13" r="1.2" fill="currentColor" stroke="none"/>',
			'add_circle'             => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/>',
			'close'                  => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
			'content_copy'           => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'delete'                 => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/>',
			'drag_indicator'         => '<circle cx="9" cy="5" r="1.4" fill="currentColor" stroke="none"/><circle cx="9" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="9" cy="19" r="1.4" fill="currentColor" stroke="none"/><circle cx="15" cy="5" r="1.4" fill="currentColor" stroke="none"/><circle cx="15" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="15" cy="19" r="1.4" fill="currentColor" stroke="none"/>',
			'fiber_new'              => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
			'mark_email_read'        => '<path d="M21.5 12V6a2 2 0 0 0-2-2h-15a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2H12"/><path d="m21.5 8-9 5-9-5"/><path d="m15 19 2 2 4-4"/>',
			'notifications'          => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
			'notifications_active'   => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/><path d="M2 8a10 10 0 0 1 2-5"/><path d="M22 8a10 10 0 0 0-2-5"/>',
			'visibility'             => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
			'call'                   => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
			'progress_activity'      => '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>',
			'security'               => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2"/><line x1="12" y1="12" x2="12" y2="15"/>',
			'send_to_mobile'         => '<rect x="4" y="2" width="12" height="20" rx="2"/><line x1="10" y1="18" x2="10.01" y2="18"/><line x1="14" y1="9" x2="22" y2="9"/><polyline points="19 6 22 9 19 12"/>',
			'groups'                 => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'pause'                  => '<rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/>',
			'upload_file'            => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><polyline points="9 15 12 12 15 15"/>',
			'lock_open'              => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>',
			'apps'                   => '<circle cx="5" cy="5" r="1.6" fill="currentColor" stroke="none"/><circle cx="12" cy="5" r="1.6" fill="currentColor" stroke="none"/><circle cx="19" cy="5" r="1.6" fill="currentColor" stroke="none"/><circle cx="5" cy="12" r="1.6" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"/><circle cx="19" cy="12" r="1.6" fill="currentColor" stroke="none"/><circle cx="5" cy="19" r="1.6" fill="currentColor" stroke="none"/><circle cx="12" cy="19" r="1.6" fill="currentColor" stroke="none"/><circle cx="19" cy="19" r="1.6" fill="currentColor" stroke="none"/>',
			'webhook'                => '<circle cx="6" cy="17" r="3"/><circle cx="18" cy="17" r="3"/><circle cx="12" cy="6" r="3"/><path d="m13.5 8.5 3 6"/><path d="M9 17h6"/><path d="m10.5 8.5-3 6"/>',
			'shopping_bag'           => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>',
			'ad_units'               => '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/>',
			'article'                => '<rect x="4" y="3" width="16" height="18" rx="2"/><line x1="8" y1="8" x2="16" y2="8"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="13" y2="16"/>',
			'copyright'              => '<circle cx="12" cy="12" r="10"/><path d="M15 9.35a4 4 0 1 0 0 5.3"/>',
			'edit_note'              => '<line x1="3" y1="6" x2="13" y2="6"/><line x1="3" y1="10" x2="13" y2="10"/><line x1="3" y1="14" x2="9" y2="14"/><path d="M18.5 8.5a2.12 2.12 0 0 1 3 3L14 19l-4 1 1-4z"/>',
			'fact_check'             => '<rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="9" x2="11" y2="9"/><line x1="7" y1="13" x2="11" y2="13"/><polyline points="14 12 16 14 19 10"/>',
			'filter_alt'             => '<polygon points="22 3 2 3 10 12.5 10 19 14 21 14 12.5 22 3"/>',
			'folder'                 => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
			'grid_view'              => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'horizontal_rule'        => '<line x1="4" y1="12" x2="20" y2="12"/>',
			'lan'                    => '<rect x="9" y="2" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="16" y="16" width="6" height="6" rx="1"/><line x1="12" y1="8" x2="12" y2="12"/><path d="M5 16v-4h14v4"/>',
			'notes'                  => '<line x1="3" y1="7" x2="21" y2="7"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="17" x2="13" y2="17"/>',
			'open_in_full'           => '<polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/>',
			'percent'                => '<line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
			'production_quantity_limits' => '<circle cx="9" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/><path d="M3 4h2l2.4 12h10.2l1.9-7"/><line x1="12" y1="2" x2="12" y2="8"/><line x1="12" y1="11" x2="12.01" y2="11"/>',
			'radar'                  => '<circle cx="12" cy="12" r="2"/><path d="M16.9 7.1A7 7 0 1 0 19 12"/><path d="M19.1 4.9A10 10 0 1 0 22 12"/><line x1="12" y1="12" x2="19.1" y2="4.9"/>',
			'receipt_long'           => '<path d="M6 2h12v20l-2-1.5-2 1.5-2-1.5L10 22l-2-1.5L6 22z"/><line x1="9" y1="7" x2="15" y2="7"/><line x1="9" y1="11" x2="15" y2="11"/>',
			'science'                => '<path d="M10 2v6.5L4.2 17.4A2 2 0 0 0 6 20.5h12a2 2 0 0 0 1.8-3.1L14 8.5V2"/><line x1="8.5" y1="2" x2="15.5" y2="2"/><line x1="6.5" y1="14" x2="17.5" y2="14"/>',
			'sell'                   => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
			'share'                  => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/>',
			'shield_person'          => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="10" r="2.2"/><path d="M8.3 16.3a3.8 3.8 0 0 1 7.4 0"/>',
			'smart_button'           => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M12 9l.8 2.2L15 12l-2.2.8L12 15l-.8-2.2L9 12l2.2-.8L12 9z"/>',
			'smart_toy'              => '<rect x="4" y="8" width="16" height="12" rx="2"/><circle cx="9" cy="13" r="1" fill="currentColor" stroke="none"/><circle cx="15" cy="13" r="1" fill="currentColor" stroke="none"/><line x1="9" y1="17" x2="15" y2="17"/><line x1="12" y1="8" x2="12" y2="5"/><circle cx="12" cy="3.5" r="1.5"/><line x1="2" y1="13" x2="2" y2="16"/><line x1="22" y1="13" x2="22" y2="16"/>',
			'support_agent'          => '<path d="M4 12a8 8 0 0 1 16 0"/><rect x="2" y="12" width="4" height="6" rx="1.6"/><rect x="18" y="12" width="4" height="6" rx="1.6"/><path d="M20 18a3 3 0 0 1-3 3h-3"/>',
			'table_rows'             => '<rect x="3" y="4" width="18" height="4.4" rx="1"/><rect x="3" y="9.8" width="18" height="4.4" rx="1"/><rect x="3" y="15.6" width="18" height="4.4" rx="1"/>',
			'task_alt'               => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="9 11.5 12 14.5 22 4.5"/>',
			'translate'              => '<path d="M3 5h8"/><path d="M7 3v2c0 4.5-2 7.5-5 9.5"/><path d="M4.5 8.5c1.3 2.8 3.6 5 6.5 6"/><path d="m12 21 4.5-10L21 21"/><path d="M13.6 17.5h5.8"/>',
			'travel_explore'         => '<path d="M19.5 11a8.5 8.5 0 1 0-8.5 8.5"/><path d="M3.4 8.5h15.7"/><path d="M3.4 13.5h8.1"/><circle cx="17.5" cy="17.5" r="3"/><line x1="21.5" y1="21.5" x2="19.7" y2="19.7"/>',
			'vertical_align_top'     => '<line x1="4" y1="4" x2="20" y2="4"/><line x1="12" y1="20" x2="12" y2="8"/><polyline points="8 12 12 8 16 12"/>',
			'view_agenda'            => '<rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/>',
			'widgets'                => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="14.7" y="1.7" width="6.6" height="6.6" rx="1" transform="rotate(45 18 5)"/>',
			'arrow_upward'           => '<line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>',
			'arrow_downward'         => '<line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/>',
			'restart_alt'            => '<path d="M3 12a9 9 0 1 0 3-6.7"/><polyline points="3 4 3 10 9 10"/>',
			'shuffle'                => '<polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/>',
			'today'                  => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><rect x="7" y="13" width="4" height="4" rx=".5"/>',
			'repeat'                 => '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
			'push_pin'               => '<line x1="12" y1="17" x2="12" y2="22"/><path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h1a2 2 0 0 0 0-4H8a2 2 0 0 0 0 4h1v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24z"/>',
			'code'                   => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
			'forward_to_inbox'       => '<path d="M22 13V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8"/><path d="m22 7-10 5L2 7"/><path d="M16 19h6"/><path d="m19 16 3 3-3 3"/>',
			'health_and_safety'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="14"/><line x1="9" y1="11" x2="15" y2="11"/>',
			'router'                 => '<rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="18" x2="6.01" y2="18"/><line x1="10" y1="18" x2="10.01" y2="18"/><line x1="15" y1="10" x2="17" y2="14"/><path d="M17.84 7.17a4 4 0 0 0-5.66 0"/><path d="M20.66 4.34a8 8 0 0 0-11.31 0"/>',
			'waving_hand'            => '<path d="M18 11V6a2 2 0 0 0-4 0v5"/><path d="M14 10V4a2 2 0 0 0-4 0v6"/><path d="M10 10.5V6a2 2 0 0 0-4 0v8"/><path d="M18 8a2 2 0 1 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"/>',
			'storefront'             => '<path d="M3 9l1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/><path d="M10 20v-5h4v5"/>',
			'whatsapp'               => '<path fill="currentColor" stroke="none" d="M12.04 2.02c-5.5 0-9.96 4.46-9.96 9.96 0 1.76.46 3.48 1.34 5L2 22l5.14-1.35a9.9 9.9 0 0 0 4.9 1.28h.01c5.5 0 9.96-4.46 9.96-9.96 0-2.66-1.04-5.16-2.92-7.04A9.9 9.9 0 0 0 12.04 2.02zm0 1.82c2.16 0 4.19.84 5.72 2.37a8.06 8.06 0 0 1 2.37 5.72c0 4.57-3.72 8.28-8.29 8.28h-.01a8.23 8.23 0 0 1-4.19-1.15l-.3-.18-3.05.8.81-2.97-.2-.31a8.21 8.21 0 0 1-1.26-4.37c0-4.57 3.72-8.28 8.29-8.28zm-4.6 4.52c-.22 0-.57.08-.87.4-.3.33-1.15 1.12-1.15 2.73 0 1.61 1.17 3.17 1.34 3.39.16.22 2.3 3.52 5.58 4.79.78.3 1.38.48 1.86.62.78.25 1.49.21 2.05.13.63-.09 1.93-.79 2.2-1.55.27-.76.27-1.42.19-1.55-.08-.13-.3-.22-.63-.38-.33-.16-1.93-.95-2.23-1.06-.3-.11-.52-.16-.74.17-.22.33-.85 1.06-1.04 1.28-.19.22-.38.25-.71.08-.33-.16-1.38-.51-2.63-1.62-.97-.87-1.63-1.94-1.82-2.27-.19-.33-.02-.5.14-.67.15-.15.33-.38.49-.58.16-.19.22-.33.33-.55.11-.22.06-.41-.03-.58-.08-.16-.74-1.78-1.01-2.44-.27-.64-.54-.56-.74-.57l-.63-.01z"/>',
			'content_paste'          => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/>',
			'_default'               => '<circle cx="12" cy="12" r="3"/>',
		);
	}

	/**
	 * Inline JS: defines the icon map, exposes window.MCAMPicons, and swaps all
	 * `.mi` spans on load (and on demand).
	 *
	 * @return string
	 */
	public static function inline_script() {
		$json = wp_json_encode( self::map() );
		$js   = <<<'JS'
(function(){
  var ICONS = __MCAMP_ICONS__;
  // Every Mersal plugin ships this same icon system. On a page that hosts more
  // than one (the unified Mersal Suite screen, wizard steps), each script used
  // to swap every .mi on the page: the first drew the SVG, the next one found
  // no text left and drew its placeholder circle over it. Now the icon name is
  // kept in data-mi, recovered from any sibling's marker, and every sibling's
  // marker is set once an icon is drawn — so older versions skip it too.
  var PEERS = ['mnotif', 'motp', 'mcamp', 'msmtp'];
  function known(name){ return name !== '_default' && Object.prototype.hasOwnProperty.call(ICONS, name); }
  function svgFor(name){
    var inner = known(name) ? ICONS[name] : ICONS['_default'];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'+inner+'</svg>';
  }
  function nameOf(el){
    var n = el.getAttribute('data-mi');
    if (n) return n;
    for (var i = 0; i < PEERS.length; i++) {
      n = el.getAttribute('data-' + PEERS[i] + '-ic');
      if (n) return n;
    }
    if (el.querySelector('svg')) return '';
    return (el.textContent || '').trim();
  }
  function draw(el, name){
    el.innerHTML = svgFor(name);
    el.setAttribute('data-mi', name);
    for (var i = 0; i < PEERS.length; i++) {
      el.setAttribute('data-' + PEERS[i] + '-ic', name);
      el.classList.add(PEERS[i] + '-iconized');
    }
    el.classList.add('mi-drawn');
    if (known(name)) el.removeAttribute('data-mi-fallback'); else el.setAttribute('data-mi-fallback', '1');
  }
  function swap(scope){
    var nodes = (scope || document).querySelectorAll('.mi');
    for (var i = 0; i < nodes.length; i++) {
      var el = nodes[i], name = nameOf(el);
      if (!name) continue;
      // Already drawn by a sibling with the same version of this fix: keep it,
      // unless that sibling only had the placeholder and this map knows better.
      if (el.classList.contains('mi-drawn') && el.getAttribute('data-mi') === name && !(el.hasAttribute('data-mi-fallback') && known(name))) continue;
      draw(el, name);
    }
  }
  window.MCAMPicons = {
    swap: swap,
    set: function(el, name){ if (el) draw(el, name); }
  };
  if (document.readyState !== 'loading') swap();
  else document.addEventListener('DOMContentLoaded', function(){ swap(); });
})();
JS;
		return str_replace( '__MCAMP_ICONS__', $json, $js );
	}
}
