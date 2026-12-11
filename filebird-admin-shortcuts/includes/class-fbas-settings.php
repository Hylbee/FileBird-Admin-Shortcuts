<?php
/**
 * Page de réglages des raccourcis.
 *
 * @package FileBird_Admin_Shortcuts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ajoute la page de configuration et enregistre l’option.
 */
class FBAS_Settings {

	/**
	 * Accès aux dossiers FileBird.
	 *
	 * @var FBAS_FileBird
	 */
	private $filebird;

	/**
	 * Gestion des raccourcis.
	 *
	 * @var FBAS_Shortcuts
	 */
	private $shortcuts;

	/**
	 * Erreurs déjà ajoutées pendant la requête.
	 *
	 * Le callback d’assainissement peut être appelé deux fois par WordPress
	 * (update_option puis add_option lors du premier enregistrement). On évite
	 * ainsi les notifications en double.
	 *
	 * @var array<string, bool>
	 */
	private $added_errors = array();

	/**
	 * Constructeur.
	 *
	 * @param FBAS_FileBird  $filebird  Accès aux dossiers FileBird.
	 * @param FBAS_Shortcuts $shortcuts Gestion des raccourcis.
	 */
	public function __construct( FBAS_FileBird $filebird, FBAS_Shortcuts $shortcuts ) {
		$this->filebird  = $filebird;
		$this->shortcuts = $shortcuts;
	}

	/**
	 * Branche les hooks WordPress.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FBAS_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Ajoute la page sous « Réglages ».
	 *
	 * @return void
	 */
	public function add_page() {
		add_options_page(
			__( 'Raccourcis FileBird', 'filebird-admin-shortcuts' ),
			__( 'Raccourcis FileBird', 'filebird-admin-shortcuts' ),
			'manage_options',
			'fbas-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enregistre l’option et son assainissement.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			'fbas_settings',
			FBAS_Shortcuts::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_shortcuts' ),
			)
		);
	}

	/**
	 * Charge les styles et scripts de la page de réglages.
	 *
	 * @param string $hook_suffix Suffixe de la page courante.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_fbas-settings' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'fbas-settings',
			FBAS_URL . 'assets/css/settings.css',
			array(),
			FBAS_VERSION
		);

		wp_enqueue_script(
			'fbas-settings',
			FBAS_URL . 'assets/js/settings.js',
			array(),
			FBAS_VERSION,
			true
		);

		/*
		 * Construire l’aperçu de chaque icône avec le même rendu que le menu
		 * WordPress. Depuis la 7.2, certaines Dashicons sont remplacées par
		 * des SVG ; l’aperçu doit suivre ce remplacement.
		 */
		$icon_choices = $this->get_icon_choices();

		foreach ( $this->shortcuts->get_shortcuts() as $shortcut ) {
			if ( ! empty( $shortcut['icon'] ) && ! isset( $icon_choices[ $shortcut['icon'] ] ) ) {
				$icon_choices[ $shortcut['icon'] ] = $shortcut['icon'];
			}
		}

		$icon_previews = array();

		foreach ( array_keys( $icon_choices ) as $icon_class ) {
			$icon_previews[ $icon_class ] = $this->get_icon_preview_html( $icon_class );
		}

		wp_localize_script(
			'fbas-settings',
			'fbasSettings',
			array(
				'confirmRemove' => __( 'Supprimer ce raccourci ?', 'filebird-admin-shortcuts' ),
				'emptyText'     => __( 'Aucun raccourci pour le moment. Cliquez sur « Ajouter un raccourci ».', 'filebird-admin-shortcuts' ),
				'iconPreviews'  => $icon_previews,
			)
		);
	}

	/**
	 * Ajoute un lien « Réglages » dans la liste des extensions.
	 *
	 * @param string[] $links Liens existants.
	 * @return string[]
	 */
	public function plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=fbas-settings' ) ),
			esc_html__( 'Réglages', 'filebird-admin-shortcuts' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Affiche la page de réglages.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$shortcuts         = $this->shortcuts->get_shortcuts();
		$folder_options    = $this->filebird->get_folder_options();
		$folders_available = $this->filebird->is_available();
		$plugin_active     = $this->filebird->is_plugin_active();
		$default_type      = empty( $folder_options ) ? FBAS_Shortcuts::TYPE_LINK : FBAS_Shortcuts::TYPE_FILEBIRD;
		$rows              = $shortcuts;

		if ( empty( $rows ) ) {
			$rows = array(
				array(
					'type' => $default_type,
				),
			);
		}

		?>
		<div class="wrap fbas-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<p class="fbas-intro">
				<?php
				esc_html_e(
					'Chaque raccourci ajoute une entrée dans le menu d’administration. Il peut ouvrir un dossier FileBird ou une autre page de l’administration, comme une page d’extension.',
					'filebird-admin-shortcuts'
				);
				?>
			</p>

			<?php settings_errors(); ?>

			<?php if ( ! $folders_available ) : ?>
				<div class="notice notice-error inline">
					<p>
						<?php if ( $this->existing_has_filebird( $shortcuts ) ) : ?>
							<?php
							esc_html_e(
								'La table des dossiers FileBird est introuvable. Réactivez FileBird pour modifier ou supprimer les raccourcis FileBird existants.',
								'filebird-admin-shortcuts'
							);
							?>
						<?php else : ?>
							<?php
							esc_html_e(
								'La table des dossiers FileBird est introuvable. Vous pouvez tout de même créer des raccourcis de type lien personnalisé.',
								'filebird-admin-shortcuts'
							);
							?>
						<?php endif; ?>
					</p>
				</div>
			<?php elseif ( ! $plugin_active ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						esc_html_e(
							'La table FileBird existe, mais FileBird ne semble pas actif. Les raccourcis FileBird ne fonctionneront qu’après réactivation. Les liens personnalisés restent disponibles.',
							'filebird-admin-shortcuts'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $folders_available && empty( $folder_options ) ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						esc_html_e(
							'Aucun dossier FileBird n’a été trouvé. Vous pouvez créer des raccourcis de type « Lien personnalisé » ou créer d’abord un dossier dans la médiathèque.',
							'filebird-admin-shortcuts'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'fbas_settings' ); ?>
				<input type="hidden" name="fbas_shortcuts[_fbas_present]" value="1">

				<div class="fbas-table-wrap">
					<table class="widefat fbas-table">
						<thead>
							<tr>
								<th scope="col" class="fbas-col-label"><?php esc_html_e( 'Libellé', 'filebird-admin-shortcuts' ); ?></th>
								<th scope="col" class="fbas-col-target"><?php esc_html_e( 'Destination', 'filebird-admin-shortcuts' ); ?></th>
								<th scope="col" class="fbas-col-icon"><?php esc_html_e( 'Icône', 'filebird-admin-shortcuts' ); ?></th>
								<th scope="col" class="fbas-col-capability"><?php esc_html_e( 'Capacité', 'filebird-admin-shortcuts' ); ?></th>
								<th scope="col" class="fbas-col-position"><?php esc_html_e( 'Position', 'filebird-admin-shortcuts' ); ?></th>
								<th scope="col" class="fbas-col-enabled"><?php esc_html_e( 'Actif', 'filebird-admin-shortcuts' ); ?></th>
								<th scope="col" class="fbas-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'filebird-admin-shortcuts' ); ?></span></th>
							</tr>
						</thead>
						<tbody id="fbas-rows">
							<?php foreach ( $rows as $index => $shortcut ) : ?>
								<?php $this->render_row( $index, $shortcut, $folder_options ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<p class="fbas-help">
					<?php
					esc_html_e(
						'Pour un dossier FileBird, l’utilisateur doit aussi pouvoir accéder à la médiathèque (upload_files). Pour un lien, utilisez la capacité requise par la page cible (souvent manage_options pour une page de réglages). La position 11 place le bouton juste après « Médias ».',
						'filebird-admin-shortcuts'
					);
					?>
				</p>

				<p>
					<button type="button" class="button" id="fbas-add-row">
						<?php esc_html_e( '+ Ajouter un raccourci', 'filebird-admin-shortcuts' ); ?>
					</button>
				</p>

				<?php submit_button( __( 'Enregistrer les raccourcis', 'filebird-admin-shortcuts' ) ); ?>
			</form>

			<template id="fbas-row-template">
				<?php $this->render_row( '__INDEX__', array( 'type' => $default_type ), $folder_options ); ?>
			</template>

			<datalist id="fbas-capabilities">
				<option value="upload_files"></option>
				<option value="edit_posts"></option>
				<option value="edit_pages"></option>
				<option value="manage_options"></option>
				<option value="read"></option>
			</datalist>

			<p class="fbas-credit">
				<?php esc_html_e( 'Développé par', 'filebird-admin-shortcuts' ); ?>
				<a href="https://hylbee.com/" target="_blank" rel="noopener noreferrer">Hylbee</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Affiche une ligne de raccourci.
	 *
	 * @param int|string           $index          Index de la ligne (ou « __INDEX__ » pour le modèle JS).
	 * @param array<string, mixed> $shortcut       Données du raccourci.
	 * @param array<int, string>   $folder_options Dossiers disponibles.
	 * @return void
	 */
	private function render_row( $index, $shortcut, $folder_options ) {
		$defaults = array(
			'id'         => '',
			'label'      => '',
			'type'       => FBAS_Shortcuts::TYPE_FILEBIRD,
			'url'        => '',
			'folder_id'  => 0,
			'capability' => 'upload_files',
			'icon'       => 'dashicons-lock',
			'position'   => 11,
			'enabled'    => 1,
		);

		$shortcut = wp_parse_args( $shortcut, $defaults );

		$type = isset( $shortcut['type'] ) && in_array( $shortcut['type'], array( FBAS_Shortcuts::TYPE_FILEBIRD, FBAS_Shortcuts::TYPE_LINK ), true )
			? $shortcut['type']
			: FBAS_Shortcuts::TYPE_FILEBIRD;

		$index      = (string) $index;
		$name       = 'fbas_shortcuts[' . $index . ']';
		$id_base    = 'fbas-row-' . $index;
		$folder_id  = absint( $shortcut['folder_id'] );
		$url        = isset( $shortcut['url'] ) ? (string) $shortcut['url'] : '';
		$is_link    = ( FBAS_Shortcuts::TYPE_LINK === $type );
		$has_folder = ! $is_link && $folder_id && isset( $folder_options[ $folder_id ] );
		$link_url   = $is_link ? FBAS_Shortcuts::sanitize_link_url( $url ) : '';
		$row_class  = ( ! $is_link && $folder_id && ! $has_folder ) ? 'fbas-row--warning' : '';
		$icons      = $this->get_icon_choices();
		$can_open   = ! empty( $shortcut['id'] ) && ! empty( $shortcut['enabled'] ) && current_user_can( $shortcut['capability'] );

		if ( $can_open ) {
			$can_open = $is_link
				? ( '' !== $link_url )
				: ( $has_folder && current_user_can( 'upload_files' ) );
		}

		?>
		<tr class="<?php echo esc_attr( $row_class ); ?>">
			<td class="fbas-col-label">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-label' ); ?>">
					<?php esc_html_e( 'Libellé', 'filebird-admin-shortcuts' ); ?>
				</label>
				<input
					type="text"
					class="regular-text fbas-label-input"
					id="<?php echo esc_attr( $id_base . '-label' ); ?>"
					name="<?php echo esc_attr( $name ); ?>[label]"
					value="<?php echo esc_attr( $shortcut['label'] ); ?>"
					placeholder="<?php esc_attr_e( 'Ex. Espaces Élus', 'filebird-admin-shortcuts' ); ?>"
				>
			</td>

			<td class="fbas-col-target">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-type' ); ?>">
					<?php esc_html_e( 'Type de destination', 'filebird-admin-shortcuts' ); ?>
				</label>
				<select
					class="fbas-type-select"
					id="<?php echo esc_attr( $id_base . '-type' ); ?>"
					name="<?php echo esc_attr( $name ); ?>[type]"
				>
					<option value="<?php echo esc_attr( FBAS_Shortcuts::TYPE_FILEBIRD ); ?>" <?php selected( $type, FBAS_Shortcuts::TYPE_FILEBIRD ); ?>>
						<?php esc_html_e( 'Dossier FileBird', 'filebird-admin-shortcuts' ); ?>
					</option>
					<option value="<?php echo esc_attr( FBAS_Shortcuts::TYPE_LINK ); ?>" <?php selected( $type, FBAS_Shortcuts::TYPE_LINK ); ?>>
						<?php esc_html_e( 'Lien personnalisé', 'filebird-admin-shortcuts' ); ?>
					</option>
				</select>

				<div class="fbas-target fbas-target--filebird"<?php echo $is_link ? ' hidden' : ''; ?>>
					<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-folder' ); ?>">
						<?php esc_html_e( 'Dossier FileBird', 'filebird-admin-shortcuts' ); ?>
					</label>
					<select
						class="fbas-folder-select"
						id="<?php echo esc_attr( $id_base . '-folder' ); ?>"
						name="<?php echo esc_attr( $name ); ?>[folder_id]"
					>
						<option value="0"><?php esc_html_e( '— Choisir un dossier —', 'filebird-admin-shortcuts' ); ?></option>
						<?php foreach ( $folder_options as $option_id => $option_label ) : ?>
							<option value="<?php echo esc_attr( $option_id ); ?>" <?php selected( $folder_id, $option_id ); ?>>
								<?php echo esc_html( $option_label ); ?>
							</option>
						<?php endforeach; ?>
						<?php if ( $folder_id && ! $has_folder ) : ?>
							<option value="<?php echo esc_attr( $folder_id ); ?>" selected>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: FileBird folder ID. */
										__( 'Dossier #%d (introuvable)', 'filebird-admin-shortcuts' ),
										$folder_id
									)
								);
								?>
							</option>
						<?php endif; ?>
					</select>

					<?php if ( $folder_id && ! $has_folder ) : ?>
						<span class="fbas-warning"><?php esc_html_e( 'Dossier introuvable. Choisissez un autre dossier ou recréez-le dans FileBird.', 'filebird-admin-shortcuts' ); ?></span>
					<?php elseif ( $has_folder ) : ?>
						<span class="fbas-folder-path"><?php echo esc_html( $this->filebird->get_folder_path( $folder_id ) ); ?></span>
					<?php endif; ?>
				</div>

				<div class="fbas-target fbas-target--link"<?php echo $is_link ? '' : ' hidden'; ?>>
					<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-url' ); ?>">
						<?php esc_html_e( 'Lien personnalisé', 'filebird-admin-shortcuts' ); ?>
					</label>
					<input
						type="text"
						class="fbas-url-input"
						id="<?php echo esc_attr( $id_base . '-url' ); ?>"
						name="<?php echo esc_attr( $name ); ?>[url]"
						value="<?php echo esc_attr( $url ); ?>"
						placeholder="options-general.php?page=democracy-poll"
					>
					<span class="fbas-url-help">
						<?php esc_html_e( 'Lien interne (ex. options-general.php?page=…), chemin du site (/…) ou URL complète (https://…).', 'filebird-admin-shortcuts' ); ?>
					</span>
					<?php if ( $is_link && '' === $link_url && ( '' !== $url || ! empty( $shortcut['id'] ) ) ) : ?>
						<span class="fbas-warning"><?php esc_html_e( 'Lien manquant ou invalide. Utilisez un chemin interne, une URL du site ou une URL complète en http(s).', 'filebird-admin-shortcuts' ); ?></span>
					<?php endif; ?>
				</div>

				<?php if ( $can_open ) : ?>
					<a
						class="fbas-open-link"
						href="<?php echo esc_url( $this->shortcuts->get_menu_url( $shortcut ) ); ?>"
						target="_blank"
						rel="noopener noreferrer"
					>
						<?php esc_html_e( 'Ouvrir ce raccourci', 'filebird-admin-shortcuts' ); ?>
					</a>
				<?php endif; ?>
			</td>

			<td class="fbas-col-icon">
				<div class="fbas-icon-cell">
					<span class="fbas-icon-preview" aria-hidden="true"><?php echo $this->get_icon_preview_html( $shortcut['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG WordPress ou span échappé. ?></span>
					<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-icon' ); ?>">
						<?php esc_html_e( 'Icône', 'filebird-admin-shortcuts' ); ?>
					</label>
					<select
						class="fbas-icon-select"
						id="<?php echo esc_attr( $id_base . '-icon' ); ?>"
						name="<?php echo esc_attr( $name ); ?>[icon]"
					>
						<?php foreach ( $icons as $icon_class => $icon_label ) : ?>
							<option value="<?php echo esc_attr( $icon_class ); ?>" <?php selected( $shortcut['icon'], $icon_class ); ?>>
								<?php echo esc_html( $icon_label ); ?>
							</option>
						<?php endforeach; ?>
						<?php if ( ! empty( $shortcut['icon'] ) && ! isset( $icons[ $shortcut['icon'] ] ) ) : ?>
							<option value="<?php echo esc_attr( $shortcut['icon'] ); ?>" selected>
								<?php echo esc_html( $shortcut['icon'] ); ?>
							</option>
						<?php endif; ?>
					</select>
				</div>
			</td>

			<td class="fbas-col-capability">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-capability' ); ?>">
					<?php esc_html_e( 'Capacité requise', 'filebird-admin-shortcuts' ); ?>
				</label>
				<input
					type="text"
					class="fbas-capability-input"
					id="<?php echo esc_attr( $id_base . '-capability' ); ?>"
					name="<?php echo esc_attr( $name ); ?>[capability]"
					value="<?php echo esc_attr( $shortcut['capability'] ); ?>"
					list="fbas-capabilities"
					placeholder="upload_files"
				>
			</td>

			<td class="fbas-col-position">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id_base . '-position' ); ?>">
					<?php esc_html_e( 'Position dans le menu', 'filebird-admin-shortcuts' ); ?>
				</label>
				<input
					type="number"
					class="small-text"
					id="<?php echo esc_attr( $id_base . '-position' ); ?>"
					name="<?php echo esc_attr( $name ); ?>[position]"
					value="<?php echo esc_attr( $shortcut['position'] ); ?>"
					min="1"
					max="999"
					step="1"
				>
			</td>

			<td class="fbas-col-enabled">
				<label class="fbas-switch">
					<input
						type="checkbox"
						name="<?php echo esc_attr( $name ); ?>[enabled]"
						value="1"
						<?php checked( 1, (int) $shortcut['enabled'] ); ?>
					>
					<span class="screen-reader-text"><?php esc_html_e( 'Raccourci actif', 'filebird-admin-shortcuts' ); ?></span>
				</label>
			</td>

			<td class="fbas-col-actions">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $shortcut['id'] ); ?>">
				<button type="button" class="button fbas-remove-row" title="<?php esc_attr_e( 'Supprimer ce raccourci', 'filebird-admin-shortcuts' ); ?>">
					<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Supprimer ce raccourci', 'filebird-admin-shortcuts' ); ?></span>
				</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Retourne l’aperçu HTML d’une icône, avec le même rendu que le menu WordPress.
	 *
	 * Depuis WordPress 7.2, les Dashicons qui ont un équivalent « core-admin »
	 * sont rendues en SVG dans le menu. On utilise la même API pour l’aperçu.
	 *
	 * @param string $dashicon Classe Dashicon.
	 * @return string HTML sûr.
	 */
	private function get_icon_preview_html( $dashicon ) {
		$dashicon = sanitize_html_class( (string) $dashicon );

		if ( 0 !== strpos( $dashicon, 'dashicons-' ) ) {
			$dashicon = 'dashicons-lock';
		}

		if ( class_exists( 'WP_Icons_Registry' ) ) {
			$registry = WP_Icons_Registry::get_instance();

			if ( method_exists( $registry, 'get_admin_icon_name_for_dashicon' ) ) {
				$icon_name = $registry->get_admin_icon_name_for_dashicon( $dashicon );

				if ( $icon_name ) {
					if ( function_exists( 'wp_get_icon' ) ) {
						return wp_get_icon(
							$icon_name,
							array(
								'size'  => 20,
								'class' => 'fbas-preview-svg',
							)
						);
					}

					// Le menu n’affiche pas d’icône si le SVG est indisponible.
					return '';
				}
			}
		}

		return '<span class="dashicons ' . esc_attr( $dashicon ) . '" aria-hidden="true"></span>';
	}

	/**
	 * Retourne les icônes Dashicons proposées.
	 *
	 * @return array<string, string>
	 */
	private function get_icon_choices() {
		$icons = array(
			'dashicons-lock'           => __( 'Cadenas', 'filebird-admin-shortcuts' ),
			'dashicons-folder'         => __( 'Dossier', 'filebird-admin-shortcuts' ),
			'dashicons-open-folder'    => __( 'Dossier ouvert', 'filebird-admin-shortcuts' ),
			'dashicons-category'       => __( 'Catégorie', 'filebird-admin-shortcuts' ),
			'dashicons-images-alt2'    => __( 'Images', 'filebird-admin-shortcuts' ),
			'dashicons-format-gallery' => __( 'Galerie', 'filebird-admin-shortcuts' ),
			'dashicons-admin-media'    => __( 'Média', 'filebird-admin-shortcuts' ),
			'dashicons-groups'         => __( 'Groupes', 'filebird-admin-shortcuts' ),
			'dashicons-businessman'    => __( 'Utilisateur', 'filebird-admin-shortcuts' ),
			'dashicons-shield'         => __( 'Bouclier', 'filebird-admin-shortcuts' ),
			'dashicons-star-filled'    => __( 'Étoile', 'filebird-admin-shortcuts' ),
			'dashicons-download'       => __( 'Téléchargement', 'filebird-admin-shortcuts' ),
			'dashicons-cloud'          => __( 'Cloud', 'filebird-admin-shortcuts' ),
			'dashicons-archive'        => __( 'Archive', 'filebird-admin-shortcuts' ),
			'dashicons-portfolio'      => __( 'Portfolio', 'filebird-admin-shortcuts' ),
			'dashicons-media-document' => __( 'Document', 'filebird-admin-shortcuts' ),
			'dashicons-video-alt3'     => __( 'Vidéo', 'filebird-admin-shortcuts' ),
			'dashicons-format-audio'   => __( 'Audio', 'filebird-admin-shortcuts' ),
			'dashicons-admin-page'     => __( 'Page', 'filebird-admin-shortcuts' ),
			'dashicons-admin-generic'  => __( 'Générique', 'filebird-admin-shortcuts' ),
		);

		/**
		 * Permet d’ajouter ou de retirer des icônes.
		 *
		 * @param array<string, string> $icons Classes Dashicons => libellés.
		 */
		return apply_filters( 'fbas_icon_choices', $icons );
	}

	/**
	 * Assainit la liste des raccourcis avant enregistrement.
	 *
	 * Ce callback doit être idempotent : WordPress peut l’appeler deux fois
	 * lors du premier enregistrement (update_option puis add_option). Il ne
	 * doit donc pas dépendre d’un champ marqueur qui disparaît au second passage.
	 *
	 * @param mixed $input Valeur soumise.
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize_shortcuts( $input ) {
		$existing = get_option( FBAS_Shortcuts::OPTION, array() );

		if ( ! is_array( $input ) ) {
			return is_array( $existing ) ? $existing : array();
		}

		// Champ technique présent uniquement pour forcer la soumission de l’option.
		unset( $input['_fbas_present'] );

		$existing_shortcuts    = is_array( $existing ) ? $existing : array();
		$has_existing_filebird = $this->existing_has_filebird( $existing_shortcuts );
		$needs_filebird        = $this->input_needs_filebird( $input );

		/*
		 * Si FileBird est indisponible, on préserve les raccourcis existants
		 * plutôt que de les perdre. Les liens personnalisés restent utilisables
		 * s’il n’y a aucun raccourci FileBird à préserver.
		 */
		if ( ! $this->filebird->is_available() && ( $has_existing_filebird || $needs_filebird ) ) {
			$this->add_error(
				'fbas_filebird_unavailable',
				__( 'FileBird est indisponible : les raccourcis n’ont pas été modifiés.', 'filebird-admin-shortcuts' )
			);

			return $existing_shortcuts;
		}

		$sanitized = array();
		$used_ids  = array();

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$type = isset( $row['type'] ) && is_scalar( $row['type'] )
				? sanitize_key( (string) $row['type'] )
				: FBAS_Shortcuts::TYPE_FILEBIRD;

			if ( ! in_array( $type, array( FBAS_Shortcuts::TYPE_FILEBIRD, FBAS_Shortcuts::TYPE_LINK ), true ) ) {
				$type = FBAS_Shortcuts::TYPE_FILEBIRD;
			}

			$label     = isset( $row['label'] ) && is_scalar( $row['label'] )
				? trim( sanitize_text_field( (string) $row['label'] ) )
				: '';
			$folder_id = isset( $row['folder_id'] ) && is_scalar( $row['folder_id'] )
				? absint( $row['folder_id'] )
				: 0;
			$raw_url   = isset( $row['url'] ) && is_scalar( $row['url'] )
				? trim( (string) $row['url'] )
				: '';

			$is_empty = ( '' === $label ) && (
				( FBAS_Shortcuts::TYPE_LINK === $type && '' === $raw_url ) ||
				( FBAS_Shortcuts::TYPE_FILEBIRD === $type && 0 === $folder_id )
			);

			if ( $is_empty ) {
				continue;
			}

			if ( '' === $label ) {
				$this->add_error(
					'fbas_missing_label',
					__( 'Un raccourci sans libellé a été ignoré.', 'filebird-admin-shortcuts' )
				);
				continue;
			}

			$url         = '';
			$folder_name = '';

			if ( FBAS_Shortcuts::TYPE_LINK === $type ) {
				$url = FBAS_Shortcuts::sanitize_link_url( $raw_url );

				if ( '' === $url ) {
					$this->add_error(
						'fbas_missing_link',
						sprintf(
							/* translators: %s: shortcut label. */
							__( 'Le raccourci « %s » n’a pas de lien valide. Il a été ignoré.', 'filebird-admin-shortcuts' ),
							$label
						)
					);
					continue;
				}

				$folder_id = 0;
			} else {
				if ( ! $folder_id ) {
					$this->add_error(
						'fbas_missing_folder',
						sprintf(
							/* translators: %s: shortcut label. */
							__( 'Le raccourci « %s » n’a pas de dossier FileBird. Il a été ignoré.', 'filebird-admin-shortcuts' ),
							$label
						)
					);
					continue;
				}

				$folder = $this->filebird->get_folder( $folder_id );

				if ( ! $folder ) {
					$this->add_error(
						'fbas_invalid_folder',
						sprintf(
							/* translators: 1: shortcut label, 2: folder ID. */
							__( 'Le dossier #%2$d du raccourci « %1$s » est introuvable. Le raccourci a été ignoré.', 'filebird-admin-shortcuts' ),
							$label,
							$folder_id
						)
					);
					continue;
				}

				$folder_name = sanitize_text_field( $folder->name );
				$url         = '';
			}

			$id = isset( $row['id'] ) && is_scalar( $row['id'] )
				? sanitize_key( (string) $row['id'] )
				: '';

			if ( '' === $id ) {
				$id = sanitize_title( $label );

				if ( '' === $id ) {
					$id = 'raccourci';
				}
			}

			$base_id = $id;
			$suffix  = 2;

			while ( isset( $used_ids[ $id ] ) ) {
				$id = $base_id . '-' . $suffix;
				$suffix++;
			}

			$used_ids[ $id ] = true;

			$capability = isset( $row['capability'] ) && is_scalar( $row['capability'] )
				? sanitize_key( (string) $row['capability'] )
				: 'upload_files';

			if ( '' === $capability ) {
				$capability = 'upload_files';
			}

			$icon = isset( $row['icon'] ) && is_scalar( $row['icon'] )
				? sanitize_html_class( (string) $row['icon'] )
				: 'dashicons-lock';

			if ( 0 !== strpos( $icon, 'dashicons-' ) ) {
				$icon = 'dashicons-lock';
			}

			$position = isset( $row['position'] ) && is_scalar( $row['position'] )
				? (int) $row['position']
				: 11;
			$position = max( 1, min( 999, $position ) );

			$sanitized[] = array(
				'id'          => $id,
				'label'       => $label,
				'type'        => $type,
				'url'         => $url,
				'folder_id'   => $folder_id,
				'folder_name' => $folder_name,
				'capability'  => $capability,
				'icon'        => $icon,
				'position'    => $position,
				'enabled'     => ! empty( $row['enabled'] ) ? 1 : 0,
			);
		}

		// Une erreur de lecture survenue pendant la validation ne doit pas
		// entraîner la suppression des raccourcis existants.
		if ( ! $this->filebird->is_available() && ( $has_existing_filebird || $needs_filebird ) ) {
			$this->add_error(
				'fbas_filebird_unavailable',
				__( 'FileBird est indisponible : les raccourcis n’ont pas été modifiés.', 'filebird-admin-shortcuts' )
			);

			return $existing_shortcuts;
		}

		return $sanitized;
	}

	/**
	 * Ajoute une erreur de réglages sans doublon.
	 *
	 * @param string $code    Code de l’erreur.
	 * @param string $message Message.
	 * @return void
	 */
	private function add_error( $code, $message ) {
		$key = $code . '|' . $message;

		if ( isset( $this->added_errors[ $key ] ) ) {
			return;
		}

		$this->added_errors[ $key ] = true;

		add_settings_error( 'fbas_shortcuts', $code, $message );
	}

	/**
	 * Indique si les données soumises contiennent un raccourci FileBird.
	 *
	 * @param array $input Données soumises.
	 * @return bool
	 */
	private function input_needs_filebird( $input ) {
		if ( ! is_array( $input ) ) {
			return false;
		}

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$type = isset( $row['type'] ) && is_scalar( $row['type'] )
				? sanitize_key( (string) $row['type'] )
				: FBAS_Shortcuts::TYPE_FILEBIRD;

			if ( FBAS_Shortcuts::TYPE_LINK !== $type ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Indique si l’option existante contient un raccourci FileBird.
	 *
	 * @param array $shortcuts Raccourcis existants.
	 * @return bool
	 */
	private function existing_has_filebird( $shortcuts ) {
		if ( ! is_array( $shortcuts ) ) {
			return false;
		}

		foreach ( $shortcuts as $shortcut ) {
			if ( ! is_array( $shortcut ) ) {
				continue;
			}

			$type = isset( $shortcut['type'] ) && is_scalar( $shortcut['type'] )
				? sanitize_key( (string) $shortcut['type'] )
				: FBAS_Shortcuts::TYPE_FILEBIRD;

			if ( FBAS_Shortcuts::TYPE_LINK !== $type ) {
				return true;
			}
		}

		return false;
	}
}
