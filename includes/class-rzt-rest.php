<?php
/**
 * REST API za obrazac rezervacije.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Javni endpointi: usluge, dostupni dani, slobodni termini, rezervacija.
 */
class RZT_Rest {

	const NS = 'rzt/v1';

	/**
	 * Registracija.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Rute.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/services',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'services' ),
				'permission_callback' => '__return_true',
			)
		);

		$common = array(
			'service' => array(
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
			'staff'   => array(
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			'persons' => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			self::NS,
			'/days',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'days' ),
				'permission_callback' => '__return_true',
				'args'                => $common + array(
					'month' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/slots',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'slots' ),
				'permission_callback' => '__return_true',
				'args'                => $common + array(
					'date' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/book',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'book' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Aktivne usluge s pripadajućim zaposlenicima.
	 *
	 * @return WP_REST_Response
	 */
	public static function services() {
		if ( RZT_Settings::get( 'bookings_paused' ) ) {
			return rest_ensure_response(
				array(
					'paused'   => true,
					'message'  => (string) RZT_Settings::get( 'paused_message' ),
					'services' => array(),
				)
			);
		}
		$out = array();
		foreach ( RZT_DB::services( true ) as $s ) {
			$staff = array();
			foreach ( RZT_DB::staff_for_service( $s->id ) as $m ) {
				$staff[] = array(
					'id'   => (int) $m->id,
					'name' => $m->name,
				);
			}
			if ( ! $staff ) {
				continue; // Usluga bez zaposlenika ne može se rezervirati.
			}
			$out[] = array(
				'id'          => (int) $s->id,
				'name'        => $s->name,
				'description' => $s->description,
				'duration'    => (int) $s->duration,
				'price'       => RZT_Settings::price( $s->price ),
				'price_raw'   => (float) $s->price,
				'price_child' => null === $s->price_child ? null : (float) $s->price_child,
				'capacity'    => max( 1, (int) $s->capacity ),
				'staff'       => $staff,
			);
		}
		return rest_ensure_response(
			array(
				'paused'   => false,
				'message'  => '',
				'notice'   => RZT_Settings::season_notice(),
				'services' => $out,
			)
		);
	}

	/**
	 * Dani s barem jednim slobodnim terminom.
	 *
	 * @param WP_REST_Request $req Zahtjev.
	 * @return WP_REST_Response
	 */
	public static function days( WP_REST_Request $req ) {
		return rest_ensure_response(
			RZT_Availability::available_days( $req['service'], $req['staff'], $req['month'], max( 1, (int) $req['persons'] ) )
		);
	}

	/**
	 * Slobodni termini za datum.
	 *
	 * @param WP_REST_Request $req Zahtjev.
	 * @return WP_REST_Response
	 */
	public static function slots( WP_REST_Request $req ) {
		$times = array_map(
			static function ( $s ) {
				return array(
					'time' => $s['time'],
					'free' => (int) $s['free'],
				);
			},
			RZT_Availability::slots( $req['service'], $req['staff'], $req['date'], max( 1, (int) $req['persons'] ) )
		);
		return rest_ensure_response( $times );
	}

	/**
	 * Kreira rezervaciju.
	 *
	 * @param WP_REST_Request $req Zahtjev.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function book( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		if ( ! is_array( $p ) ) {
			$p = $req->get_body_params();
		}

		// Honeypot polje: botovi ga popune, ljudi ga ne vide.
		if ( ! empty( $p['website'] ) ) {
			return new WP_Error( 'rzt_spam', 'Zahtjev odbijen.', array( 'status' => 400 ) );
		}

		// Jednostavno ograničenje: najviše 5 rezervacija po IP adresi u 10 minuta.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'rzt_rl_' . md5( $ip );
		$cnt = (int) get_transient( $key );
		if ( $cnt >= 5 ) {
			return new WP_Error( 'rzt_rate', 'Previše pokušaja. Pokušajte ponovno za nekoliko minuta.', array( 'status' => 429 ) );
		}

		if ( RZT_Settings::get( 'bookings_paused' ) ) {
			return new WP_Error( 'rzt_paused', (string) RZT_Settings::get( 'paused_message' ), array( 'status' => 400 ) );
		}

		if ( empty( $p['privacy'] ) ) {
			return new WP_Error( 'rzt_privacy', 'Potrebna je privola za obradu podataka.', array( 'status' => 400 ) );
		}

		$result = RZT_Booking::create(
			array(
				'service_id'     => $p['service'] ?? 0,
				'staff_id'       => $p['staff'] ?? 0,
				'date'           => $p['date'] ?? '',
				'time'           => $p['time'] ?? '',
				'customer_name'  => $p['name'] ?? '',
				'customer_email' => $p['email'] ?? '',
				'customer_phone' => $p['phone'] ?? '',
				'notes'          => $p['notes'] ?? '',
				'adults'         => $p['adults'] ?? 1,
				'children'       => $p['children'] ?? 0,
			)
		);

		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		set_transient( $key, $cnt + 1, 10 * MINUTE_IN_SECONDS );

		$appt     = RZT_DB::appointment( $result );
		$statuses = RZT_Settings::statuses();
		return rest_ensure_response(
			array(
				'id'      => $result,
				'status'  => $statuses[ $appt->status ] ?? $appt->status,
				'message' => RZT_Settings::get( 'success_message' ),
			)
		);
	}
}
