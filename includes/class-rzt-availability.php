<?php
/**
 * Izračun slobodnih termina.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Računa slobodne termine za uslugu, zaposlenika i datum.
 *
 * Usluga s kapacitetom 1 zauzima zaposlenika cijelim terminom.
 * Usluga s kapacitetom > 1 (grupni termin) prima više rezervacija u isti
 * početak dok se ne popuni broj osoba; svaka druga rezervacija koja se
 * vremenski preklapa blokira termin.
 */
class RZT_Availability {

	/**
	 * Slobodni termini za uslugu na dan.
	 *
	 * @param int    $service_id Usluga.
	 * @param int    $staff_id   Zaposlenik, 0 = bilo tko.
	 * @param string $date       Y-m-d.
	 * @param int    $persons    Broj osoba.
	 * @return array Lista [ 'time' => 'H:i', 'free' => int, 'staff_ids' => int[] ].
	 */
	public static function slots( $service_id, $staff_id, $date, $persons = 1 ) {
		$service = RZT_DB::service( $service_id );
		if ( ! $service || ! $service->active || ! self::date_in_range( $date ) ) {
			return array();
		}

		$staff_list = RZT_DB::staff_for_service( $service_id );
		if ( $staff_id ) {
			$staff_list = array_filter(
				$staff_list,
				static function ( $s ) use ( $staff_id ) {
					return (int) $s->id === (int) $staff_id;
				}
			);
		}

		$by_time = array();
		foreach ( $staff_list as $staff ) {
			foreach ( self::staff_slots( $service, (int) $staff->id, $date, $persons ) as $time => $free ) {
				if ( ! isset( $by_time[ $time ] ) ) {
					$by_time[ $time ] = array(
						'time'      => $time,
						'free'      => 0,
						'staff_ids' => array(),
					);
				}
				$by_time[ $time ]['free']        = max( $by_time[ $time ]['free'], $free );
				$by_time[ $time ]['staff_ids'][] = (int) $staff->id;
			}
		}
		ksort( $by_time );
		return array_values( $by_time );
	}

	/**
	 * Slobodni termini jednog zaposlenika.
	 *
	 * @param object $service    Usluga.
	 * @param int    $staff_id   Zaposlenik.
	 * @param string $date       Y-m-d.
	 * @param int    $persons    Broj osoba.
	 * @param int    $exclude_id Termin koji se ne računa (uređivanje).
	 * @return array 'H:i' => broj slobodnih mjesta.
	 */
	public static function staff_slots( $service, $staff_id, $date, $persons = 1, $exclude_id = 0 ) {
		if ( RZT_DB::is_day_off( $staff_id, $date ) ) {
			return array();
		}
		$tz      = wp_timezone();
		$weekday = (int) ( new DateTimeImmutable( $date, $tz ) )->format( 'N' );
		$hours   = RZT_DB::working_hours( $staff_id );
		if ( empty( $hours[ $weekday ] ) ) {
			return array();
		}
		$earliest = time() + (int) RZT_Settings::get( 'min_lead_hours' ) * HOUR_IN_SECONDS;

		return self::compute(
			$date,
			$hours[ $weekday ],
			RZT_DB::busy_intervals( $staff_id, $date, $exclude_id ),
			(int) $service->duration,
			(int) $service->buffer_after,
			self::step( $service ),
			$earliest,
			$tz,
			(int) $service->id,
			(int) $service->capacity,
			$persons
		);
	}

	/**
	 * Korak ponude termina za uslugu.
	 *
	 * @param object $service Usluga.
	 * @return int Minute.
	 */
	public static function step( $service ) {
		$own = isset( $service->step ) ? (int) $service->step : 0;
		return max( 5, $own > 0 ? $own : (int) RZT_Settings::get( 'slot_step' ) );
	}

	/**
	 * Čista logika izračuna (bez baze) – lako za testiranje.
	 *
	 * @param string       $date       Y-m-d.
	 * @param object       $hours      Radno vrijeme (start_time, end_time, break_start, break_end).
	 * @param array        $busy       Zauzeća [start_ts, end_ts, service_id, persons].
	 * @param int          $duration   Trajanje usluge (min).
	 * @param int          $buffer     Pauza nakon usluge (min).
	 * @param int          $step       Korak (min).
	 * @param int          $earliest   Najraniji dopušteni početak (timestamp).
	 * @param DateTimeZone $tz         Vremenska zona.
	 * @param int          $service_id Usluga.
	 * @param int          $capacity   Kapacitet po terminu.
	 * @param int          $persons    Broj osoba nove rezervacije.
	 * @return array 'H:i' => slobodna mjesta.
	 */
	public static function compute( $date, $hours, $busy, $duration, $buffer, $step, $earliest, $tz, $service_id = 0, $capacity = 1, $persons = 1 ) {
		$to_ts = static function ( $time ) use ( $date, $tz ) {
			return ( new DateTimeImmutable( $date . ' ' . $time, $tz ) )->getTimestamp();
		};

		$work_start = $to_ts( $hours->start_time );
		$work_end   = $to_ts( $hours->end_time );
		if ( ! empty( $hours->break_start ) && ! empty( $hours->break_end ) && $hours->break_start !== $hours->break_end ) {
			$busy[] = array( $to_ts( $hours->break_start ), $to_ts( $hours->break_end ), 0, 0 );
		}

		$len  = $duration * 60;
		$need = self::needed( $capacity, $persons );
		$out  = array();

		for ( $t = $work_start; $t + $len <= $work_end; $t += $step * 60 ) {
			if ( $t < $earliest ) {
				continue;
			}
			$free = self::free_places( $busy, $t, $t + $len + $buffer * 60, $service_id, $capacity );
			if ( $free >= $need ) {
				$out[ wp_date( 'H:i', $t, $tz ) ] = $free;
			}
		}
		return $out;
	}

	/**
	 * Koliko mjesta treba rezervacija.
	 *
	 * @param int $capacity Kapacitet.
	 * @param int $persons  Osobe.
	 * @return int
	 */
	public static function needed( $capacity, $persons ) {
		return (int) $capacity > 1 ? max( 1, (int) $persons ) : 1;
	}

	/**
	 * Slobodna mjesta za termin [start, end) s obzirom na zauzeća.
	 *
	 * @param array $busy       Zauzeća [start, end, service_id, persons].
	 * @param int   $start      Početak (ts).
	 * @param int   $end        Kraj uključujući pauzu (ts).
	 * @param int   $service_id Usluga.
	 * @param int   $capacity   Kapacitet.
	 * @return int
	 */
	public static function free_places( array $busy, $start, $end, $service_id, $capacity ) {
		$capacity = max( 1, (int) $capacity );
		$used     = 0;
		foreach ( $busy as $b ) {
			if ( ! ( $start < $b[1] && $end > $b[0] ) ) {
				continue;
			}
			$same_group = $capacity > 1 && (int) $b[2] === (int) $service_id && (int) $b[0] === (int) $start;
			if ( ! $same_group ) {
				return 0;
			}
			$used += max( 1, (int) $b[3] );
		}
		return max( 0, $capacity - $used );
	}

	/**
	 * Je li datum unutar dopuštenog raspona rezervacije.
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function date_in_range( $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}
		$tz    = wp_timezone();
		$today = new DateTimeImmutable( 'today', $tz );
		$day   = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
		if ( ! $day ) {
			return false;
		}
		if ( self::in_closed_season( $date ) ) {
			return false;
		}
		$max  = $today->modify( '+' . (int) RZT_Settings::get( 'max_days_ahead' ) . ' days' );
		$open = (string) RZT_Settings::get( 'open_from' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $open ) && $date < $open ) {
			return false;
		}
		return ! RZT_Settings::get( 'bookings_paused' ) && $day >= $today && $day <= $max;
	}

	/**
	 * Je li datum u godišnjem razdoblju zatvaranja (npr. 1.11.–31.3., preko Nove godine).
	 *
	 * @param string $date Y-m-d.
	 * @param string $from MM-DD (zadano iz postavki).
	 * @param string $to   MM-DD (zadano iz postavki).
	 * @return bool
	 */
	public static function in_closed_season( $date, $from = null, $to = null ) {
		$from = null === $from ? (string) RZT_Settings::get( 'closed_from' ) : $from;
		$to   = null === $to ? (string) RZT_Settings::get( 'closed_to' ) : $to;
		if ( ! preg_match( '/^\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{2}-\d{2}$/', $to ) ) {
			return false;
		}
		$md = substr( $date, 5, 5 );
		if ( $from <= $to ) {
			return $md >= $from && $md <= $to;
		}
		return $md >= $from || $md <= $to;
	}

	/**
	 * Dani u mjesecu na koje postoji barem jedan slobodan termin.
	 *
	 * @param int    $service_id Usluga.
	 * @param int    $staff_id   Zaposlenik ili 0.
	 * @param string $month      Y-m.
	 * @param int    $persons    Broj osoba.
	 * @return string[] Datumi Y-m-d.
	 */
	public static function available_days( $service_id, $staff_id, $month, $persons = 1 ) {
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			return array();
		}
		$tz    = wp_timezone();
		$first = DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01', $tz );
		$days  = (int) $first->format( 't' );
		$out   = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$date = $first->modify( "+{$i} days" )->format( 'Y-m-d' );
			if ( self::date_in_range( $date ) && self::slots( $service_id, $staff_id, $date, $persons ) ) {
				$out[] = $date;
			}
		}
		return $out;
	}
}
