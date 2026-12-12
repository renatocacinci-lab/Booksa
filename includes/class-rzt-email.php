<?php
/**
 * E-mail obavijesti.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Slanje obavijesti klijentu, zaposleniku i administratoru.
 */
class RZT_Email {

	/**
	 * Obavijesti nakon nove rezervacije.
	 *
	 * @param int $id Termin.
	 */
	public static function appointment_created( $id ) {
		self::send_customer( $id, 'new' );

		$appt = RZT_DB::appointment( $id );
		if ( ! $appt ) {
			return;
		}
		$vars    = self::vars( $appt );
		$subject = self::fill( RZT_Settings::get( 'tpl_admin_subject' ), $vars );
		$body    = self::fill( RZT_Settings::get( 'tpl_admin_body' ), $vars );

		$to = array();
		if ( RZT_Settings::get( 'notify_admin' ) && is_email( RZT_Settings::get( 'admin_email' ) ) ) {
			$to[] = RZT_Settings::get( 'admin_email' );
		}
		if ( RZT_Settings::get( 'notify_staff' ) ) {
			$staff = RZT_DB::staff_member( $appt->staff_id );
			if ( $staff && is_email( $staff->email ) ) {
				$to[] = $staff->email;
			}
		}
		foreach ( array_unique( $to ) as $address ) {
			self::send( $address, $subject, $body, $appt->customer_email );
		}
	}

	/**
	 * E-mail klijentu prema predlošku.
	 *
	 * @param int    $id       Termin.
	 * @param string $template new|approved|cancelled|reminder.
	 * @return bool
	 */
	public static function send_customer( $id, $template ) {
		$appt = RZT_DB::appointment( $id );
		if ( ! $appt || ! is_email( $appt->customer_email ) ) {
			return false;
		}
		$vars    = self::vars( $appt );
		$subject = self::fill( RZT_Settings::get( "tpl_{$template}_subject" ), $vars );
		$body    = self::fill( RZT_Settings::get( "tpl_{$template}_body" ), $vars );
		return self::send( $appt->customer_email, $subject, $body );
	}

	/**
	 * Zamjenske vrijednosti za predloške.
	 *
	 * @param object $appt Termin.
	 * @return array
	 */
	public static function vars( $appt ) {
		$service  = RZT_DB::service( $appt->service_id );
		$staff    = RZT_DB::staff_member( $appt->staff_id );
		$tz       = wp_timezone();
		$start    = new DateTimeImmutable( $appt->start_at, $tz );
		$statuses = RZT_Settings::statuses();

		return array(
			'{ime}'              => $appt->customer_name,
			'{email}'            => $appt->customer_email,
			'{telefon}'          => $appt->customer_phone,
			'{napomena}'         => $appt->notes,
			'{usluga}'           => $service ? $service->name : '',
			'{zaposlenik}'       => $staff ? $staff->name : '',
			'{datum}'            => $start->format( 'd.m.Y.' ),
			'{vrijeme}'          => $start->format( 'H:i' ),
			'{cijena}'           => RZT_Settings::price( $appt->price ),
			'{osobe}'            => RZT_Booking::persons_label( $appt ),
			'{status}'           => $statuses[ $appt->status ] ?? $appt->status,
			'{link_otkazivanja}' => RZT_Booking::cancel_url( $appt ),
			'{tvrtka}'           => get_bloginfo( 'name' ),
		);
	}

	/**
	 * Popunjava predložak.
	 *
	 * @param string $tpl  Predložak.
	 * @param array  $vars Vrijednosti.
	 * @return string
	 */
	public static function fill( $tpl, array $vars ) {
		return strtr( (string) $tpl, $vars );
	}

	/**
	 * Šalje običan tekstualni e-mail.
	 *
	 * Ako je u postavkama upisan "E-mail pošiljatelja", koristi se i kao From
	 * i kao povratna adresa (envelope sender). Tako mail prolazi SPF/DMARC
	 * provjeru domene pošiljatelja.
	 *
	 * @param string $to       Primatelj.
	 * @param string $subject  Naslov.
	 * @param string $body     Tekst.
	 * @param string $reply_to Reply-To adresa.
	 * @return bool
	 */
	public static function send( $to, $subject, $body, $reply_to = '' ) {
		$from_name  = str_replace( array( "\r", "\n", '"' ), '', (string) RZT_Settings::get( 'from_name' ) );
		$from_email = sanitize_email( (string) RZT_Settings::get( 'from_email' ) );
		$headers    = array( 'Content-Type: text/plain; charset=UTF-8' );

		if ( is_email( $from_email ) ) {
			$headers[] = $from_name ? sprintf( 'From: "%s" <%s>', $from_name, $from_email ) : 'From: ' . $from_email;
		} else {
			$domain = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			if ( $from_name && $domain ) {
				$headers[] = sprintf( 'From: "%s" <wordpress@%s>', $from_name, $domain );
			}
			$from_email = '';
		}
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		$set_sender = static function ( $phpmailer ) use ( $from_email ) {
			if ( $from_email ) {
				$phpmailer->Sender = $from_email; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		};
		$log_error = static function ( $error ) {
			update_option(
				'rzt_last_mail_error',
				array(
					'time'    => current_time( 'mysql' ),
					'message' => is_wp_error( $error ) ? $error->get_error_message() : 'Nepoznata greška.',
				),
				false
			);
		};

		add_action( 'phpmailer_init', $set_sender );
		add_action( 'wp_mail_failed', $log_error );
		$sent = wp_mail( $to, wp_specialchars_decode( $subject ), $body, $headers );
		remove_action( 'phpmailer_init', $set_sender );
		remove_action( 'wp_mail_failed', $log_error );

		return (bool) $sent;
	}
}
