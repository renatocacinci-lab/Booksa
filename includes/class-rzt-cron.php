<?php
/**
 * Podsjetnici putem WP Crona.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Šalje podsjetnike prije termina.
 */
class RZT_Cron {

	const HOOK = 'rzt_send_reminders';

	/**
	 * Registracija.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send_reminders' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Zakazuje provjeru svakih sat vremena.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * Deaktivacija plugina.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Šalje podsjetnike za termine koji počinju unutar zadanog broja sati.
	 */
	public static function send_reminders() {
		global $wpdb;
		if ( ! RZT_Settings::get( 'reminder_enabled' ) ) {
			return;
		}
		$tz    = wp_timezone();
		$now   = new DateTimeImmutable( 'now', $tz );
		$until = $now->modify( '+' . (int) RZT_Settings::get( 'reminder_hours' ) . ' hours' );
		$t     = RZT_DB::table( 'appointments' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE status IN ('pending','approved') AND reminder_sent = 0 AND start_at > %s AND start_at <= %s", $now->format( 'Y-m-d H:i:s' ), $until->format( 'Y-m-d H:i:s' ) ) );

		foreach ( $ids as $id ) {
			// Označi prije slanja da se izbjegnu dupli podsjetnici ako cron zapne.
			$wpdb->update( $t, array( 'reminder_sent' => 1 ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
			RZT_Email::send_customer( (int) $id, 'reminder' );
		}
	}
}
