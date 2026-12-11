<?php
/**
 * Nettoyage à la désinstallation.
 *
 * @package FileBird_Admin_Shortcuts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'fbas_shortcuts' );
