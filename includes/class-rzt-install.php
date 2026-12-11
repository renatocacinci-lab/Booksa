<?php
/**
 * Instalacija i nadogradnja baze.
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

/**
 * Kreira tablice i zadane postavke.
 */
class RZT_Install {

	/**
	 * Aktivacija plugina.
	 */
	public static function activate() {
		self::create_tables();
		RZT_Settings::ensure_defaults();
		RZT_Cron::schedule();
		update_option( 'rzt_db_version', RZT_DB_VERSION );
	}

	/**
	 * Nadogradnja ako se verzija sheme promijenila.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'rzt_db_version' ) !== RZT_DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Kreira ili ažurira tablice (dbDelta).
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . 'rzt_';

		$sql = "CREATE TABLE {$p}services (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  description text NULL,
  duration smallint(5) unsigned NOT NULL DEFAULT 60,
  buffer_after smallint(5) unsigned NOT NULL DEFAULT 0,
  price decimal(10,2) NOT NULL DEFAULT 0.00,
  price_child decimal(10,2) NULL,
  capacity smallint(5) unsigned NOT NULL DEFAULT 1,
  step smallint(5) unsigned NOT NULL DEFAULT 0,
  color varchar(7) NOT NULL DEFAULT '#3b82f6',
  position int(11) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id)
) {$charset};
CREATE TABLE {$p}staff (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(50) NOT NULL DEFAULT '',
  position int(11) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id)
) {$charset};
CREATE TABLE {$p}staff_services (
  staff_id bigint(20) unsigned NOT NULL,
  service_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (staff_id,service_id),
  KEY service_id (service_id)
) {$charset};
CREATE TABLE {$p}hours (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NOT NULL,
  weekday tinyint(1) unsigned NOT NULL,
  start_time time NOT NULL,
  end_time time NOT NULL,
  break_start time NULL,
  break_end time NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY staff_day (staff_id,weekday)
) {$charset};
CREATE TABLE {$p}days_off (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
  day date NOT NULL,
  note varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY day (day)
) {$charset};
CREATE TABLE {$p}appointments (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  service_id bigint(20) unsigned NOT NULL,
  staff_id bigint(20) unsigned NOT NULL,
  start_at datetime NOT NULL,
  end_at datetime NOT NULL,
  buffer_after smallint(5) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  price decimal(10,2) NOT NULL DEFAULT 0.00,
  adults smallint(5) unsigned NOT NULL DEFAULT 1,
  children smallint(5) unsigned NOT NULL DEFAULT 0,
  customer_name varchar(190) NOT NULL,
  customer_email varchar(190) NOT NULL,
  customer_phone varchar(50) NOT NULL DEFAULT '',
  notes text NULL,
  internal_note text NULL,
  token varchar(64) NOT NULL,
  reminder_sent tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY staff_start (staff_id,start_at),
  KEY start_at (start_at),
  UNIQUE KEY token (token)
) {$charset};";

		dbDelta( $sql );
	}
}
