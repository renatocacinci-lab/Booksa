<?php
/**
 * Kreiranje i promjena termina.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logika rezervacije.
 */
class RZT_Booking {

	/**
	 * Kreira termin.
	 *
	 * @param array $data {
	 *     @type int    $service_id
	 *     @type int    $staff_id       0 = bilo tko.
	 *     @type string $date           Y-m-d.
	 *     @type string $time           H:i.
	 *     @type string $customer_name
	 *     @type string $customer_email
	 *     @type string $customer_phone
	 *     @type string $notes
	 *     @type string $status         Samo za admina.
	 * }
	 * @param bool  $from_admin Admin unos: preskače provjeru dostupnosti i roka.
	 * @return int|WP_Error ID termina.
	 */
	public static function create( array $data, $from_admin = false ) {
		global $wpdb;

		$service_id = absint( $data['service_id'] ?? 0 );
		$staff_id   = absint( $data['staff_id'] ?? 0 );
		$date       = sanitize_text_field( $data['date'] ?? '' );
		$time       = sanitize_text_field( $data['time'] ?? '' );
		$name       = sanitize_text_field( $data['customer_name'] ?? '' );
		$email      = sanitize_email( $data['customer_email'] ?? '' );
		$phone      = sanitize_text_field( $data['customer_phone'] ?? '' );
		$notes      = sanitize_textarea_field( $data['notes'] ?? '' );

		$service = RZT_DB::service( $service_id );
		if ( ! $service ) {
			return new WP_Error( 'rzt_service', 'Odabrana usluga ne postoji.' );
		}
		$persons = self::persons( $service, $data['adults'] ?? 1, $data['children'] ?? 0 );
		if ( is_wp_error( $persons ) ) {
			return $persons;
		}
		list( $adults, $children ) = $persons;
		$total                     = $adults + $children;
		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'rzt_customer', 'Unesite ime i ispravnu e-mail adresu.' );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
			return new WP_Error( 'rzt_datetime', 'Neispravan datum ili vrijeme.' );
		}

		// Odabir zaposlenika i provjera dostupnosti.
		if ( $from_admin ) {
			if ( ! $staff_id || ! RZT_DB::staff_member( $staff_id ) ) {
				return new WP_Error( 'rzt_staff', 'Odaberite zaposlenika.' );
			}
		} else {
			$candidates = array();
			foreach ( RZT_Availability::slots( $service_id, $staff_id, $date, $total ) as $slot ) {
				if ( $slot['time'] === $time ) {
					$candidates = $slot['staff_ids'];
					break;
				}
			}
			if ( ! $candidates ) {
				return new WP_Error( 'rzt_unavailable', 'U odabranom terminu više nema dovoljno slobodnih mjesta. Odaberite drugi.' );
			}
			$staff_id = (int) $candidates[ array_rand( $candidates ) ];
		}

		$tz    = wp_timezone();
		$start = new DateTimeImmutable( $date . ' ' . $time, $tz );
		$end   = $start->modify( '+' . (int) $service->duration . ' minutes' );

		// Zaključavanje protiv istovremenih rezervacija istog zaposlenika.
		$lock = 'rzt_staff_' . $staff_id;
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );

		if ( $from_admin && empty( $data['ignore_conflict'] ) && self::has_conflict( $service, $staff_id, $start, $total ) ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			return new WP_Error( 'rzt_conflict', 'Termin je popunjen ili se preklapa s drugim terminom. Označite "Dopusti preklapanje" ako ga ipak želite upisati.' );
		}

		if ( ! $from_admin ) {
			$free_now   = RZT_Availability::staff_slots( $service, $staff_id, $date, $total );
			$still_free = isset( $free_now[ $time ] );
			if ( ! $still_free ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
				return new WP_Error( 'rzt_unavailable', 'Odabrani termin upravo je zauzet. Odaberite drugi.' );
			}
		}

		$statuses = RZT_Settings::statuses();
		$status   = $from_admin && isset( $data['status'], $statuses[ $data['status'] ] )
			? $data['status']
			: ( 'pending' === RZT_Settings::get( 'default_status' ) ? 'pending' : 'approved' );

		$ok = $wpdb->insert(
			RZT_DB::table( 'appointments' ),
			array(
				'service_id'     => $service_id,
				'staff_id'       => $staff_id,
				'start_at'       => $start->format( 'Y-m-d H:i:s' ),
				'end_at'         => $end->format( 'Y-m-d H:i:s' ),
				'buffer_after'   => (int) $service->buffer_after,
				'status'         => $status,
				'price'          => self::total_price( $service, $adults, $children ),
				'adults'         => $adults,
				'children'       => $children,
				'customer_name'  => $name,
				'customer_email' => $email,
				'customer_phone' => $phone,
				'notes'          => $notes,
				'internal_note'  => $from_admin ? sanitize_textarea_field( $data['internal_note'] ?? '' ) : '',
				'token'          => bin2hex( random_bytes( 20 ) ),
				'reminder_sent'  => 0,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s', '%f', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );

		if ( ! $ok ) {
			return new WP_Error( 'rzt_db', 'Rezervaciju nije bilo moguće spremiti.' );
		}

		$notify = ! $from_admin || ! empty( $data['notify'] );
		if ( $notify ) {
			RZT_Email::appointment_created( $id );
		}

		/**
		 * Nakon kreiranja termina.
		 *
		 * @param int  $id         ID termina.
		 * @param bool $from_admin Unos iz admina.
		 */
		do_action( 'rzt_appointment_created', $id, $from_admin );

		return $id;
	}

	/**
	 * Mijenja status termina i šalje odgovarajući e-mail.
	 *
	 * @param int    $id     Termin.
	 * @param string $status Novi status.
	 * @param bool   $notify Poslati e-mail klijentu.
	 * @return bool
	 */
	public static function set_status( $id, $status, $notify = true ) {
		global $wpdb;
		$appt = RZT_DB::appointment( $id );
		if ( ! $appt || ! array_key_exists( $status, RZT_Settings::statuses() ) || $appt->status === $status ) {
			return false;
		}
		$wpdb->update( RZT_DB::table( 'appointments' ), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );

		if ( $notify ) {
			if ( 'approved' === $status ) {
				RZT_Email::send_customer( $id, 'approved' );
			} elseif ( 'cancelled' === $status ) {
				RZT_Email::send_customer( $id, 'cancelled' );
			}
		}
		do_action( 'rzt_appointment_status_changed', $id, $status, $appt->status );
		return true;
	}

	/**
	 * Provjerava i normalizira broj osoba.
	 *
	 * @param object $service  Usluga.
	 * @param mixed  $adults   Odrasli.
	 * @param mixed  $children Djeca.
	 * @return array|WP_Error [ adults, children ].
	 */
	public static function persons( $service, $adults, $children ) {
		$adults   = max( 0, (int) $adults );
		$children = null === $service->price_child ? 0 : max( 0, (int) $children );
		$capacity = max( 1, (int) $service->capacity );
		if ( $capacity <= 1 ) {
			return array( max( 1, $adults ), $children );
		}
		if ( $adults + $children < 1 ) {
			return new WP_Error( 'rzt_persons', 'Upišite broj osoba.' );
		}
		if ( $adults + $children > $capacity ) {
			return new WP_Error( 'rzt_persons', sprintf( 'U jedan termin može najviše %d osoba.', $capacity ) );
		}
		return array( $adults, $children );
	}

	/**
	 * Ukupna cijena rezervacije.
	 *
	 * @param object $service  Usluga.
	 * @param int    $adults   Odrasli.
	 * @param int    $children Djeca.
	 * @return float
	 */
	public static function total_price( $service, $adults, $children ) {
		if ( (int) $service->capacity <= 1 && null === $service->price_child ) {
			return (float) $service->price;
		}
		$child = null === $service->price_child ? (float) $service->price : (float) $service->price_child;
		return round( $adults * (float) $service->price + $children * $child, 2 );
	}

	/**
	 * Je li termin popunjen ili se preklapa s drugim terminom zaposlenika.
	 *
	 * @param object            $service    Usluga.
	 * @param int               $staff_id   Zaposlenik.
	 * @param DateTimeImmutable $start      Početak.
	 * @param int               $persons    Broj osoba.
	 * @param int               $exclude_id Termin koji se ignorira (pri uređivanju).
	 * @return bool
	 */
	public static function has_conflict( $service, $staff_id, DateTimeImmutable $start, $persons = 1, $exclude_id = 0 ) {
		$busy  = RZT_DB::busy_intervals( $staff_id, $start->format( 'Y-m-d' ), $exclude_id );
		$ts    = $start->getTimestamp();
		$end   = $ts + ( (int) $service->duration + (int) $service->buffer_after ) * 60;
		$free  = RZT_Availability::free_places( $busy, $ts, $end, (int) $service->id, (int) $service->capacity );
		return $free < RZT_Availability::needed( (int) $service->capacity, $persons );
	}

	/**
	 * Tekst s brojem osoba.
	 *
	 * @param object $appt Termin.
	 * @return string
	 */
	public static function persons_label( $appt ) {
		$a = (int) $appt->adults;
		$c = (int) $appt->children;
		if ( ! $c ) {
			return (string) $a;
		}
		return sprintf( '%d (odrasli: %d, djeca: %d)', $a + $c, $a, $c );
	}

	/**
	 * Može li klijent još otkazati termin.
	 *
	 * @param object $appt Termin.
	 * @return bool
	 */
	public static function customer_can_cancel( $appt ) {
		if ( ! in_array( $appt->status, array( 'pending', 'approved' ), true ) ) {
			return false;
		}
		$start = ( new DateTimeImmutable( $appt->start_at, wp_timezone() ) )->getTimestamp();
		return $start - time() >= (int) RZT_Settings::get( 'cancel_limit_hours' ) * HOUR_IN_SECONDS;
	}

	/**
	 * Link za otkazivanje.
	 *
	 * @param object $appt Termin.
	 * @return string
	 */
	public static function cancel_url( $appt ) {
		return add_query_arg( 'rzt_otkazi', rawurlencode( $appt->token ), home_url( '/' ) );
	}
}
