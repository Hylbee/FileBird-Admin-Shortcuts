<?php
/**
 * Plugin Name:       FileBird Admin Shortcuts
 * Plugin URI:        https://hylbee.com/
 * Description:       Ajoute des raccourcis dans le menu d’administration vers des dossiers FileBird ou des liens personnalisés.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Hylbee
 * Author URI:        https://hylbee.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       filebird-admin-shortcuts
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'FBAS_VERSION', '1.1.0' );
define( 'FBAS_FILE', __FILE__ );
define( 'FBAS_PATH', plugin_dir_path( __FILE__ ) );
define( 'FBAS_URL', plugin_dir_url( __FILE__ ) );

require_once FBAS_PATH . 'includes/class-fbas-filebird.php';
require_once FBAS_PATH . 'includes/class-fbas-shortcuts.php';
require_once FBAS_PATH . 'includes/class-fbas-settings.php';
require_once FBAS_PATH . 'includes/class-fbas-assets.php';

/**
 * Charge le domaine de traduction.
 *
 * @return void
 */
function fbas_load_textdomain() {
	load_plugin_textdomain(
		'filebird-admin-shortcuts',
		false,
		dirname( plugin_basename( FBAS_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'fbas_load_textdomain' );

/**
 * Initialise le plugin dans l’administration.
 *
 * @return void
 */
function fbas_init() {
	if ( ! is_admin() ) {
		return;
	}

	$filebird  = new FBAS_FileBird();
	$shortcuts = new FBAS_Shortcuts( $filebird );
	$settings  = new FBAS_Settings( $filebird, $shortcuts );
	$assets    = new FBAS_Assets( $filebird );

	$shortcuts->hooks();
	$settings->hooks();
	$assets->hooks();
}
add_action( 'plugins_loaded', 'fbas_init' );
