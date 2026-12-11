<?php
/**
 * Pomoćne funkcije za pristup bazi.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Nazivi tablica i jednostavni upiti.
 */
class RZT_DB {

	/**
	 * Puni naziv tablice.
	 *
	 * @param string $name Kratki naziv (services, staff, staff_services, hours, days_off, appointments).
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'rzt_' . $name;
	}

	/**
	 * Sve usluge.
	 *
	 * @param bool $only_active Samo aktivne.
	 * @return array
	 */
	public static function services( $only_active = false ) {
		global $wpdb;
		$t     = self::table( 'services' );
		$where = $only_active ? 'WHERE active = 1' : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( "SELECT * FROM {$t} {$where} ORDER BY position ASC, name ASC" );
	}

	/**
	 * Jedna usluga.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function service( $id ) {
		global $wpdb;
		$t = self::table( 'services' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
	}

	/**
	 * Svi zaposlenici.
	 *
	 * @param bool $only_active Samo aktivni.
	 * @return array
	 */
	public static function staff( $only_active = false ) {
		global $wpdb;
		$t     = self::table( 'staff' );
		$where = $only_active ? 'WHERE active = 1' : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( "SELECT * FROM {$t} {$where} ORDER BY position ASC, name ASC" );
	}

	/**
	 * Jedan zaposlenik.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function staff_member( $id ) {
		global $wpdb;
		$t = self::table( 'staff' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
	}

	/**
	 * ID-jevi usluga koje zaposlenik pruža.
	 *
	 * @param int $staff_id Zaposlenik.
	 * @return int[]
	 */
	public static function staff_service_ids( $staff_id ) {
		global $wpdb;
		$t = self::table( 'staff_services' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT service_id FROM {$t} WHERE staff_id = %d", $staff_id ) ) );
	}

	/**
	 * Aktivni zaposlenici koji pružaju uslugu.
	 *
	 * @param int $service_id Usluga.
	 * @return array
	 */
	public static function staff_for_service( $service_id ) {
		global $wpdb;
		$s  = self::table( 'staff' );
		$ss = self::table( 'staff_services' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT s.* FROM {$s} s INNER JOIN {$ss} ss ON ss.staff_id = s.id WHERE ss.service_id = %d AND s.active = 1 ORDER BY s.position ASC, s.name ASC", $service_id ) );
	}

	/**
	 * Radno vrijeme zaposlenika, indeksirano po danu u tjednu (1 = pon ... 7 = ned).
	 *
	 * @param int $staff_id Zaposlenik.
	 * @return array
	 */
	public static function working_hours( $staff_id ) {
		global $wpdb;
		$t    = self::table( 'hours' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE staff_id = %d", $staff_id ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->weekday ] = $row;
		}
		return $out;
	}

	/**
	 * Je li datum neradni dan za zaposlenika (ili za sve).
	 *
	 * @param int    $staff_id Zaposlenik.
	 * @param string $date     Y-m-d.
	 * @return bool
	 */
	public static function is_day_off( $staff_id, $date ) {
		global $wpdb;
		$t = self::table( 'days_off' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE day = %s AND ( staff_id = %d OR staff_id = 0 )", $date, $staff_id ) );
	}

	/**
	 * Zauzeti intervali zaposlenika na dan (neotkazani termini).
	 *
	 * @param int    $staff_id   Zaposlenik.
	 * @param string $date       Y-m-d.
	 * @param int    $exclude_id Termin koji se ne računa.
	 * @return array Lista [start_ts, end_ts, service_id, persons]; kraj uključuje pauzu nakon usluge.
	 */
	public static function busy_intervals( $staff_id, $date, $exclude_id = 0 ) {
		global $wpdb;
		$a    = self::table( 'appointments' );
		$day_start = $date . ' 00:00:00';
		$day_end   = $date . ' 23:59:59';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT service_id, start_at, end_at, buffer_after, adults, children FROM {$a} WHERE staff_id = %d AND id <> %d AND status IN ('pending','approved','done') AND start_at <= %s AND end_at >= %s", $staff_id, $exclude_id, $day_end, $day_start ) );
		$tz   = wp_timezone();
		$out  = array();
		foreach ( $rows as $row ) {
			$start = ( new DateTimeImmutable( $row->start_at, $tz ) )->getTimestamp();
			$end   = ( new DateTimeImmutable( $row->end_at, $tz ) )->getTimestamp() + ( (int) $row->buffer_after * 60 );
			$out[] = array( $start, $end, (int) $row->service_id, (int) $row->adults + (int) $row->children );
		}
		return $out;
	}

	/**
	 * Jedan termin.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function appointment( $id ) {
		global $wpdb;
		$t = self::table( 'appointments' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
	}

	/**
	 * Termin po tokenu za otkazivanje.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function appointment_by_token( $token ) {
		global $wpdb;
		$t = self::table( 'appointments' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $token ) );
	}
}
