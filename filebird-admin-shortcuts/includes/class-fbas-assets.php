<?php
/**
 * Scripts de la médiathèque.
 *
 * @package FileBird_Admin_Shortcuts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Charge le script qui sélectionne le dossier dans l’arbre FileBird.
 */
class FBAS_Assets {

	/**
	 * Accès aux dossiers FileBird.
	 *
	 * @var FBAS_FileBird
	 */
	private $filebird;

	/**
	 * Constructeur.
	 *
	 * @param FBAS_FileBird $filebird Accès aux dossiers FileBird.
	 */
	public function __construct( FBAS_FileBird $filebird ) {
		$this->filebird = $filebird;
	}

	/**
	 * Branche les hooks WordPress.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_media_script' ) );
	}

	/**
	 * Charge le script sur la médiathèque lorsqu’un dossier est demandé.
	 *
	 * @param string $hook_suffix Suffixe de la page courante.
	 * @return void
	 */
	public function enqueue_media_script( $hook_suffix ) {
		if ( 'upload.php' !== $hook_suffix ) {
			return;
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}

		$folder_id = $this->get_requested_folder_id();

		if ( ! $folder_id || ! $this->filebird->folder_exists( $folder_id ) ) {
			return;
		}

		/*
		 * En mode liste, FileBird sélectionne déjà le dossier à partir du
		 * paramètre « fbv ». Le script de clic n’est donc utile qu’en grille.
		 */
		$media_mode    = get_user_option( 'media_library_mode', get_current_user_id() );
		$native_folder = $this->get_native_folder_id();

		if ( 'list' === $media_mode && $native_folder === $folder_id ) {
			return;
		}

		wp_enqueue_script(
			'fbas-media-folder',
			FBAS_URL . 'assets/js/media-folder.js',
			array(),
			FBAS_VERSION,
			true
		);

		wp_localize_script(
			'fbas-media-folder',
			'fbasMediaFolder',
			array(
				'folderId'  => $folder_id,
				'ancestors' => array_values( array_map( 'intval', $this->filebird->get_ancestor_ids( $folder_id ) ) ),
				'maxWait'   => 15000,
			)
		);
	}

	/**
	 * Lit l’identifiant du dossier demandé dans l’URL.
	 *
	 * @return int
	 */
	private function get_requested_folder_id() {
		$candidates = array();

		if ( isset( $_GET['fbv_folder'] ) ) {
			$candidates[] = wp_unslash( $_GET['fbv_folder'] );
		}

		if ( isset( $_GET['fbv'] ) ) {
			$candidates[] = wp_unslash( $_GET['fbv'] );
		}

		foreach ( $candidates as $candidate ) {
			$folder_id = $this->parse_folder_id( $candidate );

			if ( $folder_id ) {
				return $folder_id;
			}
		}

		return 0;
	}

	/**
	 * Lit uniquement le paramètre natif « fbv ».
	 *
	 * @return int
	 */
	private function get_native_folder_id() {
		if ( ! isset( $_GET['fbv'] ) ) {
			return 0;
		}

		return $this->parse_folder_id( wp_unslash( $_GET['fbv'] ) );
	}

	/**
	 * Convertit une valeur en identifiant de dossier positif.
	 *
	 * @param mixed $raw Valeur brute.
	 * @return int
	 */
	private function parse_folder_id( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return 0;
		}

		$folder_id = filter_var(
			(string) $raw,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 1,
				),
			)
		);

		return false === $folder_id ? 0 : (int) $folder_id;
	}
}
