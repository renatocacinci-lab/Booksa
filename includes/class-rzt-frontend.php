<?php
/**
 * Shortcode, Gutenberg blok i stranica za otkazivanje.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prikaz obrasca na stranici.
 */
class RZT_Frontend {

	/**
	 * Registracija.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_cancel' ) );
	}

	/**
	 * Skripte, shortcode i blok.
	 */
	public static function register() {
		wp_register_style( 'rzt-booking', RZT_URL . 'assets/css/booking.css', array(), RZT_VERSION );
		wp_register_script( 'rzt-booking', RZT_URL . 'assets/js/booking.js', array(), RZT_VERSION, true );

		add_shortcode( 'rezervacije', array( __CLASS__, 'shortcode' ) );

		wp_register_script(
			'rzt-block-editor',
			RZT_URL . 'blocks/booking-form/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-api-fetch' ),
			RZT_VERSION,
			true
		);
		register_block_type(
			RZT_DIR . 'blocks/booking-form',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Shortcode [rezervacije usluga="ID" zaposlenik="ID"].
	 *
	 * @param array $atts Atributi.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'usluga'     => 0,
				'zaposlenik' => 0,
			),
			$atts,
			'rezervacije'
		);
		return self::render( absint( $atts['usluga'] ), absint( $atts['zaposlenik'] ) );
	}

	/**
	 * Render za Gutenberg blok.
	 *
	 * @param array $attrs Atributi bloka.
	 * @return string
	 */
	public static function render_block( $attrs ) {
		return self::render( absint( $attrs['serviceId'] ?? 0 ), absint( $attrs['staffId'] ?? 0 ) );
	}

	/**
	 * HTML spremnik koji popunjava JavaScript.
	 *
	 * @param int $service_id Unaprijed odabrana usluga.
	 * @param int $staff_id   Unaprijed odabrani zaposlenik.
	 * @return string
	 */
	public static function render( $service_id = 0, $staff_id = 0 ) {
		wp_enqueue_style( 'rzt-booking' );
		wp_enqueue_script( 'rzt-booking' );

		static $localized = false;
		if ( ! $localized ) {
			wp_localize_script(
				'rzt-booking',
				'RZT',
				array(
					'api'        => esc_url_raw( rest_url( RZT_Rest::NS ) ),
					'privacyUrl' => esc_url_raw( (string) get_privacy_policy_url() ),
					'maxDays'    => (int) RZT_Settings::get( 'max_days_ahead' ),
					'currency'   => (string) RZT_Settings::get( 'currency' ),
				)
			);
			$localized = true;
		}

		return sprintf(
			'<div class="rzt-booking" data-service="%d" data-staff="%d"><noscript>Za rezervaciju je potreban JavaScript.</noscript><div class="rzt-loading">Učitavanje…</div></div>',
			(int) $service_id,
			(int) $staff_id
		);
	}

	/**
	 * Stranica za otkazivanje putem linka iz e-maila (?rzt_otkazi=TOKEN).
	 */
	public static function handle_cancel() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token je tajni ključ; potvrda ide kroz POST s nonceom.
		if ( empty( $_GET['rzt_otkazi'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['rzt_otkazi'] ) );
		$appt  = preg_match( '/^[a-f0-9]{40}$/', $token ) ? RZT_DB::appointment_by_token( $token ) : null;

		if ( ! $appt ) {
			self::page( 'Termin nije pronađen', '<p>Link nije ispravan ili je termin obrisan.</p>' );
		}

		$vars = RZT_Email::vars( $appt );
		$info = sprintf(
			'<p><strong>%s</strong><br>%s u %s<br>%s</p>',
			esc_html( $vars['{usluga}'] ),
			esc_html( $vars['{datum}'] ),
			esc_html( $vars['{vrijeme}'] ),
			esc_html( $vars['{zaposlenik}'] )
		);

		if ( 'cancelled' === $appt->status ) {
			self::page( 'Termin je već otkazan', $info );
		}

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			check_admin_referer( 'rzt_cancel_' . $appt->token );
			if ( RZT_Booking::customer_can_cancel( $appt ) ) {
				RZT_Booking::set_status( (int) $appt->id, 'cancelled', true );
				do_action( 'rzt_customer_cancelled', (int) $appt->id );
				self::page( 'Termin je otkazan', $info . '<p>Poslali smo vam potvrdu otkazivanja e-mailom.</p>' );
			}
		}

		if ( ! RZT_Booking::customer_can_cancel( $appt ) ) {
			self::page(
				'Otkazivanje nije moguće',
				$info . sprintf(
					'<p>Termin se može otkazati online najkasnije %d h prije početka. Molimo kontaktirajte nas izravno.</p>',
					(int) RZT_Settings::get( 'cancel_limit_hours' )
				)
			);
		}

		$form  = '<form method="post">' . wp_nonce_field( 'rzt_cancel_' . $appt->token, '_wpnonce', true, false );
		$form .= '<button type="submit" class="rzt-btn">Da, otkaži termin</button></form>';
		self::page( 'Otkazivanje termina', $info . '<p>Želite li otkazati ovaj termin?</p>' . $form );
	}

	/**
	 * Jednostavna samostalna stranica.
	 *
	 * @param string $title Naslov.
	 * @param string $html  Sadržaj (već escapean).
	 */
	private static function page( $title, $html ) {
		nocache_headers();
		$css = 'body{font-family:system-ui,sans-serif;background:#f5f6f8;margin:0;padding:40px 16px;color:#1f2328}'
			. '.box{max-width:460px;margin:0 auto;background:#fff;border-radius:12px;padding:28px;box-shadow:0 2px 12px rgba(0,0,0,.08)}'
			. 'h1{font-size:22px;margin:0 0 16px}.rzt-btn{background:#c0392b;color:#fff;border:0;border-radius:8px;padding:10px 18px;font-size:15px;cursor:pointer}'
			. 'a{color:#2563eb}';
		printf(
			'<!DOCTYPE html><html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>%1$s</title><style>%2$s</style></head><body><div class="box"><h1>%1$s</h1>%3$s<p><a href="%4$s">← Natrag na stranicu</a></p></div></body></html>',
			esc_html( $title ),
			$css, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- statički CSS.
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dijelovi su escapeani pri sastavljanju.
			esc_url( home_url( '/' ) )
		);
		exit;
	}
}
