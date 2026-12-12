<?php
/**
 * Postavke plugina.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Čitanje i zadane vrijednosti postavki.
 */
class RZT_Settings {

	const OPTION = 'rzt_settings';

	/**
	 * Zadane vrijednosti.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'slot_step'          => 15,
			'min_lead_hours'     => 2,
			'max_days_ahead'     => 60,
			'default_status'     => 'approved',
			'cancel_limit_hours' => 24,
			'currency'           => '€',
			'admin_email'        => get_option( 'admin_email' ),
			'notify_admin'       => 1,
			'notify_staff'       => 1,
			'reminder_enabled'   => 1,
			'reminder_hours'     => 24,
			'from_name'          => get_bloginfo( 'name' ),
			'from_email'         => '',
			'bookings_paused'    => 0,
			'paused_message'     => 'Online rezervacije trenutno nisu moguće. Pratite nas za informacije o početku sezone.',
			'open_from'          => '',
			'closed_from'        => '', // MM-DD, zatvoreno svake godine.
			'closed_to'          => '', // MM-DD.
			'success_message'    => 'Hvala! Vaša rezervacija je zaprimljena. Potvrdu smo poslali na vaš e-mail.',
			// Predlošci e-mailova. Oznake: {ime}, {usluga}, {osobe}, {zaposlenik}, {datum}, {vrijeme}, {cijena}, {status}, {link_otkazivanja}, {tvrtka}.
			'tpl_new_subject'      => 'Rezervacija zaprimljena: {usluga}, {datum} u {vrijeme}',
			'tpl_new_body'         => "Poštovani/a {ime},\n\nzaprimili smo vašu rezervaciju.\n\nUsluga: {usluga}\nZaposlenik: {zaposlenik}\nDatum: {datum}\nVrijeme: {vrijeme}\nOsobe: {osobe}\nCijena: {cijena}\nStatus: {status}\n\nAko trebate otkazati termin: {link_otkazivanja}\n\nLijep pozdrav,\n{tvrtka}",
			'tpl_approved_subject' => 'Termin potvrđen: {usluga}, {datum} u {vrijeme}',
			'tpl_approved_body'    => "Poštovani/a {ime},\n\nvaš termin je potvrđen.\n\nUsluga: {usluga}\nDatum: {datum}\nVrijeme: {vrijeme}\nOsobe: {osobe}\n\nOtkazivanje: {link_otkazivanja}\n\nLijep pozdrav,\n{tvrtka}",
			'tpl_cancelled_subject' => 'Termin otkazan: {usluga}, {datum} u {vrijeme}',
			'tpl_cancelled_body'    => "Poštovani/a {ime},\n\nvaš termin ({usluga}, {datum} u {vrijeme}) je otkazan.\n\nLijep pozdrav,\n{tvrtka}",
			'tpl_reminder_subject'  => 'Podsjetnik: {usluga} {datum} u {vrijeme}',
			'tpl_reminder_body'     => "Poštovani/a {ime},\n\npodsjećamo vas na termin.\n\nUsluga: {usluga}\nDatum: {datum}\nVrijeme: {vrijeme}\n\nAko ne možete doći: {link_otkazivanja}\n\nLijep pozdrav,\n{tvrtka}",
			'tpl_admin_subject'     => 'Nova rezervacija: {usluga}, {datum} u {vrijeme}',
			'tpl_admin_body'        => "Nova rezervacija.\n\nKlijent: {ime}\nE-mail: {email}\nTelefon: {telefon}\nUsluga: {usluga}\nZaposlenik: {zaposlenik}\nDatum: {datum}\nVrijeme: {vrijeme}\nOsobe: {osobe}\nCijena: {cijena}\nNapomena: {napomena}\nStatus: {status}",
		);
	}

	/**
	 * Upisuje zadane vrijednosti koje nedostaju.
	 */
	public static function ensure_defaults() {
		$current = get_option( self::OPTION, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		update_option( self::OPTION, array_merge( self::defaults(), $current ) );
	}

	/**
	 * Sve postavke.
	 *
	 * @return array
	 */
	public static function all() {
		$current = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $current ) ? $current : array() );
	}

	/**
	 * Jedna postavka.
	 *
	 * @param string $key Ključ.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Formatira cijenu.
	 *
	 * @param float $amount Iznos.
	 * @return string
	 */
	public static function price( $amount ) {
		return number_format( (float) $amount, 2, ',', '.' ) . ' ' . self::get( 'currency' );
	}

	/**
	 * Tekst o zatvorenoj sezoni (npr. "Termini od 1. 11. do 31. 3. nisu dostupni.").
	 *
	 * @return string
	 */
	public static function season_notice() {
		$from = (string) self::get( 'closed_from' );
		$to   = (string) self::get( 'closed_to' );
		if ( ! preg_match( '/^\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{2}-\d{2}$/', $to ) ) {
			return '';
		}
		return sprintf( 'Od %s do %s park ne radi i rezervacije za te datume nisu moguće.', self::md_label( $from ), self::md_label( $to ) );
	}

	/**
	 * MM-DD u "D. M.".
	 *
	 * @param string $md MM-DD.
	 * @return string
	 */
	public static function md_label( $md ) {
		list( $m, $d ) = array_map( 'intval', explode( '-', $md ) );
		return $d . '. ' . $m . '.';
	}

	/**
	 * Nazivi statusa.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'pending'   => 'Na čekanju',
			'approved'  => 'Potvrđen',
			'cancelled' => 'Otkazan',
			'done'      => 'Odrađen',
			'no_show'   => 'Nije došao',
		);
	}
}
