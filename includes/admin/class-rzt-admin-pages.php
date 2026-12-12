<?php
/**
 * Prikaz admin stranica.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTML admin stranica.
 */
class RZT_Admin_Pages {

	const WEEKDAYS = array(
		1 => 'Ponedjeljak',
		2 => 'Utorak',
		3 => 'Srijeda',
		4 => 'Četvrtak',
		5 => 'Petak',
		6 => 'Subota',
		7 => 'Nedjelja',
	);

	/* ------------------------------------------------------------------ */
	/* Pomoćno                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Oznaka statusa.
	 *
	 * @param string $status Status.
	 * @return string HTML.
	 */
	private static function badge( $status ) {
		$labels = RZT_Settings::statuses();
		return sprintf( '<span class="rzt-badge rzt-badge--%s">%s</span>', esc_attr( $status ), esc_html( $labels[ $status ] ?? $status ) );
	}

	/**
	 * Filteri za popis termina iz GET-a.
	 *
	 * @return array
	 */
	public static function filters() {
		$from = RZT_Admin::get( 'from' );
		$to   = RZT_Admin::get( 'to' );
		return array(
			'from'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : '',
			'to'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : '',
			'staff'  => absint( RZT_Admin::get( 'staff' ) ),
			'status' => array_key_exists( RZT_Admin::get( 'status' ), RZT_Settings::statuses() ) ? RZT_Admin::get( 'status' ) : '',
			's'      => RZT_Admin::get( 's' ),
		);
	}

	/**
	 * Upit termina s filterima.
	 *
	 * @param array $f      Filteri.
	 * @param int   $limit  Broj (0 = svi).
	 * @param int   $offset Pomak.
	 * @param bool  $count  Vrati samo broj.
	 * @return array|int
	 */
	public static function query_appointments( array $f, $limit = 30, $offset = 0, $count = false ) {
		global $wpdb;
		$a     = RZT_DB::table( 'appointments' );
		$sv    = RZT_DB::table( 'services' );
		$st    = RZT_DB::table( 'staff' );
		$where = array( '1=1' );
		$args  = array();

		if ( $f['from'] ) {
			$where[] = 'a.start_at >= %s';
			$args[]  = $f['from'] . ' 00:00:00';
		}
		if ( $f['to'] ) {
			$where[] = 'a.start_at <= %s';
			$args[]  = $f['to'] . ' 23:59:59';
		}
		if ( $f['staff'] ) {
			$where[] = 'a.staff_id = %d';
			$args[]  = $f['staff'];
		}
		if ( $f['status'] ) {
			$where[] = 'a.status = %s';
			$args[]  = $f['status'];
		}
		if ( $f['s'] ) {
			$like    = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$where[] = '(a.customer_name LIKE %s OR a.customer_email LIKE %s OR a.customer_phone LIKE %s)';
			array_push( $args, $like, $like, $like );
		}
		$where_sql = implode( ' AND ', $where );

		if ( $count ) {
			$sql = "SELECT COUNT(*) FROM {$a} a WHERE {$where_sql}";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return (int) $wpdb->get_var( $args ? $wpdb->prepare( $sql, $args ) : $sql );
		}

		$order = 'ASC';
		$sql   = "SELECT a.*, sv.name AS service_name, sv.color AS service_color, st.name AS staff_name
			FROM {$a} a
			LEFT JOIN {$sv} sv ON sv.id = a.service_id
			LEFT JOIN {$st} st ON st.id = a.staff_id
			WHERE {$where_sql}
			ORDER BY a.start_at {$order}";
		if ( $limit ) {
			$sql   .= ' LIMIT %d OFFSET %d';
			$args[] = $limit;
			$args[] = $offset;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql );
	}

	/**
	 * Opcije za select zaposlenika.
	 *
	 * @param int    $selected Odabrani.
	 * @param string $empty    Tekst prazne opcije (ili prazno).
	 */
	private static function staff_options( $selected, $empty = '' ) {
		if ( $empty ) {
			printf( '<option value="0">%s</option>', esc_html( $empty ) );
		}
		foreach ( RZT_DB::staff() as $m ) {
			printf( '<option value="%d" %s>%s%s</option>', (int) $m->id, selected( (int) $selected, (int) $m->id, false ), esc_html( $m->name ), $m->active ? '' : ' (neaktivan)' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Kalendar                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Tjedni kalendar.
	 */
	public static function calendar() {
		$tz    = wp_timezone();
		$week  = RZT_Admin::get( 'week' );
		$base  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $week ) ? new DateTimeImmutable( $week, $tz ) : new DateTimeImmutable( 'today', $tz );
		$mon   = $base->modify( '-' . ( (int) $base->format( 'N' ) - 1 ) . ' days' );
		$sun   = $mon->modify( '+6 days' );
		$staff = absint( RZT_Admin::get( 'staff' ) );
		$today = ( new DateTimeImmutable( 'today', $tz ) )->format( 'Y-m-d' );

		$rows   = self::query_appointments(
			array(
				'from'   => $mon->format( 'Y-m-d' ),
				'to'     => $sun->format( 'Y-m-d' ),
				'staff'  => $staff,
				'status' => '',
				's'      => '',
			),
			0
		);
		$by_day = array();
		foreach ( $rows as $r ) {
			if ( 'cancelled' === $r->status ) {
				continue;
			}
			$by_day[ substr( $r->start_at, 0, 10 ) ][] = $r;
		}

		$nav = static function ( $d ) use ( $staff ) {
			return RZT_Admin::url( 'rzt', array_filter( array( 'week' => $d, 'staff' => $staff ) ) );
		};
		?>
		<div class="wrap rzt-wrap">
			<h1 class="wp-heading-inline">Kalendar</h1>
			<a href="<?php echo esc_url( RZT_Admin::url( 'rzt-appointments', array( 'new' => 1 ) ) ); ?>" class="page-title-action">Dodaj termin</a>
			<hr class="wp-header-end">

			<?php self::setup_hint(); ?>

			<div class="rzt-toolbar">
				<div class="rzt-toolbar__nav">
					<a class="button" href="<?php echo esc_url( $nav( $mon->modify( '-7 days' )->format( 'Y-m-d' ) ) ); ?>">‹ Prethodni</a>
					<a class="button" href="<?php echo esc_url( $nav( $today ) ); ?>">Ovaj tjedan</a>
					<a class="button" href="<?php echo esc_url( $nav( $mon->modify( '+7 days' )->format( 'Y-m-d' ) ) ); ?>">Sljedeći ›</a>
					<strong class="rzt-toolbar__range"><?php echo esc_html( $mon->format( 'd.m.' ) . ' – ' . $sun->format( 'd.m.Y.' ) ); ?></strong>
				</div>
				<form method="get">
					<input type="hidden" name="page" value="rzt">
					<input type="hidden" name="week" value="<?php echo esc_attr( $mon->format( 'Y-m-d' ) ); ?>">
					<select name="staff" onchange="this.form.submit()">
						<?php self::staff_options( $staff, 'Svi zaposlenici' ); ?>
					</select>
				</form>
			</div>

			<div class="rzt-week">
				<?php
				for ( $i = 0; $i < 7; $i++ ) :
					$day  = $mon->modify( "+{$i} days" );
					$iso  = $day->format( 'Y-m-d' );
					$list = $by_day[ $iso ] ?? array();
					?>
					<div class="rzt-week__day<?php echo $iso === $today ? ' is-today' : ''; ?>">
						<div class="rzt-week__head">
							<span><?php echo esc_html( self::WEEKDAYS[ $i + 1 ] ); ?></span>
							<strong><?php echo esc_html( $day->format( 'd.m.' ) ); ?></strong>
							<a class="rzt-week__add" title="Dodaj termin" href="<?php echo esc_url( RZT_Admin::url( 'rzt-appointments', array( 'new' => 1, 'date' => $iso, 'staff' => $staff ) ) ); ?>">+</a>
						</div>
						<?php if ( ! $list ) : ?>
							<p class="rzt-week__empty">—</p>
						<?php endif; ?>
						<?php foreach ( $list as $r ) : ?>
							<a class="rzt-card rzt-card--<?php echo esc_attr( $r->status ); ?>" style="--c: <?php echo esc_attr( $r->service_color ? $r->service_color : '#3b82f6' ); ?>" href="<?php echo esc_url( RZT_Admin::url( 'rzt-appointments', array( 'edit' => $r->id ) ) ); ?>">
								<span class="rzt-card__time"><?php echo esc_html( substr( $r->start_at, 11, 5 ) . '–' . substr( $r->end_at, 11, 5 ) ); ?></span>
								<span class="rzt-card__title"><?php echo esc_html( $r->customer_name ); ?></span>
								<span class="rzt-card__meta"><?php echo esc_html( $r->service_name . ( $staff ? '' : ' · ' . $r->staff_name ) . ' · osoba: ' . ( (int) $r->adults + (int) $r->children ) ); ?></span>
								<?php if ( 'pending' === $r->status ) : ?>
									<span class="rzt-card__flag">Na čekanju</span>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endfor; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Upute ako još nema usluga ili zaposlenika.
	 */
	private static function setup_hint() {
		$services = RZT_DB::services();
		$staff    = RZT_DB::staff();
		if ( $services && $staff ) {
			return;
		}
		?>
		<div class="notice notice-info inline"><p>
			<strong>Prvi koraci:</strong>
			1) <a href="<?php echo esc_url( RZT_Admin::url( 'rzt-staff', array( 'new' => 1 ) ) ); ?>">dodajte zaposlenika</a> i radno vrijeme,
			2) <a href="<?php echo esc_url( RZT_Admin::url( 'rzt-services', array( 'new' => 1 ) ) ); ?>">dodajte uslugu</a> i dodijelite je zaposleniku,
			3) na stranicu dodajte blok <em>Rezervacija termina</em> ili shortcode <code>[rezervacije]</code>.
		</p></div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Termini                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Popis ili uređivanje termina.
	 */
	public static function appointments() {
		if ( RZT_Admin::get( 'new' ) || RZT_Admin::get( 'edit' ) ) {
			self::appointment_form( absint( RZT_Admin::get( 'edit' ) ) );
			return;
		}

		$f = self::filters();
		if ( ! $f['from'] && ! $f['to'] && ! $f['s'] && ! RZT_Admin::get( 'all' ) ) {
			$f['from'] = ( new DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' );
		}
		$per   = 30;
		$paged = max( 1, absint( RZT_Admin::get( 'paged' ) ) );
		$total = self::query_appointments( $f, 0, 0, true );
		$rows  = self::query_appointments( $f, $per, ( $paged - 1 ) * $per );
		$pages = (int) ceil( $total / $per );

		$export = RZT_Admin::action_url( 'rzt_export_csv', array_filter( $f ) );
		?>
		<div class="wrap rzt-wrap">
			<h1 class="wp-heading-inline">Termini</h1>
			<a href="<?php echo esc_url( RZT_Admin::url( 'rzt-appointments', array( 'new' => 1 ) ) ); ?>" class="page-title-action">Dodaj termin</a>
			<a href="<?php echo esc_url( $export ); ?>" class="page-title-action">Izvoz CSV</a>
			<hr class="wp-header-end">

			<form method="get" class="rzt-filters">
				<input type="hidden" name="page" value="rzt-appointments">
				<label>Od <input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
				<label>Do <input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
				<select name="staff"><?php self::staff_options( $f['staff'], 'Svi zaposlenici' ); ?></select>
				<select name="status">
					<option value="">Svi statusi</option>
					<?php foreach ( RZT_Settings::statuses() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['status'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="s" placeholder="Ime, e-mail, telefon" value="<?php echo esc_attr( $f['s'] ); ?>">
				<button class="button">Filtriraj</button>
				<a class="button-link" href="<?php echo esc_url( RZT_Admin::url( 'rzt-appointments', array( 'all' => 1 ) ) ); ?>">Prikaži sve</a>
			</form>

			<p class="rzt-count"><?php echo esc_html( sprintf( 'Ukupno: %d', $total ) ); ?></p>

			<table class="widefat striped rzt-table">
				<thead><tr>
					<th>Datum i vrijeme</th><th>Usluga</th><th>Zaposlenik</th><th>Klijent</th><th>Osobe</th><th>Status</th><th>Cijena</th><th>Akcije</th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8">Nema termina za odabrane filtere.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $rows as $r ) :
					$start = new DateTimeImmutable( $r->start_at, wp_timezone() );
					$edit  = RZT_Admin::url( 'rzt-appointments', array( 'edit' => $r->id ) );
					?>
					<tr>
						<td><a href="<?php echo esc_url( $edit ); ?>"><strong><?php echo esc_html( $start->format( 'd.m.Y.' ) ); ?></strong> <?php echo esc_html( $start->format( 'H:i' ) ); ?></a></td>
						<td><span class="rzt-dot" style="background:<?php echo esc_attr( $r->service_color ? $r->service_color : '#ccc' ); ?>"></span><?php echo esc_html( $r->service_name ? $r->service_name : '(obrisana)' ); ?></td>
						<td><?php echo esc_html( $r->staff_name ? $r->staff_name : '(obrisan)' ); ?></td>
						<td>
							<?php echo esc_html( $r->customer_name ); ?><br>
							<a href="mailto:<?php echo esc_attr( $r->customer_email ); ?>"><?php echo esc_html( $r->customer_email ); ?></a>
							<?php if ( $r->customer_phone ) : ?>
								<br><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $r->customer_phone ) ); ?>"><?php echo esc_html( $r->customer_phone ); ?></a>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( RZT_Booking::persons_label( $r ) ); ?></td>
						<td><?php echo self::badge( $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td><?php echo esc_html( RZT_Settings::price( $r->price ) ); ?></td>
						<td class="rzt-actions">
							<?php if ( 'pending' === $r->status ) : ?>
								<a href="<?php echo esc_url( RZT_Admin::action_url( 'rzt_status', array( 'id' => $r->id, 'status' => 'approved' ) ) ); ?>">Potvrdi</a>
							<?php endif; ?>
							<?php if ( in_array( $r->status, array( 'pending', 'approved' ), true ) ) : ?>
								<a href="<?php echo esc_url( RZT_Admin::action_url( 'rzt_status', array( 'id' => $r->id, 'status' => 'cancelled' ) ) ); ?>" onclick="return confirm('Otkazati termin? Klijent će dobiti e-mail.');">Otkaži</a>
							<?php endif; ?>
							<a href="<?php echo esc_url( $edit ); ?>">Uredi</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Obrazac termina.
	 *
	 * @param int $id 0 = novi.
	 */
	private static function appointment_form( $id ) {
		$appt = $id ? RZT_DB::appointment( $id ) : null;
		if ( $id && ! $appt ) {
			echo '<div class="wrap"><p>Termin ne postoji.</p></div>';
			return;
		}
		$tz    = wp_timezone();
		$start = $appt ? new DateTimeImmutable( $appt->start_at, $tz ) : null;
		$date  = $start ? $start->format( 'Y-m-d' ) : ( RZT_Admin::get( 'date' ) ? RZT_Admin::get( 'date' ) : ( new DateTimeImmutable( 'today', $tz ) )->format( 'Y-m-d' ) );
		$v     = array(
			'service_id'     => $appt ? (int) $appt->service_id : 0,
			'staff_id'       => $appt ? (int) $appt->staff_id : absint( RZT_Admin::get( 'staff' ) ),
			'date'           => $date,
			'time'           => $start ? $start->format( 'H:i' ) : '09:00',
			'status'         => $appt ? $appt->status : 'approved',
			'customer_name'  => $appt ? $appt->customer_name : '',
			'customer_email' => $appt ? $appt->customer_email : '',
			'customer_phone' => $appt ? $appt->customer_phone : '',
			'notes'          => $appt ? $appt->notes : '',
			'internal_note'  => $appt ? $appt->internal_note : '',
			'adults'         => $appt ? (int) $appt->adults : 1,
			'children'       => $appt ? (int) $appt->children : 0,
		);
		?>
		<div class="wrap rzt-wrap">
			<h1><?php echo $id ? 'Uredi termin #' . (int) $id : 'Novi termin'; ?></h1>
			<p><a href="<?php echo esc_url( RZT_Admin::url( 'rzt-appointments' ) ); ?>">← Svi termini</a></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rzt-form">
				<?php wp_nonce_field( 'rzt_save_appointment' ); ?>
				<input type="hidden" name="action" value="rzt_save_appointment">
				<input type="hidden" name="id" value="<?php echo (int) $id; ?>">

				<div class="rzt-panel">
					<h2>Termin</h2>
					<table class="form-table">
						<tr><th><label for="service_id">Usluga</label></th><td>
							<select name="service_id" id="service_id" required>
								<option value="">— odaberite —</option>
								<?php foreach ( RZT_DB::services() as $s ) : ?>
									<option value="<?php echo (int) $s->id; ?>" <?php selected( $v['service_id'], (int) $s->id ); ?>><?php echo esc_html( $s->name . ' (' . $s->duration . ' min)' ); ?></option>
								<?php endforeach; ?>
							</select>
						</td></tr>
						<tr><th><label for="staff_id">Zaposlenik</label></th><td>
							<select name="staff_id" id="staff_id" required><?php self::staff_options( $v['staff_id'], '— odaberite —' ); ?></select>
						</td></tr>
						<tr><th><label for="date">Datum i vrijeme</label></th><td>
							<input type="date" name="date" id="date" value="<?php echo esc_attr( $v['date'] ); ?>" required>
							<input type="time" name="time" value="<?php echo esc_attr( $v['time'] ); ?>" step="300" required>
							<?php if ( $appt ) : ?>
								<p class="description">Trenutno završava u <?php echo esc_html( substr( $appt->end_at, 11, 5 ) ); ?>. Kraj se računa iz trajanja usluge.</p>
							<?php endif; ?>
						</td></tr>
						<tr><th><label for="adults">Broj osoba</label></th><td>
							<label>Odrasli <input type="number" min="0" max="1000" name="adults" id="adults" value="<?php echo (int) $v['adults']; ?>" class="small-text"></label>
							&nbsp;
							<label>Djeca <input type="number" min="0" max="1000" name="children" value="<?php echo (int) $v['children']; ?>" class="small-text"></label>
							<p class="description">Cijena se izračuna iz cijena usluge pri spremanju.<?php echo $appt ? ' Trenutno: ' . esc_html( RZT_Settings::price( $appt->price ) ) . '.' : ''; ?></p>
						</td></tr>
						<tr><th><label for="status">Status</label></th><td>
							<select name="status" id="status">
								<?php foreach ( RZT_Settings::statuses() as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['status'], $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td></tr>
					</table>
				</div>

				<div class="rzt-panel">
					<h2>Klijent</h2>
					<table class="form-table">
						<tr><th><label for="customer_name">Ime i prezime</label></th><td><input class="regular-text" name="customer_name" id="customer_name" value="<?php echo esc_attr( $v['customer_name'] ); ?>" required></td></tr>
						<tr><th><label for="customer_email">E-mail</label></th><td><input class="regular-text" type="email" name="customer_email" id="customer_email" value="<?php echo esc_attr( $v['customer_email'] ); ?>" required></td></tr>
						<tr><th><label for="customer_phone">Telefon</label></th><td><input class="regular-text" name="customer_phone" id="customer_phone" value="<?php echo esc_attr( $v['customer_phone'] ); ?>"></td></tr>
						<tr><th><label for="notes">Napomena klijenta</label></th><td><textarea class="large-text" rows="3" name="notes" id="notes"><?php echo esc_textarea( $v['notes'] ); ?></textarea></td></tr>
						<tr><th><label for="internal_note">Interna bilješka</label></th><td><textarea class="large-text" rows="3" name="internal_note" id="internal_note"><?php echo esc_textarea( $v['internal_note'] ); ?></textarea><p class="description">Vidljivo samo u administraciji.</p></td></tr>
					</table>
				</div>

				<p>
					<label><input type="checkbox" name="notify" value="1" <?php checked( ! $id ); ?>> Pošalji e-mail klijentu</label>
					&nbsp;&nbsp;
					<label><input type="checkbox" name="ignore_conflict" value="1"> Dopusti preklapanje s drugim terminom</label>
				</p>
				<p class="submit">
					<button class="button button-primary button-large"><?php echo $id ? 'Spremi promjene' : 'Dodaj termin'; ?></button>
					<?php if ( $id ) : ?>
						<a class="rzt-delete" href="<?php echo esc_url( RZT_Admin::action_url( 'rzt_delete_appointment', array( 'id' => $id ) ) ); ?>" onclick="return confirm('Trajno obrisati termin? Klijent neće dobiti obavijest.');">Obriši termin</a>
					<?php endif; ?>
				</p>
				<?php if ( $appt ) : ?>
					<p class="description">Kreiran: <?php echo esc_html( ( new DateTimeImmutable( $appt->created_at, $tz ) )->format( 'd.m.Y. H:i' ) ); ?> · Podsjetnik poslan: <?php echo $appt->reminder_sent ? 'da' : 'ne'; ?></p>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Usluge                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Popis ili uređivanje usluga.
	 */
	public static function services() {
		if ( RZT_Admin::get( 'new' ) || RZT_Admin::get( 'edit' ) ) {
			self::service_form( absint( RZT_Admin::get( 'edit' ) ) );
			return;
		}
		?>
		<div class="wrap rzt-wrap">
			<h1 class="wp-heading-inline">Usluge</h1>
			<a href="<?php echo esc_url( RZT_Admin::url( 'rzt-services', array( 'new' => 1 ) ) ); ?>" class="page-title-action">Dodaj uslugu</a>
			<hr class="wp-header-end">
			<table class="widefat striped rzt-table">
				<thead><tr><th>Naziv</th><th>Trajanje</th><th>Pauza nakon</th><th>Cijena</th><th>Kapacitet</th><th>Zaposlenici</th><th>Status</th><th>Akcije</th></tr></thead>
				<tbody>
				<?php $list = RZT_DB::services(); ?>
				<?php if ( ! $list ) : ?>
					<tr><td colspan="8">Još nema usluga.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $list as $s ) :
					$names = wp_list_pluck( RZT_DB::staff_for_service( $s->id ), 'name' );
					?>
					<tr>
						<td><span class="rzt-dot" style="background:<?php echo esc_attr( $s->color ); ?>"></span><a href="<?php echo esc_url( RZT_Admin::url( 'rzt-services', array( 'edit' => $s->id ) ) ); ?>"><strong><?php echo esc_html( $s->name ); ?></strong></a></td>
						<td><?php echo (int) $s->duration; ?> min</td>
						<td><?php echo (int) $s->buffer_after; ?> min</td>
						<td><?php echo esc_html( RZT_Settings::price( $s->price ) . ( null !== $s->price_child ? ' / djeca ' . RZT_Settings::price( $s->price_child ) : '' ) ); ?></td>
						<td><?php echo (int) $s->capacity > 1 ? (int) $s->capacity . ' osoba' : '1 rezervacija'; ?></td>
						<td><?php echo $names ? esc_html( implode( ', ', $names ) ) : '<em>nitko – nije dostupna za rezervaciju</em>'; ?></td>
						<td><?php echo $s->active ? 'Aktivna' : 'Neaktivna'; ?></td>
						<td class="rzt-actions">
							<a href="<?php echo esc_url( RZT_Admin::url( 'rzt-services', array( 'edit' => $s->id ) ) ); ?>">Uredi</a>
							<a class="rzt-delete" href="<?php echo esc_url( RZT_Admin::action_url( 'rzt_delete_service', array( 'id' => $s->id ) ) ); ?>" onclick="return confirm('Obrisati uslugu?');">Obriši</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">Shortcode za jednu uslugu: <code>[rezervacije usluga="ID"]</code>. ID vidite u adresi pri uređivanju.</p>
		</div>
		<?php
	}

	/**
	 * Obrazac usluge.
	 *
	 * @param int $id 0 = nova.
	 */
	private static function service_form( $id ) {
		$s        = $id ? RZT_DB::service( $id ) : null;
		$assigned = array();
		if ( $s ) {
			foreach ( RZT_DB::staff() as $m ) {
				if ( in_array( $id, RZT_DB::staff_service_ids( $m->id ), true ) ) {
					$assigned[] = (int) $m->id;
				}
			}
		}
		?>
		<div class="wrap rzt-wrap">
			<h1><?php echo $s ? 'Uredi uslugu' : 'Nova usluga'; ?></h1>
			<p><a href="<?php echo esc_url( RZT_Admin::url( 'rzt-services' ) ); ?>">← Sve usluge</a></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'rzt_save_service' ); ?>
				<input type="hidden" name="action" value="rzt_save_service">
				<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
				<div class="rzt-panel">
					<table class="form-table">
						<tr><th><label for="name">Naziv</label></th><td><input class="regular-text" name="name" id="name" value="<?php echo esc_attr( $s ? $s->name : '' ); ?>" required></td></tr>
						<tr><th><label for="description">Opis</label></th><td><textarea class="large-text" rows="3" name="description" id="description"><?php echo esc_textarea( $s ? $s->description : '' ); ?></textarea></td></tr>
						<tr><th><label for="duration">Trajanje (min)</label></th><td><input type="number" min="5" max="1440" step="5" name="duration" id="duration" value="<?php echo (int) ( $s ? $s->duration : 60 ); ?>"></td></tr>
						<tr><th><label for="buffer_after">Pauza nakon (min)</label></th><td><input type="number" min="0" max="240" step="5" name="buffer_after" id="buffer_after" value="<?php echo (int) ( $s ? $s->buffer_after : 0 ); ?>"><p class="description">Vrijeme za pripremu ili čišćenje prije sljedećeg klijenta.</p></td></tr>
						<tr><th><label for="price">Cijena (<?php echo esc_html( RZT_Settings::get( 'currency' ) ); ?>)</label></th><td><input name="price" id="price" inputmode="decimal" value="<?php echo esc_attr( $s ? number_format( (float) $s->price, 2, ',', '' ) : '0,00' ); ?>"></td></tr>
						<tr><th><label for="price_child">Cijena za djecu (<?php echo esc_html( RZT_Settings::get( 'currency' ) ); ?>)</label></th><td><input name="price_child" id="price_child" inputmode="decimal" value="<?php echo esc_attr( $s && null !== $s->price_child ? number_format( (float) $s->price_child, 2, ',', '' ) : '' ); ?>"><p class="description">Ostavite prazno ako nema posebne cijene za djecu. Ako je upisana, klijent upisuje broj odraslih i djece.</p></td></tr>
						<tr><th><label for="capacity">Kapacitet po terminu (osoba)</label></th><td><input type="number" min="1" max="1000" name="capacity" id="capacity" value="<?php echo (int) ( $s ? $s->capacity : 1 ); ?>" class="small-text"><p class="description">1 = jedan klijent po terminu (cijena je po rezervaciji). Više od 1 = grupni termin: više rezervacija dijeli isti termin dok se ne popuni, cijena je po osobi.</p></td></tr>
						<tr><th><label for="step">Razmak početaka termina (min)</label></th><td><input type="number" min="0" max="720" step="5" name="step" id="step" value="<?php echo (int) ( $s ? $s->step : 0 ); ?>" class="small-text"><p class="description">0 = koristi opću postavku. Npr. 90 uz radno vrijeme od 10:00 nudi 10:00, 11:30, 13:00…</p></td></tr>
						<tr><th><label for="color">Boja u kalendaru</label></th><td><input type="color" name="color" id="color" value="<?php echo esc_attr( $s ? $s->color : '#3b82f6' ); ?>"></td></tr>
						<tr><th><label for="position">Redoslijed</label></th><td><input type="number" name="position" id="position" value="<?php echo (int) ( $s ? $s->position : 0 ); ?>"></td></tr>
						<tr><th>Aktivna</th><td><label><input type="checkbox" name="active" value="1" <?php checked( $s ? (int) $s->active : 1, 1 ); ?>> Prikaži u obrascu za rezervaciju</label></td></tr>
						<tr><th>Zaposlenici</th><td>
							<?php $all_staff = RZT_DB::staff(); ?>
							<?php if ( ! $all_staff ) : ?>
								<em>Najprije <a href="<?php echo esc_url( RZT_Admin::url( 'rzt-staff', array( 'new' => 1 ) ) ); ?>">dodajte zaposlenika</a>.</em>
							<?php endif; ?>
							<?php foreach ( $all_staff as $m ) : ?>
								<label class="rzt-check-row"><input type="checkbox" name="staff[]" value="<?php echo (int) $m->id; ?>" <?php checked( in_array( (int) $m->id, $assigned, true ) ); ?>> <?php echo esc_html( $m->name ); ?></label>
							<?php endforeach; ?>
						</td></tr>
					</table>
				</div>
				<p class="submit"><button class="button button-primary button-large">Spremi uslugu</button></p>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Zaposlenici                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Popis ili uređivanje zaposlenika.
	 */
	public static function staff() {
		if ( RZT_Admin::get( 'new' ) || RZT_Admin::get( 'edit' ) ) {
			self::staff_form( absint( RZT_Admin::get( 'edit' ) ) );
			return;
		}
		?>
		<div class="wrap rzt-wrap">
			<h1 class="wp-heading-inline">Zaposlenici</h1>
			<a href="<?php echo esc_url( RZT_Admin::url( 'rzt-staff', array( 'new' => 1 ) ) ); ?>" class="page-title-action">Dodaj zaposlenika</a>
			<hr class="wp-header-end">
			<table class="widefat striped rzt-table">
				<thead><tr><th>Ime</th><th>Kontakt</th><th>Radni dani</th><th>Status</th><th>Akcije</th></tr></thead>
				<tbody>
				<?php $list = RZT_DB::staff(); ?>
				<?php if ( ! $list ) : ?>
					<tr><td colspan="5">Još nema zaposlenika.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $list as $m ) :
					$hours = RZT_DB::working_hours( $m->id );
					$days  = array();
					foreach ( $hours as $d => $h ) {
						$days[] = mb_substr( self::WEEKDAYS[ $d ], 0, 3 ) . ' ' . substr( $h->start_time, 0, 5 ) . '–' . substr( $h->end_time, 0, 5 );
					}
					?>
					<tr>
						<td><a href="<?php echo esc_url( RZT_Admin::url( 'rzt-staff', array( 'edit' => $m->id ) ) ); ?>"><strong><?php echo esc_html( $m->name ); ?></strong></a></td>
						<td><?php echo esc_html( $m->email ); ?><?php echo $m->phone ? '<br>' . esc_html( $m->phone ) : ''; ?></td>
						<td><?php echo $days ? esc_html( implode( ', ', $days ) ) : '<em>nije postavljeno</em>'; ?></td>
						<td><?php echo $m->active ? 'Aktivan' : 'Neaktivan'; ?></td>
						<td class="rzt-actions">
							<a href="<?php echo esc_url( RZT_Admin::url( 'rzt-staff', array( 'edit' => $m->id ) ) ); ?>">Uredi</a>
							<a class="rzt-delete" href="<?php echo esc_url( RZT_Admin::action_url( 'rzt_delete_staff', array( 'id' => $m->id ) ) ); ?>" onclick="return confirm('Obrisati zaposlenika?');">Obriši</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Obrazac zaposlenika s radnim vremenom.
	 *
	 * @param int $id 0 = novi.
	 */
	private static function staff_form( $id ) {
		$m        = $id ? RZT_DB::staff_member( $id ) : null;
		$hours    = $m ? RZT_DB::working_hours( $id ) : array();
		$services = $m ? RZT_DB::staff_service_ids( $id ) : array();
		?>
		<div class="wrap rzt-wrap">
			<h1><?php echo $m ? 'Uredi zaposlenika' : 'Novi zaposlenik'; ?></h1>
			<p><a href="<?php echo esc_url( RZT_Admin::url( 'rzt-staff' ) ); ?>">← Svi zaposlenici</a></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'rzt_save_staff' ); ?>
				<input type="hidden" name="action" value="rzt_save_staff">
				<input type="hidden" name="id" value="<?php echo (int) $id; ?>">

				<div class="rzt-panel">
					<h2>Podaci</h2>
					<table class="form-table">
						<tr><th><label for="name">Ime i prezime</label></th><td><input class="regular-text" name="name" id="name" value="<?php echo esc_attr( $m ? $m->name : '' ); ?>" required></td></tr>
						<tr><th><label for="email">E-mail</label></th><td><input class="regular-text" type="email" name="email" id="email" value="<?php echo esc_attr( $m ? $m->email : '' ); ?>"><p class="description">Na ovu adresu stižu obavijesti o novim rezervacijama (ako je uključeno u postavkama).</p></td></tr>
						<tr><th><label for="phone">Telefon</label></th><td><input class="regular-text" name="phone" id="phone" value="<?php echo esc_attr( $m ? $m->phone : '' ); ?>"></td></tr>
						<tr><th><label for="position">Redoslijed</label></th><td><input type="number" name="position" id="position" value="<?php echo (int) ( $m ? $m->position : 0 ); ?>"></td></tr>
						<tr><th>Aktivan</th><td><label><input type="checkbox" name="active" value="1" <?php checked( $m ? (int) $m->active : 1, 1 ); ?>> Prima rezervacije</label></td></tr>
						<tr><th>Usluge</th><td>
							<?php $all = RZT_DB::services(); ?>
							<?php if ( ! $all ) : ?>
								<em>Još nema usluga. Možete ih dodijeliti kasnije.</em>
							<?php endif; ?>
							<?php foreach ( $all as $s ) : ?>
								<label class="rzt-check-row"><input type="checkbox" name="services[]" value="<?php echo (int) $s->id; ?>" <?php checked( in_array( (int) $s->id, $services, true ) ); ?>> <?php echo esc_html( $s->name ); ?></label>
							<?php endforeach; ?>
						</td></tr>
					</table>
				</div>

				<div class="rzt-panel">
					<h2>Radno vrijeme</h2>
					<table class="rzt-hours">
						<thead><tr><th>Dan</th><th>Radi</th><th>Od</th><th>Do</th><th>Pauza od</th><th>Pauza do</th></tr></thead>
						<tbody>
						<?php
						foreach ( self::WEEKDAYS as $d => $label ) :
							$h  = $hours[ $d ] ?? null;
							$on = $m ? (bool) $h : $d <= 5; // Novi zaposlenik: pon–pet.
							?>
							<tr>
								<td><strong><?php echo esc_html( $label ); ?></strong></td>
								<td><input type="checkbox" name="day_<?php echo (int) $d; ?>_on" value="1" <?php checked( $on ); ?>></td>
								<td><input type="time" step="300" name="day_<?php echo (int) $d; ?>_start" value="<?php echo esc_attr( $h ? substr( $h->start_time, 0, 5 ) : '08:00' ); ?>"></td>
								<td><input type="time" step="300" name="day_<?php echo (int) $d; ?>_end" value="<?php echo esc_attr( $h ? substr( $h->end_time, 0, 5 ) : '16:00' ); ?>"></td>
								<td><input type="time" step="300" name="day_<?php echo (int) $d; ?>_break_start" value="<?php echo esc_attr( $h && $h->break_start ? substr( $h->break_start, 0, 5 ) : '' ); ?>"></td>
								<td><input type="time" step="300" name="day_<?php echo (int) $d; ?>_break_end" value="<?php echo esc_attr( $h && $h->break_end ? substr( $h->break_end, 0, 5 ) : '' ); ?>"></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description">Godišnje odmore i blagdane unesite pod <a href="<?php echo esc_url( RZT_Admin::url( 'rzt-days-off' ) ); ?>">Neradni dani</a>.</p>
				</div>

				<p class="submit"><button class="button button-primary button-large">Spremi zaposlenika</button></p>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Neradni dani                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Neradni dani (blagdani, godišnji odmori).
	 */
	public static function days_off() {
		global $wpdb;
		$t     = RZT_DB::table( 'days_off' );
		$st    = RZT_DB::table( 'staff' );
		$today = ( new DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT d.*, s.name AS staff_name FROM {$t} d LEFT JOIN {$st} s ON s.id = d.staff_id WHERE d.day >= %s ORDER BY d.day ASC LIMIT 500", $today ) );
		?>
		<div class="wrap rzt-wrap">
			<h1>Neradni dani</h1>
			<div class="rzt-panel">
				<h2>Dodaj neradne dane</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rzt-filters">
					<?php wp_nonce_field( 'rzt_add_days_off' ); ?>
					<input type="hidden" name="action" value="rzt_add_days_off">
					<select name="staff_id"><?php self::staff_options( 0, 'Svi zaposlenici (npr. blagdan)' ); ?></select>
					<label>Od <input type="date" name="from" required></label>
					<label>Do <input type="date" name="to"></label>
					<input type="text" name="note" placeholder="Napomena (npr. Božić)">
					<button class="button button-primary">Dodaj</button>
				</form>
				<p class="description">Ostavite "Do" prazno za jedan dan. Na neradne dane nema slobodnih termina u obrascu.</p>
			</div>

			<table class="widefat striped rzt-table">
				<thead><tr><th>Datum</th><th>Za koga</th><th>Napomena</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="4">Nema nadolazećih neradnih dana.</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'd.m.Y.', $r->day ) ); ?></td>
						<td><?php echo $r->staff_id ? esc_html( $r->staff_name ) : '<strong>Svi</strong>'; ?></td>
						<td><?php echo esc_html( $r->note ); ?></td>
						<td class="rzt-actions"><a class="rzt-delete" href="<?php echo esc_url( RZT_Admin::action_url( 'rzt_delete_day_off', array( 'id' => $r->id ) ) ); ?>">Ukloni</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Postavke                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Postavke.
	 */
	public static function settings() {
		$s = RZT_Settings::all();

		$num = static function ( $key, $label, $desc = '', $min = 0, $max = 9999 ) use ( $s ) {
			printf(
				'<tr><th><label for="%1$s">%2$s</label></th><td><input type="number" min="%4$d" max="%5$d" name="%1$s" id="%1$s" value="%3$d" class="small-text">%6$s</td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				(int) $s[ $key ],
				(int) $min,
				(int) $max,
				$desc ? '<p class="description">' . esc_html( $desc ) . '</p>' : ''
			);
		};
		$chk = static function ( $key, $label ) use ( $s ) {
			printf( '<label class="rzt-check-row"><input type="checkbox" name="%s" value="1" %s> %s</label>', esc_attr( $key ), checked( ! empty( $s[ $key ] ), true, false ), esc_html( $label ) );
		};
		$templates = array(
			'new'       => 'Klijentu: nova rezervacija',
			'approved'  => 'Klijentu: termin potvrđen / promijenjen',
			'cancelled' => 'Klijentu: termin otkazan',
			'reminder'  => 'Klijentu: podsjetnik',
			'admin'     => 'Administratoru i zaposleniku: nova rezervacija',
		);
		?>
		<div class="wrap rzt-wrap">
			<h1>Postavke</h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'rzt_save_settings' ); ?>
				<input type="hidden" name="action" value="rzt_save_settings">

				<div class="rzt-panel">
					<h2>Sezona</h2>
					<table class="form-table">
						<tr><th>Rezervacije zatvorene</th><td><?php $chk( 'bookings_paused', 'Privremeno zatvori online rezervacije (npr. izvan sezone)' ); ?></td></tr>
						<tr><th><label for="paused_message">Poruka dok su zatvorene</label></th><td><textarea class="large-text" rows="2" name="paused_message" id="paused_message"><?php echo esc_textarea( $s['paused_message'] ); ?></textarea></td></tr>
						<tr><th><label for="closed_from">Park zatvoren svake godine</label></th><td>
							od <input name="closed_from" id="closed_from" class="small-text" placeholder="1.11." value="<?php echo esc_attr( $s['closed_from'] ? RZT_Settings::md_label( $s['closed_from'] ) : '' ); ?>">
							do <input name="closed_to" class="small-text" placeholder="31.3." value="<?php echo esc_attr( $s['closed_to'] ? RZT_Settings::md_label( $s['closed_to'] ) : '' ); ?>">
							<p class="description">Dan i mjesec, npr. od 1.11. do 31.3. Obrazac ostaje vidljiv, ali se ti datumi ne mogu rezervirati. Ostavite prazno ako nema zatvaranja.</p>
						</td></tr>
						<tr><th><label for="open_from">Rezervacije moguće od datuma</label></th><td><input type="date" name="open_from" id="open_from" value="<?php echo esc_attr( $s['open_from'] ); ?>"><p class="description">Neobavezno. Termini prije ovog datuma se ne nude (npr. otvaranje sezone).</p></td></tr>
					</table>
				</div>

				<div class="rzt-panel">
					<h2>Rezervacije</h2>
					<table class="form-table">
						<?php $num( 'slot_step', 'Razmak između ponuđenih termina (min)', 'Npr. 15 = nudi 9:00, 9:15, 9:30…', 5, 240 ); ?>
						<?php $num( 'min_lead_hours', 'Najmanje sati unaprijed', 'Koliko sati prije početka se termin najkasnije može rezervirati.', 0, 720 ); ?>
						<?php $num( 'max_days_ahead', 'Najviše dana unaprijed', '', 1, 730 ); ?>
						<?php $num( 'cancel_limit_hours', 'Otkazivanje najkasnije (sati prije)', 'Klijent može sam otkazati preko linka iz e-maila do ovog roka.', 0, 720 ); ?>
						<tr><th><label for="default_status">Status nove rezervacije</label></th><td>
							<select name="default_status" id="default_status">
								<option value="approved" <?php selected( $s['default_status'], 'approved' ); ?>>Odmah potvrđen</option>
								<option value="pending" <?php selected( $s['default_status'], 'pending' ); ?>>Na čekanju (potvrđujete ručno)</option>
							</select>
						</td></tr>
						<tr><th><label for="currency">Valuta</label></th><td><input name="currency" id="currency" value="<?php echo esc_attr( $s['currency'] ); ?>" class="small-text"></td></tr>
						<tr><th><label for="success_message">Poruka nakon rezervacije</label></th><td><textarea class="large-text" rows="2" name="success_message" id="success_message"><?php echo esc_textarea( $s['success_message'] ); ?></textarea></td></tr>
					</table>
				</div>

				<div class="rzt-panel">
					<h2>Obavijesti</h2>
					<table class="form-table">
						<tr><th><label for="from_name">Ime pošiljatelja</label></th><td><input class="regular-text" name="from_name" id="from_name" value="<?php echo esc_attr( $s['from_name'] ); ?>"></td></tr>
						<tr><th><label for="from_email">E-mail pošiljatelja</label></th><td><input class="regular-text" type="email" name="from_email" id="from_email" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="npr. info@vasadomena.hr"><p class="description">Preporučeno. Adresa na domeni koja smije slati s ovog servera (SPF/DMARC). Koristi se kao pošiljatelj i povratna adresa, a odgovori klijenata stižu na nju. Ako je prazno, koristi se wordpress@<?php echo esc_html( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?>, što mnogi poslužitelji (npr. Gmail) odbijaju.</p></td></tr>
						<tr><th><label for="admin_email">E-mail administratora</label></th><td><input class="regular-text" type="email" name="admin_email" id="admin_email" value="<?php echo esc_attr( $s['admin_email'] ); ?>"></td></tr>
						<tr><th>Slanje</th><td>
							<?php $chk( 'notify_admin', 'Obavijesti administratora o novoj rezervaciji' ); ?>
							<?php $chk( 'notify_staff', 'Obavijesti zaposlenika o novoj rezervaciji' ); ?>
							<?php $chk( 'reminder_enabled', 'Šalji podsjetnik klijentu' ); ?>
						</td></tr>
						<?php $num( 'reminder_hours', 'Podsjetnik (sati prije termina)', 'Provjera se radi svakih sat vremena putem WP Crona.', 1, 168 ); ?>
					</table>
				</div>

				<div class="rzt-panel">
					<h2>Predlošci e-mailova</h2>
					<p class="description">Oznake: <code>{ime}</code> <code>{email}</code> <code>{telefon}</code> <code>{usluga}</code> <code>{zaposlenik}</code> <code>{osobe}</code> <code>{datum}</code> <code>{vrijeme}</code> <code>{cijena}</code> <code>{status}</code> <code>{napomena}</code> <code>{link_otkazivanja}</code> <code>{tvrtka}</code></p>
					<?php foreach ( $templates as $key => $label ) : ?>
						<h3><?php echo esc_html( $label ); ?></h3>
						<p><input class="large-text" name="tpl_<?php echo esc_attr( $key ); ?>_subject" value="<?php echo esc_attr( $s[ "tpl_{$key}_subject" ] ); ?>" aria-label="Naslov"></p>
						<p><textarea class="large-text code" rows="8" name="tpl_<?php echo esc_attr( $key ); ?>_body" aria-label="Tekst"><?php echo esc_textarea( $s[ "tpl_{$key}_body" ] ); ?></textarea></p>
					<?php endforeach; ?>
				</div>

				<p class="submit"><button class="button button-primary button-large">Spremi postavke</button></p>
			</form>

			<div class="rzt-panel">
				<h2>Testni e-mail</h2>
				<?php $err = get_option( 'rzt_last_mail_error' ); ?>
				<?php if ( $err ) : ?>
					<div class="notice notice-error inline"><p><strong>Zadnja greška pri slanju</strong> (<?php echo esc_html( mysql2date( 'd.m.Y. H:i', $err['time'] ) ); ?>): <?php echo esc_html( $err['message'] ); ?></p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rzt-filters">
					<?php wp_nonce_field( 'rzt_test_email' ); ?>
					<input type="hidden" name="action" value="rzt_test_email">
					<input type="email" class="regular-text" name="test_to" value="<?php echo esc_attr( $s['admin_email'] ); ?>" required>
					<button class="button">Pošalji testni e-mail</button>
				</form>
				<p class="description">Najprije spremite postavke. Test koristi trenutno spremljenog pošiljatelja.</p>
			</div>
		</div>
		<?php
	}
}
