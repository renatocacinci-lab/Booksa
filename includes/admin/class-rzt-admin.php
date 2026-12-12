<?php
/**
 * Administracija: izbornik, zajedničke funkcije i obrada obrazaca.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

require_once RZT_DIR . 'includes/admin/class-rzt-admin-pages.php';

/**
 * Glavna admin klasa.
 */
class RZT_Admin {

	const CAP = 'manage_options';

	/**
	 * Registracija hookova.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		$actions = array(
			'rzt_save_appointment',
			'rzt_status',
			'rzt_delete_appointment',
			'rzt_export_csv',
			'rzt_save_service',
			'rzt_delete_service',
			'rzt_save_staff',
			'rzt_delete_staff',
			'rzt_add_days_off',
			'rzt_delete_day_off',
			'rzt_save_settings',
			'rzt_test_email',
		);
		foreach ( $actions as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, 'handle_' . substr( $action, 4 ) ) );
		}
	}

	/**
	 * Izbornik.
	 */
	public static function menu() {
		add_menu_page( 'Rezervacije', 'Rezervacije', self::CAP, 'rzt', array( 'RZT_Admin_Pages', 'calendar' ), 'dashicons-calendar-alt', 26 );
		add_submenu_page( 'rzt', 'Kalendar', 'Kalendar', self::CAP, 'rzt', array( 'RZT_Admin_Pages', 'calendar' ) );
		add_submenu_page( 'rzt', 'Termini', 'Termini', self::CAP, 'rzt-appointments', array( 'RZT_Admin_Pages', 'appointments' ) );
		add_submenu_page( 'rzt', 'Usluge', 'Usluge', self::CAP, 'rzt-services', array( 'RZT_Admin_Pages', 'services' ) );
		add_submenu_page( 'rzt', 'Zaposlenici', 'Zaposlenici', self::CAP, 'rzt-staff', array( 'RZT_Admin_Pages', 'staff' ) );
		add_submenu_page( 'rzt', 'Neradni dani', 'Neradni dani', self::CAP, 'rzt-days-off', array( 'RZT_Admin_Pages', 'days_off' ) );
		add_submenu_page( 'rzt', 'Postavke', 'Postavke', self::CAP, 'rzt-settings', array( 'RZT_Admin_Pages', 'settings' ) );
	}

	/**
	 * CSS za admin stranice plugina.
	 *
	 * @param string $hook Hook stranice.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'rzt' ) ) {
			return;
		}
		wp_enqueue_style( 'rzt-admin', RZT_URL . 'assets/css/admin.css', array(), RZT_VERSION );
	}

	/**
	 * URL admin stranice.
	 *
	 * @param string $page Slug.
	 * @param array  $args Parametri.
	 * @return string
	 */
	public static function url( $page, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL akcije s nonceom (za linkove).
	 *
	 * @param string $action Akcija.
	 * @param array  $args   Parametri.
	 * @return string
	 */
	public static function action_url( $action, array $args = array() ) {
		$url = add_query_arg( array_merge( array( 'action' => $action ), $args ), admin_url( 'admin-post.php' ) );
		return wp_nonce_url( $url, $action );
	}

	/**
	 * Sprema poruku za sljedeći prikaz.
	 *
	 * @param string $msg  Poruka.
	 * @param string $type success|error|warning.
	 */
	public static function flash( $msg, $type = 'success' ) {
		set_transient(
			'rzt_notice_' . get_current_user_id(),
			array(
				'msg'  => $msg,
				'type' => $type,
			),
			60
		);
	}

	/**
	 * Prikaz poruke.
	 */
	public static function notices() {
		$key    = 'rzt_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['msg'] ) );
	}

	/**
	 * Provjera prava i noncea.
	 *
	 * @param string $action Nonce akcija.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Nemate ovlasti.', 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Preusmjerenje i izlaz.
	 *
	 * @param string $url URL.
	 */
	private static function go( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * POST vrijednost (string).
	 *
	 * @param string $key Ključ.
	 * @return string
	 */
	private static function post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce se provjerava u guard().
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * POST vrijednost (višeredni tekst).
	 *
	 * @param string $key Ključ.
	 * @return string
	 */
	private static function post_textarea( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * GET vrijednost (string).
	 *
	 * @param string $key Ključ.
	 * @return string
	 */
	public static function get( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * POST polje cijelih brojeva.
	 *
	 * @param string $key Ključ.
	 * @return int[]
	 */
	private static function post_ids( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = isset( $_POST[ $key ] ) ? (array) wp_unslash( $_POST[ $key ] ) : array();
		return array_values( array_filter( array_map( 'absint', $raw ) ) );
	}

	/**
	 * Vrijeme HH:MM ili prazno.
	 *
	 * @param string $v Vrijednost.
	 * @return string
	 */
	private static function clean_time( $v ) {
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : '';
	}

	/**
	 * Šalje testni e-mail i prikazuje rezultat.
	 */
	public static function handle_test_email() {
		self::guard( 'rzt_test_email' );
		$to = sanitize_email( self::post( 'test_to' ) );
		if ( ! is_email( $to ) ) {
			self::flash( 'Upišite ispravnu adresu za testni e-mail.', 'error' );
			self::go( self::url( 'rzt-settings' ) );
		}
		delete_option( 'rzt_last_mail_error' );
		$sent = RZT_Email::send(
			$to,
			'Testni e-mail: Rezervacije termina',
			"Ovo je testni e-mail iz plugina Rezervacije termina na stranici " . home_url( '/' ) . ".\n\nAko ste ga primili, slanje obavijesti radi.\n\nPošiljatelj: " . ( RZT_Settings::get( 'from_email' ) ? RZT_Settings::get( 'from_email' ) : 'zadana adresa WordPressa' )
		);
		$err = get_option( 'rzt_last_mail_error' );
		if ( $sent ) {
			self::flash( sprintf( 'Testni e-mail predan je serveru za slanje na %s. Provjerite sanduče i mapu Spam.', $to ) );
		} else {
			self::flash( 'Slanje nije uspjelo' . ( $err ? ': ' . $err['message'] : '.' ), 'error' );
		}
		self::go( self::url( 'rzt-settings' ) );
	}

	/**
	 * "1.11." ili "01.11" u "11-01"; prazno ako nije ispravno.
	 *
	 * @param string $v Unos.
	 * @return string
	 */
	private static function parse_md( $v ) {
		if ( ! preg_match( '/^\s*(\d{1,2})\s*\.\s*(\d{1,2})\s*\.?\s*$/', $v, $m ) ) {
			return '';
		}
		$d = (int) $m[1];
		$mo = (int) $m[2];
		if ( $mo < 1 || $mo > 12 || $d < 1 || $d > (int) gmdate( 't', gmmktime( 0, 0, 0, $mo, 1, 2024 ) ) ) {
			return '';
		}
		return sprintf( '%02d-%02d', $mo, $d );
	}

	/* ------------------------------------------------------------------ */
	/* Termini                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Spremanje (novi ili postojeći) termina.
	 */
	public static function handle_save_appointment() {
		global $wpdb;
		self::guard( 'rzt_save_appointment' );

		$id   = absint( self::post( 'id' ) );
		$data = array(
			'service_id'      => absint( self::post( 'service_id' ) ),
			'staff_id'        => absint( self::post( 'staff_id' ) ),
			'date'            => self::post( 'date' ),
			'time'            => self::clean_time( self::post( 'time' ) ),
			'status'          => self::post( 'status' ),
			'customer_name'   => self::post( 'customer_name' ),
			'customer_email'  => self::post( 'customer_email' ),
			'customer_phone'  => self::post( 'customer_phone' ),
			'notes'           => self::post_textarea( 'notes' ),
			'internal_note'   => self::post_textarea( 'internal_note' ),
			'adults'          => absint( self::post( 'adults' ) ),
			'children'        => absint( self::post( 'children' ) ),
			'notify'          => self::post( 'notify' ) ? 1 : 0,
			'ignore_conflict' => self::post( 'ignore_conflict' ) ? 1 : 0,
		);
		$back = self::url( 'rzt-appointments', $id ? array( 'edit' => $id ) : array( 'new' => 1 ) );

		if ( ! $id ) {
			$result = RZT_Booking::create( $data, true );
			if ( is_wp_error( $result ) ) {
				self::flash( $result->get_error_message(), 'error' );
				self::go( $back );
			}
			self::flash( 'Termin je dodan.' );
			self::go( self::url( 'rzt-appointments', array( 'edit' => $result ) ) );
		}

		$appt    = RZT_DB::appointment( $id );
		$service = RZT_DB::service( $data['service_id'] );
		if ( ! $appt || ! $service || ! RZT_DB::staff_member( $data['staff_id'] ) ) {
			self::flash( 'Provjerite uslugu i zaposlenika.', 'error' );
			self::go( $back );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data['date'] ) || '' === $data['time'] || '' === $data['customer_name'] || ! is_email( $data['customer_email'] ) ) {
			self::flash( 'Provjerite datum, vrijeme, ime i e-mail.', 'error' );
			self::go( $back );
		}

		$persons = RZT_Booking::persons( $service, $data['adults'], $data['children'] );
		if ( is_wp_error( $persons ) ) {
			self::flash( $persons->get_error_message(), 'error' );
			self::go( $back );
		}
		list( $adults, $children ) = $persons;

		$tz    = wp_timezone();
		$start = new DateTimeImmutable( $data['date'] . ' ' . $data['time'], $tz );
		$end   = $start->modify( '+' . (int) $service->duration . ' minutes' );

		if ( ! $data['ignore_conflict'] && in_array( $data['status'], array( 'pending', 'approved' ), true )
			&& RZT_Booking::has_conflict( $service, $data['staff_id'], $start, $adults + $children, $id ) ) {
			self::flash( 'Termin je popunjen ili se preklapa s drugim terminom. Označite "Dopusti preklapanje" ako ga ipak želite spremiti.', 'error' );
			self::go( $back );
		}

		$time_changed = $appt->start_at !== $start->format( 'Y-m-d H:i:s' );
		$wpdb->update(
			RZT_DB::table( 'appointments' ),
			array(
				'service_id'     => $data['service_id'],
				'staff_id'       => $data['staff_id'],
				'start_at'       => $start->format( 'Y-m-d H:i:s' ),
				'end_at'         => $end->format( 'Y-m-d H:i:s' ),
				'buffer_after'   => (int) $service->buffer_after,
				'adults'         => $adults,
				'children'       => $children,
				'price'          => RZT_Booking::total_price( $service, $adults, $children ),
				'customer_name'  => $data['customer_name'],
				'customer_email' => sanitize_email( $data['customer_email'] ),
				'customer_phone' => $data['customer_phone'],
				'notes'          => $data['notes'],
				'internal_note'  => $data['internal_note'],
				'reminder_sent'  => $time_changed ? 0 : (int) $appt->reminder_sent,
			),
			array( 'id' => $id ),
			array( '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%f', '%s', '%s', '%s', '%s', '%s', '%d' ),
			array( '%d' )
		);

		RZT_Booking::set_status( $id, $data['status'], (bool) $data['notify'] );
		if ( $time_changed && $data['notify'] && in_array( $data['status'], array( 'pending', 'approved' ), true ) ) {
			RZT_Email::send_customer( $id, 'approved' );
		}

		self::flash( 'Termin je spremljen.' );
		self::go( $back );
	}

	/**
	 * Brza promjena statusa (link).
	 */
	public static function handle_status() {
		self::guard( 'rzt_status' );
		$id     = absint( self::get( 'id' ) );
		$status = self::get( 'status' );
		if ( RZT_Booking::set_status( $id, $status, true ) ) {
			$labels = RZT_Settings::statuses();
			self::flash( 'Status promijenjen: ' . ( $labels[ $status ] ?? $status ) . '.' );
		}
		self::go( wp_get_referer() ? wp_get_referer() : self::url( 'rzt-appointments' ) );
	}

	/**
	 * Brisanje termina.
	 */
	public static function handle_delete_appointment() {
		global $wpdb;
		self::guard( 'rzt_delete_appointment' );
		$wpdb->delete( RZT_DB::table( 'appointments' ), array( 'id' => absint( self::get( 'id' ) ) ), array( '%d' ) );
		self::flash( 'Termin je obrisan.' );
		self::go( self::url( 'rzt-appointments' ) );
	}

	/**
	 * Izvoz termina u CSV (prema filterima).
	 */
	public static function handle_export_csv() {
		self::guard( 'rzt_export_csv' );
		$rows     = RZT_Admin_Pages::query_appointments( RZT_Admin_Pages::filters(), 0, 0 );
		$statuses = RZT_Settings::statuses();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=termini-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM za Excel.
		fputcsv( $out, array( 'ID', 'Datum', 'Vrijeme', 'Usluga', 'Zaposlenik', 'Klijent', 'E-mail', 'Telefon', 'Odrasli', 'Djeca', 'Status', 'Cijena', 'Napomena' ), ';' );
		foreach ( $rows as $r ) {
			$start = new DateTimeImmutable( $r->start_at, wp_timezone() );
			fputcsv(
				$out,
				array_map(
					array( __CLASS__, 'csv_safe' ),
					array(
						$r->id,
						$start->format( 'd.m.Y.' ),
						$start->format( 'H:i' ),
						$r->service_name,
						$r->staff_name,
						$r->customer_name,
						$r->customer_email,
						$r->customer_phone,
						$r->adults,
						$r->children,
						$statuses[ $r->status ] ?? $r->status,
						number_format( (float) $r->price, 2, ',', '' ),
						$r->notes,
					)
				),
				';'
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Sprječava izvršavanje formula u Excelu (CSV injection).
	 *
	 * @param mixed $v Vrijednost.
	 * @return string
	 */
	public static function csv_safe( $v ) {
		$v = (string) $v;
		return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $v : $v;
	}

	/* ------------------------------------------------------------------ */
	/* Usluge                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Spremanje usluge.
	 */
	public static function handle_save_service() {
		global $wpdb;
		self::guard( 'rzt_save_service' );

		$id    = absint( self::post( 'id' ) );
		$name  = self::post( 'name' );
		$color = sanitize_hex_color( self::post( 'color' ) );
		if ( '' === $name ) {
			self::flash( 'Unesite naziv usluge.', 'error' );
			self::go( self::url( 'rzt-services', $id ? array( 'edit' => $id ) : array( 'new' => 1 ) ) );
		}

		$row = array(
			'name'         => $name,
			'description'  => self::post_textarea( 'description' ),
			'duration'     => max( 5, min( 1440, absint( self::post( 'duration' ) ) ) ),
			'buffer_after' => min( 240, absint( self::post( 'buffer_after' ) ) ),
			'price'        => max( 0, (float) str_replace( ',', '.', self::post( 'price' ) ) ),
			'price_child'  => '' === trim( self::post( 'price_child' ) ) ? null : max( 0, (float) str_replace( ',', '.', self::post( 'price_child' ) ) ),
			'capacity'     => max( 1, min( 1000, absint( self::post( 'capacity' ) ) ) ),
			'step'         => min( 720, absint( self::post( 'step' ) ) ),
			'color'        => $color ? $color : '#3b82f6',
			'position'     => (int) self::post( 'position' ),
			'active'       => self::post( 'active' ) ? 1 : 0,
		);
		$fmt   = array( '%s', '%s', '%d', '%d', '%f', '%f', '%d', '%d', '%s', '%d', '%d' );
		$table = RZT_DB::table( 'services' );

		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => $id ), $fmt, array( '%d' ) );
		} else {
			$wpdb->insert( $table, $row, $fmt );
			$id = (int) $wpdb->insert_id;
		}

		// Veze sa zaposlenicima.
		$ss = RZT_DB::table( 'staff_services' );
		$wpdb->delete( $ss, array( 'service_id' => $id ), array( '%d' ) );
		foreach ( self::post_ids( 'staff' ) as $staff_id ) {
			$wpdb->insert(
				$ss,
				array(
					'staff_id'   => $staff_id,
					'service_id' => $id,
				),
				array( '%d', '%d' )
			);
		}

		self::flash( 'Usluga je spremljena.' );
		self::go( self::url( 'rzt-services' ) );
	}

	/**
	 * Brisanje usluge (samo ako nema termina).
	 */
	public static function handle_delete_service() {
		global $wpdb;
		self::guard( 'rzt_delete_service' );
		$id = absint( self::get( 'id' ) );
		$a  = RZT_DB::table( 'appointments' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$a} WHERE service_id = %d", $id ) ) > 0 ) {
			self::flash( 'Usluga ima termine pa je ne možete obrisati. Umjesto toga je deaktivirajte.', 'error' );
			self::go( self::url( 'rzt-services' ) );
		}
		$wpdb->delete( RZT_DB::table( 'services' ), array( 'id' => $id ), array( '%d' ) );
		$wpdb->delete( RZT_DB::table( 'staff_services' ), array( 'service_id' => $id ), array( '%d' ) );
		self::flash( 'Usluga je obrisana.' );
		self::go( self::url( 'rzt-services' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Zaposlenici                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Spremanje zaposlenika, njegovih usluga i radnog vremena.
	 */
	public static function handle_save_staff() {
		global $wpdb;
		self::guard( 'rzt_save_staff' );

		$id   = absint( self::post( 'id' ) );
		$name = self::post( 'name' );
		if ( '' === $name ) {
			self::flash( 'Unesite ime zaposlenika.', 'error' );
			self::go( self::url( 'rzt-staff', $id ? array( 'edit' => $id ) : array( 'new' => 1 ) ) );
		}
		$email = sanitize_email( self::post( 'email' ) );
		$row   = array(
			'name'     => $name,
			'email'    => is_email( $email ) ? $email : '',
			'phone'    => self::post( 'phone' ),
			'position' => (int) self::post( 'position' ),
			'active'   => self::post( 'active' ) ? 1 : 0,
		);
		$fmt   = array( '%s', '%s', '%s', '%d', '%d' );
		$table = RZT_DB::table( 'staff' );
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => $id ), $fmt, array( '%d' ) );
		} else {
			$wpdb->insert( $table, $row, $fmt );
			$id = (int) $wpdb->insert_id;
		}

		// Usluge.
		$ss = RZT_DB::table( 'staff_services' );
		$wpdb->delete( $ss, array( 'staff_id' => $id ), array( '%d' ) );
		foreach ( self::post_ids( 'services' ) as $service_id ) {
			$wpdb->insert(
				$ss,
				array(
					'staff_id'   => $id,
					'service_id' => $service_id,
				),
				array( '%d', '%d' )
			);
		}

		// Radno vrijeme.
		$ht = RZT_DB::table( 'hours' );
		$wpdb->delete( $ht, array( 'staff_id' => $id ), array( '%d' ) );
		$warn = false;
		for ( $d = 1; $d <= 7; $d++ ) {
			if ( ! self::post( "day_{$d}_on" ) ) {
				continue;
			}
			$start = self::clean_time( self::post( "day_{$d}_start" ) );
			$end   = self::clean_time( self::post( "day_{$d}_end" ) );
			if ( ! $start || ! $end || $start >= $end ) {
				$warn = true;
				continue;
			}
			$bs = self::clean_time( self::post( "day_{$d}_break_start" ) );
			$be = self::clean_time( self::post( "day_{$d}_break_end" ) );
			if ( ! $bs || ! $be || $bs >= $be ) {
				$bs = null;
				$be = null;
			}
			$wpdb->insert(
				$ht,
				array(
					'staff_id'    => $id,
					'weekday'     => $d,
					'start_time'  => $start . ':00',
					'end_time'    => $end . ':00',
					'break_start' => $bs ? $bs . ':00' : null,
					'break_end'   => $be ? $be . ':00' : null,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s' )
			);
		}

		self::flash( $warn ? 'Spremljeno, ali neki dani imaju neispravno radno vrijeme i preskočeni su.' : 'Zaposlenik je spremljen.', $warn ? 'warning' : 'success' );
		self::go( self::url( 'rzt-staff', array( 'edit' => $id ) ) );
	}

	/**
	 * Brisanje zaposlenika (samo ako nema termina).
	 */
	public static function handle_delete_staff() {
		global $wpdb;
		self::guard( 'rzt_delete_staff' );
		$id = absint( self::get( 'id' ) );
		$a  = RZT_DB::table( 'appointments' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$a} WHERE staff_id = %d", $id ) ) > 0 ) {
			self::flash( 'Zaposlenik ima termine pa ga ne možete obrisati. Umjesto toga ga deaktivirajte.', 'error' );
			self::go( self::url( 'rzt-staff' ) );
		}
		foreach ( array( 'staff', 'staff_services', 'hours', 'days_off' ) as $t ) {
			$col = 'staff' === $t ? 'id' : 'staff_id';
			$wpdb->delete( RZT_DB::table( $t ), array( $col => $id ), array( '%d' ) );
		}
		self::flash( 'Zaposlenik je obrisan.' );
		self::go( self::url( 'rzt-staff' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Neradni dani                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Dodaje raspon neradnih dana.
	 */
	public static function handle_add_days_off() {
		global $wpdb;
		self::guard( 'rzt_add_days_off' );

		$tz    = wp_timezone();
		$from  = DateTimeImmutable::createFromFormat( '!Y-m-d', self::post( 'from' ), $tz );
		$to_in = self::post( 'to' );
		$to    = $to_in ? DateTimeImmutable::createFromFormat( '!Y-m-d', $to_in, $tz ) : $from;
		if ( ! $from || ! $to || $to < $from || $from->diff( $to )->days > 366 ) {
			self::flash( 'Neispravan raspon datuma.', 'error' );
			self::go( self::url( 'rzt-days-off' ) );
		}
		$staff_id = absint( self::post( 'staff_id' ) );
		$note     = self::post( 'note' );
		$n        = 0;
		for ( $d = $from; $d <= $to; $d = $d->modify( '+1 day' ) ) {
			$wpdb->insert(
				RZT_DB::table( 'days_off' ),
				array(
					'staff_id' => $staff_id,
					'day'      => $d->format( 'Y-m-d' ),
					'note'     => $note,
				),
				array( '%d', '%s', '%s' )
			);
			++$n;
		}
		self::flash( sprintf( 'Dodano neradnih dana: %d. Postojeći termini u tim danima nisu otkazani automatski.', $n ) );
		self::go( self::url( 'rzt-days-off' ) );
	}

	/**
	 * Briše neradni dan.
	 */
	public static function handle_delete_day_off() {
		global $wpdb;
		self::guard( 'rzt_delete_day_off' );
		$wpdb->delete( RZT_DB::table( 'days_off' ), array( 'id' => absint( self::get( 'id' ) ) ), array( '%d' ) );
		self::flash( 'Neradni dan je uklonjen.' );
		self::go( self::url( 'rzt-days-off' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Postavke                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Spremanje postavki.
	 */
	public static function handle_save_settings() {
		self::guard( 'rzt_save_settings' );
		$s = RZT_Settings::all();

		$s['slot_step']          = max( 5, min( 240, absint( self::post( 'slot_step' ) ) ) );
		$s['min_lead_hours']     = min( 720, absint( self::post( 'min_lead_hours' ) ) );
		$s['max_days_ahead']     = max( 1, min( 730, absint( self::post( 'max_days_ahead' ) ) ) );
		$s['default_status']     = 'pending' === self::post( 'default_status' ) ? 'pending' : 'approved';
		$s['cancel_limit_hours'] = min( 720, absint( self::post( 'cancel_limit_hours' ) ) );
		$s['currency']           = self::post( 'currency' );
		$s['admin_email']        = sanitize_email( self::post( 'admin_email' ) );
		$s['notify_admin']       = self::post( 'notify_admin' ) ? 1 : 0;
		$s['notify_staff']       = self::post( 'notify_staff' ) ? 1 : 0;
		$s['reminder_enabled']   = self::post( 'reminder_enabled' ) ? 1 : 0;
		$s['reminder_hours']     = max( 1, min( 168, absint( self::post( 'reminder_hours' ) ) ) );
		$s['from_name']          = self::post( 'from_name' );
		$from_email              = sanitize_email( self::post( 'from_email' ) );
		$s['from_email']         = is_email( $from_email ) ? $from_email : '';
		$s['success_message']    = self::post_textarea( 'success_message' );
		$s['bookings_paused']    = self::post( 'bookings_paused' ) ? 1 : 0;
		$s['paused_message']     = self::post_textarea( 'paused_message' );
		$open                    = self::post( 'open_from' );
		$s['open_from']          = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $open ) ? $open : '';
		$s['closed_from']        = self::parse_md( self::post( 'closed_from' ) );
		$s['closed_to']          = self::parse_md( self::post( 'closed_to' ) );
		if ( '' === $s['closed_from'] || '' === $s['closed_to'] ) {
			$s['closed_from'] = '';
			$s['closed_to']   = '';
		}

		foreach ( array( 'new', 'approved', 'cancelled', 'reminder', 'admin' ) as $tpl ) {
			$s[ "tpl_{$tpl}_subject" ] = self::post( "tpl_{$tpl}_subject" );
			$s[ "tpl_{$tpl}_body" ]    = self::post_textarea( "tpl_{$tpl}_body" );
		}

		update_option( RZT_Settings::OPTION, $s );
		self::flash( 'Postavke su spremljene.' );
		self::go( self::url( 'rzt-settings' ) );
	}
}
