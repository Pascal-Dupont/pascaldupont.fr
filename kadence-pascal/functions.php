<?php
/**
 * Thème enfant de Kadence pour pascaldupont.fr
 *
 * - applique les réglages Kadence du site (couleurs, polices, en-tête, pied de page) à l'activation ;
 * - charge les polices embarquées, sur le site et dans l'éditeur (aucune requête vers Google) ;
 * - fournit le formulaire de contact [pd_formulaire], sans extension ;
 * - après l'import des pages, règle la page d'accueil et les menus.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PD_VERSION', '2.0.0' );

require get_stylesheet_directory() . '/inc/entete-pied.php';
require get_stylesheet_directory() . '/inc/reglages-kadence.php';

/* ------------------------------------------------------------------ */
/* Polices et compléments de style (site public et éditeur de blocs)   */
/* ------------------------------------------------------------------ */

add_action(
	'enqueue_block_assets',
	function () {
		$dir = get_stylesheet_directory();
		$uri = get_stylesheet_directory_uri();
		foreach ( array( 'fonts', 'site' ) as $nom ) {
			$fichier = $dir . '/assets/' . $nom . '.css';
			wp_enqueue_style( 'pd-' . $nom, $uri . '/assets/' . $nom . '.css', array(), file_exists( $fichier ) ? filemtime( $fichier ) : PD_VERSION );
		}
	}
);

add_action(
	'wp_head',
	function () {
		$uri = get_stylesheet_directory_uri() . '/assets/fonts/';
		foreach ( array( 'Newsreader-normal-400-500.woff2', 'HankenGrotesk-normal-400-600.woff2' ) as $police ) {
			printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( $uri . $police ) );
		}
	},
	1
);

/* ------------------------------------------------------------------ */
/* Formulaire de contact [pd_formulaire]                               */
/* ------------------------------------------------------------------ */

function pd_types_de_projet() {
	return array(
		'Documentaire ou film institutionnel',
		'Portrait filmé',
		'Captation d\'événement',
		'Stratégie et communication',
		'Montage et post-production',
		'Autre demande',
	);
}

function pd_jeton( $t ) {
	return hash_hmac( 'sha256', (string) $t, wp_salt( 'nonce' ) );
}

add_shortcode(
	'pd_formulaire',
	function () {
		$etat     = isset( $_GET['envoi'] ) ? sanitize_key( wp_unslash( $_GET['envoi'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$messages = array(
			'ok'      => array( 'ok', 'Merci, votre message est bien parti. Je vous réponds personnellement.' ),
			'erreur'  => array( 'erreur', 'Le formulaire n\'a pas pu être envoyé. Vérifiez les champs et réessayez.' ),
			'attente' => array( 'erreur', 'Un message vient d\'être envoyé depuis votre connexion. Patientez une minute avant d\'en envoyer un autre.' ),
			'echec'   => array( 'erreur', 'Le message n\'a pas pu être remis. Écrivez-moi directement à contact@pascaldupont.fr.' ),
		);
		$t = time();

		ob_start();
		?>
		<form class="pd-formulaire" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pd_contact">
			<input type="hidden" name="pd_t" value="<?php echo esc_attr( $t ); ?>">
			<input type="hidden" name="pd_s" value="<?php echo esc_attr( pd_jeton( $t ) ); ?>">
			<p class="pd-piege" aria-hidden="true"><label>Ne pas remplir<input type="text" name="pd_site" tabindex="-1" autocomplete="off"></label></p>
			<div class="pd-deux">
				<p class="pd-champ"><label for="pd-nom">Nom et prénom</label><input id="pd-nom" name="pd_nom" autocomplete="name" required maxlength="120"></p>
				<p class="pd-champ"><label for="pd-mail">Adresse e-mail</label><input id="pd-mail" name="pd_mail" type="email" autocomplete="email" required maxlength="160"></p>
			</div>
			<p class="pd-champ">
				<label for="pd-type">Type de projet</label>
				<select id="pd-type" name="pd_type" required>
					<option value="">Choisissez…</option>
					<?php foreach ( pd_types_de_projet() as $type ) : ?>
						<option><?php echo esc_html( $type ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="pd-champ"><label for="pd-message">Votre message</label><textarea id="pd-message" name="pd_message" required maxlength="5000" rows="7"></textarea></p>
			<p class="pd-consentement"><label><input type="checkbox" name="pd_consent" value="1" required> J'accepte que ces informations servent à répondre à ma demande (voir la <a href="<?php echo esc_url( home_url( '/confidentialite/' ) ); ?>">politique de confidentialité</a>).</label></p>
			<p class="pd-envoi"><button class="pd-bouton" type="submit">Envoyer</button></p>
			<?php if ( isset( $messages[ $etat ] ) ) : ?>
				<p class="pd-retour pd-retour-<?php echo esc_attr( $messages[ $etat ][0] ); ?>" role="status"><?php echo esc_html( $messages[ $etat ][1] ); ?></p>
			<?php endif; ?>
		</form>
		<?php
		return ob_get_clean();
	}
);

function pd_redirige( $etat ) {
	wp_safe_redirect( add_query_arg( 'envoi', $etat, home_url( '/contact/' ) ) . '#formulaire' );
	exit;
}

function pd_traiter_contact() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security
		pd_redirige( 'erreur' );
	}

	// Piège à robots : un champ caché rempli, on fait comme si tout allait bien.
	if ( ! empty( $_POST['pd_site'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		pd_redirige( 'ok' );
	}

	// Jeton signé avec l'heure d'affichage : ni trop rapide (robot), ni trop ancien.
	$t   = isset( $_POST['pd_t'] ) ? (int) $_POST['pd_t'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$s   = isset( $_POST['pd_s'] ) ? (string) wp_unslash( $_POST['pd_s'] ) : ''; // phpcs:ignore WordPress.Security
	$age = time() - $t;
	if ( ! hash_equals( pd_jeton( $t ), $s ) || $age < 3 || $age > 7 * DAY_IN_SECONDS ) {
		pd_redirige( 'erreur' );
	}

	// Limite : un message par minute et par adresse IP.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'inconnue';
	$cle = 'pd_rl_' . md5( $ip );
	if ( get_transient( $cle ) ) {
		pd_redirige( 'attente' );
	}

	$nom     = isset( $_POST['pd_nom'] ) ? sanitize_text_field( wp_unslash( $_POST['pd_nom'] ) ) : ''; // phpcs:ignore WordPress.Security
	$mail    = isset( $_POST['pd_mail'] ) ? sanitize_email( wp_unslash( $_POST['pd_mail'] ) ) : ''; // phpcs:ignore WordPress.Security
	$type    = isset( $_POST['pd_type'] ) ? sanitize_text_field( wp_unslash( $_POST['pd_type'] ) ) : ''; // phpcs:ignore WordPress.Security
	$message = isset( $_POST['pd_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pd_message'] ) ) : ''; // phpcs:ignore WordPress.Security
	$accord  = ! empty( $_POST['pd_consent'] ); // phpcs:ignore WordPress.Security.NonceVerification

	if ( '' === trim( $nom ) || ! is_email( $mail ) || '' === trim( $message ) || ! $accord || ! in_array( $type, pd_types_de_projet(), true ) ) {
		pd_redirige( 'erreur' );
	}

	set_transient( $cle, 1, MINUTE_IN_SECONDS );

	$destinataire = apply_filters( 'pd_destinataire', 'contact@pascaldupont.fr' );
	$nom_propre   = trim( str_replace( array( '<', '>', '"', ',', ';' ), '', $nom ) );
	$sujet        = '[pascaldupont.fr] ' . $type . ' : ' . $nom_propre;
	$corps        = "Nom : $nom_propre\nE-mail : $mail\nType de projet : $type\n\n$message\n";
	$entetes      = array( 'Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . $nom_propre . ' <' . $mail . '>' );

	pd_redirige( wp_mail( $destinataire, $sujet, $corps, $entetes ) ? 'ok' : 'echec' );
}
add_action( 'admin_post_nopriv_pd_contact', 'pd_traiter_contact' );
add_action( 'admin_post_pd_contact', 'pd_traiter_contact' );

/* ------------------------------------------------------------------ */
/* Réglages automatiques après l'import des pages                      */
/* ------------------------------------------------------------------ */

// Repère interne de chaque page du site (accueil, films…), exporté avec les pages.
add_action(
	'init',
	function () {
		register_post_meta(
			'page',
			'_pd_page',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => function () {
					return current_user_can( 'edit_pages' );
				},
			)
		);
	}
);

function pd_page_par_cle( $cle ) {
	$ids = get_posts(
		array(
			'post_type'   => 'page',
			// 'any' + trash : si la page a été vidée dans la corbeille, on la retrouve et on la
			// republie dans pd_synchroniser_pages() plutôt que d'en recréer une en double.
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
			'meta_key'    => '_pd_page', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => $cle, // phpcs:ignore WordPress.DB.SlowDBQuery
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Crée ou met à jour les pages du site à partir de inc/contenu-pages.json, embarqué dans le
 * thème : plus besoin de passer par Outils > Importer pour une mise à jour de contenu, il suffit
 * de téléverser le thème. Le contenu de ce fichier a déjà été construit et vérifié dans le vrai
 * éditeur de blocs (outils/pages_kadence.py puis outils/empaqueter.py), c'est une copie fidèle.
 * Ne touche jamais le mot de passe d'une page existante (ex. la page Thales) : seule une page
 * nouvellement créée reçoit celui prévu dans contenu-pages.json.
 */
function pd_synchroniser_pages() {
	$fichier = get_stylesheet_directory() . '/inc/contenu-pages.json';
	if ( ! file_exists( $fichier ) ) {
		return array();
	}
	$pages = json_decode( (string) file_get_contents( $fichier ), true );
	if ( ! is_array( $pages ) ) {
		return array();
	}
	$resultat = array();
	foreach ( $pages as $page ) {
		$id = pd_page_par_cle( $page['cle'] );
		if ( $id ) {
			$args = array(
				'ID'           => $id,
				'post_title'   => $page['titre'],
				'post_name'    => $page['slug'],
				'post_content' => wp_slash( $page['content'] ),
				'post_excerpt' => wp_slash( $page['excerpt'] ?? '' ),
			);
			if ( 'trash' === get_post_status( $id ) ) {
				$args['post_status'] = 'publish'; // page republiée après une mise à la corbeille
			}
			wp_update_post( $args );
		} else {
			// Mot de passe de création, seulement pour une page qui en a besoin par défaut
			// (la page Thales, tant qu'elle n'a pas été validée) : jamais réappliqué ensuite.
			$mots_de_passe_initiaux = array( 'thales' => 'Thales-visionnage-2026' );
			$id                     = wp_insert_post(
				array(
					'post_type'     => 'page',
					'post_status'   => 'publish',
					'post_title'    => $page['titre'],
					'post_name'     => $page['slug'],
					'post_content'  => wp_slash( $page['content'] ),
					'post_excerpt'  => wp_slash( $page['excerpt'] ?? '' ),
					'post_password' => $mots_de_passe_initiaux[ $page['cle'] ] ?? '',
				)
			);
		}
		if ( ! $id || is_wp_error( $id ) ) {
			continue;
		}
		foreach ( (array) ( $page['meta'] ?? array() ) as $cle_meta => $valeur ) {
			update_post_meta( $id, $cle_meta, $valeur );
		}
		$resultat[ $page['cle'] ] = $id;
	}
	return $resultat;
}

function pd_ajouter_elements_menu( $menu_id, $elements, $parent_id = 0 ) {
	foreach ( $elements as $element ) {
		if ( array_key_exists( 'page', $element ) && empty( $element['page'] ) ) {
			continue; // page absente (supprimée) : pas d'entrée de menu
		}
		$classes = isset( $element['classes'] ) ? $element['classes'] : '';
		$item_id = 0;
		if ( ! empty( $element['page'] ) ) {
			$item_id = wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-title'     => $element['titre'],
					'menu-item-object'    => 'page',
					'menu-item-object-id' => $element['page'],
					'menu-item-type'      => 'post_type',
					'menu-item-status'    => 'publish',
					'menu-item-classes'   => $classes,
					'menu-item-parent-id' => $parent_id,
				)
			);
		} elseif ( ! empty( $element['url'] ) ) {
			$item_id = wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-title'   => $element['titre'],
					'menu-item-url'     => home_url( $element['url'] ),
					'menu-item-type'    => 'custom',
					'menu-item-status'  => 'publish',
					'menu-item-classes' => $classes,
					'menu-item-parent-id' => $parent_id,
				)
			);
		}
		if ( $item_id && ! is_wp_error( $item_id ) && ! empty( $element['enfants'] ) ) {
			pd_ajouter_elements_menu( $menu_id, $element['enfants'], $item_id );
		}
	}
}

function pd_creer_menu( $nom, $elements ) {
	$menu = wp_get_nav_menu_object( $nom );
	if ( $menu ) {
		wp_delete_nav_menu( $menu->term_id );
	}
	$menu_id = wp_create_nav_menu( $nom );
	if ( is_wp_error( $menu_id ) ) {
		return 0;
	}
	pd_ajouter_elements_menu( $menu_id, $elements );
	return (int) $menu_id;
}

// Changer cette valeur à chaque nouvel envoi des pages : le réglage automatique (accueil, menus) est alors refait.
const PD_VERSION_INSTALLATION = '3.4.0';

function pd_installer_site() {
	$p = pd_synchroniser_pages(); // crée ou met à jour chaque page à partir du thème ; voir plus haut
	if ( empty( $p['accueil'] ) ) {
		return false; // le fichier de contenu est absent ou vide (thème mal téléversé)
	}

	// Chaque page reprend l'adresse prévue (ex. /lakelab/) si un ancien contenu l'occupait (brouillon, image…).
	global $wpdb;
	foreach ( $p as $cle => $id ) {
		if ( ! $id || get_post_field( 'post_name', $id ) === $cle ) {
			continue;
		}
		$gene = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND ID <> %d", $cle, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $gene as $autre ) {
			$wpdb->update( $wpdb->posts, array( 'post_name' => $cle . '-ancien-' . $autre ), array( 'ID' => $autre ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $autre );
		}
		$wpdb->update( $wpdb->posts, array( 'post_name' => $cle ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $id );
	}

	// Sécurité : si l'importeur a réécrit les liens d'ancre (#films-…) en /#films-…, les remettre
	// tels que Kadence les écrit, sinon le bloc d'onglets est signalé comme modifié dans l'éditeur.
	foreach ( array_filter( $p ) as $id ) {
		$contenu = get_post_field( 'post_content', $id, 'raw' );
		if ( false !== strpos( $contenu, 'href="/#' ) ) {
			wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( str_replace( 'href="/#', 'href="#', $contenu ) ) ) );
		}
	}

	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $p['accueil'] );
	update_option( 'page_for_posts', 0 );
	update_option( 'blogname', 'Pascal Dupont' );
	update_option( 'blogdescription', 'Auteur-réalisateur documentaire' );
	if ( ! get_option( 'permalink_structure' ) ) {
		update_option( 'permalink_structure', '/%postname%/' );
	}

	$principal = pd_creer_menu(
		'Menu principal',
		array(
			array( 'titre' => 'Documentaires', 'page' => $p['documentaires'] ),
			array( 'titre' => 'Films', 'page' => $p['films'] ),
			array(
				'titre'    => 'Défense et sécurité',
				'page'     => $p['defense-et-securite'],
				'enfants'  => array(
					array(
						'titre'   => 'Industriels',
						'page'    => $p['industriels'],
						'enfants' => array(
							array( 'titre' => 'Thales', 'page' => $p['thales'] ),
							array( 'titre' => 'Arquus', 'page' => $p['arquus'] ),
							array( 'titre' => 'UNAC', 'page' => $p['unac'] ),
							array( 'titre' => 'Texelis / KNDS France', 'page' => $p['texelis-knds'] ),
						),
					),
					array(
						'titre'   => 'Médias',
						'page'    => $p['medias-defense'],
						'enfants' => array(
							array( 'titre' => 'Theatrum Belli', 'page' => $p['theatrum-belli'] ),
							array( 'titre' => 'Opérationnels', 'page' => $p['operationnels'] ),
							array( 'titre' => 'Série Serval', 'page' => $p['serie-serval'] ),
							array( 'titre' => 'EDR', 'page' => $p['edr'] ),
						),
					),
				),
			),
			array(
				'titre'   => 'Histoire',
				'page'    => $p['histoire'],
				'enfants' => array(
					array( 'titre' => 'Histoire du 1er RCP', 'page' => $p['histoire-1er-rcp'] ),
					array( 'titre' => 'Carnets d\'exil', 'page' => $p['carnets-dexil'] ),
					array( 'titre' => 'Entretiens avec des vétérans', 'url' => '/documentaires/#film-5' ),
				),
			),
			array( 'titre' => 'À propos', 'page' => $p['a-propos'] ),
			array( 'titre' => 'LAKELAB', 'page' => $p['lakelab'] ),
			array( 'titre' => 'Devis', 'page' => $p['contact'], 'classes' => 'pd-menu-devis' ),
		)
	);
	$pied = pd_creer_menu(
		'Pied de page',
		array(
			array( 'titre' => 'Prestations', 'page' => $p['prestations'] ),
			array( 'titre' => 'Mentions légales', 'page' => $p['mentions-legales'] ),
			array( 'titre' => 'Confidentialité', 'page' => $p['confidentialite'] ),
		)
	);
	$lieux = get_theme_mod( 'nav_menu_locations', array() );
	if ( $principal ) {
		$lieux['primary'] = $principal;
		$lieux['mobile']  = $principal;
	}
	if ( $pied ) {
		$lieux['footer'] = $pied;
	}
	set_theme_mod( 'nav_menu_locations', $lieux );
	flush_rewrite_rules( false );
	return true;
}

add_action(
	'admin_init',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Refaire le réglage si le contenu du thème a changé depuis la dernière fois (empreinte
		// du fichier, pas un numéro de version à se souvenir d'incrémenter à la main — un contenu
		// mis à jour sans bump de version serait sinon silencieusement ignoré), ou si des pages ont
		// disparu (la page d'accueil réglée n'est plus celle du site, ou le menu principal manque).
		$fichier   = get_stylesheet_directory() . '/inc/contenu-pages.json';
		$empreinte = file_exists( $fichier ) ? md5_file( $fichier ) : '';
		$accueil   = pd_page_par_cle( 'accueil' );
		$menu      = wp_get_nav_menu_object( 'Menu principal' );
		if ( $empreinte && $empreinte === get_option( 'pd_contenu_empreinte' )
			&& ( ! $accueil || (int) get_option( 'page_on_front' ) === $accueil ) && $menu && wp_get_nav_menu_items( $menu->term_id ) ) {
			return;
		}
		if ( pd_installer_site() ) {
			update_option( 'pd_installe', PD_VERSION_INSTALLATION );
			update_option( 'pd_contenu_empreinte', $empreinte );
			set_transient( 'pd_avis', 1, 5 * MINUTE_IN_SECONDS );
		}
	}
);

add_action(
	'admin_notices',
	function () {
		if ( get_transient( 'pd_avis' ) ) {
			delete_transient( 'pd_avis' );
			echo '<div class="notice notice-success is-dismissible"><p><strong>Pascal Dupont :</strong> la page d\'accueil, le titre du site et les menus sont réglés. Il reste à vérifier le site.</p></div>';
		}
	}
);


/* ------------------------------------------------------------------ */
/* Référencement : description et aperçu de partage                    */
/* ------------------------------------------------------------------ */

// Titre pour les moteurs de recherche, quand il doit différer du titre de la page.
add_filter(
	'pre_get_document_title',
	function ( $titre ) {
		return is_page( 'carnets-dexil' ) ? 'Carnets d’exil, un requis lorrain à Magdebourg | Pascal Dupont' : $titre;
	}
);

// Chaque page peut porter un « extrait » (Réglages de la page) : il sert de description.
add_action(
	'init',
	function () {
		add_post_type_support( 'page', 'excerpt' );
	}
);

add_action(
	'wp_head',
	function () {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$description = trim( wp_strip_all_tags( get_post_field( 'post_excerpt', get_queried_object_id() ) ) );
		if ( '' === $description ) {
			return;
		}
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
		printf( '<meta property="og:type" content="website">' . "\n" );
		printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( wp_get_document_title() ) );
		printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $description ) );
		printf( '<meta property="og:url" content="%s">' . "\n", esc_url( get_permalink() ) );
		printf( '<meta property="og:locale" content="fr_FR">' . "\n" );
		// Image d'aperçu lors d'un partage : celle de la page si elle en a une, sinon la vignette de « Classe Défense ».
		$apercus = array(
			'carnets-dexil'    => 'photos/carnets-dexil-partage-1200x630.jpg',
			'histoire-1er-rcp' => 'vignettes/rcp8.jpg',
			'lakelab'          => 'photos/lakelab-foret.jpg',
		);
		$slug  = (string) get_post_field( 'post_name', get_queried_object_id() );
		$image = isset( $apercus[ $slug ] ) && file_exists( get_stylesheet_directory() . '/assets/' . $apercus[ $slug ] )
			? get_stylesheet_directory_uri() . '/assets/' . $apercus[ $slug ]
			: 'https://i.ytimg.com/vi/nPQhUB8pEj8/hqdefault.jpg';
		printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
		printf( '<meta name="twitter:card" content="summary_large_image">' . "\n" );
		if ( is_front_page() ) {
			// Fiche « personne » pour les moteurs de recherche.
			$fiche = array(
				'@context'  => 'https://schema.org',
				'@type'     => 'Person',
				'name'      => 'Pascal Dupont',
				'jobTitle'  => 'Auteur-réalisateur documentaire',
				'url'       => home_url( '/' ),
				'email'     => 'mailto:contact@pascaldupont.fr',
				'telephone' => '+33686311596',
				'sameAs'    => array(
					'https://www.youtube.com/@PascalDupont',
					'https://www.linkedin.com/in/pascal-dupont-7932037b/',
					'https://www.instagram.com/pascal_dupont_/',
					'https://www.facebook.com/Pascal.Dupont',
					'https://x.com/PascalDupont',
				),
			);
			echo '<script type="application/ld+json">' . wp_json_encode( $fiche, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
		}
	},
	2
);

/* ------------------------------------------------------------------ */
/* Interface du thème en français (textes que Kadence laisse en anglais) */
/* ------------------------------------------------------------------ */

add_filter(
	'gettext_kadence',
	function ( $traduit, $texte ) {
		static $fr = array(
			'Skip to content' => 'Aller au contenu',
			'Open menu'       => 'Ouvrir le menu',
			'Close menu'      => 'Fermer le menu',
			'Toggle Menu'     => 'Menu',
			'Scroll to top'   => 'Revenir en haut',
			'Primary'         => 'Menu principal',
			'Footer'          => 'Pied de page',
		);
		return isset( $fr[ $texte ] ) ? $fr[ $texte ] : $traduit;
	},
	10,
	2
);

// Un lien d'ancre vers l'accueil (Prestations) ne doit pas passer pour « page courante » sur l'accueil.
add_filter(
	'nav_menu_css_class',
	function ( $classes ) {
		if ( in_array( 'pd-ancre', $classes, true ) ) {
			$classes = array_diff( $classes, array( 'current-menu-item', 'current_page_item', 'current-menu-ancestor', 'current-menu-parent', 'current_page_parent' ) );
		}
		return $classes;
	}
);


/* ------------------------------------------------------------------ */
/* Icône du site : celle du thème, tant qu'aucune n'est choisie dans    */
/* Apparence > Personnaliser > Identité du site                         */
/* ------------------------------------------------------------------ */
add_action(
	'wp_head',
	function () {
		if ( has_site_icon() ) {
			return;
		}
		$d = get_stylesheet_directory_uri() . '/assets/';
		echo '<link rel="icon" href="' . esc_url( $d . 'icone.svg' ) . '" type="image/svg+xml">' . "\n";
		echo '<link rel="icon" href="' . esc_url( $d . 'icone-32.png' ) . '" sizes="32x32" type="image/png">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( $d . 'icone-180.png' ) . '">' . "\n";
	},
	2
);


// Pas de logo image dans l'en-tête : le nom « Pascal Dupont » en texte suffit.
// (Un ancien logo réglé dans l'outil de personnalisation ou par l'ancien site s'afficherait sinon.)
add_filter( 'theme_mod_custom_logo', '__return_false' );
add_filter( 'pre_option_site_logo', '__return_zero' );

// Fiches « vidéo » pour les moteurs de recherche (page Documentaires) : films dont la date de mise en ligne est connue.
add_action(
	'wp_head',
	function () {
		if ( ! is_page( 'documentaires' ) ) {
			return;
		}
		$films = array(
			array( 'nPQhUB8pEj8', 'Classe Défense', 'Un chalet d\'altitude, des collégiens de Trappes encadrés par des soldats blessés : un documentaire de Pascal Dupont pour la Fondation Résilience.', '2026-11-10', 'PT26M' ),
			array( 'MX1rXj52K88', 'Capitaine Raymond Locci', 'Brevet parachutiste 12204, des Vosges en 1943 à l\'Indochine en 1946 : un portrait réalisé par Pascal Dupont avec l\'amicale du 1er RCP.', '2025-09-11', 'PT1H35M39S' ),
			array( 'uF7zqXfUsjc', 'Commandant Everrard', 'Brevet parachutiste 12137, l\'Indochine en 1946 : le témoignage du commandant Everrard, réalisé par Pascal Dupont pour l\'amicale du 1er RCP.', '2025-06-27', 'PT34M23S' ),
		);
		foreach ( $films as $f ) {
			$fiche = array(
				'@context'     => 'https://schema.org',
				'@type'        => 'VideoObject',
				'name'         => $f[1],
				'description'  => $f[2],
				'thumbnailUrl' => 'https://i.ytimg.com/vi/' . $f[0] . '/hqdefault.jpg',
				'uploadDate'   => $f[3],
				'duration'     => $f[4],
				'contentUrl'   => 'https://www.youtube.com/watch?v=' . $f[0],
				'embedUrl'     => 'https://www.youtube.com/embed/' . $f[0],
				'creator'      => array( '@type' => 'Person', 'name' => 'Pascal Dupont' ),
			);
			echo '<script type="application/ld+json">' . wp_json_encode( $fiche, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
		}
	},
	3
);


/* ------------------------------------------------------------------ */
/* Vitesse et discrétion                                               */
/* ------------------------------------------------------------------ */

// Les images du bas de page ne se chargent qu'à l'approche : seules les quatre premières partent tout de suite.
add_filter(
	'the_content',
	function ( $contenu ) {
		$n = 0;
		return (string) preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) use ( &$n ) {
				++$n;
				return ( $n <= 4 || false !== stripos( $m[0], ' loading=' ) ) ? $m[0] : preg_replace( '/^<img\b/i', '<img loading="lazy"', $m[0] );
			},
			$contenu
		);
	},
	99
);

// L'identifiant de connexion n'a pas à être visible des visiteurs.
add_filter(
	'rest_endpoints',
	function ( $routes ) {
		if ( ! is_user_logged_in() ) {
			unset( $routes['/wp/v2/users'], $routes['/wp/v2/users/(?P<id>[\\d]+)'] );
		}
		return $routes;
	}
);
add_filter(
	'wp_sitemaps_add_provider',
	function ( $fournisseur, $nom ) {
		return 'users' === $nom ? false : $fournisseur;
	},
	10,
	2
);
add_action(
	'template_redirect',
	function () {
		if ( is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	},
	1
);
