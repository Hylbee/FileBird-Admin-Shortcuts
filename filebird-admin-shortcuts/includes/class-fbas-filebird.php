<?php
/**
 * Accès aux dossiers FileBird.
 *
 * @package FileBird_Admin_Shortcuts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lit les dossiers dans les tables de FileBird.
 */
class FBAS_FileBird {

	/**
	 * Dossiers chargés pour la requête courante.
	 *
	 * @var array<int, object>|null
	 */
	private $folders = null;

	/**
	 * Disponibilité de la table FileBird.
	 *
	 * @var bool|null
	 */
	private $available = null;

	/**
	 * Retourne le nom de la table des dossiers FileBird.
	 *
	 * @return string
	 */
	public function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . 'fbv';
	}

	/**
	 * Indique si la table FileBird existe.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( null !== $this->available ) {
			return $this->available;
		}

		global $wpdb;

		if ( ! is_object( $wpdb ) || empty( $wpdb->prefix ) ) {
			$this->available = false;

			return false;
		}

		$table = $this->get_table_name();
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$wpdb->esc_like( $table )
			)
		);

		$this->available = ( $found && 0 === strcasecmp( (string) $found, $table ) );

		return $this->available;
	}

	/**
	 * Indique si FileBird semble actif.
	 *
	 * La table peut rester en base après la désactivation du plugin, d’où ce
	 * contrôle séparé utilisé uniquement pour les avertissements.
	 *
	 * @return bool
	 */
	public function is_plugin_active() {
		return defined( 'NJFB_VERSION' )
			|| defined( 'NJFB_PRO_VERSION' )
			|| class_exists( 'FileBird\\Classes\\Core' )
			|| class_exists( 'FileBird\\Model\\Folder' );
	}

	/**
	 * Retourne tous les dossiers FileBird, indexés par identifiant.
	 *
	 * @return array<int, object>
	 */
	public function get_folders() {
		if ( null !== $this->folders ) {
			return $this->folders;
		}

		$this->folders = array();

		if ( ! $this->is_available() ) {
			return $this->folders;
		}

		global $wpdb;

		$table = $this->get_table_name();

		/*
		 * FileBird filtre les dossiers par auteur via ce filtre, notamment
		 * lorsqu’un dossier par utilisateur est activé. On reproduit ce
		 * comportement pour ne proposer que les dossiers réellement visibles.
		 */
		$created_by = (int) apply_filters( 'fbv_folder_created_by', 0 );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table issue du préfixe WordPress.
		$wpdb->last_error = '';
		$rows             = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, parent, ord FROM `{$table}` WHERE type = 0 AND created_by = %d ORDER BY ord ASC, name ASC",
				$created_by
			)
		);

		// Compatibilité avec les anciennes versions où « type » ou « created_by » n’existe pas.
		if ( ! empty( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table issue du préfixe WordPress.
			$rows = $wpdb->get_results(
				"SELECT id, name, parent FROM `{$table}` ORDER BY name ASC"
			);
		}

		// Si les deux requêtes échouent, ne pas considérer la table comme lisible.
		if ( ! empty( $wpdb->last_error ) ) {
			$this->available = false;

			return $this->folders;
		}

		if ( ! is_array( $rows ) ) {
			$this->available = false;

			return $this->folders;
		}

		foreach ( $rows as $row ) {
			$id = isset( $row->id ) ? absint( $row->id ) : 0;

			if ( ! $id ) {
				continue;
			}

			$this->folders[ $id ] = (object) array(
				'id'     => $id,
				'name'   => isset( $row->name ) ? (string) $row->name : '',
				'parent' => isset( $row->parent ) ? absint( $row->parent ) : 0,
				'ord'    => isset( $row->ord ) ? (int) $row->ord : 0,
			);
		}

		return $this->folders;
	}

	/**
	 * Retourne un dossier par son identifiant.
	 *
	 * @param int $folder_id Identifiant du dossier.
	 * @return object|null
	 */
	public function get_folder( $folder_id ) {
		$folder_id = absint( $folder_id );
		$folders   = $this->get_folders();

		return isset( $folders[ $folder_id ] ) ? $folders[ $folder_id ] : null;
	}

	/**
	 * Vérifie qu’un dossier existe.
	 *
	 * @param int $folder_id Identifiant du dossier.
	 * @return bool
	 */
	public function folder_exists( $folder_id ) {
		return null !== $this->get_folder( $folder_id );
	}

	/**
	 * Recherche un dossier par son nom (insensible à la casse).
	 *
	 * Utilisé comme secours pour les anciennes configurations enregistrées
	 * uniquement avec un nom de dossier.
	 *
	 * @param string $folder_name Nom du dossier.
	 * @return int|null
	 */
	public function get_folder_id_by_name( $folder_name ) {
		if ( ! is_scalar( $folder_name ) ) {
			return null;
		}

		$folder_name = trim( (string) $folder_name );

		if ( '' === $folder_name ) {
			return null;
		}

		foreach ( $this->get_folders() as $folder ) {
			if ( 0 === strcasecmp( $folder->name, $folder_name ) ) {
				return $folder->id;
			}
		}

		return null;
	}

	/**
	 * Retourne les identifiants des parents d’un dossier, de la racine vers le
	 * parent direct.
	 *
	 * @param int $folder_id Identifiant du dossier.
	 * @return int[]
	 */
	public function get_ancestor_ids( $folder_id ) {
		$ancestors = array();
		$folder    = $this->get_folder( $folder_id );
		$visited   = array( absint( $folder_id ) => true );
		$guard     = 0;

		while ( $folder && $folder->parent > 0 && $guard < 100 ) {
			$parent = $this->get_folder( $folder->parent );

			if ( ! $parent || isset( $visited[ $parent->id ] ) ) {
				break;
			}

			$visited[ $parent->id ] = true;
			array_unshift( $ancestors, $parent->id );
			$folder = $parent;
			$guard++;
		}

		return $ancestors;
	}

	/**
	 * Retourne le chemin lisible d’un dossier.
	 *
	 * @param int $folder_id Identifiant du dossier.
	 * @return string
	 */
	public function get_folder_path( $folder_id ) {
		$folder_id = absint( $folder_id );
		$ids       = $this->get_ancestor_ids( $folder_id );
		$ids[]     = $folder_id;
		$names     = array();

		foreach ( $ids as $id ) {
			$folder = $this->get_folder( $id );

			if ( $folder ) {
				$names[] = $folder->name;
			}
		}

		return implode( ' / ', $names );
	}

	/**
	 * Retourne les dossiers sous forme de liste hiérarchique pour un select.
	 *
	 * @return array<int, string> Identifiant => libellé indenté.
	 */
	public function get_folder_options() {
		$folders = $this->get_folders();

		if ( empty( $folders ) ) {
			return array();
		}

		$by_parent = array();

		foreach ( $folders as $folder ) {
			$by_parent[ $folder->parent ][] = $folder;
		}

		foreach ( $by_parent as $parent => $siblings ) {
			usort( $siblings, array( $this, 'compare_folders' ) );
			$by_parent[ $parent ] = $siblings;
		}

		$options = array();

		$walk = function ( $parent, $depth ) use ( &$walk, &$options, $by_parent ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}

			foreach ( $by_parent[ $parent ] as $folder ) {
				$options[ $folder->id ] = str_repeat( '— ', $depth ) . $folder->name;
				$walk( $folder->id, $depth + 1 );
			}
		};

		$walk( 0, 0 );

		// Dossiers orphelins ou placés dans une branche invalide.
		foreach ( $folders as $folder ) {
			if ( ! isset( $options[ $folder->id ] ) ) {
				$options[ $folder->id ] = $folder->name;
			}
		}

		return $options;
	}

	/**
	 * Trie deux dossiers frères.
	 *
	 * @param object $a Premier dossier.
	 * @param object $b Second dossier.
	 * @return int
	 */
	private function compare_folders( $a, $b ) {
		if ( $a->ord === $b->ord ) {
			return strcasecmp( $a->name, $b->name );
		}

		return ( $a->ord < $b->ord ) ? -1 : 1;
	}
}
