<?php
/**
 * Gestion des raccourcis et des entrées de menu.
 *
 * @package FileBird_Admin_Shortcuts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enregistre les entrées de menu et redirige vers leur destination.
 */
class FBAS_Shortcuts {

	/**
	 * Nom de l’option contenant les raccourcis.
	 */
	const OPTION = 'fbas_shortcuts';

	/**
	 * Raccourci vers un dossier FileBird.
	 */
	const TYPE_FILEBIRD = 'filebird';

	/**
	 * Raccourci vers un lien personnalisé.
	 */
	const TYPE_LINK = 'link';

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
		add_action( 'admin_menu', array( $this, 'register_menus' ), 99 );
		add_action( 'admin_notices', array( $this, 'shortcut_error_notice' ) );
	}

	/**
	 * Retourne les raccourcis enregistrés.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_shortcuts() {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$shortcuts = array();
		$seen      = array();

		foreach ( $stored as $shortcut ) {
			$normalized = $this->normalize( $shortcut );

			if ( ! $normalized || isset( $seen[ $normalized['id'] ] ) ) {
				continue;
			}

			$seen[ $normalized['id'] ] = true;
			$shortcuts[]              = $normalized;
		}

		return $shortcuts;
	}

	/**
	 * Retourne un raccourci par son identifiant.
	 *
	 * @param string $shortcut_id Identifiant du raccourci.
	 * @return array<string, mixed>|null
	 */
	public function get_shortcut( $shortcut_id ) {
		$shortcut_id = sanitize_key( $shortcut_id );

		foreach ( $this->get_shortcuts() as $shortcut ) {
			if ( $shortcut['id'] === $shortcut_id ) {
				return $shortcut;
			}
		}

		return null;
	}

	/**
	 * Retourne l’URL d’administration d’un raccourci.
	 *
	 * @param array<string, mixed> $shortcut Raccourci.
	 * @return string
	 */
	public function get_menu_url( $shortcut ) {
		return add_query_arg(
			'page',
			self::get_menu_slug( $shortcut['id'] ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Retourne le slug de menu d’un raccourci.
	 *
	 * @param string $shortcut_id Identifiant du raccourci.
	 * @return string
	 */
	public static function get_menu_slug( $shortcut_id ) {
		return 'fbas-shortcut-' . sanitize_key( $shortcut_id );
	}

	/**
	 * Ajoute les entrées de menu pour chaque raccourci actif.
	 *
	 * @return void
	 */
	public function register_menus() {
		$used_positions = array();

		foreach ( $this->get_shortcuts() as $shortcut ) {
			if ( empty( $shortcut['enabled'] ) ) {
				continue;
			}

			if ( ! current_user_can( $shortcut['capability'] ) ) {
				continue;
			}

			if ( self::TYPE_LINK === $shortcut['type'] ) {
				// Ne pas afficher un lien vide ou invalide.
				if ( '' === self::sanitize_link_url( $shortcut['url'] ) ) {
					continue;
				}
			} else {
				// Un dossier supprimé ne doit pas produire un lien mort.
				if ( ! current_user_can( 'upload_files' ) ) {
					continue;
				}

				if ( ! $this->filebird->folder_exists( $shortcut['folder_id'] ) ) {
					continue;
				}
			}

			// Conserver l’ordre de configuration lorsque plusieurs boutons
			// partagent la même position.
			$position = (float) $shortcut['position'];

			while ( isset( $used_positions[ (string) $position ] ) ) {
				$position += 0.0001;
			}

			$used_positions[ (string) $position ] = true;

			$hook = add_menu_page(
				$shortcut['label'],
				$shortcut['label'],
				$shortcut['capability'],
				self::get_menu_slug( $shortcut['id'] ),
				'__return_null',
				$shortcut['icon'],
				$position
			);

			if ( ! $hook ) {
				continue;
			}

			add_action(
				'load-' . $hook,
				function () use ( $shortcut ) {
					$this->redirect_shortcut( $shortcut );
				}
			);
		}
	}

	/**
	 * Redirige vers la destination d’un raccourci.
	 *
	 * @param array<string, mixed> $shortcut Raccourci normalisé.
	 * @return void
	 */
	private function redirect_shortcut( $shortcut ) {
		if ( self::TYPE_LINK === $shortcut['type'] ) {
			$this->redirect_to_link( $shortcut );
			return;
		}

		$this->redirect_to_folder( (int) $shortcut['folder_id'] );
	}

	/**
	 * Redirige vers la médiathèque avec le dossier demandé.
	 *
	 * FileBird utilise le paramètre « fbv » dans son propre code. Le paramètre
	 * « fbv_folder » sert de repère à notre script de sélection dans l’arbre.
	 *
	 * @param int $folder_id Identifiant du dossier FileBird.
	 * @return void
	 */
	public function redirect_to_folder( $folder_id ) {
		$folder_id = absint( $folder_id );

		if ( ! $folder_id || ! $this->filebird->folder_exists( $folder_id ) ) {
			wp_safe_redirect(
				add_query_arg(
					'fbas_notice',
					'folder-missing',
					admin_url( 'upload.php' )
				)
			);
			exit;
		}

		$url = add_query_arg(
			array(
				'fbv'        => $folder_id,
				'fbv_folder' => $folder_id,
			),
			admin_url( 'upload.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Redirige vers un lien personnalisé.
	 *
	 * @param array<string, mixed> $shortcut Raccourci normalisé.
	 * @return void
	 */
	private function redirect_to_link( $shortcut ) {
		$safe_url = self::sanitize_link_url( isset( $shortcut['url'] ) ? $shortcut['url'] : '' );
		$url      = self::build_link_url( $safe_url );

		if ( '' === $url ) {
			wp_safe_redirect(
				add_query_arg(
					'fbas_notice',
					'link-missing',
					admin_url()
				)
			);
			exit;
		}

		/*
		 * wp_safe_redirect() bloque les domaines externes. Le lien ayant été
		 * validé et configuré par un administrateur, on autorise ce cas avec
		 * wp_redirect() en repli.
		 */
		if ( ! wp_safe_redirect( $url ) ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- URL http(s) validée, configurée par un administrateur.
			wp_redirect( $url );
		}

		exit;
	}

	/**
	 * Affiche un message si une destination a disparu entre-temps.
	 *
	 * @return void
	 */
	public function shortcut_error_notice() {
		$raw_notice = isset( $_GET['fbas_notice'] ) ? wp_unslash( $_GET['fbas_notice'] ) : '';
		$notice     = is_scalar( $raw_notice ) ? sanitize_key( (string) $raw_notice ) : '';

		$messages = array(
			'folder-missing' => __( 'Le dossier FileBird associé à ce raccourci est introuvable.', 'filebird-admin-shortcuts' ),
			'link-missing'   => __( 'Le lien associé à ce raccourci est introuvable ou invalide.', 'filebird-admin-shortcuts' ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		$message = esc_html( $messages[ $notice ] );

		if ( current_user_can( 'manage_options' ) ) {
			$message .= ' <a href="' . esc_url( admin_url( 'options-general.php?page=fbas-settings' ) ) . '">'
				. esc_html__( 'Vérifier les raccourcis', 'filebird-admin-shortcuts' )
				. '</a>';
		}

		echo '<div class="notice notice-error is-dismissible"><p>' . wp_kses_post( $message ) . '</p></div>';
	}

	/**
	 * Valide et normalise un lien personnalisé.
	 *
	 * Les chemins relatifs sont acceptés : « options-general.php?page=slug »
	 * est interprété comme une URL de l’administration. Les URL absolues
	 * doivent utiliser http ou https.
	 *
	 * @param mixed $raw Valeur brute.
	 * @return string Lien normalisé, ou chaîne vide si invalide.
	 */
	public static function sanitize_link_url( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}

		$raw = trim( sanitize_text_field( (string) $raw ) );

		if ( '' === $raw ) {
			return '';
		}

		// Refuser les espaces, caractères de contrôle, chevrons, guillemets et backslashes.
		if ( preg_match( '/[\x00-\x20\x7F<>"\'\\\\`]/', $raw ) ) {
			return '';
		}

		if ( 0 === strpos( $raw, '#' ) ) {
			return '';
		}

		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $raw ) ) {
			$scheme = strtolower( (string) wp_parse_url( $raw, PHP_URL_SCHEME ) );

			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				return '';
			}

			$host = wp_parse_url( $raw, PHP_URL_HOST );

			if ( empty( $host ) ) {
				return '';
			}

			$url = esc_url_raw( $raw );

			return $url ? $url : '';
		}

		if ( 0 === strpos( $raw, '//' ) ) {
			$host = wp_parse_url( 'https:' . $raw, PHP_URL_HOST );

			if ( empty( $host ) ) {
				return '';
			}

			$url = esc_url_raw( 'https:' . $raw );

			return $url ? $url : '';
		}

		// Refuser les remontées de répertoire dans les chemins relatifs.
		if ( preg_match( '#(^|/)\.\.(/|$)#', $raw ) ) {
			return '';
		}

		return $raw;
	}

	/**
	 * Construit l’URL absolue d’un lien stocké.
	 *
	 * @param mixed $url Lien validé.
	 * @return string
	 */
	public static function build_link_url( $url ) {
		if ( ! is_scalar( $url ) ) {
			return '';
		}

		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}

		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}

		if ( 0 === strpos( $url, '/' ) ) {
			return home_url( $url );
		}

		if ( 0 === strpos( $url, '?' ) ) {
			return admin_url( 'admin.php' . $url );
		}

		return admin_url( $url );
	}

	/**
	 * Normalise un raccourci stocké.
	 *
	 * Les liens invalides et les dossiers disparus restent retournés afin de
	 * pouvoir être corrigés dans la page de réglages. Ils sont simplement
	 * ignorés lors de l’enregistrement du menu.
	 *
	 * @param mixed $shortcut Données du raccourci.
	 * @return array<string, mixed>|null
	 */
	private function normalize( $shortcut ) {
		if ( ! is_array( $shortcut ) ) {
			return null;
		}

		$type = isset( $shortcut['type'] ) && is_scalar( $shortcut['type'] )
			? sanitize_key( (string) $shortcut['type'] )
			: self::TYPE_FILEBIRD;

		if ( ! in_array( $type, array( self::TYPE_FILEBIRD, self::TYPE_LINK ), true ) ) {
			$type = self::TYPE_FILEBIRD;
		}

		$label = isset( $shortcut['label'] ) && is_scalar( $shortcut['label'] )
			? trim( sanitize_text_field( (string) $shortcut['label'] ) )
			: '';
		$id    = isset( $shortcut['id'] ) && is_scalar( $shortcut['id'] )
			? sanitize_key( (string) $shortcut['id'] )
			: '';

		if ( '' === $id && '' !== $label ) {
			$id = sanitize_title( $label );
		}

		if ( '' === $label || '' === $id ) {
			return null;
		}

		$folder_id = 0;
		$url       = '';

		if ( self::TYPE_LINK === $type ) {
			$url = isset( $shortcut['url'] ) && is_scalar( $shortcut['url'] )
				? trim( sanitize_text_field( (string) $shortcut['url'] ) )
				: '';
		} else {
			$folder_id = isset( $shortcut['folder_id'] ) && is_scalar( $shortcut['folder_id'] )
				? absint( $shortcut['folder_id'] )
				: 0;
			$folder_id = $this->resolve_folder_id( $folder_id, $shortcut );

			if ( ! $folder_id ) {
				return null;
			}
		}

		$capability = isset( $shortcut['capability'] ) && is_scalar( $shortcut['capability'] )
			? sanitize_key( (string) $shortcut['capability'] )
			: 'upload_files';

		if ( '' === $capability ) {
			$capability = 'upload_files';
		}

		$icon = isset( $shortcut['icon'] ) && is_scalar( $shortcut['icon'] )
			? sanitize_html_class( (string) $shortcut['icon'] )
			: 'dashicons-lock';

		if ( 0 !== strpos( $icon, 'dashicons-' ) ) {
			$icon = 'dashicons-lock';
		}

		$position = isset( $shortcut['position'] ) && is_scalar( $shortcut['position'] )
			? (int) $shortcut['position']
			: 11;
		$position = max( 1, min( 999, $position ) );

		$enabled = array_key_exists( 'enabled', $shortcut ) ? (int) ! empty( $shortcut['enabled'] ) : 1;

		return array(
			'id'         => $id,
			'label'      => $label,
			'type'       => $type,
			'url'        => $url,
			'folder_id'  => $folder_id,
			'capability' => $capability,
			'icon'       => $icon,
			'position'   => $position,
			'enabled'    => $enabled,
		);
	}

	/**
	 * Résout un identifiant de dossier, avec secours par nom.
	 *
	 * @param int   $folder_id Identifiant enregistré.
	 * @param array $shortcut  Données du raccourci.
	 * @return int
	 */
	private function resolve_folder_id( $folder_id, $shortcut ) {
		$folder_id = absint( $folder_id );

		if ( $folder_id && $this->filebird->folder_exists( $folder_id ) ) {
			return $folder_id;
		}

		if ( ! empty( $shortcut['folder_name'] ) && is_scalar( $shortcut['folder_name'] ) ) {
			$fallback_id = $this->filebird->get_folder_id_by_name( $shortcut['folder_name'] );

			if ( $fallback_id ) {
				return (int) $fallback_id;
			}
		}

		return $folder_id;
	}
}
