<?php
/**
 * Brisanje plugina: uklanja tablice i postavke.
 *
 * Podaci se brišu samo ako je u wp-config.php postavljeno:
 * define( 'RZT_DELETE_DATA_ON_UNINSTALL', true );
 * Tako se termini ne izgube slučajnim brisanjem plugina.
 *
 * @package RezervacijeTermina
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'RZT_DELETE_DATA_ON_UNINSTALL' ) || ! RZT_DELETE_DATA_ON_UNINSTALL ) {
	wp_clear_scheduled_hook( 'rzt_send_reminders' );
	return;
}

global $wpdb;
foreach ( array( 'appointments', 'days_off', 'hours', 'staff_services', 'staff', 'services' ) as $rzt_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'rzt_' . $rzt_table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'rzt_settings' );
delete_option( 'rzt_db_version' );
wp_clear_scheduled_hook( 'rzt_send_reminders' );
