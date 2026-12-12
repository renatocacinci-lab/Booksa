<?php
/**
 * Plugin Name:       Booksa
 * Plugin URI:        https://github.com/renatocacinci-lab/Booksa
 * Description:       Online rezervacija termina: usluge, zaposlenici, radno vrijeme, kalendar i e-mail obavijesti.
 * Version:           1.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Lynx digital
 * Author URI:        https://lynx-digital.net/
 * License:           GPL-2.0-or-later
 * Text Domain:       rezervacije-termina
 *
 * @package RezervacijeTermina
 */

defined( 'ABSPATH' ) || exit;

define( 'RZT_VERSION', '1.2.2' );
define( 'RZT_DB_VERSION', '1.1.0' );
define( 'RZT_FILE', __FILE__ );
define( 'RZT_DIR', plugin_dir_path( __FILE__ ) );
define( 'RZT_URL', plugin_dir_url( __FILE__ ) );

require_once RZT_DIR . 'includes/class-rzt-db.php';
require_once RZT_DIR . 'includes/class-rzt-install.php';
require_once RZT_DIR . 'includes/class-rzt-settings.php';
require_once RZT_DIR . 'includes/class-rzt-availability.php';
require_once RZT_DIR . 'includes/class-rzt-booking.php';
require_once RZT_DIR . 'includes/class-rzt-email.php';
require_once RZT_DIR . 'includes/class-rzt-rest.php';
require_once RZT_DIR . 'includes/class-rzt-frontend.php';
require_once RZT_DIR . 'includes/class-rzt-cron.php';

if ( is_admin() ) {
	require_once RZT_DIR . 'includes/admin/class-rzt-admin.php';
}

register_activation_hook( __FILE__, array( 'RZT_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RZT_Cron', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		RZT_Install::maybe_upgrade();
		RZT_Rest::init();
		RZT_Frontend::init();
		RZT_Cron::init();
		if ( is_admin() ) {
			RZT_Admin::init();
		}
	}
);
