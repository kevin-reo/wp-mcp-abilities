<?php
/**
 * Plugin Name: WP MCP Abilities
 * Description: Connecteur MCP générique pour sites WordPress (ACF). Expose des tools WordPress (Abilities API) via MCP (plugin mcp-adapter) pour les agents IA (n8n, Claude, cptr, etc.). Un seul fichier, identique sur tous les sites : les types de contenus, taxonomies et descriptions sont découverts dynamiquement — aucune configuration par site.
 * Version:     5.10.1
 * Author:      krikrak
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.4
 * Requires WP:  6.9 (Abilities API native)
 *
 * Serveur MCP (tous les sites) : https://{domaine-du-site}/wp-json/mcp/mcp-adapter-default-server
 * Les abilities sont visibles via les méta-tools du serveur par défaut
 * (« mcp-adapter/discover-abilities », « get-ability-info », « execute-ability »).
 *
 * Catégorie / préfixe des abilities : « site » — neutre, identique sur tous
 * les sites (renommable via le filtre wma_category en cas de collision).
 *
 * Abilities exposées (26) :
 *  - site/list-post-types   (lecture)  Types de contenus détectés (types publics +, pour les comptes autorisés, types non publics « non_public ») : labels, descriptions (ACF), compteurs, taxonomies, champs ACF (inventaire).
 *  - site/get-recent-posts  (lecture)  Derniers contenus (inclut type + type_label).
 *  - site/search-posts      (lecture)  Recherche plein texte (multi-types, filtrable par type).
 *  - site/get-post          (lecture)  Détail d'un contenu par ID ou slug (+ champs ACF si actifs).
 *  - site/list-post-revisions  (lecture)  Liste les versions (révisions) d'un contenu — lecture seule, droit d'édition requis.
 *  - site/get-post-revision   (lecture)  Détail d'une version (révision) par son ID — lecture seule, droit d'édition requis.
 *  - site/list-post-revisions  (lecture)  Liste les versions (révisions) d'un contenu — lecture seule,
 *                                         droit d'édition requis (edit_post).
 *  - site/get-post-revision    (lecture)  Détail d'une version (révision) par son ID —
 *                                         lecture seule, droit d'édition requis.
 *  - site/get-media         (lecture)  Médiathèque : URL, mime, dimensions, alt, etc.
 *  - site/upload-media       (écriture) Import d'un média : base64 (+ filename) ou URL distante (sideload).
 *  - site/delete-media       (écriture) Suppression d'un média — refusée si l'ID n'est pas un média (garde-fou).
 *  - site/list-taxonomies   (lecture)  Taxonomies publiques détectées et leurs types de contenus.
 *  - site/list-terms        (lecture)  Termes d'une taxonomie publique (recherche + pagination).
 *  - site/create-post       (écriture) Création de contenu (draft par défaut).
 *  - site/update-post       (écriture) Mise à jour (vérification optionnelle du type).
 *  - site/update-post-block (écriture) Mise à jour partielle d'un bloc Gutenberg par chemin (dry-run par défaut).
 *  - site/restore-post-revision (écriture) Restauration sécurisée d'une révision (hash requis, dry-run par défaut).
 *  - site/insert-post-block (écriture) Insertion de blocs Gutenberg sans réécrire tout le document (dry-run par défaut).
 *  - site/delete-post       (écriture) Suppression — post_type REQUIS (garde-fou anti-confusion).
 *  - site/set-post-terms    (écriture) Assignation de termes à un contenu.
 *  - site/get-post-meta      (lecture)  Post meta brute d'un contenu (admin) — réglages de plugins (CF7…).
 *  - site/update-post-meta   (écriture) Création/remplacement/suppression de post meta (admin).
 *  - site/create-term       (écriture) Création d'un terme (name, slug, description, parent).
 *  - site/update-term       (écriture) Mise à jour d'un terme (taxonomie vérifiée).
 *  - site/delete-term       (écriture) Suppression d'un terme — refusée si encore assigné (garde-fou).
 *
 * IMPORTANT : toute ability doit porter meta.mcp.public = true pour être
 * exposée sur le serveur MCP par défaut (cf. McpAbilityHelperTrait du plugin
 * mcp-adapter). Le plugin mcp-adapter doit être installé ET activé.
 *
 * NOTE : le core WP valide les entrées ET les sorties contre les schémas JSON
 * (rest_validate_value_from_schema). Les callbacks doivent donc retourner
 * exactement les structures déclarées dans output_schema.
 *
 * DÉCOUVERTE AUTOMATIQUE — aucun réglage par site :
 *  - types de contenus : tous les post types publics avec interface
 *                         (« attachment » exclu) — un CPT ajouté via ACF est
 *                         immédiatement exposé aux agents IA ; et, depuis la
 *                         v5.6.1, les types NON publics avec interface
 *                         (formulaires de plugins, CPT internes) sont listés
 *                         par site/list-post-types — uniquement pour les
 *                         comptes autorisés aux contenus non publics
 *                         (« non_public » => true, filtre
 *                         wma_nonpublic_post_types) ;
 *  - taxonomies        : toutes les taxonomies publiques avec interface —
 *                         tous les termes sont donc listables ;
 *  - descriptions      : la description de chaque post type (définie dans
 *                         ACF ou register_post_type) est exposée via
 *                         site/list-post-types (champ « description ») et
 *                         reprise dans le texte de contexte des abilities ;
 *  - type par défaut   : « post » s'il est disponible, sinon le premier détecté.
 *
 * Étendre / restreindre sans modifier ce fichier (optionnel), via les filtres :
 *  - wma_category           → préfixe/catégorie des abilities (défaut « site »).
 *  - wma_post_types         → liste des post types autorisés.
 *  - wma_taxonomies         → liste des taxonomies autorisées.
 *  - wma_types_description  → texte de contexte pour les agents.
 *  - wma_allow_url_sideload → autoriser (défaut) ou refuser l'import média par URL distante.
 *  - wma_nonpublic_roles    → rôles autorisés à consulter et éditer les contenus
 *                             non publiés via le connecteur (défaut : « administrator »).
 *  - wma_nonpublic_post_types → types de contenus NON publics (formulaires,
 *                             CPT internes) listés par list-post-types et
 *                             éditables, en complément des types publics.
 *  - wma_protected_post_meta_keys → clés de post meta interdites via
 *                             site/update-post-meta (défaut : comptabilité
 *                             interne du cœur).
 *
 * CHAMPS PERSONNALISÉS (ACF) — support conditionnel (rien si ACF est inactif) :
 *  - lecture  : site/get-post renvoie « fields » (valeurs ACF du contenu) ;
 *               site/list-post-types et site/list-taxonomies inventorient les champs
 *               par type/taxonomie (« acf_fields » : name, label, type, required) ;
 *               site/list-terms : include_fields=true ajoute les valeurs ACF de chaque terme ;
 *  - écriture : paramètre « fields » (objet clé => valeur) sur site/create-post,
 *               site/update-post, site/create-term et site/update-term ;
 *  - garde-fou : liste blanche stricte — un champ non déclaré dans ACF pour le
 *               type/la taxonomie ciblé(e) est refusé (message avec la liste valide).
 *
 * GARDE-FOUS (hérités de l'incident v3 : un agent IA avait supprimé des
 * contenus du mauvais type) :
 *  - chaque résultat de lecture porte « type » (slug) et « type_label » (lisible) ;
 *  - site/list-post-types documente les types du site (descriptions + compteurs) ;
 *  - site/delete-post REFUSE de supprimer si le paramètre requis « post_type »
 *    ne correspond pas au type réel du contenu ciblé ;
 *  - site/update-post vérifie le type si « post_type » est fourni ;
 *  - site/delete-term refuse la suppression d'un terme encore assigné
 *    (sauf force=true explicite) ;
 *  - site/delete-media refuse tout ID qui n'est pas un média (« attachment ») ;
 *  - écriture des champs ACF limitée aux champs déclarés pour le type/la
 *    taxonomie (liste blanche stricte) ;
 *  - contenus non publics réservés au rôle admin (filtre wma_nonpublic_roles) :
 *    statuts ≠ « publish » refusés sur get-post (404 générique : pas de
 *    divulgation d'existence, de statut ni de type), get-recent-posts et
 *    search-posts (paramètre post_status explicite), édition/suppression
 *    d'une cible non publiée (update-post, delete-post, set-post-terms),
 *    création non publique (create-post) et bascule vers un statut non
 *    public (update-post) — les capabilities edit_posts/edit_post ne
 *    suffisent plus pour ces contenus ;
 *  - types de contenus non publics (v5.6.1 : formulaires de plugins, CPT
 *    internes…) invisibles par défaut — la découverte (list-post-types,
 *    « non_public » => true) et l'édition (create/update/delete-post,
 *    set-post-terms) exigent l'accès aux contenus non publics ; le garde-fou
 *    wma_post_type_gate refuse tout type hors liste exposée (types internes
 *    « revision », « nav_menu_item »… — sinon lisibles via leur statut
 *    inherit/publish : contournement interdit) et « attachment » reste
 *    réservé aux abilities médias dédiées ;
 *  - post meta brute (v5.7 : get/update-post-meta) réservée aux comptes
 *    autorisés aux contenus non publics ; clés internes du cœur refusées
 *    (filtre wma_protected_post_meta_keys) ;
 *  - upload-media en mode URL : schémas http(s) uniquement, hôte public requis
 *    (plages privées/réservées refusées avant téléchargement), désactivable via
 *    wma_allow_url_sideload ;
 *  - publication directe refusée sans la capability dédiée au type (draft par défaut) ;
 *  - site/create-post & update-post : parent_id uniquement pour les types
 *    hiérarchiques (même type requis) ; les types SANS éditeur (supports sans
 *  - révisions : données internes d'édition (list-post-revisions, get-post-revision) —
 *    lecture seule, edit_post requis, pas de rollback automatique ;
 *    « editor ») stockent automatiquement « content » dans l'extrait.
 *
 * HISTORIQUE :
 *  - v5.0        : factorisation générique — un seul fichier, config par site (domaine).
 *  - v5.1        : connecteur 100 % générique — découverte automatique des types
 *                  et taxonomies, préfixe neutre unique « site », zéro config.
 *  - v5.2        : + site/upload-media (base64 ou URL distante) et site/delete-media
 *                  (garde-fou : l'ID doit être un média « attachment »).
 *  - v5.2.1      : anti-collision de catégories : garde wp_has_ability_category()
 *                  + anti double-chargement du fichier (constante WMA_VERSION).
 *  - v5.3        : + champs personnalisés ACF : lecture (get-post « fields »,
 *                  inventaires acf_fields dans list-post-types/list-taxonomies,
 *                  include_fields sur list-terms) et écriture (« fields » sur
 *                  create/update-post et create/update-term, liste blanche stricte).
 *  - v5.3.1      : nettoyage pour publication publique — suppression des références
 *                  aux sites historiques, version constante WMA_VERSION corrigée.
 *  - v5.4        : durcissement sécurité — lectures status-aware (get-post exige edit_post
 *                  sur les non-publiés, get-recent-posts exige edit_posts pour les statuts
 *                  ≠ publish), garde anti-SSRF élémentaire sur upload-media en mode URL
 *                  (http(s) uniquement, hôte public) + filtre wma_allow_url_sideload.
 *  - v5.4.1      : kses conditionnel — wp_kses_post() n'est plus appliqué aux contenus
 *                  (create/update-post) ni aux descriptions de termes (create/update-term)
 *                  des comptes disposant de « unfiltered_html » (comportement du cœur) :
 *                  un admin écrivant via MCP ne perd plus le markup hors liste blanche
 *                  kses (SVG inline des blocs wp:html, iframes…).
 *  - v5.5        : support Polylang (facultatif) — paramètres « lang » (code langue,
 *                  ex. « en ») et « translations » (groupe complet langue => ID) sur
 *                  site/create-post et site/update-post. Assignation via
 *                  pll_set_post_language(), liaison du groupe via
 *                  pll_save_post_translations(), code langage validé contre
 *                  pll_languages_list(); réponse enrichie de « lang » et
 *                  « translations » (langue effective et groupe courant).
 *  - v5.5.1      : paramètre « date » (date de publication) sur create/update-post :
 *                  ISO 8601 ou « YYYY-MM-DD HH:MM:SS » (heure du site), convertie en
 *                  post_date + post_date_gmt, dates du futur refusées (pas de
 *                  programmation via ce paramètre). Réponse enrichie de « date ».
 *  - v5.5.2      : fix critique v5.5.1 — la réécriture des descriptions
 *                  create/update-post avait supprimé les guillemets de fermeture
 *                  (« unexpected identifier "category" » à la ligne 1058 : parse
 *                  error sur tout le site au chargement du mu-plugin). Restaurés
 *                  et vérifiés par parseur PHP.
 *  - v5.6        : contenus non publiés réservés au rôle admin — search-posts
 *                  accepte désormais « post_status » (défaut « publish » : le
 *                  comportement public est inchangé) et les statuts non publics
 *                  (draft, pending, private, any) exigent le rôle admin sur
 *                  search-posts, get-recent-posts, get-post, update-post,
 *                  delete-post et set-post-terms (les capacités edit_posts /
 *                  edit_post ne suffisent plus), filtre wma_nonpublic_roles pour
 *                  élargir la liste des rôles autorisés.
 *  - v5.6.1      : découverte et édition des TYPES de contenus non publics
 *                  (ex. « wpcf7_contact_form » des formulaires Contact Form 7)
 *                  — eux aussi réservés aux comptes autorisés aux contenus non
 *                  publics (rôle admin par défaut, même filtre
 *                  wma_nonpublic_roles) : site/list-post-types les liste avec
 *                  « non_public » => true ; les paramètres type/post_type des
 *                  abilities de contenu n'ont plus d'enum (le garde-fou
 *                  wma_post_type_gate valide le type à l'exécution) —
 *                  « attachment » refusé hors abilities médias, « acf-field »
 *                  exclu ; filtre wma_nonpublic_post_types. NOTE : pour les
 *                  formulaires CF7, le corps du formulaire et les réglages
 *                  (mails, messages) vivent en post méta et restent hors du
 *                  périmètre des abilities génériques.
 *                  Revue sécurité (même version, avant publication) :
 *                  wma_post_type_gate refuse tout type hors liste exposée
 *                  (« revision », types internes sans interface — sinon
 *                  lisibles via leur statut : contournement interdit) ;
 *                  get-post ne divulgue plus existence/statut/type aux
 *                  non-admins (404 identique, slug public prioritaire) ;
 *                  create-post refuse les statuts non publics aux
 *                  non-admins (+ enum « private ») et update-post la bascule
 *                  vers un statut non public (un éditeur ne peut plus
 *                  dépublier via le connecteur).
 *  - v5.6.2      : fix détection des types non publics — « show_ui » seul
 *                  était trop étroit : Contact Form 7 enregistre
 *                  « wpcf7_contact_form » SANS show_ui ni show_in_menu
 *                  (interface d'admin maison) et restait invisible. Tout
 *                  type non public est désormais exposé aux comptes
 *                  autorisés, SAUF liste d'exclusion explicite de types
 *                  techniques (revision, nav_menu*, custom_css,
 *                  customize_changeset, oembed_cache, user_request, FSE :
 *                  wp_template*, wp_global_styles, wp_font*, acf-field) —
 *                  flamingo_contact/inbound (messages reçus des
 *                  formulaires) deviennent donc lisibles par l'admin via le
 *                  connecteur ; ajustable via wma_nonpublic_post_types.
 *  - v5.7        : + site/get-post-meta et site/update-post-meta — lecture et
 *                  écriture de post meta brute (réglages de plugins stockés
 *                  en méta : messages de confirmation CF7 « _messages »,
 *                  réglages mails « _mail »…), réservées aux comptes
 *                  autorisés aux contenus non publics (filtre
 *                  wma_nonpublic_roles) ; clés internes du cœur refusées
 *                  (filtre wma_protected_post_meta_keys), valeur null =
 *                  suppression de la clé.
 *  - v5.7.1      : fix get-post-meta — get_post_meta( $id, '', false ) rend
 *  - v5.8.0      : + site/list-post-revisions + site/get-post-revision (révisions d'un
 *                  contenu — lecture seule, edit permission requise, pas de rollback
 *                  automatique).
 *  - v5.9.0      : + site/get-post-blocks + site/search-post-content +
 *                  site/get-post-content-window (lecture sans relire la totalité).
 *                  les valeurs brutes : la méta structurée (tableaux
 *                  sérialisés : CF7 « _messages », « _mail »…) est désormais
 *                  désérialisée explicitement (maybe_unserialize) — elle
 *                  arrivait sous forme de chaîne sérialisée.
 *  - v5.10.1    : fix schema input : « enum => $post_types » indéfini (warning PHP à chaque chargement, depuis v5.8) sur list/get/restore-post-revisions — la clé enum est retirée, le contrôle post_type reste effectué à l'exécution (garde-fou).
 *  - v5.10.0    : + site/restore-post-revision + site/insert-post-block (écritures bornées, hash obligatoire, dry-run par défaut), 26 abilities.
 *  - v5.9.1      : + site/update-post-block (première écriture par bloc :
 *                  cible par path, attrs/content/replace_text, hash obligatoire
 *                  pour verrou anti-écrasement, dry-run par défaut).
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'WMA_VERSION' ) ) {
	return; // Déjà chargé : une seconde copie de ce fichier s'arrête ici.
}
define( 'WMA_VERSION', '5.10.1' );

/* -------------------------------------------------------------------------
 * Découverte automatique
 * ---------------------------------------------------------------------- */

/**
 * Préfixe / catégorie des abilities — neutre, identique sur tous les sites.
 * Étensible via le filtre wma_category (utile en cas de collision).
 *
 * @return string
 */
function wma_category(): string {
	return (string) apply_filters( 'wma_category', 'site' );
}

/**
 * Types de contenus autorisés dans les abilities : tous les post types
 * publics avec interface, « attachment » exclu. Un CPT enregistré via ACF
 * (ou via le thème) est donc exposé automatiquement, sans configuration.
 * Étensible via le filtre wma_post_types.
 *
 * @return string[]
 */
function wma_post_types(): array {
	$types = get_post_types( array( 'public' => true, 'show_ui' => true ), 'names' );
	unset( $types['attachment'] );
	return apply_filters( 'wma_post_types', array_values( $types ) );
}

/**
 * Taxonomies autorisées dans les abilities : toutes les taxonomies publiques
 * avec interface — tous les termes sont donc listables.
 * Étensible via le filtre wma_taxonomies.
 *
 * @return string[]
 */
function wma_taxonomies(): array {
	$taxonomies = get_taxonomies( array( 'public' => true, 'show_ui' => true ), 'names' );
	return apply_filters( 'wma_taxonomies', array_values( $taxonomies ) );
}

/**
 * Type de contenu par défaut des queries/créations : « post » s'il est
 * disponible, sinon le premier type détecté.
 *
 * @return string
 */
function wma_default_post_type(): string {
	$types = wma_post_types();

	if ( in_array( 'post', $types, true ) ) {
		return 'post';
	}

	return (string) reset( $types );
}

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/**
 * Description des types de contenus, injectée dans les descriptions des
 * abilities pour que les agents IA distinguent les types entre eux.
 * Générée dynamiquement depuis les labels ET les descriptions des post types
 * (telles que définies dans ACF ou register_post_type).
 * Étensible via le filtre wma_types_description.
 *
 * @return string
 */
function wma_types_description(): string {
	$parts = array();
	foreach ( wma_post_types() as $slug ) {
		$obj   = get_post_type_object( $slug );
		$label = $obj ? (string) $obj->labels->name : $slug;
		$desc  = $obj ? trim( (string) $obj->description ) : '';

		$parts[] = $desc
			? sprintf( '"%1$s" = %2$s (%3$s)', $slug, $label, $desc )
			: sprintf( '"%1$s" = %2$s', $slug, $label );
	}

	return (string) apply_filters(
		'wma_types_description',
		'Content types on this site: ' . implode( '; ', $parts ) . '. Each type is distinct: always check the "type" and "type_label" fields of a result before any create, update or delete action. Non-public content types (plugin forms, internal CPTs) are NOT in this list: they are discoverable and manageable only by accounts allowed to access non-public content (administrator role by default — list them via ' . wma_category() . '/list-post-types, flagged "non_public": true).'
	);
}

/**
 * Taxonomies autorisées qui sont hiérarchiques (pour les descriptions des
 * abilities liées au paramètre « parent » des termes).
 *
 * @return string[]
 */
function wma_hierarchical_taxonomies(): array {
	$out = array();
	foreach ( wma_taxonomies() as $taxonomy ) {
		$obj = get_taxonomy( $taxonomy );
		if ( $obj && ! empty( $obj->hierarchical ) ) {
			$out[] = $taxonomy;
		}
	}
	return $out;
}

/**
 * Note « hiérarchique » prête à insérer dans une description d'ability.
 *
 * @return string Ex. « (hierarchical taxonomies only: category, service) ».
 */
function wma_hierarchical_note(): string {
	$hier = wma_hierarchical_taxonomies();
	if ( empty( $hier ) ) {
		return ' (hierarchical taxonomies only)';
	}
	return ' (hierarchical taxonomies only: ' . implode( ', ', $hier ) . ')';
}

/**
 * Label lisible d'un type de contenu (ex: « Article », « Doc »).
 *
 * @param string $post_type Slug du type de contenu.
 * @return string Label singulier lisible.
 */
function wma_type_label( string $post_type ): string {
	$obj = get_post_type_object( $post_type );
	return ( $obj && ! empty( $obj->labels->singular_name ) )
		? (string) $obj->labels->singular_name
		: $post_type;
}

/**
 * Formate un post en tableau conforme au schéma de sortie « post_item ».
 * Inclut systématiquement le slug ET le label lisible du type de contenu.
 *
 * @param WP_Post $post Le post à formater.
 * @return array Structure utilisée dans les outputs des abilities.
 */
function wma_format_post( WP_Post $post ): array {
	return array(
		'id'         => (int) $post->ID,
		'title'      => (string) get_the_title( $post ),
		'slug'       => (string) $post->post_name,
		'status'     => (string) $post->post_status,
		'type'       => (string) $post->post_type,
		'type_label' => wma_type_label( $post->post_type ),
		'date'       => $post->post_date ? (string) mysql2date( 'c', $post->post_date ) : '',
		'author'     => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
		'excerpt'    => (string) wp_trim_words( wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 40, '…' ),
		'link'       => (string) get_permalink( $post ),
		'edit_url'   => current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post, 'raw' ) : '',
	);
}

/**
 * Le statut d'un contenu le rend-il « non public » ? (≠ publish/inherit)
 *
 * Statuts publics : « publish » et « inherit » (médias, révisions). Tout autre
 * statut — draft, pending, private, future, auto-draft, trash, statut custom —
 * est considéré non public (sécurité : mieux vaut interdire que fuir un
 * brouillon). Les post inexistants (null) sont ignorés : les callbacks amont
 * refusent déjà les IDs inconnus.
 *
 * @param int|WP_Post|null $post ID du contenu ou objet WP_Post.
 * @return bool
 */
function wma_is_nonpublic_post( $post ): bool {
	$p = null;
	if ( $post instanceof WP_Post ) {
		$p = $post;
	} elseif ( is_numeric( $post ) ) {
		$p = get_post( (int) $post );
	}

	$status = $p ? (string) $p->post_status : '';
	$public = array( 'publish', 'inherit' );

	return '' !== $status && ! in_array( $status, $public, true );
}

/**
 * L'utilisateur courant peut-il consulter et éditer les contenus non publics ?
 *
 * Réservé au rôle « administrator » : via le connecteur, l'accès aux contenus
 * non publiés (lecture, recherche, édition) ne dépend plus des capacités
 * edit_posts/edit_post, mais du rôle admin uniquement. Étensible via le filtre
 * wma_nonpublic_roles (liste de rôles autorisés).
 *
 * Multisite : le rôle est celui du site courant — un super admin sans rôle
 * sur le site peut être autorisé via le filtre.
 *
 * @return bool
 */
function wma_can_access_nonpublic(): bool {
	$user = wp_get_current_user();
	if ( ! $user->ID ) {
		return false;
	}

	$roles = (array) apply_filters( 'wma_nonpublic_roles', array( 'administrator' ) );

	return (bool) array_intersect( $roles, (array) $user->roles );
}

/**
 * Types de contenus NON publics administrables (ex. « wpcf7_contact_form »
 * des formulaires Contact Form 7) : INVISIBLES par défaut — leur découverte
 * (site/list-post-types) et leur manipulation (abilities de contenu) exigent
 * de pouvoir accéder aux contenus non publics (wma_can_access_nonpublic :
 * rôle admin par défaut, filtre wma_nonpublic_roles).
 *
 * Détection (v5.6.2) : tout type non public est exposé, SAUF une liste
 * d'exclusion explicite de types techniques du cœur (révisions, menus,
 * customizer, FSE, RGPD…) — le filtre « show_ui » seul était trop étroit :
 * Contact Form 7 enregistre son type SANS show_ui ni show_in_menu (il
 * construit son interface d'admin maison) et restait donc invisible.
 * « attachment » exclu (médias : abilities dédiées) et « acf-field » exclu
 * (champ enfant d'un groupe ACF, réservé à ACF).
 * Étensible via le filtre wma_nonpublic_post_types (retrait OU ajout —
 * ex. exposer « wp_template » ou masquer « flamingo_inbound »).
 *
 * @return string[]
 */
function wma_nonpublic_post_types(): array {
	$types = get_post_types( array( 'public' => false ), 'names' );

	// Types techniques du cœur et internes d'outils : jamais exposés via
	// les abilities génériques (révisions = contenu des brouillons, RGPD =
	// données personnelles, FSE = éditeur de site, etc.).
	$excluded = array(
		'attachment',          // Médias — abilities dédiées (get/upload/delete-media).
		'revision',            // Révisions — contiennent le contenu des brouillons.
		'nav_menu',            // Menus (objets internes).
		'nav_menu_item',       // Éléments de menus (structure interne).
		'custom_css',          // CSS additionnel du customizer (enregistrement singleton).
		'customize_changeset', // Brouillons du customizer.
		'oembed_cache',        // Cache oEmbed.
		'user_request',        // Demandes RGPD (données personnelles).
		'wp_template',         // Templates FSE — éditeur de site.
		'wp_template_part',    // Parties de template FSE.
		'wp_global_styles',    // Styles globaux FSE.
		'wp_font_family',      // Polices FSE.
		'wp_font_face',        // Polices FSE (variantes).
		'acf-field',           // Champs enfants d'un groupe ACF — réservé à ACF.
	);

	$types = array_values( array_diff( $types, $excluded ) );

	return apply_filters( 'wma_nonpublic_post_types', $types );
}

/**
 * Un TYPE de contenu est-il non public ? (opposé de la propriété « public »
 * du post type — distinct du statut d'un contenu, cf. wma_is_nonpublic_post).
 *
 * @param string $post_type Slug du type de contenu.
 * @return bool
 */
function wma_is_nonpublic_post_type( string $post_type ): bool {
	$type_obj = get_post_type_object( $post_type );

	return (bool) ( $type_obj && ! $type_obj->public );
}

/**
 * Types de contenus manipulables par l'utilisateur courant : types publics
 * pour tous, + types non publics pour qui peut consulter les contenus non
 * publics. Utilisée par les garde-fous d'exécution — JAMAIS dans les
 * schémas, qui restent identiques pour tous les rôles.
 *
 * @return string[]
 */
function wma_allowed_post_types(): array {
	$types = wma_post_types();

	if ( wma_can_access_nonpublic() ) {
		$types = array_merge( $types, wma_nonpublic_post_types() );
	}

	return array_values( array_unique( $types ) );
}

/**
 * Garde-fou d'exécution sur le TYPE de contenu demandé :
 *  - type exposé pour le compte courant (public, ou non public avec
 *    l'accès dédié) ou type par défaut : OK ;
 *  - « attachment » : refusé — les médias passent par les abilities dédiées ;
 *  - type inconnu : refus explicite (les enums ont disparu des schémas,
 *    la validation se fait ici) ;
 *  - tout autre type : refusé — non public sans l'accès dédié, ou type
 *    volontairement hors listes (ex. « revision », « nav_menu_item »,
 *    types internes sans interface, ou retiré via wma_post_types).
 *    SANS ce garde, les types internes à statut « publish »/« inherit »
 *    seraient lisibles : contournement interdit des garde-fous non publics.
 *
 * @param string $post_type Slug du type de contenu demandé.
 * @return true|WP_Error
 */
function wma_post_type_gate( string $post_type ) {
	// Type vide (défaut) ou type exposé pour le compte courant : OK.
	if ( '' === $post_type || in_array( $post_type, wma_allowed_post_types(), true ) ) {
		return true;
	}

	if ( 'attachment' === $post_type ) {
		return new WP_Error(
			'wma_post_type_forbidden',
			'Media are managed by the dedicated media abilities, not by the content abilities.'
		);
	}

	if ( ! post_type_exists( $post_type ) ) {
		return new WP_Error(
			'wma_post_type_forbidden',
			'Unknown content type "' . $post_type . '". Call ' . wma_category() . '/list-post-types to discover the available types.'
		);
	}

	// Type existant mais non exposé au compte courant.
	if ( ! wma_can_access_nonpublic() && wma_is_nonpublic_post_type( $post_type ) ) {
		return new WP_Error(
			'wma_post_type_forbidden',
			sprintf(
				'Content type "%1$s" is not public on this site: it is only discoverable and editable by accounts allowed to access non-public content (the administrator role by default, or the roles listed by the wma_nonpublic_roles filter).',
				$post_type
			)
		);
	}

	return new WP_Error(
		'wma_post_type_forbidden',
		'Content type "' . $post_type . '" is not exposed by this connector. Allowed: ' . implode( ', ', wma_allowed_post_types() )
	);
}

/**
 * Permission update-post : cible existante, type de contenu autorisé (non
 * public = accès aux contenus non publics requis, indépendamment des
 * capacities potentiellement non mappées sur ce type) et capacité d'édition
 * du contenu.
 *
 * @param WP_Post $post Cible de la mise à jour.
 * @return bool
 */
function wma_update_permission_check( WP_Post $post ): bool {
	// Types de contenus non publics : accès aux contenus non publics requis.
	if ( wma_is_nonpublic_post_type( $post->post_type ) ) {
		return wma_can_access_nonpublic();
	}

	return current_user_can( 'edit_post', $post->ID );
}

/**
 * Permission delete-post : mêmes règles que la mise à jour, capacité de
 * suppression pour les types publics.
 *
 * @param WP_Post $post Cible de la suppression.
 * @return bool
 */
function wma_delete_permission_check( WP_Post $post ): bool {
	// Types de contenus non publics : accès aux contenus non publics requis.
	if ( wma_is_nonpublic_post_type( $post->post_type ) ) {
		return wma_can_access_nonpublic();
	}

	return current_user_can( 'delete_post', $post->ID );
}

/**
 * Permission set-post-terms : type de contenu autorisé et capacité
 * d'assignation de la taxonomie.
 *
 * @param WP_Post       $post    Cible de l'assignation.
 * @param WP_Taxonomy   $tax_obj Taxonomie visée.
 * @return bool
 */
function wma_set_terms_permission_check( WP_Post $post, $tax_obj ): bool {
	// Types de contenus non publics : accès aux contenus non publics requis.
	if ( wma_is_nonpublic_post_type( $post->post_type ) ) {
		return wma_can_access_nonpublic()
			&& current_user_can( $tax_obj->cap->assign_terms );
	}

	return current_user_can( 'edit_post', $post->ID )
		&& current_user_can( $tax_obj->cap->assign_terms );
}

/**
 * Vérifie qu'un parent est valide pour un type hiérarchique.
 *
 * @param int    $parent_id ID du contenu parent proposé.
 * @param string $post_type Type de contenu cible.
 * @return true|WP_Error
 */
function wma_check_parent( int $parent_id, string $post_type ) {
	$type_obj = get_post_type_object( $post_type );

	if ( ! $type_obj || empty( $type_obj->hierarchical ) ) {
		return new WP_Error(
			'wma_type_not_hierarchical',
			sprintf(
				'Type "%s" is not hierarchical: the parent_id parameter is not allowed.',
				$post_type
			)
		);
	}

	$parent = get_post( $parent_id );

	if ( ! $parent || $parent->post_type !== $post_type ) {
		return new WP_Error(
			'wma_parent_not_found',
			sprintf(
				'Parent %1$d does not exist or is not of type "%2$s" (parents must share the content type).',
				$parent_id,
				$post_type
			)
		);
	}

	return true;
}

/**
 * ACF est-il actif ? Sans ACF, les abilities ignorent simplement les champs
 * personnalisés (aucune erreur, aucune exposition).
 *
 * @return bool
 */
function wma_acf_active(): bool {
	return function_exists( 'get_fields' )
		&& function_exists( 'update_field' )
		&& function_exists( 'acf_get_field_groups' )
		&& function_exists( 'acf_get_fields' );
}

/**
 * Champs ACF déclarés pour un contexte (« post_type » ou « taxonomy »).
 *
 * @param string $kind Contexte : 'post_type' ou 'taxonomy'.
 * @param string $slug  Slug du type de contenu ou de la taxonomie.
 * @return array Map name => tableau décrivant le champ ACF.
 */
function wma_acf_fields( string $kind, string $slug ): array {
	if ( ! wma_acf_active() ) {
		return array();
	}

	$out    = array();
	$groups = acf_get_field_groups( array( $kind => $slug ) );

	foreach ( $groups as $group ) {
		foreach ( acf_get_fields( $group ) as $field ) {
			if ( ! empty( $field['name'] ) ) {
				$out[ $field['name'] ] = $field;
			}
		}
	}

	return $out;
}

/**
 * Inventaire des champs ACF d'un contexte, pour la sortie JSON
 * (site/list-post-types, site/list-taxonomies).
 *
 * @param string $kind Contexte : 'post_type' ou 'taxonomy'.
 * @param string $slug  Slug du type de contenu ou de la taxonomie.
 * @return array[]
 */
function wma_acf_field_list( string $kind, string $slug ): array {
	$list = array();

	foreach ( wma_acf_fields( $kind, $slug ) as $field ) {
		$list[] = array(
			'name'     => (string) $field['name'],
			'label'    => (string) ( $field['label'] ?? $field['name'] ),
			'type'     => (string) ( $field['type'] ?? '' ),
			'required' => ! empty( $field['required'] ),
		);
	}

	return $list;
}

/**
 * Valeurs des champs ACF d'un contenu ou d'un terme (lecture).
 *
 * @param int|string $acf_id ID ACF : ID du post, ou « term_{term_id} » pour un terme.
 * @return array|stdClass|null Map des valeurs ({} si aucune), ou null si ACF inactif.
 */
function wma_get_acf_fields( $acf_id ) {
	if ( ! wma_acf_active() ) {
		return null;
	}

	$fields = get_fields( $acf_id );

	if ( ! is_array( $fields ) || array() === $fields ) {
		return new stdClass();
	}

	return $fields;
}

/**
 * Validation d'une saisie de champs ACF (liste blanche stricte) :
 * un nom non déclaré pour ce type/taxonomie est refusé, avec la liste
 * des champs valides dans le message.
 *
 * @param array|null $fields Saisie de l'agent (clé => valeur).
 * @param string     $kind   Contexte : 'post_type' ou 'taxonomy'.
 * @param string     $slug   Slug du type de contenu ou de la taxonomie.
 * @return null|WP_Error Null si rien à valider ou si tout est connu.
 */
function wma_validate_acf_fields( $fields, string $kind, string $slug ) {
	if ( ! is_array( $fields ) || array() === $fields ) {
		return null;
	}

	if ( ! wma_acf_active() ) {
		return new WP_Error(
			'wma_acf_required',
			'Custom fields require ACF, which is not active on this site.'
		);
	}

	$known   = wma_acf_fields( $kind, $slug );
	$unknown = array();

	foreach ( array_keys( $fields ) as $name ) {
		if ( ! isset( $known[ $name ] ) ) {
			$unknown[] = (string) $name;
		}
	}

	if ( $unknown ) {
		return new WP_Error(
			'wma_unknown_fields',
			sprintf(
				'Unknown custom field(s) for %1$s "%2$s": %3$s. Allowed fields: %4$s.',
				'post_type' === $kind ? 'post type' : 'taxonomy',
				$slug,
				implode( ', ', $unknown ),
				$known ? implode( ', ', array_keys( $known ) ) : '(none declared)'
			)
		);
	}

	return null;
}

/**
 * Application des champs ACF validés (écriture).
 *
 * @param array|null $fields Saisie de l'agent (clé => valeur).
 * @param int|string $acf_id ID ACF : ID du post, ou « term_{term_id} ».
 * @return string[] Noms des champs appliqués.
 */
function wma_apply_acf_fields( $fields, $acf_id ): array {
	if ( ! is_array( $fields ) || array() === $fields || ! wma_acf_active() ) {
		return array();
	}

	$applied = array();
	foreach ( $fields as $name => $value ) {
		update_field( $name, $value, $acf_id );
		$applied[] = (string) $name;
	}

	return $applied;
}


/**
 * Schéma JSON de sortie réutilisable : un post formaté.
 *
 * @param bool $with_content Inclure la propriété « content » (défaut false).
 * @param bool $with_fields   Inclure la propriété « fields » (valeurs ACF, défaut false).
 * @return array Schéma « post_item ».
 */
function wma_post_schema( bool $with_content = false, bool $with_fields = false ): array {
	$properties = array(
		'id'         => array( 'type' => 'integer' ),
		'title'      => array( 'type' => 'string' ),
		'slug'       => array( 'type' => 'string' ),
		'status'     => array( 'type' => 'string' ),
		'type'       => array(
			'type'        => 'string',
			'description' => 'Content type slug: ' . implode( ', ', wma_post_types() ) . '. ALWAYS check this field.',
		),
		'type_label' => array(
			'type'        => 'string',
			'description' => 'Human-readable content type label. ALWAYS check this field.',
		),
		'date'       => array( 'type' => 'string', 'description' => 'ISO 8601' ),
		'author'     => array( 'type' => 'string' ),
		'excerpt'    => array( 'type' => 'string' ),
		'link'       => array( 'type' => 'string' ),
		'edit_url'   => array( 'type' => 'string' ),
	);
	if ( $with_content ) {
		$properties['content'] = array( 'type' => 'string' );
	}
	if ( $with_fields ) {
		$properties['fields'] = array(
			'type'        => 'object',
			'description' => 'ACF custom field values, keyed by field name (requires ACF).',
		);
	}
	return array(
		'type'       => 'object',
		'properties' => $properties,
		'required'   => array( 'id', 'title', 'type', 'type_label', 'link' ),
	);
}

/**
 * Sanitisation HTML alignée sur le cœur de WordPress : wp_kses_post()
 * n'est appliqué QUE si le compte courant ne dispose pas de la capability
 * « unfiltered_html » — comportement natif de l'éditeur d'admin. Sans cette
 * garde, un admin écrivant via MCP perdrait tout markup absent de la liste
 * blanche kses (SVG inline des blocs wp:html, iframes…).
 *
 * @param string $content Contenu HTML brut.
 * @return string Contenu filtré, ou brut si unfiltered_html.
 */
function wma_kses_content( string $content ): string {
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		return wp_kses_post( $content );
	}
	return $content;
}

/**
 * Analyse la date de publication fournie par un agent.
 *
 * Accepte ISO 8601 (avec décalage explicite, ex. « 2023-02-01T14:47:41+01:00 »)
 * ou « YYYY-MM-DD HH:MM:SS » interprété dans l'heure du site. Les dates du
 * futur sont refusées : pas de programmation via ce paramètre.
 *
 * @param string $raw Valeur brute du paramètre « date ».
 * @return array{date:string,date_gmt:string}|WP_Error
 */
function wma_parse_date( string $raw ) {
	$raw = trim( $raw );
	if ( '' === $raw ) {
		return new WP_Error(
			'wma_invalid_date',
			'The "date" parameter is empty.'
		);
	}

	try {
		$dt = new DateTimeImmutable( $raw, wp_timezone() );
	} catch ( Exception $e ) {
		return new WP_Error(
			'wma_invalid_date',
			'The "date" parameter could not be parsed. Use ISO 8601 (e.g. "2023-02-01T14:47:41+01:00") or "YYYY-MM-DD HH:MM:SS" in the site timezone.'
		);
	}

	if ( $dt > new DateTimeImmutable( 'now', wp_timezone() ) ) {
		return new WP_Error(
			'wma_future_date',
			'Future dates are not allowed with the "date" parameter (no scheduling).'
		);
	}

	$gmt = $dt->setTimezone( new DateTimeZone( 'UTC' ) );

	return array(
		'date'     => $dt->format( 'Y-m-d H:i:s' ),
		'date_gmt' => $gmt->format( 'Y-m-d H:i:s' ),
	);
}

/**
 * Polylang est-il actif et exploitable (langue + traductions de contenus) ?
 *
 * @return bool
 */
function wma_polylang_active(): bool {
	return function_exists( 'pll_set_post_language' )
		&& function_exists( 'pll_save_post_translations' )
		&& function_exists( 'pll_get_post_language' )
		&& function_exists( 'pll_get_post_translations' )
		&& function_exists( 'pll_languages_list' );
}

/**
 * Valide un code langue Polylang demandé.
 *
 * @param string $lang Code demandé (nettoyé).
 * @return string|WP_Error Le code langue validé, ou une erreur.
 */
function wma_polylang_check_language( string $lang ) {
	if ( ! wma_polylang_active() ) {
		return new WP_Error(
			'wma_polylang_missing',
			'Polylang is not active on this site: the "lang" parameter cannot be applied.'
		);
	}

	$lang  = sanitize_key( $lang );
	$langs = (array) pll_languages_list();
	if ( '' === $lang || ( $langs && ! in_array( $lang, $langs, true ) ) ) {
		return new WP_Error(
			'wma_invalid_language',
			sprintf(
				'Unknown Polylang language "%1$s". Available languages: %2$s.',
				$lang,
				implode( ', ', $langs )
			)
		);
	}

	return $lang;
}

/**
 * Assigne une langue Polylang à un contenu, avec validation du code langue.
 *
 * @param int    $post_id ID de contenu.
 * @param string $lang    Code langue Polylang (ex. « en »).
 * @return true|WP_Error
 */
function wma_polylang_set_language( int $post_id, string $lang ) {
	$checked = wma_polylang_check_language( $lang );
	if ( is_wp_error( $checked ) ) {
		return $checked;
	}
	$lang = $checked;

	if ( ! pll_set_post_language( $post_id, $lang ) && pll_get_post_language( $post_id ) !== $lang ) {
		return new WP_Error(
			'wma_language_not_set',
			sprintf( 'Language "%1$s" could not be assigned to content %2$d.', $lang, $post_id )
		);
	}

	return true;
}

/**
 * Enregistre le groupe de traductions Polylang d'un contenu.
 *
 * Le groupe remplace l'existant : c'est la carte complète langue => ID.
 * Le contenu courant est toujours inclus sous sa langue effective ; il doit
 * donc avoir une langue avant l'appel (passer « lang » d'abord).
 *
 * @param int   $post_id     ID du contenu sujet.
 * @param mixed $translations Carte langue => ID (IDs étrangers existants requis).
 * @return true|WP_Error
 */
function wma_polylang_save_translations( int $post_id, $translations ) {
	if ( ! wma_polylang_active() ) {
		return new WP_Error(
			'wma_polylang_missing',
			'Polylang is not active on this site: the "translations" parameter cannot be applied.'
		);
	}

	$map = array();
	foreach ( (array) $translations as $lang => $id ) {
		$lang = sanitize_key( (string) $lang );
		$id   = absint( $id );
		if ( '' === $lang || ! $id ) {
			continue;
		}
		if ( $post_id !== $id && ! get_post( $id ) ) {
			return new WP_Error(
				'wma_invalid_translation_id',
				sprintf( 'Translation target %1$d (language "%2$s") does not exist.', $id, $lang )
			);
		}
		$map[ $lang ] = $id;
	}

	$own = (string) pll_get_post_language( $post_id );
	if ( '' === $own ) {
		return new WP_Error(
			'wma_language_required',
			sprintf( 'Content %1$d has no Polylang language yet: pass "lang" before "translations".', $post_id )
		);
	}

	$map[ $own ] = $post_id;

	pll_save_post_translations( $map );

	return true;
}

/**
 * État Polylang d'un contenu, pour enrichir les réponses create/update.
 *
 * @param int $post_id ID de contenu.
 * @return array{lang:string,translations:array<int,int>}
 */
function wma_polylang_state( int $post_id ): array {
	if ( ! wma_polylang_active() ) {
		return array(
			'lang'         => '',
			'translations' => array(),
		);
	}

	return array(
		'lang'         => (string) pll_get_post_language( $post_id ),
		'translations' => array_map( 'absint', (array) pll_get_post_translations( $post_id ) ),
	);
}

/**
 * Garde anti-SSRF élémentaire pour l'import média par URL distante :
 * schémas http(s) uniquement et hôte public requis (les adresses
 * privées, de boucle locale ou réservées sont refusées AVANT tout
 * téléchargement).
 *
 * NOTE : une seule résolution DNS est faite ici ; download_url() résoudra
 * à nouveau — la protection ne couvre pas le DNS rebinding. Pour un
 * cloisonnement strict, désactiver le sideload via le filtre
 * wma_allow_url_sideload.
 *
 * @param string $url URL distante proposée.
 * @return true|WP_Error
 */
function wma_check_remote_host( string $url ) {
	$scheme = (string) wp_parse_url( $url, PHP_URL_SCHEME );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return new WP_Error(
			'wma_invalid_scheme',
			sprintf( 'Only http(s) URLs are allowed for remote imports (got "%s").', $scheme )
		);
	}

	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( '' === $host ) {
		return new WP_Error(
			'wma_invalid_url',
			'The "url" parameter is not a valid URL.'
		);
	}

	$ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );

	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return new WP_Error(
			'wma_invalid_host',
			sprintf( 'Could not resolve the host "%s" to a valid address.', $host )
		);
	}

	$flags = ( false === strpos( $ip, ':' ) )
		? ( FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE )
		: ( FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );

	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, $flags ) ) {
		return new WP_Error(
			'wma_private_host',
			sprintf(
				'The host "%1$s" resolves to a private or reserved address (%2$s) — remote imports must target public hosts.',
				$host,
				$ip
			)
		);
	}

	return true;
}


/**
 * Réponse standardisée d'une ability média : élément de médiathèque formaté
 * (utilisé par site/upload-media).
 *
 * @param int    $attach_id ID du média.
 * @param string $message   Message de retour.
 * @return array
 */
function wma_media_response( int $attach_id, string $message ): array {
	$attachment = get_post( $attach_id );
	$mime        = $attachment ? (string) $attachment->post_mime_type : '';
	$meta       = wp_get_attachment_metadata( $attach_id );
	$meta       = is_array( $meta ) ? $meta : array();

	return array(
		'id'        => (int) $attach_id,
		'title'     => (string) get_the_title( $attach_id ),
		'mime_type' => $mime,
		'url'       => (string) wp_get_attachment_url( $attach_id ),
		'alt_text'  => (string) get_post_meta( $attach_id, '_wp_attachment_image_alt', true ),
		'width'     => (int) ( $meta['width'] ?? 0 ),
		'height'    => (int) ( $meta['height'] ?? 0 ),
		'filesize'  => (int) ( $meta['filesize'] ?? 0 ),
		'edit_url'  => (string) get_edit_post_link( $attach_id, 'raw' ),
		'message'   => $message,
	);
}

/* -------------------------------------------------------------------------
 * 1. Catégorie — doit être enregistrée sur ce hook, AVANT les abilities.
 * ---------------------------------------------------------------------- */
add_action( 'wp_abilities_api_categories_init', static function () {
	$category = wma_category();

	// Garde-fou anti-collision : si la catégorie est déjà déclarée par un autre
	// composant (le slug « site » est générique), on ne la redéclare pas —
	// nos abilities rejoignent alors la catégorie existante.
	if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( $category ) ) {
		return;
	}

	wp_register_ability_category(
		$category,
		array(
			'label'       => 'Site Content',
			'description' => 'Content tools for this WordPress site: read, search, create, update and delete content; manage media and taxonomies.',
		)
	);
} );

/* -------------------------------------------------------------------------
 * 2. Abilities — enregistrées sur ce hook.
 * ---------------------------------------------------------------------- */
add_action( 'wp_abilities_api_init', static function () {

	$prefix        = wma_category();
	$taxonomies    = wma_taxonomies();
	$default       = wma_default_post_type();
	$hier_note     = wma_hierarchical_note();
	$tax_list      = implode( ', ', $taxonomies );

	/** Meta MCP : rend l'ability publique sur le serveur MCP par défaut. */
	$meta_public = static function ( bool $readonly ): array {
		return array(
			'mcp'         => array(
				'public' => true, // Requis pour l'exposition MCP via mcp-adapter.
			),
			'annotations' => array(
				'readonly'    => $readonly,
				'destructive' => false,
				'idempotent'  => $readonly,
			),
		);
	};

	/* ---------- Ability : site/list-post-types (lecture) ---------- */

	wp_register_ability(
		$prefix . '/list-post-types',
		array(
			'label'               => 'List Post Types',
			'description'         => 'List the content types of the site with their labels, descriptions, published counts, attached taxonomies and ACF field inventory ("acf_fields": name, label, type, required — when ACF is active). Use this FIRST to understand the content types and their custom fields before searching, creating, updating or deleting content. Accounts allowed to access non-public content (administrator role by default) additionally receive the non-public content types, flagged "non_public": true, and can manage them with the same tools. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_types' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'name'         => array( 'type' => 'string' ),
								'label'        => array( 'type' => 'string' ),
								'singular'     => array( 'type' => 'string' ),
								'description'  => array( 'type' => 'string' ),
								'hierarchical' => array( 'type' => 'boolean' ),
								'published'    => array( 'type' => 'integer' ),
								'taxonomies'   => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'acf_fields'   => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'name'     => array( 'type' => 'string' ),
											'label'    => array( 'type' => 'string' ),
											'type'     => array( 'type' => 'string' ),
											'required' => array( 'type' => 'boolean' ),
										),
										'required'   => array( 'name', 'label', 'type' ),
									),
								),
							),
							'non_public'   => array(
								'type'        => 'boolean',
								'description' => 'true = non-public content type (discovered and manageable only by accounts with non-public content access).',
								),
							'required'   => array( 'name', 'label' ),
						),
					),
				),
				'required'   => array( 'post_types' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'read' );
			},
			'execute_callback'    => 'wma_exec_list_post_types',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/get-recent-posts (lecture) ---------- */

	wp_register_ability(
		$prefix . '/get-recent-posts',
		array(
			'label'               => 'Get Recent Posts',
			'description'         => 'Retrieve the most recent content of a given type, newest first. Each result carries "type" and "type_label" identifying its content type. Non-public statuses (draft, private, any) require the administrator role. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'numberposts' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 50,
						'default'     => 10,
						'description' => 'Number of items to return (1-50, default 10).',
					),
					'post_type'   => array(
						'type'        => 'string',
						'default'     => $default,
						'description' => 'Content type to query (default "' . $default . '"). Public types below; accounts with non-public content access (administrator role by default) may also query the non-public types flagged "non_public" by ' . $prefix . '/list-post-types. ' . wma_types_description(),
					),
					'post_status' => array(
						'type'        => 'string',
						'enum'        => array( 'publish', 'draft', 'pending', 'private', 'any' ),
						'default'     => 'publish',
						'description' => 'Status filter (default "publish"). Non-public statuses (draft, pending, private, any) require the administrator role.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'posts' => array(
						'type'  => 'array',
						'items' => wma_post_schema(),
					),
					'total' => array( 'type' => 'integer' ),
				),
				'required'   => array( 'posts', 'total' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'read' );
			},
			'execute_callback'    => 'wma_exec_get_recent_posts',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/search-posts (lecture) ---------- */

	wp_register_ability(
		$prefix . '/search-posts',
		array(
			'label'               => 'Search Posts',
			'description'         => 'Full-text search across content. Default: published only. Pass "post_status" ("draft", "pending", "private" or "any") to include non-public content — reserved for the administrator role, refused otherwise. WARNING: results may mix several content types — each result carries "type" and "type_label", ALWAYS check them before any action. Restrict the search with the post_type parameter when the user mentions a specific kind of content. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'query'     => array(
						'type'        => 'string',
						'minLength'   => 2,
						'description' => 'Search terms.',
					),
					'post_type' => array(
						'type'        => 'string',
						'default'     => 'any',
						'description' => 'Restrict search to one content type ("any" = public types, default). Public types below; accounts with non-public content access (administrator role by default) may also target the non-public types flagged "non_public" by ' . $prefix . '/list-post-types. Note: search only indexes the post title and content, not the plugin meta. STRONGLY recommended to narrow down before destructive actions. ' . wma_types_description(),
					),
					'post_status' => array(
						'type'        => 'string',
						'enum'        => array( 'publish', 'draft', 'pending', 'private', 'any' ),
						'default'     => 'publish',
						'description' => 'Status filter (default "publish"). Non-public statuses (draft, pending, private, any) require the administrator role.',
					),
					'limit'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 50,
						'default'     => 10,
						'description' => 'Max results (1-50, default 10).',
					),
				),
				'required'   => array( 'query' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'results' => array(
						'type'  => 'array',
						'items' => wma_post_schema(),
					),
					'count'   => array( 'type' => 'integer' ),
				),
				'required'   => array( 'results', 'count' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'read' );
			},
			'execute_callback'    => 'wma_exec_search_posts',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/get-post (lecture, détail) ---------- */

	wp_register_ability(
		$prefix . '/get-post',
		array(
			'label'               => 'Get Post',
			'description'         => 'Retrieve a single content item with its full content, by numeric ID or slug. The result carries "type" and "type_label" identifying its content type — check them before updating or deleting. When ACF is active, the result also carries a "fields" object with the custom field values of the content. Non-public content (draft, private…, or of a non-public type) is only visible to the administrator role — for other roles it is indistinguishable from a missing post.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => 'Numeric post ID.',
					),
					'slug'    => array(
						'type'        => 'string',
						'description' => 'Post slug (used if post_id is absent).',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post' => wma_post_schema( true, true ),
				),
				'required'   => array( 'post' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'read' );
			},
			'execute_callback'    => 'wma_exec_get_post',
			'meta'                => $meta_public( true ),
		)
	);



	/* ---------- Ability : site/get-post-blocks (lecture) ---------- */
	wp_register_ability(
		$prefix . '/get-post-blocks', array(
			'label'               => 'Get Post Blocks',
			'description'         => 'READ-ONLY. Parse a content item into indexed Gutenberg blocks: path (stable nested index), block name, supported attributes, plain-text preview, content length and child count. The content itself is not modified. Useful before targeting a section or a future partial update.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'      => array( 'type' => 'integer', 'description' => 'Numeric post ID.' ),
					'slug'         => array( 'type' => 'string',  'description' => 'Post slug (used if post_id is absent).' ),
					'max_depth'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 8, 'description' => 'Maximum nesting depth returned.' ),
					'max_blocks'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 200, 'description' => 'Maximum number of flattened blocks returned.' ),
					'preview'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 2000, 'default' => 280, 'description' => 'Maximum number of characters returned for text/html previews.' ),
					'include_attrs' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Include supported block attributes when available (true = larger payload).' ),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'         => array( 'type' => 'integer' ),
					'type'            => array( 'type' => 'string' ),
					'title'           => array( 'type' => 'string' ),
					'content_hash'    => array( 'type' => 'string' ),
					'total_length'    => array( 'type' => 'integer' ),
					'block_count'     => array( 'type' => 'integer', 'description' => 'Number of root blocks.' ),
					'descendant_count'=> array( 'type' => 'integer', 'description' => 'Number of blocks in the complete, non-truncated tree below the root level.' ),
					'returned_blocks' => array( 'type' => 'integer' ),
					'truncated'       => array( 'type' => 'boolean' ),
					'blocks'          => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'path'           => array( 'type' => 'string', 'description' => 'Dotted zero-based path in the serialized block tree, e.g. 3 or 3/1/0.' ),
								'name'           => array( 'type' => 'string' ),
								'depth'          => array( 'type' => 'integer' ),
								'text'           => array( 'type' => 'string', 'description' => 'Plain-text preview of the block.' ),
								'html_preview'   => array( 'type' => 'string', 'description' => 'Raw HTML preview of the block.' ),
								'length'         => array( 'type' => 'integer', 'description' => 'Serialized length of the block.' ),
								'child_count'    => array( 'type' => 'integer' ),
								'descendant_count'=> array( 'type' => 'integer' ),
								'leaf'           => array( 'type' => 'boolean' ),
								'attrs'          => array( 'type' => 'object', 'description' => 'Optional block attributes when include_attrs=true.' ),
							),
							'required' => array( 'path', 'name', 'depth', 'text', 'length' ),
						),
					),
				),
				'required' => array( 'post_id', 'type', 'title', 'content_hash', 'total_length', 'block_count', 'blocks' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in();
			},
			'execute_callback'    => 'wma_exec_get_post_blocks',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/search-post-content (lecture) ---------- */
	wp_register_ability(
		$prefix . '/search-post-content', array(
			'label'               => 'Search Post Content',
			'description'         => 'READ-ONLY. Search a content item for a substring or pattern. mode="blocks" searches parsed block text and returns block paths; mode="raw" searches the serialized Gutenberg markup and returns character offsets. Nothing is modified.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'             => array( 'type' => 'integer', 'description' => 'Numeric post ID.' ),
					'slug'                => array( 'type' => 'string',  'description' => 'Post slug (used if post_id is absent).' ),
					'query'               => array( 'type' => 'string',  'minLength' => 1, 'description' => 'Text or regular expression to search for.' ),
					'mode'                => array( 'type' => 'string', 'enum' => array( 'blocks', 'raw' ), 'default' => 'blocks', 'description' => 'Whether to search parsed block text or serialized markup.' ),
					'regex'               => array( 'type' => 'boolean', 'default' => false, 'description' => 'When true, query is treated as a PCRE expression.' ),
					'case_insensitive'    => array( 'type' => 'boolean', 'default' => true, 'description' => 'Whether the search is case-insensitive.' ),
					'max_results'         => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 20, 'description' => 'Maximum number of matches returned.' ),
					'include_attrs'       => array( 'type' => 'boolean', 'default' => false, 'description' => 'Also search serialized block attributes when mode="blocks".' ),
					'context'             => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 1000, 'default' => 160, 'description' => 'Number of characters of context included on each side of a match.' ),
				),
				'required'            => array( 'query' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'      => array( 'type' => 'integer' ),
					'type'         => array( 'type' => 'string' ),
					'title'        => array( 'type' => 'string' ),
					'content_hash' => array( 'type' => 'string' ),
					'total_length' => array( 'type' => 'integer' ),
					'mode'         => array( 'type' => 'string' ),
					'match_count'  => array( 'type' => 'integer' ),
					'truncated'    => array( 'type' => 'boolean' ),
					'matches'      => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'path'                => array( 'type' => 'string', 'description' => 'Block path when mode="blocks".' ),
								'name'                => array( 'type' => 'string', 'description' => 'Block name when mode="blocks".' ),
								'offset'              => array( 'type' => 'integer', 'description' => 'Character offset in the searched text.' ),
								'offset_within_block'  => array( 'type' => 'integer', 'description' => 'Match offset inside the block text when mode="blocks".' ),
								'matched'             => array( 'type' => 'string', 'description' => 'Exact text matched.' ),
								'field'               => array( 'type' => 'string', 'description' => '"text" or "attrs" when mode="blocks".' ),
								'snippet'             => array( 'type' => 'string' ),
							),
							'required' => array( 'offset', 'matched', 'snippet' ),
						),
					),
				),
				'required' => array( 'post_id', 'type', 'title', 'content_hash', 'total_length', 'mode', 'match_count', 'matches' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in();
			},
			'execute_callback'    => 'wma_exec_search_post_content',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/get-post-content-window (lecture) ---------- */
	wp_register_ability(
		$prefix . '/get-post-content-window', array(
			'label'               => 'Get Post Content Window',
			'description'         => 'READ-ONLY. Read a bounded slice of a content item: by explicit offsets or around the first occurrence of an anchor. Useful to inspect/edit one section without transferring the whole document.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'         => array( 'type' => 'integer', 'description' => 'Numeric post ID.' ),
					'slug'            => array( 'type' => 'string',  'description' => 'Post slug (used if post_id is absent).' ),
					'anchor'          => array( 'type' => 'string',  'description' => 'Text to locate in the content before returning the window.' ),
					'regex'           => array( 'type' => 'boolean', 'default' => false, 'description' => 'When true, anchor is treated as a regular expression.' ),
					'case_insensitive'=> array( 'type' => 'boolean', 'default' => true, 'description' => 'Whether anchor matching is case-insensitive.' ),
					'start'           => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Start character offset (defaults to 0, or anchor-offset-context when anchor is used).' ),
					'length'          => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50000, 'default' => 5000, 'description' => 'Maximum number of characters included.' ),
					'context'         => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 20000, 'default' => 1000, 'description' => 'Total context size used only when anchor is present.' ),
					'case_insensitive' => array( 'type' => 'boolean', 'default' => true, 'description' => 'Compatibility alias for anchor matching.' ),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'      => array( 'type' => 'integer' ),
					'type'         => array( 'type' => 'string' ),
					'title'        => array( 'type' => 'string' ),
					'content_hash' => array( 'type' => 'string' ),
					'total_length' => array( 'type' => 'integer' ),
					'found'        => array( 'type' => 'boolean' ),
					'offset'       => array( 'type' => 'integer', 'description' => 'Start offset returned.' ),
					'end'          => array( 'type' => 'integer', 'description' => 'End offset returned.' ),
					'content'      => array( 'type' => 'string' ),
				),
				'required' => array( 'post_id', 'type', 'title', 'content_hash', 'total_length', 'found', 'offset', 'end', 'content' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in();
			},
			'execute_callback'    => 'wma_exec_get_post_content_window',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/list-post-revisions (lecture) ---------- */

	wp_register_ability(
		$prefix . '/list-post-revisions',
		array(
			'label'               => 'List Post Revisions',
			'description'         => 'List the saved versions (revisions) of a content item, newest first. READ-ONLY (no rollback). Returns an empty list when revisions are disabled for the post type (post_type_supports("post_type", "revisions")). Requires edit permission on the content. Use site/get-post-revision to read the full content of one version. Republishing an old version stays manual (site/update-post) after an explicit human or agent decision.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'   => array(
						'type'        => 'integer',
						'description' => 'ID of the content whose revisions to list.',
					),
					'post_type' => array(
						'type'        => 'string',
						'description' => 'Optional safety check: expected content type of the parent. ' . wma_types_description(),
					),
					'limit'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 50,
						'default'     => 20,
						'description' => 'Max revisions to list (1-50, default 20).',
					),
					'order'     => array(
						'type'        => 'string',
						'enum'        => array( 'DESC', 'ASC' ),
						'default'     => 'DESC',
						'description' => 'Sort order by revision date (default DESC).',
					),
				),
				'required'   => array( 'post_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'   => array( 'type' => 'integer' ),
					'type'      => array( 'type' => 'string' ),
					'enabled'   => array( 'type' => 'boolean', 'description' => 'true if the post type supports revisions.' ),
					'count'     => array( 'type' => 'integer' ),
					'revisions' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'          => array( 'type' => 'integer' ),
								'parent_id'   => array( 'type' => 'integer' ),
								'date'        => array( 'type' => 'string', 'description' => 'ISO 8601 — date of the revision (post_modified).' ),
								'author'      => array( 'type' => 'string' ),
								'title'       => array( 'type' => 'string' ),
								'excerpt'     => array( 'type' => 'string' ),
								'length'      => array( 'type' => 'integer' ),
								'is_autosave' => array( 'type' => 'boolean' ),
							),
							'required'   => array( 'id', 'parent_id', 'date' ),
						),
					),
				),
				'required'   => array( 'post_id', 'type', 'enabled', 'count', 'revisions' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$post = get_post( absint( $input['post_id'] ?? 0 ) );
				if ( ! $post ) {
					return false;
				}
				if ( ! empty( $input['post_type'] ) && (string) $input['post_type'] !== $post->post_type ) {
					return false;
				}
				if ( ! wma_can_access_nonpublic() ) {
					return false;
				}
				return current_user_can( 'edit_post', $post->ID );
			},
			'execute_callback'    => 'wma_exec_list_post_revisions',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/get-post-revision (lecture) ---------- */

	wp_register_ability(
		$prefix . '/get-post-revision',
		array(
			'label'               => 'Get Post Revision',
			'description'         => 'Retrieve the FULL content of one specific revision of a content item, by its revision ID. READ-ONLY — republishing an old version is done explicitly via site/update-post after reading the revision, never automatically. Requires edit permission on the parent content. Revision IDs come from site/list-post-revisions.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'revision_id' => array(
						'type'        => 'integer',
						'description' => 'ID of the revision (from site/list-post-revisions).',
					),
					'parent_id'   => array(
						'type'        => 'integer',
						'description' => 'Optional safety check: the revision must belong to this content ID.',
					),
					'post_type'   => array(
						'type'        => 'string',
						'description' => 'Optional safety check: expected content type of the parent. ' . wma_types_description(),
					),
				),
				'required'   => array( 'revision_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'revision_id' => array( 'type' => 'integer' ),
					'parent_id'   => array( 'type' => 'integer' ),
					'type'        => array( 'type' => 'string' ),
					'title'       => array( 'type' => 'string' ),
					'excerpt'     => array( 'type' => 'string' ),
					'content'     => array( 'type' => 'string' ),
					'date'        => array( 'type' => 'string', 'description' => 'ISO 8601 — date of the revision (post_modified).' ),
					'author'      => array( 'type' => 'string' ),
					'is_autosave' => array( 'type' => 'boolean' ),
				),
				'required'   => array( 'revision_id', 'parent_id', 'content' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$rev = get_post( absint( $input['revision_id'] ?? 0 ) );
				if ( ! $rev || ! wp_is_post_revision( $rev ) ) {
					return false;
				}
				$parent_id = (int) $rev->post_parent;
				if ( $parent_id < 1 ) {
					return false;
				}
				if ( ! empty( $input['parent_id'] ) && (int) $input['parent_id'] !== $parent_id ) {
					return false;
				}
				$parent = get_post( $parent_id );
				if ( ! $parent ) {
					return false;
				}
				if ( ! empty( $input['post_type'] ) && (string) $input['post_type'] !== $parent->post_type ) {
					return false;
				}
				if ( ! wma_can_access_nonpublic() ) {
					return false;
				}
				return current_user_can( 'edit_post', $parent_id );
			},
			'execute_callback'    => 'wma_exec_get_post_revision',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/restore-post-revision (écriture) ---------- */

	wp_register_ability(
		$prefix . '/restore-post-revision',
		array(
			'label'               => 'Restore Post Revision',
			'description'         => 'WRITES. Restores an existing revision into its parent content. Only versioned fields (title, content, excerpt) are restored; status, slug, taxonomy, ACF fields and Polylang links are NOT touched. Requires expected_content_hash for the current content (anti-overwrite), DRY RUN by default. Confirm with confirm=true. Safer than site/update-post for reverting an accidental destruction. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'revision_id'         => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => 'ID of the revision to restore (from site/list-post-revisions).',
					),
					'parent_id'           => array(
						'type'        => 'integer',
						'description' => 'Optional safety check: the revision must belong to this content ID.',
					),
					'post_type'           => array(
						'type'        => 'string',
						'description' => 'Optional safety check: expected content type of the parent. ' . wma_types_description(),
					),
					'expected_content_hash' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => 'MD5 of the parent post_content from a read ability; required to avoid overwriting concurrent edits.',
					),
					'confirm'             => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'Must be true to actually write. Defaults to false (dry run).',
					),
				),
				'required' => array( 'revision_id', 'expected_content_hash' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'               => array( 'type' => 'integer' ),
					'type'                  => array( 'type' => 'string' ),
					'title'                 => array( 'type' => 'string' ),
					'revision_id'           => array( 'type' => 'integer' ),
					'revision_date'        => array( 'type' => 'string' ),
					'revision_author'      => array( 'type' => 'string' ),
					'content_hash_before'   => array( 'type' => 'string' ),
					'content_hash_after'    => array( 'type' => 'string' ),
					'old_length'            => array( 'type' => 'integer' ),
					'new_length'            => array( 'type' => 'integer' ),
					'root_block_count_before' => array( 'type' => 'integer' ),
					'root_block_count_after'   => array( 'type' => 'integer' ),
					'will_change'           => array( 'type' => 'boolean' ),
					'applied'               => array( 'type' => 'boolean' ),
					'mode'                  => array( 'type' => 'string', 'enum' => array( 'dry_run', 'applied', 'no_change' ) ),
					'id'                    => array( 'type' => 'integer' ),
					'status'                => array( 'type' => 'string' ),
					'link'                  => array( 'type' => 'string' ),
					'edit_url'              => array( 'type' => 'string' ),
					'new_content_hash'      => array( 'type' => 'string' ),
					'message'               => array( 'type' => 'string' ),
				),
				'required' => array( 'applied', 'mode', 'post_id', 'revision_id', 'content_hash_before', 'content_hash_after' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$rev = get_post( absint( $input['revision_id'] ?? 0 ) );
				if ( ! $rev || ! wp_is_post_revision( $rev ) ) {
					return false;
				}
				$parent_id = (int) $rev->post_parent;
				if ( $parent_id < 1 ) {
					return false;
				}
				if ( ! empty( $input['parent_id'] ) && (int) $input['parent_id'] !== $parent_id ) {
					return false;
				}
				$parent = get_post( $parent_id );
				if ( ! $parent ) {
					return false;
				}
				if ( ! empty( $input['post_type'] ) && (string) $input['post_type'] !== $parent->post_type ) {
					return false;
				}
				if ( wma_is_nonpublic_post( $parent ) && ! wma_can_access_nonpublic() ) {
					return false;
				}
				return current_user_can( 'edit_post', $parent_id );
			},
			'execute_callback'    => 'wma_exec_restore_post_revision',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/insert-post-block (écriture) ---------- */

	wp_register_ability(
		$prefix . '/insert-post-block',
		array(
			'label'               => 'Insert Post Block',
			'description'         => 'WRITES. Inserts serialized Gutenberg blocks into a content without rewriting the whole document. Positions: "start", "end", or "before"/"after" an existing block path. Requires expected_content_hash. Defaults to DRY RUN unless confirm=true. Only append/insert blocks; other blocks remain untouched. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'               => array( 'type' => 'integer', 'description' => 'Numeric post ID.' ),
					'slug'                  => array( 'type' => 'string',  'description' => 'Post slug (used if post_id is absent).' ),
					'content'               => array( 'type' => 'string', 'minLength' => 1, 'description' => 'Serialized Gutenberg block(s), e.g. "<!-- wp:paragraph --><p>...</p><!-- /wp:paragraph -->".' ),
					'position'              => array( 'type' => 'string', 'enum' => array( 'start', 'end', 'before', 'after' ), 'default' => 'end', 'description' => 'Where to insert relative to the document or the anchor block.' ),
					'path'                  => array( 'type' => 'string', 'description' => 'Target block path for "before"/"after" (e.g. "3/1/0").' ),
					'expected_content_hash' => array( 'type' => 'string', 'minLength' => 1, 'description' => 'MD5 of post_content from a read ability.' ),
					'confirm'               => array( 'type' => 'boolean', 'default' => false, 'description' => 'Must be true to actually write. Defaults to false (dry run).' ),
				),
				'required' => array( 'content', 'expected_content_hash' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'             => array( 'type' => 'boolean' ),
					'applied'             => array( 'type' => 'boolean' ),
					'mode'                => array( 'type' => 'string', 'enum' => array( 'dry_run', 'applied' ) ),
					'post_id'             => array( 'type' => 'integer' ),
					'type'                => array( 'type' => 'string' ),
					'title'               => array( 'type' => 'string' ),
					'path'                => array( 'type' => 'string' ),
					'position'            => array( 'type' => 'string' ),
					'content_hash_before' => array( 'type' => 'string' ),
					'content_hash_after'  => array( 'type' => 'string' ),
					'old_text'            => array( 'type' => 'string' ),
					'new_text'            => array( 'type' => 'string' ),
					'old_length'          => array( 'type' => 'integer' ),
					'new_length'          => array( 'type' => 'integer' ),
					'id'                  => array( 'type' => 'integer' ),
					'status'              => array( 'type' => 'string' ),
					'link'                => array( 'type' => 'string' ),
					'edit_url'            => array( 'type' => 'string' ),
					'new_content_hash'    => array( 'type' => 'string' ),
					'message'             => array( 'type' => 'string' ),
				),
				'required' => array( 'applied', 'mode', 'post_id', 'content_hash_before', 'content_hash_after' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$post = wma_resolve_post_from_input( $input );
				if ( is_wp_error( $post ) || ! $post ) {
					return false;
				}
				if ( wma_is_nonpublic_post( $post ) && ! wma_can_access_nonpublic() ) {
					return false;
				}
				return current_user_can( 'edit_post', (int) $post->ID );
			},
			'execute_callback'    => 'wma_exec_insert_post_block',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/create-post (écriture) ---------- */

	wp_register_ability(
		$prefix . '/create-post',
		array(
			'label'               => 'Create Post',
			'description'         => 'Create new content. Choose the type carefully. ' . wma_types_description() . ' Use status "draft" for review (default), "pending", or "publish" (requires publish capability). Hierarchical types accept the optional parent_id (parent must be of the same content type) and menu_order. Types without an editor automatically store the "content" parameter as the excerpt. Taxonomies can be assigned afterwards via ' . $prefix . '/set-post-terms. Optional "fields" object sets ACF custom fields at creation time — only fields declared for the type are accepted (inventory via ' . $prefix . '/list-post-types); requires ACF. Optional "lang" sets the Polylang language (e.g. "en") and "translations" links the new content to its existing translations as a language => post ID map, completed with this content under its own language — both require Polylang and are ignored without it. Optional "date" sets/changes the publish date (ISO 8601 or "YYYY-MM-DD HH:MM:SS", site timezone; future dates refused). Non-public statuses (draft, pending, private) require the administrator role.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'title'     => array(
						'type'        => 'string',
						'minLength'   => 3,
						'description' => 'Post title.',
					),
					'content'   => array(
						'type'        => 'string',
						'description' => 'Post content (HTML allowed). For types without an editor, stored as the excerpt instead.',
					),
					'status'    => array(
						'type'        => 'string',
						'enum'        => array( 'draft', 'pending', 'private', 'publish' ),
						'default'     => 'draft',
						'description' => 'New post status (default "draft"). Non-public statuses (draft, pending, private) require the administrator role.',
					),
					'type'      => array(
						'type'        => 'string',
						'default'     => $default,
						'description' => 'Content type (default "' . $default . '"). Public types below; accounts with non-public content access (administrator role by default) may also create non-public content, via the types flagged "non_public" by ' . $prefix . '/list-post-types. ' . wma_types_description(),
					),
					'slug'      => array(
						'type'        => 'string',
						'description' => 'Optional URL slug (sanitized).',
					),
					'parent_id' => array(
						'type'        => 'integer',
						'description' => 'Optional parent content ID (hierarchical types only). Must be of the same content type.',
					),
					'menu_order' => array(
						'type'        => 'integer',
						'description' => 'Optional sort order (types supporting page attributes).',
					),
					'excerpt'   => array(
						'type'        => 'string',
						'description' => 'Optional excerpt. For types without an editor, the "content" parameter is stored here automatically.',
					),
					'date'        => array(
						'type'        => 'string',
						'description' => 'Optional publish date (ISO 8601 e.g. "2023-02-01T14:47:41+01:00", or "YYYY-MM-DD HH:MM:SS" in the site timezone). Future dates are refused.',
					),
					'lang'        => array(
						'type'        => 'string',
						'description' => 'Optional Polylang language slug (e.g. "en") assigned to the new content. Requires Polylang.',
					),
					'translations' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
						'description'          => 'Optional Polylang translation group: language slug => existing post ID. This content is added automatically under its own language. Requires Polylang.',
					),
					'fields'   => array(
						'type'        => 'object',
						'description' => 'Optional ACF custom field values, keyed by field name. Only fields declared in ACF for this content type are accepted — check the field inventory via ' . $prefix . '/list-post-types. Requires ACF.',
					),
				),
				'required'   => array( 'title', 'content' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'        => array( 'type' => 'boolean' ),
					'id'             => array( 'type' => 'integer' ),
					'status'         => array( 'type' => 'string' ),
					'link'           => array( 'type' => 'string' ),
					'edit_url'       => array( 'type' => 'string' ),
					'fields_applied' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'date'           => array(
						'type'        => 'string',
						'description' => 'Publish date applied in this call (empty when the "date" parameter was not provided).',
					),
					'lang'           => array(
						'type'        => 'string',
						'description' => 'Effective Polylang language slug of the content (empty if Polylang is inactive).',
					),
					'translations'   => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
						'description'          => 'Current Polylang translation group of the content (language slug => post ID).',
					),
				),
				'required'   => array( 'success', 'id' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}

				$type = (string) ( $input['type'] ?? wma_default_post_type() );

				// Types de contenus non publics : exigent l'accès aux contenus
				// non publics (rôle admin par défaut, filtre
				// wma_nonpublic_roles).
				if ( wma_is_nonpublic_post_type( $type ) ) {
					return wma_can_access_nonpublic();
				}

				return current_user_can( 'edit_posts' );
			},
			'execute_callback'    => 'wma_exec_create_post',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/update-post (écriture) ---------- */

	wp_register_ability(
		$prefix . '/update-post',
		array(
			'label'               => 'Update Post',
			'description'         => 'Update an existing content item. Provide the post ID and at least one field to change (title, content, status, slug, excerpt, parent_id, menu_order). Optional "post_type" acts as a safety check: if provided and different from the actual content type of the post, the update is REFUSED. Note: types without an editor store the "content" parameter in the excerpt instead. Optional "fields" object updates ACF custom fields — only fields declared for the type are accepted; requires ACF. Optional "lang" changes the Polylang language (e.g. "en") and "translations" replaces the Polylang translation group as a language => post ID map, completed with this content under its own language — both require Polylang and are ignored without it. Optional "date" sets/changes the publish date (ISO 8601 or "YYYY-MM-DD HH:MM:SS", site timezone; future dates refused). Non-public targets (draft, pending, private…) and switching to a non-public status require the administrator role.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'   => array(
						'type'        => 'integer',
						'description' => 'ID of the post to update.',
					),
					'post_type' => array(
						'type'        => 'string',
						'description' => 'Optional safety check: expected content type of the post. If it does not match, the update is refused. Accounts with non-public content access (administrator role by default) may also target the non-public types flagged "non_public" by ' . $prefix . '/list-post-types. ' . wma_types_description(),
					),
					'title'     => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => 'New title.',
					),
					'content'   => array(
						'type'        => 'string',
						'description' => 'New full content (HTML allowed). Replaces the entire content. For types without an editor, updates the excerpt instead.',
					),
					'status'    => array(
						'type'        => 'string',
						'enum'        => array( 'draft', 'pending', 'publish', 'private' ),
						'description' => 'New status.',
					),
					'slug'      => array(
						'type'        => 'string',
						'description' => 'New URL slug (sanitized).',
					),
					'parent_id' => array(
						'type'        => 'integer',
						'description' => 'New parent content ID, 0 to unset (hierarchical types only). Must be of the same content type.',
					),
					'menu_order' => array(
						'type'        => 'integer',
						'description' => 'New sort order (types supporting page attributes).',
					),
					'excerpt'   => array(
						'type'        => 'string',
						'description' => 'New excerpt. For types without an editor, the "content" parameter updates it too.',
					),
					'date'        => array(
						'type'        => 'string',
						'description' => 'New publish date (ISO 8601 e.g. "2023-02-01T14:47:41+01:00", or "YYYY-MM-DD HH:MM:SS" in the site timezone). Future dates are refused.',
					),
					'lang'        => array(
						'type'        => 'string',
						'description' => 'New Polylang language slug (e.g. "en") for this content. Requires Polylang.',
					),
					'translations' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
						'description'          => 'New Polylang translation group: language slug => post ID. This content is added automatically under its own language. Requires Polylang.',
					),
					'fields'   => array(
						'type'        => 'object',
						'description' => 'Optional ACF custom field values, keyed by field name. Only fields declared in ACF for this content type are accepted — check the field inventory via ' . $prefix . '/list-post-types. Requires ACF.',
					),
				),
				'required'   => array( 'post_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'        => array( 'type' => 'boolean' ),
					'id'             => array( 'type' => 'integer' ),
					'status'         => array( 'type' => 'string' ),
					'link'           => array( 'type' => 'string' ),
					'edit_url'       => array( 'type' => 'string' ),
					'fields_applied' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'date'           => array(
						'type'        => 'string',
						'description' => 'Publish date applied in this call (empty when the "date" parameter was not provided).',
					),
					'lang'           => array(
						'type'        => 'string',
						'description' => 'Effective Polylang language slug of the content (empty if Polylang is inactive).',
					),
					'translations'   => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
						'description'          => 'Current Polylang translation group of the content (language slug => post ID).',
					),
				),
				'required'   => array( 'success', 'id' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$post = get_post( absint( $input['post_id'] ?? 0 ) );
				return $post ? wma_update_permission_check( $post ) : false;
			},
			'execute_callback'    => 'wma_exec_update_post',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/update-post-block (écriture) ---------- */
	wp_register_ability(
		$prefix . '/update-post-block', array(
			'label'               => 'Update Post Block',
			'description'         => 'WRITES. Update ONE Gutenberg block identified by its path (e.g. "3/1/0") returned by site/get-post-blocks. Supported operations: merge attributes in "attrs" (object), replace the block inner HTML entirely with "content" (leaf blocks only), or exactly replace one string inside the block via "replace_text" {find, replace}. Requires expected_content_hash taken from a read ability to avoid overwriting concurrent edits. Defaults to DRY RUN unless confirm=true. Never changes global post title, metadata or other blocks. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'            => array( 'type' => 'integer', 'description' => 'Numeric post ID.' ),
					'slug'               => array( 'type' => 'string',  'description' => 'Post slug (used if post_id is absent).' ),
					'path'               => array( 'type' => 'string',  'minLength' => 1, 'description' => 'Target block path in the serialized tree, e.g. "3" or "3/1/0".' ),
					'expected_content_hash' => array( 'type' => 'string', 'minLength' => 1, 'description' => 'MD5 of post_content from a read ability at the time editing was started.' ),
					'confirm'            => array( 'type' => 'boolean', 'default' => false, 'description' => 'Must be true to actually write. Defaults to false (dry run that returns the proposed change and its new hash).' ),
					'attrs'              => array( 'type' => 'object', 'description' => 'Attributes to merge into the block.' ),
					'content'            => array( 'type' => 'string',  'maxLength' => 50000, 'description' => 'Replacement for the complete inner HTML of a LEAF block.' ),
					'replace_text'       => array(
						'type'       => 'object',
						'properties' => array(
							'find'    => array( 'type' => 'string', 'minLength' => 1 ),
							'replace' => array( 'type' => 'string' ),
						),
						'required' => array( 'find', 'replace' ),
					),
				),
				'required'            => array( 'path', 'expected_content_hash' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'            => array( 'type' => 'boolean' ),
					'applied'            => array( 'type' => 'boolean', 'description' => 'Whether the change was effectively written.' ),
					'mode'               => array( 'type' => 'string', 'enum' => array( 'dry_run', 'applied' ) ),
					'post_id'            => array( 'type' => 'integer' ),
					'type'               => array( 'type' => 'string' ),
					'title'              => array( 'type' => 'string' ),
					'path'               => array( 'type' => 'string' ),
					'block_name'         => array( 'type' => 'string' ),
					'content_hash_before' => array( 'type' => 'string' ),
					'content_hash_after'  => array( 'type' => 'string' ),
					'old_text'            => array( 'type' => 'string' ),
					'new_text'            => array( 'type' => 'string' ),
					'old_length'          => array( 'type' => 'integer' ),
					'new_length'          => array( 'type' => 'integer' ),
					'message'             => array( 'type' => 'string' ),
					'id'                  => array( 'type' => 'integer' ),
					'status'              => array( 'type' => 'string' ),
					'link'                => array( 'type' => 'string' ),
					'edit_url'            => array( 'type' => 'string' ),
					'new_content_hash'    => array( 'type' => 'string' ),
				),
				'required' => array( 'applied', 'mode', 'post_id', 'content_hash_before', 'content_hash_after' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$post = wma_resolve_post_from_input( $input );
				if ( is_wp_error( $post ) || ! $post ) {
					return false;
				}
				return current_user_can( 'edit_post', (int) $post->ID );
			},
			'execute_callback'    => 'wma_exec_update_post_block',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/delete-post (écriture) ---------- */

	wp_register_ability(
		$prefix . '/delete-post',
		array(
			'label'               => 'Delete Post',
			'description'         => 'Delete content by ID. SAFEGUARD: the "post_type" parameter is REQUIRED and must match the actual content type of the post — the deletion is REFUSED if it does not (prevents deleting one kind of content when the user asked to delete another). Verify the ID and its type first via search-posts or get-post. Default moves to trash (recoverable); force=true permanently deletes. Non-public targets (draft, pending, private…) require the administrator role. ' . wma_types_description(),
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'   => array(
						'type'        => 'integer',
						'description' => 'ID of the post to delete.',
					),
					'post_type' => array(
						'type'        => 'string',
						'description' => 'REQUIRED: the content type you intend to delete. Must match the actual type of the post. Accounts with non-public content access (administrator role by default) may also delete the non-public types flagged "non_public" by ' . $prefix . '/list-post-types. ' . wma_types_description(),
					),
					'force'    => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'true = permanently delete (default false = move to trash, recoverable).',
					),
				),
				'required'   => array( 'post_id', 'post_type' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'    => array( 'type' => 'boolean' ),
					'id'         => array( 'type' => 'integer' ),
					'type'       => array( 'type' => 'string' ),
					'type_label' => array( 'type' => 'string' ),
					'title'      => array( 'type' => 'string' ),
					'status'     => array(
						'type'        => 'string',
						'enum'        => array( 'trashed', 'deleted' ),
						'description' => '"trashed" or "deleted".',
					),
					'message'    => array( 'type' => 'string' ),
				),
				'required'   => array( 'success', 'id', 'status' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$post = get_post( absint( $input['post_id'] ?? 0 ) );
				return $post ? wma_delete_permission_check( $post ) : false;
			},
			'execute_callback'    => 'wma_exec_delete_post',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/get-media (lecture) ---------- */

	wp_register_ability(
		$prefix . '/get-media',
		array(
			'label'               => 'Get Media',
			'description'         => 'Retrieve media library items with URL, mime type, dimensions, alt text, caption, file size and upload date. Filter by search text or mime type, paginated.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'search' => array(
						'type'        => 'string',
						'description' => 'Filter by title, description or filename.',
					),
					'mime'   => array(
						'type'        => 'string',
						'description' => 'Mime filter, e.g. "image/jpeg" or group "image", "audio", "video".',
					),
					'limit'  => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 50,
						'default'     => 10,
						'description' => 'Max items (1-50, default 10).',
					),
					'offset' => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
						'description' => 'Number of items to skip.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'items'  => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'          => array( 'type' => 'integer' ),
								'title'       => array( 'type' => 'string' ),
								'slug'        => array( 'type' => 'string' ),
								'mime_type'   => array( 'type' => 'string' ),
								'url'         => array( 'type' => 'string' ),
								'alt_text'    => array( 'type' => 'string' ),
								'caption'     => array( 'type' => 'string' ),
								'description' => array( 'type' => 'string' ),
								'width'       => array( 'type' => 'integer' ),
								'height'      => array( 'type' => 'integer' ),
								'filesize'    => array( 'type' => 'integer' ),
								'date'        => array( 'type' => 'string' ),
							),
							'required'   => array( 'id', 'url' ),
						),
					),
					'total'  => array( 'type' => 'integer' ),
					'limit'  => array( 'type' => 'integer' ),
					'offset' => array( 'type' => 'integer' ),
				),
				'required'   => array( 'items', 'total' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'upload_files' );
			},
			'execute_callback'    => 'wma_exec_get_media',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/upload-media (écriture) ---------- */

	wp_register_ability(
		$prefix . '/upload-media',
		array(
			'label'               => 'Upload Media',
			'description'         => 'Upload a media file into the media library. Provide either "data" (base64-encoded file content, with "filename") or "url" (remote file the site downloads itself — PREFER this for large files, MCP payloads have size limits). The file type must be allowed by the site. Optional title, alt_text, caption and description are set at upload time. Returns the created media item with its ID and URL. URL imports are http(s)-only, must target a public host (private/reserved IP ranges are refused) and can be disabled via the wma_allow_url_sideload filter.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'filename'    => array(
						'type'        => 'string',
						'description' => 'File name with extension, e.g. "logo.webp". REQUIRED with "data" (used to store the file and detect its mime type). Optional with "url" (derived from the URL if absent).',
					),
					'data'        => array(
						'type'        => 'string',
						'description' => 'Base64-encoded file content. Provide either "data" or "url".',
					),
					'url'         => array(
						'type'        => 'string',
						'description' => 'Remote URL of the file to import (server-side download — http(s) only, public host required). Provide either "url" or "data".',
					),
					'title'       => array(
						'type'        => 'string',
						'description' => 'Optional media title (defaults to the file name without extension).',
					),
					'alt_text'    => array(
						'type'        => 'string',
						'description' => 'Optional alt text (recommended for images — accessibility).',
					),
					'caption'     => array(
						'type'        => 'string',
						'description' => 'Optional caption.',
					),
					'description' => array(
						'type'        => 'string',
						'description' => 'Optional description.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'        => array( 'type' => 'integer' ),
					'title'     => array( 'type' => 'string' ),
					'mime_type' => array( 'type' => 'string' ),
					'url'       => array( 'type' => 'string' ),
					'alt_text'  => array( 'type' => 'string' ),
					'width'     => array( 'type' => 'integer' ),
					'height'    => array( 'type' => 'integer' ),
					'filesize'  => array( 'type' => 'integer' ),
					'edit_url'  => array( 'type' => 'string' ),
					'message'   => array( 'type' => 'string' ),
				),
				'required'   => array( 'id', 'url' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'upload_files' );
			},
			'execute_callback'    => 'wma_exec_upload_media',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/delete-media (écriture) ---------- */

	wp_register_ability(
		$prefix . '/delete-media',
		array(
			'label'               => 'Delete Media',
			'description'         => 'Delete a media item by ID. SAFEGUARD: only media ("attachment" posts) can be deleted — any other content ID is REFUSED (use site/delete-post for other content types: it requires an explicit post_type). Verify the media ID first via site/get-media. Default tries to move the item to trash (only effective when media trash is enabled on the site — otherwise the deletion is permanent); force=true permanently deletes (unrecoverable).',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'media_id' => array(
						'type'        => 'integer',
						'description' => 'ID of the media item to delete.',
					),
					'force'    => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'true = permanently delete. Default false = move to trash when media trash is enabled (otherwise the deletion is permanent anyway).',
					),
				),
				'required'   => array( 'media_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'   => array( 'type' => 'boolean' ),
					'id'        => array( 'type' => 'integer' ),
					'title'     => array( 'type' => 'string' ),
					'mime_type' => array( 'type' => 'string' ),
					'status'    => array(
						'type'        => 'string',
						'enum'        => array( 'trashed', 'deleted' ),
						'description' => '"trashed" or "deleted".',
					),
					'message'   => array( 'type' => 'string' ),
				),
				'required'   => array( 'success', 'id', 'status' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
						return false;
				}
				$post = get_post( absint( $input['media_id'] ?? 0 ) );
				return ( $post && 'attachment' === $post->post_type ) ? current_user_can( 'delete_post', $post->ID ) : false;
			},
			'execute_callback'    => 'wma_exec_delete_media',
			'meta'                => $meta_public( false ),
		)
	);


	/* ---------- Ability : site/list-taxonomies (lecture) ---------- */

	wp_register_ability(
		$prefix . '/list-taxonomies',
		array(
			'label'               => 'List Taxonomies',
			'description'         => 'List public taxonomies of the site (' . $tax_list . ') with the content types they apply to. When ACF is active, each taxonomy also carries an "acf_fields" inventory (name, label, type, required) of its term custom fields.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'taxonomies' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'name'         => array( 'type' => 'string' ),
								'label'        => array( 'type' => 'string' ),
								'description'  => array( 'type' => 'string' ),
								'public'       => array( 'type' => 'boolean' ),
								'hierarchical' => array( 'type' => 'boolean' ),
								'object_types' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'acf_fields'   => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'name'     => array( 'type' => 'string' ),
											'label'    => array( 'type' => 'string' ),
											'type'     => array( 'type' => 'string' ),
											'required' => array( 'type' => 'boolean' ),
										),
										'required'   => array( 'name', 'label', 'type' ),
									),
								),
							),
							'required'   => array( 'name' ),
						),
					),
				),
				'required'   => array( 'taxonomies' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'read' );
			},
			'execute_callback'    => 'wma_exec_list_taxonomies',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/list-terms (lecture) ---------- */

	wp_register_ability(
		$prefix . '/list-terms',
		array(
			'label'               => 'List Terms',
			'description'         => 'List terms of a taxonomy (' . $tax_list . '), e.g. all categories. Optional text search, pagination, and ACF field values via include_fields=true (requires ACF).',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'taxonomy' => array(
						'type'        => 'string',
						'enum'        => $taxonomies,
						'description' => 'Taxonomy slug.',
					),
					'search'   => array(
						'type'        => 'string',
						'description' => 'Search terms by name.',
					),
					'limit'    => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 100,
						'default'     => 50,
						'description' => 'Max terms (1-100, default 50).',
					),
					'offset'   => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
						'description' => 'Number of terms to skip.',
					),
					'include_fields' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'true = also return the ACF custom field values of each term (requires ACF).',
					),
				),
				'required'   => array( 'taxonomy' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'terms'  => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'term_id' => array( 'type' => 'integer' ),
								'name'    => array( 'type' => 'string' ),
								'slug'    => array( 'type' => 'string' ),
								'count'   => array( 'type' => 'integer' ),
								'parent'  => array( 'type' => 'integer' ),
								'fields'  => array(
									'type'        => 'object',
									'description' => 'ACF custom field values of the term (present when include_fields=true and ACF is active).',
								),
							),
							'required'   => array( 'term_id', 'name' ),
						),
					),
					'count'  => array( 'type' => 'integer' ),
					'total'  => array( 'type' => 'integer' ),
					'offset' => array( 'type' => 'integer' ),
				),
				'required'   => array( 'terms', 'count', 'total' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && current_user_can( 'read' );
			},
			'execute_callback'    => 'wma_exec_list_terms',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/set-post-terms (écriture) ---------- */

	wp_register_ability(
		$prefix . '/set-post-terms',
		array(
			'label'               => 'Set Post Terms',
			'description'         => 'Assign terms to a content item for a given taxonomy (e.g. set categories). Provide term_ids or term_names (missing names are created). By default terms are appended; set append=false to replace all existing terms. Non-public targets (draft, pending, private…) require the administrator role.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'    => array(
						'type'        => 'integer',
						'description' => 'ID of the post.',
					),
					'taxonomy'   => array(
						'type'        => 'string',
						'enum'        => $taxonomies,
						'description' => 'Taxonomy slug.',
					),
					'term_ids'   => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'description' => 'Term IDs to assign.',
					),
					'term_names' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'Term names to assign (created if missing).',
					),
					'append'     => array(
						'type'        => 'boolean',
						'default'     => true,
						'description' => 'true = append (default), false = replace existing terms.',
					),
				),
				'required'   => array( 'post_id', 'taxonomy' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'  => array( 'type' => 'boolean' ),
					'post_id'  => array( 'type' => 'integer' ),
					'taxonomy' => array( 'type' => 'string' ),
					'term_ids' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
					'message'  => array( 'type' => 'string' ),
				),
				'required'   => array( 'success', 'post_id', 'taxonomy' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$post_id  = absint( $input['post_id'] ?? 0 );
				$taxonomy = (string) ( $input['taxonomy'] ?? '' );
				if ( ! $post_id || ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
					return false;
				}
				$tax_obj = get_taxonomy( $taxonomy );
				if ( ! $tax_obj ) {
					return false;
				}
				$post = get_post( $post_id );

				return $post ? wma_set_terms_permission_check( $post, $tax_obj ) : false;
			},
			'execute_callback'    => 'wma_exec_set_post_terms',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/get-post-meta (lecture, admin) ---------- */

	wp_register_ability(
		$prefix . '/get-post-meta',
		array(
			'label'               => 'Get Post Meta',
			'description'         => 'Read the raw post meta (custom fields) of a content item, plugin settings included — e.g. Contact Form 7 confirmation texts ("_messages") and mail settings ("_mail"). ADMIN ONLY: the account must be allowed to access non-public content (administrator role by default, wma_nonpublic_roles filter). Optional "keys" array restricts the output to specific meta keys. Values are returned exactly as stored (arrays are decoded).',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => 'ID of the post.',
					),
					'keys'    => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'Optional list of meta keys to fetch (default: all keys).',
					),
				),
				'required'   => array( 'post_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'post_id' => array( 'type' => 'integer' ),
					'meta'    => array(
						'type'        => 'object',
						'description' => 'Meta values keyed by meta key, exactly as stored.',
					),
					'count'   => array( 'type' => 'integer' ),
				),
				'required'   => array( 'post_id', 'meta', 'count' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && wma_can_access_nonpublic();
			},
			'execute_callback'    => 'wma_exec_get_post_meta',
			'meta'                => $meta_public( true ),
		)
	);

	/* ---------- Ability : site/update-post-meta (écriture, admin) ---------- */

	wp_register_ability(
		$prefix . '/update-post-meta',
		array(
			'label'               => 'Update Post Meta',
			'description'         => 'Create or replace raw post meta (custom fields) on a content item, plugin settings included — e.g. Contact Form 7 confirmation texts ("_messages") or mail settings ("_mail"). ADMIN ONLY: the account must be allowed to access non-public content (administrator role by default, wma_nonpublic_roles filter). Provide "meta" as an object of meta_key => value: each key is written with update_post_meta (a previous value is replaced); a null value DELETES the key. Core bookkeeping keys are refused (edit locks, trash metadata — filter wma_protected_post_meta_keys). Read the current values first via ' . $prefix . '/get-post-meta and write back the complete object (e.g. the whole "_messages" map) to avoid losing sibling keys.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => 'ID of the post.',
					),
					'meta'    => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'minProperties'         => 1,
						'description'          => 'Object of meta_key => value. Each key is created or replaced; a null value deletes the key.',
					),
				),
				'required'   => array( 'post_id', 'meta' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success' => array( 'type' => 'boolean' ),
					'post_id' => array( 'type' => 'integer' ),
					'applied' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'refused' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
				'required'   => array( 'success', 'post_id', 'applied' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				return is_user_logged_in() && wma_can_access_nonpublic();
			},
			'execute_callback'    => 'wma_exec_update_post_meta',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/create-term (écriture) ---------- */

	wp_register_ability(
		$prefix . '/create-term',
		array(
			'label'               => 'Create Term',
			'description'         => 'Create a new term in a taxonomy (' . $tax_list . '). Provide the term name; optionally a slug, description and parent term ID' . $hier_note . '. The term name must not already exist in the taxonomy. Consider using ' . $prefix . '/list-terms first to check for existing terms. Optional "fields" object sets ACF term custom fields — only fields declared for the taxonomy are accepted; requires ACF.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'taxonomy'    => array(
						'type'        => 'string',
						'enum'        => $taxonomies,
						'description' => 'Taxonomy slug (' . $tax_list . ').',
					),
					'name'        => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => 'Term name (human-readable label).',
					),
					'slug'        => array(
						'type'        => 'string',
						'description' => 'Optional URL slug (sanitized from name if absent).',
					),
					'description' => array(
						'type'        => 'string',
						'description' => 'Optional term description.',
					),
					'parent'      => array(
						'type'        => 'integer',
						'description' => 'Optional parent term ID' . $hier_note . '.',
					),
					'fields'      => array(
						'type'        => 'object',
						'description' => 'Optional ACF term custom field values, keyed by field name. Only fields declared in ACF for this taxonomy are accepted — inventory via ' . $prefix . '/list-taxonomies. Requires ACF.',
					),
				),
				'required'   => array( 'taxonomy', 'name' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'        => array( 'type' => 'boolean' ),
					'term_id'        => array( 'type' => 'integer' ),
					'taxonomy'       => array( 'type' => 'string' ),
					'name'           => array( 'type' => 'string' ),
					'slug'           => array( 'type' => 'string' ),
					'fields_applied' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
					'required'   => array( 'success', 'term_id', 'taxonomy', 'name' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$taxonomy = (string) ( $input['taxonomy'] ?? '' );
				if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
					return false;
				}
				$tax_obj = get_taxonomy( $taxonomy );
				return $tax_obj && current_user_can( $tax_obj->cap->manage_terms );
			},
			'execute_callback'    => 'wma_exec_create_term',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/update-term (écriture) ---------- */

	wp_register_ability(
		$prefix . '/update-term',
		array(
			'label'               => 'Update Term',
			'description'         => 'Update an existing term: rename it, change its slug, description or parent' . $hier_note . '. Provide the taxonomy and term ID plus at least one field to change. Nothing is changed if no field is provided. Optional "fields" object updates ACF term custom fields — only fields declared for the taxonomy are accepted; requires ACF.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'taxonomy'    => array(
						'type'        => 'string',
						'enum'        => $taxonomies,
						'description' => 'Taxonomy slug the term belongs to.',
					),
					'term_id'     => array(
						'type'        => 'integer',
						'description' => 'ID of the term to update.',
					),
					'name'        => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => 'New term name.',
					),
					'slug'        => array(
						'type'        => 'string',
						'description' => 'New URL slug (sanitized).',
					),
					'description' => array(
						'type'        => 'string',
						'description' => 'New description (replaces the existing one).',
					),
					'parent'      => array(
						'type'        => 'integer',
						'description' => 'New parent term ID' . $hier_note . '. 0 = no parent.',
					),
					'fields'      => array(
						'type'        => 'object',
						'description' => 'Optional ACF term custom field values, keyed by field name. Only fields declared in ACF for this taxonomy are accepted — inventory via ' . $prefix . '/list-taxonomies. Requires ACF.',
					),
				),
				'required'   => array( 'taxonomy', 'term_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'        => array( 'type' => 'boolean' ),
					'term_id'        => array( 'type' => 'integer' ),
					'taxonomy'       => array( 'type' => 'string' ),
					'fields_applied' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
					'required'   => array( 'success', 'term_id', 'taxonomy' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$taxonomy = (string) ( $input['taxonomy'] ?? '' );
				if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
					return false;
				}
				$tax_obj = get_taxonomy( $taxonomy );
				return $tax_obj && current_user_can( $tax_obj->cap->edit_terms );
			},
			'execute_callback'    => 'wma_exec_update_term',
			'meta'                => $meta_public( false ),
		)
	);

	/* ---------- Ability : site/delete-term (écriture) ---------- */

	wp_register_ability(
		$prefix . '/delete-term',
		array(
			'label'               => 'Delete Term',
			'description'         => 'Delete a term by ID. SAFEGUARD: deletion is REFUSED while the term is still assigned to content (count > 0) — pass force=true to delete anyway (assignments are removed from contents, contents are NOT deleted). Verify the term and its usage first via ' . $prefix . '/list-terms.',
			'category'            => $prefix,
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'taxonomy' => array(
						'type'        => 'string',
						'enum'        => $taxonomies,
						'description' => 'Taxonomy slug the term belongs to. REQUIRED safety check.',
					),
					'term_id'  => array(
						'type'        => 'integer',
						'description' => 'ID of the term to delete.',
					),
					'force'    => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'true = delete even if the term is still assigned to content (default false = refuse).',
					),
				),
				'required'   => array( 'taxonomy', 'term_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'  => array( 'type' => 'boolean' ),
					'term_id'  => array( 'type' => 'integer' ),
					'taxonomy' => array( 'type' => 'string' ),
					'status'   => array(
						'type'        => 'string',
						'enum'        => array( 'deleted', 'refused' ),
						'description' => '"deleted" or "refused" (term still in use).',
					),
					'message'  => array( 'type' => 'string' ),
				),
				'required'   => array( 'success', 'term_id', 'taxonomy', 'status' ),
			),
			'permission_callback' => static function ( $input = array() ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$taxonomy = (string) ( $input['taxonomy'] ?? '' );
				if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
					return false;
				}
				$tax_obj = get_taxonomy( $taxonomy );
				return $tax_obj && current_user_can( $tax_obj->cap->delete_terms );
			},
			'execute_callback'    => 'wma_exec_delete_term',
			'meta'                => $meta_public( false ),
		)
	);
} );

/* -------------------------------------------------------------------------
 * 3. Callbacks d'exécution.
 * ---------------------------------------------------------------------- */

/**
 * site/list-post-types — documente les types de contenus du site.
 *
 * @param array $input (ignoré).
 * @return array
 */
function wma_exec_list_post_types( $input = array() ): array {
	$out = array();

	// Les types non publics (formulaires, CPT internes de plugins) ne
	// rejoignent le listing que pour les comptes autorisés à consulter les
	// contenus non publics (rôle admin par défaut, filtre
	// wma_nonpublic_roles).
	$listing_types = wma_post_types();

	if ( wma_can_access_nonpublic() ) {
		$listing_types = array_merge( $listing_types, wma_nonpublic_post_types() );
	}

	foreach ( $listing_types as $post_type_slug ) {
		$obj = get_post_type_object( $post_type_slug );
		if ( ! $obj ) {
			continue;
		}

		$counts   = wp_count_posts( $post_type_slug );
		$taxonomy = get_object_taxonomies( $post_type_slug, 'names' );

		$out[] = array(
			'name'         => $post_type_slug,
			'label'        => (string) $obj->labels->name,
			'singular'     => (string) $obj->labels->singular_name,
			'description'  => (string) $obj->description,
			'hierarchical' => (bool) $obj->hierarchical,
			'published'    => isset( $counts->publish ) ? (int) $counts->publish : 0,
			'taxonomies'   => array_values( array_intersect( wma_taxonomies(), $taxonomy ) ),
			'acf_fields'   => wma_acf_field_list( 'post_type', $post_type_slug ),
			'non_public'   => wma_is_nonpublic_post_type( $post_type_slug ),
		);
	}

	return array( 'post_types' => $out );
}

/**
 * site/get-recent-posts — liste les derniers contenus.
 *
 * @param array $input {numberposts?, post_type?, post_status?}.
 * @return array
 */
function wma_exec_get_recent_posts( $input = array() ) {
	$post_status = $input['post_status'] ?? 'publish';

	// Garde-fou : les statuts autres que « publish » exigent le rôle admin.
	if ( 'publish' !== $post_status && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_status_forbidden',
			'Listing non-public content requires the administrator role.'
		);
	}

	// Garde-fou : les types non publics exigent l'accès aux contenus non
	// publics (rôle admin par défaut, filtre wma_nonpublic_roles).
	$post_type = (string) ( $input['post_type'] ?? wma_default_post_type() );

	$type_gate = wma_post_type_gate( $post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	$posts = get_posts(
		array(
			'numberposts' => min( 50, max( 1, (int) ( $input['numberposts'] ?? 10 ) ) ),
			'post_type'   => $post_type,
			'post_status' => $post_status,
			'orderby'     => 'date',
			'order'       => 'DESC',
		)
	);

	return array(
		'posts' => array_map( 'wma_format_post', $posts ),
		'total' => count( $posts ),
	);
}

/**
 * site/search-posts — recherche plein texte, filtrable par type.
 *
 * S'étend aux contenus non publiés via « post_status » — réservé au rôle admin
 * (wma_can_access_nonpublic), refusé pour les autres rôles.
 *
 * @param array $input {query, post_type?, post_status?, limit?}.
 * @return array|WP_Error
 */
function wma_exec_search_posts( $input = array() ) {
	$post_status = $input['post_status'] ?? 'publish';

	// Garde-fou : les statuts autres que « publish » exigent le rôle admin.
	if ( 'publish' !== $post_status && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_status_forbidden',
			'Searching non-public content requires the administrator role.'
		);
	}

	// Garde-fou : les types non publics exigent l'accès aux contenus non
	// publics (rôle admin par défaut, filtre wma_nonpublic_roles).
	$post_type = (string) ( $input['post_type'] ?? 'any' );

	if ( 'any' !== $post_type ) {
		$type_gate = wma_post_type_gate( $post_type );
		if ( is_wp_error( $type_gate ) ) {
			return $type_gate;
		}
	}

	$posts = get_posts(
		array(
			's'           => (string) ( $input['query'] ?? '' ),
			'numberposts' => min( 50, max( 1, (int) ( $input['limit'] ?? 10 ) ) ),
			'post_type'   => $post_type,
			'post_status' => $post_status,
			'orderby'     => 'relevance',
		)
	);

	return array(
		'results' => array_map( 'wma_format_post', $posts ),
		'count'   => count( $posts ),
	);
}

/**
 * site/get-post — détail d'un contenu par ID ou slug.
 *
 * @param array $input {post_id?, slug?}.
 * @return array|WP_Error
 */
function wma_exec_get_post( $input = array() ) {
	$post = null;

	if ( ! empty( $input['post_id'] ) ) {
		$post = get_post( absint( $input['post_id'] ) );
	} elseif ( ! empty( $input['slug'] ) ) {
		// Recherche par slug en deux temps : le public d'abord (un brouillon
		// ne peut pas masquer un publié portant le même slug), puis — pour
		// les seuls comptes autorisés — statuts et types non publics.
		$slug   = sanitize_title( (string) $input['slug'] );
		$public = get_posts(
			array(
				'name'        => $slug,
				'post_type'   => 'any',
				'post_status' => 'publish',
				'numberposts' => 1,
			)
		);
		$post = $public[0] ?? null;

		if ( ! $post && wma_can_access_nonpublic() ) {
			$found = get_posts(
				array(
					'name'        => $slug,
					'post_type'   => wma_allowed_post_types(),
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'numberposts' => 1,
				)
			);
			$post = $found[0] ?? null;
		}
	}

	if ( ! $post ) {
		return new WP_Error(
			'wma_post_not_found',
			'Post not found: provide a valid "post_id" or "slug".'
		);
	}

	// Garde-fou : contenus non publics (statut non public, ou type non
	// public) — pour un compte non autorisé, ils sont INDISCERNABLES d'un
	// contenu inexistant : pas de divulgation d'existence, de statut ni de
	// type (l'erreur est le 404 générique déjà renvoyé plus haut).
	if ( ! wma_can_access_nonpublic() && ( wma_is_nonpublic_post( $post ) || wma_is_nonpublic_post_type( $post->post_type ) ) ) {
		return new WP_Error(
			'wma_post_not_found',
			'Post not found: provide a valid "post_id" or "slug".'
		);
	}

	// Garde-fou : type non exposé par le connecteur pour ce compte (types
	// internes sans interface — « revision », « nav_menu_item »… — ou
	// retiré via les filtres) : même refus générique, y compris pour les
	// comptes autorisés (ces types ne sont pas gérés par les abilities).
	if ( ! in_array( $post->post_type, wma_allowed_post_types(), true ) ) {
		return new WP_Error(
			'wma_post_not_found',
			'Post not found: provide a valid "post_id" or "slug".'
		);
	}

	$formatted            = wma_format_post( $post );
	$formatted['content'] = (string) $post->post_content;

	$acf = wma_get_acf_fields( $post->ID );
	if ( null !== $acf ) {
		$formatted['fields'] = $acf;
	}

	return array( 'post' => $formatted );
}



/**
 * Helpers communs aux 3 nouveaux outils de lecture. Résout un contenu par
 * post_id/slug puis applique strictement les mêmes garde-fous que site/get-post.
 *
 * @param array $input Entrée brute.
 * @return WP_Post|WP_Error
 */
function wma_resolve_post_from_input( array $input ) {
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'wma_auth_required', 'Authentication is required.' );
	}

	$post = null;

	if ( isset( $input['post_id'] ) ) {
		$post_id = absint( $input['post_id'] );
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
		}
	} elseif ( isset( $input['slug'] ) && '' !== (string) $input['slug'] ) {
		$posts = get_posts(
			array(
				'name'        => (string) $input['slug'],
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => 1,
			)
		);
		if ( ! empty( $posts ) ) {
			$post = $posts[0];
		}
	}

	if ( ! $post instanceof WP_Post ) {
		return new WP_Error( 'wma_post_not_found', 'Post not found.' );
	}

	// Garde-fou : contenus non publiés réservés au rôle autorisé.
	if ( $post->post_status !== 'publish' && ! wma_can_access_nonpublic() ) {
		return new WP_Error( 'wma_post_forbidden', 'Non-public content is only visible to administrators.' );
	}

	// Garde-fou : type de contenu.
	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	return $post;
}

/**
 * Compte l'ensemble des blocs descendants d'un arbre parse_blocks().
 *
 * @param array $blocks Arbre de blocs.
 * @return int
 */
function wma_count_descendant_post_blocks( array $blocks ): int {
	$count = 0;

	foreach ( $blocks as $block ) {
		++$count;

		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$count += wma_count_descendant_post_blocks( $block['innerBlocks'] );
		}
	}

	return $count;
}

/**
 * Parcourt un arbre parse_blocks() et retourne une liste plate de blocs.
 *
 * @param WP_Post $post          Contenu.
 * @param array   $input         Options.
 * @param array   $flat          Accumulateur par référence.
 * @param int     $total_count   Nombre total de blocs descendant (informations).
 */
function wma_flat_post_blocks( WP_Post $post, array $input, array &$flat, int $total_count ): void {
	$parsed = parse_blocks( $post->post_content );

	$max_depth    = min( 20, max( 1, (int) ( $input['max_depth'] ?? 8 ) ) );
	$max_blocks   = min( 500, max( 1, (int) ( $input['max_blocks'] ?? 200 ) ) );
	$preview_len  = min( 2000, max( 1, (int) ( $input['preview'] ?? 280 ) ) );
	$include_attrs = (bool) ( $input['include_attrs'] ?? false );

	$walker = null;

	$walker = static function ( array $blocks, string $parent, int $depth ) use ( &$walker, &$flat, $max_depth, $max_blocks, $preview_len, $include_attrs ): void {
		if ( count( $flat ) >= $max_blocks ) {
			return;
		}

		foreach ( $blocks as $index => $block ) {
			if ( count( $flat ) >= $max_blocks ) {
				break;
			}

			if ( $depth > $max_depth ) {
				continue;
			}

			$path = ( '' === $parent ) ? (string) $index : $parent . '/' . $index;

			$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : serialize_blocks( array( $block ) );
			$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) );

			$child_count   = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? count( $block['innerBlocks'] ) : 0;
			$descendants   = ( $child_count > 0 ) ? wma_count_descendant_post_blocks( $block['innerBlocks'] ) : 0;
			$serialized    = serialize_blocks( array( $block ) );

			$item = array(
				'path'           => $path,
				'name'           => (string) ( $block['blockName'] ?? '' ),
				'depth'          => $depth,
				'text'           => ( mb_strlen( $text ) > $preview_len ) ? ( mb_substr( $text, 0, $preview_len ) . '…' ) : $text,
				'html_preview'   => ( mb_strlen( $html ) > $preview_len ) ? ( mb_substr( $html, 0, $preview_len ) . '…' ) : $html,
				'length'         => strlen( $serialized ),
				'child_count'    => $child_count,
				'descendant_count' => $descendants,
				'leaf'           => 0 === $child_count,
			);

			if ( $include_attrs ) {
				$attrs = ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) ? $block['attrs'] : array();
				$item['attrs'] = $attrs;
			}

			$flat[] = $item;

			if ( $child_count > 0 ) {
				$walker( $block['innerBlocks'], $path, $depth + 1 );
			}
		}
	};

	$walker( $parsed, '', 1 );
}

/**
 * site/get-post-blocks — lecture structurée des blocs.
 *
 * @param array $input
 * @return array|WP_Error
 */
function wma_exec_get_post_blocks( array $input = array() ): array|WP_Error {
	$post = wma_resolve_post_from_input( $input );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	$descendant_count = wma_count_descendant_post_blocks( parse_blocks( $post->post_content ) );

	$flat = array();
	wma_flat_post_blocks( $post, $input, $flat, $descendant_count );

	return array(
		'post_id'         => (int) $post->ID,
		'type'            => (string) $post->post_type,
		'title'           => (string) $post->post_title,
		'content_hash'    => md5( (string) $post->post_content ),
		'total_length'    => (int) strlen( (string) $post->post_content ),
		'block_count'     => count( parse_blocks( $post->post_content ) ),
		'descendant_count' => $descendant_count,
		'returned_blocks' => count( $flat ),
		'truncated'       => count( $flat ) < $descendant_count,
		'blocks'          => $flat,
	);
}

/**
 * Recherche une chaîne dans un texte.
 *
 * @param string $haystack Texte à fouiller.
 * @param string $query    motif.
 * @param bool   $regex    Regex renforcée.
 * @param bool   $ci       Insensible à la casse.
 * @param int    $context  Contexte en caractères.
 * @param int    $limit    Limite locale.
 * @return array
 */
function wma_find_text_matches( string $haystack, string $query, bool $regex, bool $ci, int $context, int $limit ): array {
	$results = array();
	$offset  = 0;

	if ( '' === $haystack || '' === $query || $limit <= 0 ) {
		return $results;
	}

	if ( $regex ) {
		$flags   = $ci ? 'iu' : 'u';
		$pattern = '/' . str_replace( '/', '\\/', $query ) . '/' . $flags;

		$preg_errno = 0;
		$preg_ret   = preg_match_all( $pattern, $haystack, $match_array, PREG_OFFSET_CAPTURE );
		if ( false === $preg_ret ) {
			return array( '__error__' => new WP_Error( 'wma_regex_invalid', 'Invalid regular expression.' ) );
		}

		$entries = $match_array[0] ?? array();
		foreach ( $entries as $entry ) {
			if ( count( $results ) >= $limit ) {
				break;
			}

			$byte_offset = (int) ( $entry[1] ?? 0 );
			$matched     = isset( $entry[0] ) ? (string) $entry[0] : '';
			$char_offset = (int) mb_strlen( substr( $haystack, 0, $byte_offset ), 'UTF-8' );

			$start    = max( 0, $char_offset - $context );
			$end      = min( mb_strlen( $haystack, 'UTF-8' ), $char_offset + mb_strlen( $matched, 'UTF-8' ) + $context );
			$snippet  = mb_substr( $haystack, $start, $end - $start, 'UTF-8' );

			$results[] = array(
				'offset'   => $char_offset,
				'matched'  => $matched,
				'snippet'  => $snippet,
			);
		}

		return $results;
	}

	$needle = $ci ? mb_strtolower( $query, 'UTF-8' ) : $query;
	$text   = $ci ? mb_strtolower( $haystack, 'UTF-8' ) : $haystack;

	while ( ( $position = mb_strpos( $text, $needle, $offset, 'UTF-8' ) ) !== false && count( $results ) < $limit ) {
		$matched_len  = mb_strlen( $query, 'UTF-8' );
		$start        = max( 0, $position - $context );
		$end          = min( mb_strlen( $haystack, 'UTF-8' ), $position + $matched_len + $context );
		$snippet      = mb_substr( $haystack, $start, $end - $start, 'UTF-8' );

		$results[] = array(
			'offset'  => (int) $position,
			'matched' => mb_substr( $haystack, $position, $matched_len, 'UTF-8' ),
			'snippet' => $snippet,
		);

		$offset = $position + max( 1, $matched_len );
	}

	return $results;
}

/**
 * site/search-post-content — recherche ciblée dans un contenu.
 *
 * @param array $input
 * @return array|WP_Error
 */
function wma_exec_search_post_content( array $input = array() ): array|WP_Error {
	$post = wma_resolve_post_from_input( $input );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	$query     = (string) ( $input['query'] ?? '' );
	if ( '' === $query ) {
		return new WP_Error( 'wma_query_empty', 'Search query is required.' );
	}

	$mode        = (string) ( $input['mode'] ?? 'blocks' );
	$regex       = (bool) ( $input['regex'] ?? false );
	$ci          = (bool) ( $input['case_insensitive'] ?? true );
	$include_attrs = (bool) ( $input['include_attrs'] ?? false );
	$max_results = min( 200, max( 1, (int) ( $input['max_results'] ?? 20 ) ) );
	$context     = min( 1000, max( 0, (int) ( $input['context'] ?? 160 ) ) );

	if ( 'raw' === $mode ) {
		$matches = wma_find_text_matches( (string) $post->post_content, $query, $regex, $ci, $context, $max_results );
		if ( isset( $matches['__error__'] ) && is_wp_error( $matches['__error__'] ) ) {
			return $matches['__error__'];
		}

		$total        = count( $matches );
		$truncated    = $total >= $max_results;
		$returned     = array();
		$count        = 0;

		foreach ( $matches as $match ) {
			if ( $count >= $max_results ) {
				break;
			}
			$entry = array(
				'offset'   => (int) $match['offset'],
				'matched'  => $match['matched'],
				'snippet'  => $match['snippet'],
				'field'    => 'content',
			);
			$returned[] = $entry;
			++$count;
		}

		return array(
			'post_id'      => (int) $post->ID,
			'type'         => (string) $post->post_type,
			'title'        => (string) $post->post_title,
			'content_hash' => md5( (string) $post->post_content ),
			'total_length' => (int) strlen( (string) $post->post_content ),
			'mode'         => 'raw',
			'match_count'  => count( $returned ),
			'truncated'    => $truncated,
			'matches'      => $returned,
		);
	}

	$flat = array();
	wma_flat_post_blocks(
		$post,
		array(
			'max_depth'     => (int) ( $input['max_depth'] ?? 20 ),
			'max_blocks'    => 500,
			'preview'       => $context > 0 ? min( 2000, $context + 600 ) : 280,
			'include_attrs' => (bool) ( $input['include_attrs'] ?? true ),
		),
		$flat,
		wma_count_descendant_post_blocks( parse_blocks( $post->post_content ) )
	);

	$matches     = array();
	$total_found = 0;

	foreach ( $flat as $block ) {
		if ( count( $matches ) >= $max_results ) {
			break;
		}

		if ( isset( $block['path'] ) === false ) {
			continue;
		}

		$targets = array();

		$text = (string) ( $block['text'] ?? '' );
		if ( '' !== $text ) {
			$targets[] = array( 'field' => 'text', 'value' => $text );
		}

		if ( $include_attrs && isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			$encoded = wp_json_encode( $block['attrs'], JSON_UNESCAPED_UNICODE );
			if ( false !== $encoded ) {
				$targets[] = array( 'field' => 'attrs', 'value' => $encoded );
			}
		}

		foreach ( $targets as $target ) {
			if ( count( $matches ) >= $max_results ) {
				break;
			}

			$local = wma_find_text_matches( (string) $target['value'], $query, $regex, $ci, $context, $max_results - count( $matches ) );
			if ( isset( $local['__error__'] ) ) {
				return $local['__error__'];
			}

			foreach ( $local as $match ) {
				if ( count( $matches ) >= $max_results ) {
					break;
				}

				$matches[] = array(
					'path'               => (string) $block['path'],
					'name'               => (string) $block['name'],
					'offset'             => (int) $match['offset'],
					'offset_within_block' => (int) $match['offset'],
					'matched'            => (string) $match['matched'],
					'field'              => (string) $target['field'],
					'snippet'            => (string) $match['snippet'],
				);
			}
		}
	}

	$total_found = count( $matches );

	return array(
		'post_id'      => (int) $post->ID,
		'type'         => (string) $post->post_type,
		'title'        => (string) $post->post_title,
		'content_hash' => md5( (string) $post->post_content ),
		'total_length' => (int) strlen( (string) $post->post_content ),
		'mode'         => 'blocks',
		'match_count'  => $total_found,
		'truncated'    => $total_found >= $max_results,
		'matches'      => $matches,
	);
}

/**
 * Helpers pour l'édition partielle par bloc (v5.9.1+).
 */

/**
 * Valide et convertit un chemin de bloc « 3/1/0 » en indices numériques.
 *
 * @param string $path
 * @return int[]|WP_Error
 */
function wma_path_indices( string $path ): array|WP_Error {
	$path = trim( $path, "/ \t" );

	if ( '' === $path ) {
		return new WP_Error( 'wma_invalid_path', 'The "path" parameter is required, e.g. "3" or "3/1/0".' );
	}

	$parts   = explode( '/', $path );
	$indices = array();

	foreach ( $parts as $part ) {
		$part = trim( $part );

		if ( '' === $part || ! ctype_digit( $part ) ) {
			return new WP_Error( 'wma_invalid_path', 'Block path segments must be non-negative integers, e.g. "3" or "3/1/0".' );
		}

		if ( strlen( $part ) > 10 ) {
			return new WP_Error( 'wma_invalid_path', 'Block path segment is out of range.' );
		}

		$indices[] = (int) $part;
	}

	if ( empty( $indices ) || count( $indices ) > 20 ) {
		return new WP_Error( 'wma_invalid_path', 'Block path must contain between 1 and 20 segments.' );
	}

	return $indices;
}

/**
 * Récupère le bloc à un chemin donné dans un arbre parse_blocks().
 *
 * @param array $blocks Arbre.
 * @param int[] $indices Indices.
 * @return array|null
 */
function wma_get_block_by_path( array $blocks, array $indices ): ?array {
	$cursor = $blocks;
	$target = null;
	$last   = count( $indices ) - 1;

	foreach ( $indices as $i => $idx ) {
		if ( ! is_array( $cursor ) || ! array_key_exists( $idx, $cursor ) || ! is_array( $cursor[ $idx ] ) ) {
			return null;
		}

		$target = $cursor[ $idx ];

		if ( $i < $last ) {
			if ( ! isset( $target['innerBlocks'] ) || ! is_array( $target['innerBlocks'] ) ) {
				return null;
			}

			$cursor = $target['innerBlocks'];
		}
	}

	return $target;
}

/**
 * Applique une mutation récursive sur le bloc situé au chemin donné.
 *
 * @param array    $blocks  Arbre par référence.
 * @param int[]    $indices Indices.
 * @param callable $mutate Mutation (reçoit le bloc par référence).
 * @param array    $errors Collecteur d'erreurs.
 * @return bool
 */
function wma_apply_block_mutation( array &$blocks, array $indices, callable $mutate, array &$errors ): bool {
	if ( empty( $indices ) || ! is_array( $blocks ) ) {
		return false;
	}

	$index = array_shift( $indices );

	if ( ! array_key_exists( $index, $blocks ) || ! is_array( $blocks[ $index ] ) ) {
		$errors[] = 'Block not found at the requested path.';
		return false;
	}

	if ( empty( $indices ) ) {
		$mutate( $blocks[ $index ] );
		return true;
	}

	if ( ! isset( $blocks[ $index ]['innerBlocks'] ) || ! is_array( $blocks[ $index ]['innerBlocks'] ) ) {
		$errors[] = 'Cannot descend further: block is not a container.';
		return false;
	}

	$inner = &$blocks[ $index ]['innerBlocks'];

	return wma_apply_block_mutation( $inner, $indices, $mutate, $errors );
}

/**
 * site/update-post-block (écriture, per-block, transactionnelle).
 *
 * Modifie un seul bloc Gutenberg identifié par son chemin (ex. « 3/1/0 »),
 * en appliquant une fusion d'attributs et/ou en remplaçant son HTML interne
 * ou un extrait exact matchant.
 *
 * @param array $input
 * @return array|WP_Error
 */
function wma_exec_update_post_block( array $input = array() ): array|WP_Error {
	$post = wma_resolve_post_from_input( $input );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	if ( wma_is_nonpublic_post( $post ) && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_post_forbidden',
			'Updating non-public content (status: ' . $post->post_status . ') requires the administrator role.'
		);
	}

	if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
		return new WP_Error(
			'wma_post_forbidden',
			'You do not have the capability to edit this post.'
		);
	}

	if ( ! post_type_supports( (string) $post->post_type, 'editor' ) ) {
		return new WP_Error(
			'wma_editor_unsupported',
			'This post type does not support the block editor; its content is not block-serialized.'
		);
	}

	$expected_hash = trim( (string) ( $input['expected_content_hash'] ?? '' ) );
	if ( '' === $expected_hash ) {
		return new WP_Error(
			'wma_expected_hash_required',
			'expected_content_hash is required and must match the value returned by read abilities to prevent overwriting concurrent edits.'
		);
	}

	$current_hash = md5( (string) $post->post_content );
	if ( $current_hash !== $expected_hash ) {
		return new WP_Error(
			'wma_stale_content',
			sprintf(
				'Content has changed since it was read: expected hash %1$s, current hash %2$s. Re-read the blocks before editing.',
				$expected_hash,
				$current_hash
			)
		);
	}

	$path = (string) ( $input['path'] ?? '' );
	$indices = wma_path_indices( $path );
	if ( is_wp_error( $indices ) ) {
		return $indices;
	}

	$confirms = filter_var( $input['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	if ( null === $confirms ) {
		$confirms = false;
	}

	$has_attrs   = array_key_exists( 'attrs', $input ) && is_array( $input['attrs'] );
	$has_content = array_key_exists( 'content', $input );
	$has_replace = isset( $input['replace_text'] ) && is_array( $input['replace_text'] );

	if ( ! $has_attrs && ! $has_content && ! $has_replace ) {
		return new WP_Error(
			'wma_nothing_to_update',
			'Provide at least one of "attrs", "content" (replacement of the block inner HTML) or "replace_text" (exact match inside the block).'
		);
	}

	$parsed = parse_blocks( (string) $post->post_content );
	$target = wma_get_block_by_path( $parsed, $indices );

	if ( ! is_array( $target ) ) {
		return new WP_Error(
			'wma_block_not_found',
			sprintf( 'Block not found at path "%s".', $path )
		);
	}

	if ( $has_content && ! empty( $target['innerBlocks'] ) && is_array( $target['innerBlocks'] ) ) {
		return new WP_Error(
			'wma_nested_target',
			'“content” replacement is only allowed on leaf blocks (blocks with child blocks must be edited on one of their descendants).'
		);
	}

	if ( $has_content && is_scalar( $input['content'] ) && strlen( (string) $input['content'] ) > 50000 ) {
		return new WP_Error(
			'wma_content_too_long',
			'The “content” parameter must be 50000 characters or fewer.'
		);
	}

	$find = '';
	$replace = '';
	if ( $has_replace ) {
		$find    = (string) ( $input['replace_text']['find'] ?? '' );
		$replace = (string) ( $input['replace_text']['replace'] ?? '' );

		if ( '' === $find ) {
			return new WP_Error( 'wma_invalid_replace', 'replace_text.find must be a non-empty string.' );
		}

		$occurrences = 0;
		foreach ( (array) ( $target['innerContent'] ?? array() ) as $chunk ) {
			if ( is_string( $chunk ) ) {
				$occurrences += substr_count( $chunk, $find );
			}
		}

		if ( 1 !== $occurrences ) {
			return new WP_Error(
				'wma_replace_count',
				sprintf( 'replace_text.find must match exactly one occurrence in the block; found %d.', $occurrences )
			);
		}
	}

	$old_html  = (string) ( $target['innerHTML'] ?? '' );
	$old_text  = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $old_html ) ) );
	$old_block = $target;
	$old_serialized = serialize_blocks( array( $target ) );

	$errors  = array();
	$changed = false;

	$mutate = static function ( &$node ) use ( $input, $has_attrs, $has_content, $has_replace, $find, $replace, &$errors, &$changed ): void {
		if ( $has_attrs ) {
			if ( ! isset( $node['attrs'] ) || ! is_array( $node['attrs'] ) ) {
				$node['attrs'] = array();
			}

			foreach ( (array) $input['attrs'] as $key => $value ) {
				if ( ! is_string( $key ) || '' === $key ) {
					continue;
				}

				$node['attrs'][ $key ] = $value;
			}

			$changed = true;
		}

		if ( $has_content ) {
			$new_html = wma_kses_content( (string) $input['content'] );

			$node['innerHTML']    = $new_html;
			$node['innerContent'] = array( $new_html );
			$changed              = true;
		}

		if ( $has_replace ) {
			$chunks = array_values( (array) ( $node['innerContent'] ?? array() ) );
			$new_chunks = array();
			$replaced   = false;

			foreach ( $chunks as $chunk ) {
				if ( is_string( $chunk ) && ! $replaced ) {
					$pos = strpos( $chunk, $find );

					if ( false !== $pos ) {
						$chunk    = substr_replace( $chunk, $replace, $pos, strlen( $find ) );
						$replaced = true;
					}
				}

				$new_chunks[] = $chunk;
			}

			if ( ! $replaced ) {
				$errors[] = 'Could not apply the requested text replacement.';
				return;
			}

			$node['innerContent'] = $new_chunks;
			$node['innerHTML']    = implode( '', $new_chunks );
			$changed              = true;
		}
	};

	$mutation_ok = wma_apply_block_mutation( $parsed, $indices, $mutate, $errors );

	if ( ! $mutation_ok || ! empty( $errors ) || ! $changed ) {
		$message = empty( $errors ) ? 'No block change could be applied.' : implode( ' ', $errors );

		return new WP_Error( 'wma_block_update_failed', $message );
	}

	$new_content = serialize_blocks( $parsed );

	if ( $new_content === (string) $post->post_content ) {
		return new WP_Error( 'wma_block_update_no_change', 'The calculated change is identical to the current content.' );
	}

	$new_target = wma_get_block_by_path( $parsed, $indices );
	$new_html   = is_array( $new_target ) ? (string) ( $new_target['innerHTML'] ?? '' ) : '';
	$new_text   = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $new_html ) ) );

	$preview_limit = 1000;

	$plan = array(
		'post_id'             => (int) $post->ID,
		'type'                => (string) $post->post_type,
		'title'               => (string) $post->post_title,
		'path'                => $path,
		'block_name'          => (string) ( $target['blockName'] ?? '' ),
		'content_hash_before' => $current_hash,
		'content_hash_after'  => md5( $new_content ),
		'old_text'            => mb_strlen( $old_text ) > $preview_limit ? ( mb_substr( $old_text, 0, $preview_limit ) . '…' ) : $old_text,
		'new_text'            => mb_strlen( $new_text ) > $preview_limit ? ( mb_substr( $new_text, 0, $preview_limit ) . '…' ) : $new_text,
		'old_length'          => strlen( (string) $post->post_content ),
		'new_length'          => strlen( $new_content ),
	);

	if ( ! $confirms ) {
		$plan['applied'] = false;
		$plan['mode']    = 'dry_run';
		$plan['message'] = 'Dry run: no data was written. Re-run with confirm=true after checking the proposed change.';

		return $plan;
	}

	$postarr = array(
		'ID'           => (int) $post->ID,
		'post_content' => $new_content,
	);

	$result = wp_update_post( wp_slash( $postarr ), true );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$updated = get_post( (int) $result );

	return array_merge(
		$plan,
		array(
			'applied'            => true,
			'mode'               => 'applied',
			'success'            => true,
			'id'                 => (int) $result,
			'status'             => $updated ? (string) $updated->post_status : '',
			'link'               => $updated ? (string) get_permalink( $updated ) : '',
			'edit_url'           => (string) get_edit_post_link( (int) $result, 'raw' ),
			'new_content_hash'   => $updated ? (string) md5( (string) $updated->post_content ) : (string) $plan['content_hash_after'],
			'new_length'         => $updated ? (int) strlen( (string) $updated->post_content ) : (int) $plan['new_length'],
			'message'            => 'Block updated successfully.',
		)
	);
}

/**
 * Locate anchor in content and return its starting character offset.
 *
 * @param string $haystack
 * @param string $anchor
 * @param bool   $regex
 * @param bool   $ci
 * @return int|false
 */
function wma_find_anchor_offset( string $haystack, string $anchor, bool $regex, bool $ci ) {
	if ( '' === $anchor ) {
		return false;
	}

	if ( $regex ) {
		$pattern = '/' . str_replace( '/', '\\/', $anchor ) . '/' . ( $ci ? 'iu' : 'u' );
		if ( false === @preg_match( $pattern, $haystack, $m, PREG_OFFSET_CAPTURE ) ) {
			return false;
		}

		if ( ! isset( $m[0][1] ) ) {
			return false;
		}

		return (int) mb_strlen( substr( $haystack, 0, (int) $m[0][1] ), 'UTF-8' );
	}

	$needle = $ci ? mb_strtolower( $anchor, 'UTF-8' ) : $anchor;
	$text   = $ci ? mb_strtolower( $haystack, 'UTF-8' ) : $haystack;
	$pos    = mb_strpos( $text, $needle, 0, 'UTF-8' );

	return false === $pos ? false : (int) $pos;
}

/**
 * site/restore-post-revision — restaure explicitement une révision dans un contenu.
 *
 * Contrairement à une restauration implicite, cette opération exige :
 *  - l'id de la révision source ;
 *  - expected_content_hash du contenu courant (anti-écrasement concurrent) ;
 *  - confirm=true pour appliquer (DRY RUN par défaut).
 *
 * Seuls les champs versionnés (titre, contenu, extrait) sont restaurés ; le
 * statut, le slug, les métadonnées, les taxonomies, les liens Polylang et
 * les champs ACF ne sont pas touchés.
 *
 * @param array $input {revision_id, parent_id?, post_type?, expected_content_hash?, confirm?}
 * @return array|WP_Error
 */
function wma_exec_restore_post_revision( array $input = array() ): array|WP_Error {
	$rev_id = absint( $input['revision_id'] ?? 0 );
	$rev    = get_post( $rev_id );

	if ( ! $rev || ! wp_is_post_revision( $rev ) ) {
		return new WP_Error( 'wma_revision_not_found', "Revision {$rev_id} not found." );
	}

	$parent_id = (int) $rev->post_parent;

	if ( $parent_id < 1 ) {
		return new WP_Error( 'wma_revision_not_found', "Revision {$rev_id} has no parent content." );
	}

	if ( ! empty( $input['parent_id'] ) && (int) $input['parent_id'] !== $parent_id ) {
		return new WP_Error(
			'wma_revision_parent_mismatch',
			sprintf( 'Revision %1$d does not belong to content %2$d (it belongs to %3$d).', $rev_id, (int) $input['parent_id'], $parent_id )
		);
	}

	$parent = get_post( $parent_id );

	if ( ! $parent ) {
		return new WP_Error( 'wma_revision_parent_mismatch', 'Parent content ' . $parent_id . ' not found.' );
	}

	$type_gate = wma_post_type_gate( $parent->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	$expected_type = (string) ( $input['post_type'] ?? '' );
	if ( '' !== $expected_type && $expected_type !== $parent->post_type ) {
		return new WP_Error(
			'wma_type_mismatch',
			sprintf(
				'parent post %1$d ("%2$s") is of type "%3$s" (%4$s), not "%5$s".',
				$parent_id,
				get_the_title( $parent ),
				$parent->post_type,
				wma_type_label( $parent->post_type ),
				$expected_type
			)
		);
	}

	if ( wma_is_nonpublic_post( $parent ) && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_post_forbidden',
			'Restoring a non-public content (status: ' . $parent->post_status . ') requires the administrator role.'
		);
	}

	if ( ! current_user_can( 'edit_post', $parent_id ) ) {
		return new WP_Error( 'wma_post_forbidden', 'Restore requires edit permission on the parent content.' );
	}

	$expected_hash = trim( (string) ( $input['expected_content_hash'] ?? '' ) );
	if ( '' === $expected_hash ) {
		return new WP_Error(
			'wma_expected_hash_required',
			'expected_content_hash is required and must match the value returned by read abilities to prevent overwriting concurrent edits.'
		);
	}

	$current_hash = md5( (string) $parent->post_content );
	if ( $expected_hash !== $current_hash ) {
		return new WP_Error(
			'wma_stale_content',
			sprintf(
				'Content has changed since it was read: expected hash %1$s, current hash %2$s. Re-read before restoring.',
				$expected_hash,
				$current_hash
			)
		);
	}

	$editor = post_type_supports( (string) $parent->post_type, 'editor' );

	$new_content = (string) $rev->post_content;
	$new_content = wma_kses_content( $new_content );

	$confirms = filter_var( $input['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	if ( null === $confirms ) {
		$confirms = false;
	}

	$would_change = (
		$new_content !== (string) $parent->post_content
		|| (string) $rev->post_title !== (string) $parent->post_title
		|| ( $editor && (string) $rev->post_excerpt !== (string) $parent->post_excerpt )
	);

	$count_before = (int) count( is_array( $parent->post_content ) ? array() : parse_blocks( (string) $parent->post_content ) );
	$count_after  = (int) count( parse_blocks( $new_content ) );

	$plan = array(
		'post_id'               => (int) $parent->ID,
		'type'                  => (string) $parent->post_type,
		'title'                 => (string) $parent->post_title,
		'revision_id'           => (int) $rev->ID,
		'revision_date'         => $rev->post_modified ? (string) mysql2date( 'c', $rev->post_modified ) : '',
		'revision_author'       => (string) get_the_author_meta( 'display_name', (int) $rev->post_author ),
		'content_hash_before'   => (string) $current_hash,
		'content_hash_after'    => (string) md5( $new_content ),
		'old_length'            => (int) strlen( (string) $parent->post_content ),
		'new_length'            => (int) strlen( (string) $new_content ),
		'root_block_count_before' => (int) $count_before,
		'root_block_count_after'   => (int) $count_after,
		'will_change'           => (bool) $would_change,
	);

	if ( ! $confirms ) {
		$plan['applied'] = false;
		$plan['mode']    = 'dry_run';
		$plan['message'] = 'Dry run: no data was written. Re-run with confirm=true after checking the proposed restore.';
		return $plan;
	}

	if ( ! $would_change ) {
		$plan['applied'] = false;
		$plan['mode']    = 'no_change';
		$plan['message'] = 'Nothing to restore: current content already matches the requested revision.';
		return $plan;
	}

	$postarr = array(
		'ID'         => (int) $parent->ID,
		'post_title' => (string) $rev->post_title,
	);

	if ( $editor ) {
		$postarr['post_content'] = $new_content;
		$rev_excerpt = (string) $rev->post_excerpt;
		if ( '' !== $rev_excerpt ) {
			$postarr['post_excerpt'] = $rev_excerpt;
		}
	} else {
		$postarr['post_excerpt'] = sanitize_text_field( $new_content );
	}

	$result = wp_update_post( wp_slash( $postarr ), true );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$updated = get_post( (int) $result );

	return array_merge(
		$plan,
		array(
			'applied'          => true,
			'mode'             => 'applied',
			'success'          => true,
			'id'               => (int) $result,
			'status'           => $updated ? (string) $updated->post_status : '',
			'link'             => $updated ? (string) get_permalink( $updated ) : '',
			'edit_url'         => (string) get_edit_post_link( (int) $result, 'raw' ),
			'new_content_hash' => $updated ? (string) md5( (string) $updated->post_content ) : (string) $plan['content_hash_after'],
			'new_length'       => $updated ? (int) strlen( (string) $updated->post_content ) : (int) $plan['new_length'],
			'message'          => 'Revision restored successfully.',
		)
	);
}

/**
 * site/insert-post-block — insère des blocs Gutenberg sans réécrire le reste.
 *
 * Paramètres :
 *  - content : chaîne sérialisée de bloc(s) Gutenberg à insérer.
 *  - position : "start" (début de racine), "end" (fin de racine),
 *    "before" ou "after" (combiné avec path).
 *  - path : chemin bloc (ex : "3/1/0") requis pour before/after.
 *  - expected_content_hash : hash actuel du contenu (obligatoire)
 *  - confirm : true pour appliquer, sinon DRY RUN.
 */
function wma_exec_insert_post_block( array $input = array() ): array|WP_Error {
	$post = wma_resolve_post_from_input( $input );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	if ( wma_is_nonpublic_post( $post ) && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_post_forbidden',
			'Updating non-public content (status: ' . $post->post_status . ') requires the administrator role.'
		);
	}

	if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
		return new WP_Error(
			'wma_post_forbidden',
			'You do not have the capability to edit this post.'
		);
	}

	if ( ! post_type_supports( (string) $post->post_type, 'editor' ) ) {
		return new WP_Error(
			'wma_editor_unsupported',
			'This post type does not support the block editor; its content is not block-serialized.'
		);
	}

	$expected_hash = trim( (string) ( $input['expected_content_hash'] ?? '' ) );
	if ( '' === $expected_hash ) {
		return new WP_Error(
			'wma_expected_hash_required',
			'expected_content_hash is required and must match the value returned by read abilities to prevent overwriting concurrent edits.'
		);
	}

	$current_hash = md5( (string) $post->post_content );
	if ( $current_hash !== $expected_hash ) {
		return new WP_Error(
			'wma_stale_content',
			sprintf(
				'Content has changed since it was read: expected hash %1$s, current hash %2$s. Re-read the blocks before editing.',
				$expected_hash,
				$current_hash
			)
		);
	}

	$position = (string) ( $input['position'] ?? 'end' );
	$position = strtolower( trim( $position ) );
	$allowed  = array( 'start', 'end', 'before', 'after' );
	if ( ! in_array( $position, $allowed, true ) ) {
		return new WP_Error(
			'wma_invalid_position',
			'"position" must be one of "start", "end", "before" or "after".'
		);
	}

	$raw_content = trim( (string) ( $input['content'] ?? '' ) );
	if ( '' === $raw_content ) {
		return new WP_Error(
			'wma_invalid_block_content',
			'The \"content\" parameter must be a non-empty serialized Gutenberg block (or multiple blocks).'
		);
	}

	$candidate_blocks = parse_blocks( $raw_content );
	if ( ! is_array( $candidate_blocks ) || 0 === count( $candidate_blocks ) ) {
		return new WP_Error(
			'wma_invalid_block_content',
			'Could not parse the supplied content as Gutenberg blocks. Check the serialized markup.'
		);
	}

	// Filtrer les blocs totalement vides (null parser) sans perdre les blocs HTML valides.
	$usable = 0;
	foreach ( $candidate_blocks as $block ) {
		if ( is_array( $block ) ) {
			$usable++;
		}
	}
	if ( 0 === $usable ) {
		return new WP_Error(
			'wma_invalid_block_content',
			'The supplied content does not contain any valid Gutenberg block.'
		);
	}

	$new_markup = wma_kses_content( serialize_blocks( $candidate_blocks ) );

	if ( strlen( $new_markup ) > 500000 ) {
		return new WP_Error(
			'wma_content_too_long',
			'The \"content\" parameter must be 500 000 characters or fewer after sanitizing.'
		);
	}

	if ( 'before' === $position || 'after' === $position ) {
		$path = (string) ( $input['path'] ?? '' );
		if ( '' === trim( $path ) ) {
			return new WP_Error(
				'wma_missing_path',
				'"path" is required when position is "before" or "after".'
			);
		}
	}

	$existing = parse_blocks( (string) $post->post_content );
	if ( ! is_array( $existing ) ) {
		$existing = array();
	}

	$blocks_to_insert = parse_blocks( $new_markup );

	if ( 'start' === $position || 'end' === $position ) {
		if ( 'start' === $position ) {
			$existing = array_merge( $blocks_to_insert, $existing );
		} else {
			$existing = array_merge( $existing, $blocks_to_insert );
		}
	} elseif ( 'before' === $position || 'after' === $position ) {
		$path_indices = wma_path_indices( (string) $input['path'] );
		if ( is_wp_error( $path_indices ) ) {
			return $path_indices;
		}

		if ( empty( $path_indices ) ) {
			return new WP_Error(
				'wma_block_not_found',
				sprintf( 'Block not found at path "%s".', (string) $input['path'] )
			);
		}

		$target = wma_get_block_by_path( $existing, $path_indices );
		if ( ! is_array( $target ) ) {
			return new WP_Error(
				'wma_block_not_found',
				sprintf( 'Block not found at path "%s".', (string) $input['path'] )
			);
		}

		$parent_indices = array_slice( $path_indices, 0, -1 );
		$child_index    = (int) end( $path_indices );

		// Résolution de la liste parente par référence.
		$parent_list = null;
		if ( empty( $parent_indices ) ) {
			$parent_list = &$existing;
		} else {
			$cur = &$existing;
			$valid = true;
			foreach ( $parent_indices as $idx ) {
				if ( ! isset( $cur[ $idx ]['innerBlocks'] ) || ! is_array( $cur[ $idx ]['innerBlocks'] ) ) {
					$valid = false;
					break;
				}
				$cur = &$cur[ $idx ]['innerBlocks'];
			}
			if ( ! $valid || ! is_array( $cur ) ) {
				return new WP_Error(
					'wma_block_not_found',
					sprintf( 'Block parent not found at path "%s".', (string) $input['path'] )
				);
			}
			$parent_list = &$cur;
		}

		if ( ! isset( $parent_list[ $child_index ] ) ) {
			return new WP_Error(
				'wma_block_not_found',
				sprintf( 'Block not found at path "%s".', (string) $input['path'] )
			);
		}

		$insert_at = 'before' === $position ? $child_index : $child_index + 1;
		array_splice( $parent_list, $insert_at, 0, array_values( $blocks_to_insert ) );
	}

	$new_content = serialize_blocks( $existing );

	if ( $new_content === (string) $post->post_content ) {
		return new WP_Error(
			'wma_insert_no_change',
			'The calculated insertion is identical to the current content.'
		);
	}

	$confirm = filter_var( $input['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	if ( null === $confirm ) {
		$confirm = false;
	}

	$old_text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $post->post_content ) ) );
	$new_text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $new_content ) ) );

	$preview_limit = 1000;
	$plan = array(
		'post_id'             => (int) $post->ID,
		'type'                => (string) $post->post_type,
		'title'               => (string) $post->post_title,
		'path'                => isset( $input['path'] ) ? (string) $input['path'] : 'root',
		'position'            => $position,
		'content_hash_before' => $current_hash,
		'content_hash_after'  => md5( $new_content ),
		'old_text'            => mb_strlen( $old_text ) > $preview_limit ? ( mb_substr( $old_text, 0, $preview_limit ) . '…' ) : $old_text,
		'new_text'            => mb_strlen( $new_text ) > $preview_limit ? ( mb_substr( $new_text, 0, $preview_limit ) . '…' ) : $new_text,
		'old_length'          => strlen( (string) $post->post_content ),
		'new_length'          => strlen( $new_content ),
	);

	if ( ! $confirm ) {
		$plan['applied'] = false;
		$plan['mode']    = 'dry_run';
		$plan['message'] = 'Dry run: no data was written. Re-run with confirm=true after checking the proposed insertion.';
		return $plan;
	}

	$result = wp_update_post(
		wp_slash(
			array(
				'ID'           => (int) $post->ID,
				'post_content' => $new_content,
			)
		),
		true
	);

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$updated = get_post( (int) $result );

	return array_merge(
		$plan,
		array(
			'applied'          => true,
			'mode'             => 'applied',
			'success'          => true,
			'id'               => (int) $result,
			'status'           => $updated ? (string) $updated->post_status : '',
			'link'             => $updated ? (string) get_permalink( $updated ) : '',
			'edit_url'         => (string) get_edit_post_link( (int) $result, 'raw' ),
			'new_content_hash' => $updated ? (string) md5( (string) $updated->post_content ) : (string) $plan['content_hash_after'],
			'new_length'       => $updated ? (int) strlen( (string) $updated->post_content ) : (int) $plan['new_length'],
			'message'          => 'Block(s) inserted successfully.',
		)
	);
}

/**
 * site/get-post-content-window — lecture bornée.
 *
 * @param array $input
 * @return array|WP_Error
 */
function wma_exec_get_post_content_window( array $input = array() ): array|WP_Error {
	$post = wma_resolve_post_from_input( $input );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	$content       = (string) $post->post_content;
	$total_length  = (int) strlen( $content );
	$length        = min( 50000, max( 1, (int) ( $input['length'] ?? 5000 ) ) );
	$context       = min( 20000, max( 0, (int) ( $input['context'] ?? 1000 ) ) );
	$anchor        = isset( $input['anchor'] ) ? (string) $input['anchor'] : '';
	$regex         = (bool) ( $input['regex'] ?? false );
	$ci_raw        = $input['case_insensitive'] ?? true;
	$ci            = true === $ci_raw || 'true' === (string) $ci_raw || '1' === (string) $ci_raw;
	if ( isset( $input['case_sensitive'] ) ) {
		$ci = ! (bool) ( $input['case_sensitive'] ?? false );
	}

	$anchor_offset = false;
	if ( '' !== $anchor ) {
		$anchor_offset = wma_find_anchor_offset( $content, $anchor, $regex, $ci );
	}

	$start = isset( $input['start'] ) ? max( 0, (int) $input['start'] ) : 0;
	$found = false;

	if ( '' !== $anchor ) {
		if ( false === $anchor_offset ) {
			$start = 0;
		} else {
			$found = true;
			$anchor_len = $regex ? mb_strlen( preg_replace( '/' . str_replace( '/', '\\/', $anchor ) . '/' . ( $ci ? 'iu' : 'u' ), $anchor, $content ), 'UTF-8' ) : mb_strlen( $anchor, 'UTF-8' );
			$before    = (int) floor( $context / 2 );
			$after     = $context - $before;

			$start = max( 0, $anchor_offset - $before );
			$end   = min( mb_strlen( $content, 'UTF-8' ), $anchor_offset + $anchor_len + $after );
			$subset_length = max( 1, min( $length, $end - $start ) );

			$slice = mb_substr( $content, $start, $subset_length, 'UTF-8' );

			return array(
				'post_id'      => (int) $post->ID,
				'type'         => (string) $post->post_type,
				'title'        => (string) $post->post_title,
				'content_hash' => md5( $content ),
				'total_length' => $total_length,
				'found'        => $found,
				'offset'       => (int) $start,
				'end'          => (int) ( $start + mb_strlen( $slice, 'UTF-8' ) ),
				'content'      => $slice,
			);
		}
	}

	$start = max( 0, min( $start, mb_strlen( $content, 'UTF-8' ) ) );
	$end   = min( mb_strlen( $content, 'UTF-8' ), $start + $length );
	$slice = mb_substr( $content, $start, $end - $start, 'UTF-8' );

	return array(
		'post_id'      => (int) $post->ID,
		'type'         => (string) $post->post_type,
		'title'        => (string) $post->post_title,
		'content_hash' => md5( $content ),
		'total_length' => $total_length,
		'found'        => ( '' === $anchor ) ? true : $found,
		'offset'       => (int) $start,
		'end'          => (int) $end,
		'content'      => $slice,
	);
}

/**
 * site/list-post-revisions — liste les versions (révisions) d'un contenu.
 *
 * Lecture seule. Permission : droit d'édition sur le contenu (données
 * internes d'édition).
 *
 * @param array $input {post_id, post_type?, limit?, order?}.
 * @return array|WP_Error
 */
function wma_exec_list_post_revisions( $input = array() ) {
	$post_id = absint( $input['post_id'] ?? 0 );
	$post    = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error( 'wma_post_not_found', "Post {$post_id} not found." );
	}

	$expected = (string) ( $input['post_type'] ?? '' );
	if ( '' !== $expected && $expected !== $post->post_type ) {
		return new WP_Error(
			'wma_type_mismatch',
			sprintf(
				'post %1$d ("%2$s") is of type "%3$s" (%4$s), not "%5$s".',
				$post_id,
				get_the_title( $post ),
				$post->post_type,
				wma_type_label( $post->post_type ),
				$expected
			)
		);
	}

	if ( ! wma_can_access_nonpublic() ) {
		return new WP_Error( 'wma_post_forbidden', 'Listing revisions requires elevated access.' );
	}

	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'wma_post_forbidden', 'Listing revisions requires edit permission on this content.' );
	}

	$enabled   = post_type_supports( $post->post_type, 'revisions' );
	$limit     = min( 50, max( 1, (int) ( $input['limit'] ?? 20 ) ) );
	$order     = 'ASC' === strtoupper( (string) ( $input['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
	$revisions = array();

	if ( $enabled ) {
		$revisions = wp_get_post_revisions(
			$post->ID,
			array(
				'order'          => $order,
				'orderby'        => 'date',
				'posts_per_page' => $limit,
			)
		);
	}

	$out = array();
	foreach ( $revisions as $rev ) {
		$out[] = array(
			'id'          => (int) $rev->ID,
			'parent_id'   => (int) $rev->post_parent,
			'date'        => $rev->post_modified ? (string) mysql2date( 'c', $rev->post_modified ) : '',
			'author'      => (string) get_the_author_meta( 'display_name', (int) $rev->post_author ),
			'title'       => (string) $rev->post_title,
			'excerpt'     => (string) wp_trim_words( wp_strip_all_tags(
				$rev->post_excerpt ? $rev->post_excerpt : $rev->post_content
			), 30, '…' ),
			'length'      => (int) strlen( (string) $rev->post_content ),
			'is_autosave' => false !== wp_is_post_autosave( $rev->ID ),
		);
	}

	return array(
		'post_id'       => (int) $post->ID,
		'type'          => (string) $post->post_type,
		'enabled'       => $enabled,
		'count'         => count( $out ),
		'revisions'     => $out,
	);
}

/**
 * site/get-post-revision — détail complet d'une version (révision).
 *
 * Lecture seule. Ne modifie rien : publier une ancienne version se fait
 * explicitement via site/update-post après lecture de la révision.
 *
 * @param array $input {revision_id, parent_id?, post_type?}.
 * @return array|WP_Error
 */
function wma_exec_get_post_revision( $input = array() ) {
	$rev_id = absint( $input['revision_id'] ?? 0 );
	$rev    = get_post( $rev_id );

	if ( ! $rev || ! wp_is_post_revision( $rev ) ) {
		return new WP_Error( 'wma_revision_not_found', "Revision {$rev_id} not found." );
	}

	$parent_id = (int) $rev->post_parent;

	if ( $parent_id < 1 ) {
		return new WP_Error( 'wma_revision_not_found', "Revision {$rev_id} has no parent content." );
	}

	if ( ! empty( $input['parent_id'] ) && (int) $input['parent_id'] !== $parent_id ) {
		return new WP_Error(
			'wma_revision_parent_mismatch',
			sprintf( 'Revision %1$d does not belong to content %2$d (it belongs to %3$d).', $rev_id, (int) $input['parent_id'], $parent_id )
		);
	}

	$parent = get_post( $parent_id );

	if ( ! $parent ) {
		return new WP_Error( 'wma_revision_parent_mismatch', 'Parent content ' . $parent_id . ' not found.' );
	}

	$expected_type = (string) ( $input['post_type'] ?? '' );
	if ( '' !== $expected_type && $expected_type !== $parent->post_type ) {
		return new WP_Error(
			'wma_type_mismatch',
			sprintf(
				'parent post %1$d ("%2$s") is of type "%3$s" (%4$s), not "%5$s".',
				$parent_id,
				get_the_title( $parent ),
				$parent->post_type,
				wma_type_label( $parent->post_type ),
				$expected_type
			)
		);
	}

	if ( ! wma_can_access_nonpublic() ) {
		return new WP_Error( 'wma_revision_forbidden', 'Reading revisions requires elevated access.' );
	}

	if ( ! current_user_can( 'edit_post', $parent_id ) ) {
		return new WP_Error( 'wma_revision_forbidden', 'Reading this revision requires edit permission on its parent content.' );
	}

	return array(
		'revision_id' => (int) $rev->ID,
		'parent_id'   => $parent_id,
		'type'        => (string) $parent->post_type,
		'title'       => (string) $rev->post_title,
		'excerpt'     => (string) $rev->post_excerpt,
		'content'     => (string) $rev->post_content,
		'date'        => $rev->post_modified ? (string) mysql2date( 'c', $rev->post_modified ) : '',
		'author'      => (string) get_the_author_meta( 'display_name', (int) $rev->post_author ),
		'is_autosave' => false !== wp_is_post_autosave( $rev->ID ),
	);
}



/**
 * site/create-post — crée un contenu (draft par défaut).
 *
 * @param array $input {title, content, status?, type?, slug?, parent_id?, menu_order?, excerpt?}.
 * @return array|WP_Error
 */
function wma_exec_create_post( $input = array() ) {
	$status   = $input['status'] ?? 'draft';
	$type     = $input['type'] ?? wma_default_post_type();
	$type_obj = get_post_type_object( $type );

	if ( ! $type_obj ) {
		return new WP_Error(
			'wma_invalid_post_type',
			'Unknown post type. Allowed: ' . implode( ', ', wma_allowed_post_types() )
		);
	}

	// Garde-fou : les types non publics exigent l'accès aux contenus non
	// publics (rôle admin par défaut, filtre wma_nonpublic_roles).
	$type_gate = wma_post_type_gate( $type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	// Garde-fou : créer un contenu NON public (draft, pending, private) sur
	// un type public exige le rôle admin — cohérent avec la politique « les
	// contenus non publics ne passent que par l'admin via ce connecteur »
	// (un compte non admin ne pourrait de toute façon plus le relire ni
	// l'éditer). Les types non publics sont déjà réservés à l'admin via le
	// garde de type ci-dessus.
	if ( 'publish' !== $status && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_status_forbidden',
			'Creating non-public content requires the administrator role. Use status "publish" (requires the publish capability) or connect with an administrator account.'
		);
	}

	// La publication immédiate exige la capability dédiée au type de contenu
	// — sauf pour les types non publics : l'accès aux contenus non publics
	// (déjà exigé) suffit, la capability du type pouvant ne pas être mappée
	// sur le compte (ex. formulaires de plugins).
	$publish_ok = wma_is_nonpublic_post_type( $type )
		? wma_can_access_nonpublic()
		: current_user_can( $type_obj->cap->publish_posts );

	if ( 'publish' === $status && ! $publish_ok ) {
		return new WP_Error(
			'wma_publish_forbidden',
			'You do not have the capability to publish directly.'
		);
	}

	// Champs personnalisés ACF : validation AVANT création (liste blanche).
	$acf_error = wma_validate_acf_fields( $input['fields'] ?? null, 'post_type', $type );
	if ( is_wp_error( $acf_error ) ) {
		return $acf_error;
	}

	// Types sans éditeur (supports sans « editor ») : le contenu est
	// automatiquement stocké dans l'extrait.
	$supports_editor = post_type_supports( $type, 'editor' );

	$postarr = array(
		'post_title'   => sanitize_text_field( (string) ( $input['title'] ?? '' ) ),
		'post_content' => $supports_editor ? wma_kses_content( (string) ( $input['content'] ?? '' ) ) : '',
		'post_status'  => $status,
		'post_type'    => $type,
	);

	if ( ! empty( $input['slug'] ) ) {
		$postarr['post_name'] = sanitize_title( (string) $input['slug'] );
	}
	if ( ! $supports_editor && array_key_exists( 'content', (array) $input ) ) {
		$postarr['post_excerpt'] = sanitize_text_field( (string) $input['content'] );
	} elseif ( ! empty( $input['excerpt'] ) ) {
		$postarr['post_excerpt'] = sanitize_text_field( (string) $input['excerpt'] );
	}

	// Types hiérarchiques : parent facultatif, même type requis.
	if ( ! empty( $input['parent_id'] ) ) {
		$error = wma_check_parent( (int) $input['parent_id'], $type );
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		$postarr['post_parent'] = (int) $input['parent_id'];
	}
	if ( array_key_exists( 'menu_order', (array) $input ) ) {
		$postarr['menu_order'] = (int) $input['menu_order'];
	}

	// Date de publication (facultative) : validée AVANT insertion.
	$parsed_date = null;
	if ( isset( $input['date'] ) && '' !== trim( (string) $input['date'] ) ) {
		$parsed_date = wma_parse_date( (string) $input['date'] );
		if ( is_wp_error( $parsed_date ) ) {
			return $parsed_date;
		}
		$postarr['post_date']     = $parsed_date['date'];
		$postarr['post_date_gmt'] = $parsed_date['date_gmt'];
	}

	// Polylang (facultatif) : refuse AVANT création une langue invalide ou
	// une demande de traductions sans Polylang — rien ne doit rester à moitié créé.
	if ( isset( $input['lang'] ) && '' !== trim( (string) $input['lang'] ) ) {
		$checked = wma_polylang_check_language( (string) $input['lang'] );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
	}
	if ( isset( $input['translations'] ) && ! wma_polylang_active() ) {
		return new WP_Error(
			'wma_polylang_missing',
			'Polylang is not active on this site: the "translations" parameter cannot be applied.'
		);
	}

	$post_id = wp_insert_post( wp_slash( $postarr ), true );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$post = get_post( $post_id );

	$applied = wma_apply_acf_fields( $input['fields'] ?? null, (int) $post_id );

	// Polylang (facultatif) : langue d'abord, puis groupe de traductions.
	if ( ! empty( $input['lang'] ) ) {
		$pll = wma_polylang_set_language( (int) $post_id, (string) $input['lang'] );
		if ( is_wp_error( $pll ) ) {
			return $pll;
		}
	}
	if ( ! empty( $input['translations'] ) && is_array( $input['translations'] ) ) {
		$pll = wma_polylang_save_translations( (int) $post_id, $input['translations'] );
		if ( is_wp_error( $pll ) ) {
			return $pll;
		}
	}
	$pll_state = wma_polylang_state( (int) $post_id );

	return array(
		'success'        => true,
		'id'             => (int) $post_id,
		'status'         => (string) ( $postarr['post_status'] ?? 'draft' ),
		'link'           => $post ? (string) get_permalink( $post ) : '',
		'edit_url'       => (string) get_edit_post_link( (int) $post_id, 'raw' ),
		'fields_applied' => $applied,
		'date'           => $parsed_date ? (string) $parsed_date['date'] : '',
		'lang'           => $pll_state['lang'],
		'translations'   => $pll_state['translations'],
	);
}

/**
 * site/update-post — met à jour un contenu, avec vérification optionnelle du type.
 *
 * @param array $input {post_id, post_type?, title?, content?, status?, slug?, parent_id?, menu_order?, excerpt?}.
 * @return array|WP_Error
 */
function wma_exec_update_post( $input = array() ) {
	$post_id = absint( $input['post_id'] ?? 0 );
	$post    = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error(
			'wma_post_not_found',
			"Post {$post_id} not found."
		);
	}

	// Garde-fou : les types de contenus non publics exigent l'accès aux
	// contenus non publics.
	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	// Garde-fou : l'édition d'un contenu non publié exige le rôle admin.
	if ( wma_is_nonpublic_post( $post ) && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_post_forbidden',
			'Updating non-public content (status: ' . $post->post_status . ') requires the administrator role.'
		);
	}

	// Garde-fou : si un type est fourni, il doit correspondre au type réel.
	$expected_type = (string) ( $input['post_type'] ?? '' );
	if ( '' !== $expected_type && $expected_type !== $post->post_type ) {
		return new WP_Error(
			'wma_type_mismatch',
			sprintf(
				'Safety check failed: post %1$d ("%2$s") is of type "%3$s" (%4$s), but you tried to update it as a "%5$s". Nothing was changed.',
				$post_id,
				get_the_title( $post ),
				$post->post_type,
				wma_type_label( $post->post_type ),
				$expected_type
			)
		);
	}

	// Champs personnalisés ACF : validation AVANT mise à jour (liste blanche).
	$acf_error = wma_validate_acf_fields( $input['fields'] ?? null, 'post_type', $post->post_type );
	if ( is_wp_error( $acf_error ) ) {
		return $acf_error;
	}

	$postarr = array( 'ID' => $post_id );

	if ( ! empty( $input['title'] ) ) {
		$postarr['post_title'] = sanitize_text_field( (string) $input['title'] );
	}
	if ( array_key_exists( 'content', (array) $input ) ) {
		$postarr['post_content'] = wma_kses_content( (string) $input['content'] );
	}
	if ( ! empty( $input['status'] ) ) {
		$new_status = (string) $input['status'];

		// Garde-fou : basculer vers un statut NON public (draft, pending,
		// private) exige le rôle admin — sans cela, un compte non admin
		// pourrait dépublier un contenu sans passer par l'admin.
		if ( 'publish' !== $new_status && ! wma_can_access_nonpublic() ) {
			return new WP_Error(
				'wma_status_forbidden',
				'Setting a non-public status requires the administrator role.'
			);
		}

		if ( 'publish' === $new_status ) {
			$type_obj = get_post_type_object( $post->post_type );

			// Publication : capability du type de contenu — sauf pour les types
			// non publics, où l'accès aux contenus non publics suffit
			// (capability du type potentiellement non mappée, ex. plugins).
			if (
				! $type_obj
				|| ! ( current_user_can( $type_obj->cap->publish_posts )
					|| ( wma_is_nonpublic_post_type( $post->post_type ) && wma_can_access_nonpublic() ) )
			) {
				return new WP_Error(
					'wma_publish_forbidden',
				'You do not have the capability to publish.'
				);
			}
		}
		$postarr['post_status'] = $new_status;
	}
	if ( ! empty( $input['slug'] ) ) {
		$postarr['post_name'] = sanitize_title( (string) $input['slug'] );
	}
	if ( ! empty( $input['excerpt'] ) ) {
		$postarr['post_excerpt'] = sanitize_text_field( (string) $input['excerpt'] );
	}

	// Types sans éditeur : le contenu met à jour l'extrait au lieu de
	// post_content.
	if ( array_key_exists( 'content', (array) $input ) && ! post_type_supports( $post->post_type, 'editor' ) ) {
		$postarr['post_excerpt'] = sanitize_text_field( (string) $input['content'] );
		unset( $postarr['post_content'] );
	}

	// Types hiérarchiques : parent facultatif, même type requis (0 = sans parent).
	if ( array_key_exists( 'parent_id', (array) $input ) ) {
		$parent_id = (int) $input['parent_id'];
		if ( 0 !== $parent_id ) {
			$error = wma_check_parent( $parent_id, $post->post_type );
			if ( is_wp_error( $error ) ) {
				return $error;
			}
		}
		$postarr['post_parent'] = $parent_id;
	}
	if ( array_key_exists( 'menu_order', (array) $input ) ) {
		$postarr['menu_order'] = (int) $input['menu_order'];
	}

	// Date de publication (facultative) : validée AVANT écriture.
	$parsed_date = null;
	if ( isset( $input['date'] ) && '' !== trim( (string) $input['date'] ) ) {
		$parsed_date = wma_parse_date( (string) $input['date'] );
		if ( is_wp_error( $parsed_date ) ) {
			return $parsed_date;
		}
		$postarr['post_date']     = $parsed_date['date'];
		$postarr['post_date_gmt'] = $parsed_date['date_gmt'];
	}

	// Polylang (facultatif) : refuse AVANT écriture une langue invalide ou
	// une demande de traductions sans Polylang — rien ne doit être écrit à moitié.
	if ( isset( $input['lang'] ) && '' !== trim( (string) $input['lang'] ) ) {
		$checked = wma_polylang_check_language( (string) $input['lang'] );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
	}
	if ( isset( $input['translations'] ) && ! wma_polylang_active() ) {
		return new WP_Error(
			'wma_polylang_missing',
			'Polylang is not active on this site: the "translations" parameter cannot be applied.'
		);
	}

	if ( count( $postarr ) < 2 && empty( $input['fields'] ) && empty( $input['lang'] ) && empty( $input['translations'] ) ) {
		return new WP_Error(
			'wma_nothing_to_update',
			'Nothing to update: provide at least one field among title, content, status, slug, excerpt, parent_id, menu_order, ACF fields, or Polylang lang/translations.'
		);
	}

	if ( count( $postarr ) >= 2 ) {
		$result = wp_update_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
	} else {
		$result = $post_id;
	}

	$updated = get_post( $result );

	$applied = wma_apply_acf_fields( $input['fields'] ?? null, (int) $result );

	// Polylang (facultatif) : langue d'abord, puis groupe de traductions.
	if ( ! empty( $input['lang'] ) ) {
		$pll = wma_polylang_set_language( (int) $result, (string) $input['lang'] );
		if ( is_wp_error( $pll ) ) {
			return $pll;
		}
	}
	if ( ! empty( $input['translations'] ) && is_array( $input['translations'] ) ) {
		$pll = wma_polylang_save_translations( (int) $result, $input['translations'] );
		if ( is_wp_error( $pll ) ) {
			return $pll;
		}
	}
	$pll_state = wma_polylang_state( (int) $result );

	return array(
		'success'        => true,
		'id'             => (int) $result,
		'status'         => $updated ? (string) $updated->post_status : '',
		'link'           => $updated ? (string) get_permalink( $updated ) : '',
		'edit_url'       => (string) get_edit_post_link( (int) $result, 'raw' ),
		'fields_applied' => $applied,
		'date'           => $parsed_date ? (string) $parsed_date['date'] : '',
		'lang'           => $pll_state['lang'],
		'translations'   => $pll_state['translations'],
	);
}

/**
 * site/delete-post — supprime un contenu, avec garde-fou sur le type REQUIS.
 *
 * Le paramètre post_type doit correspondre au type réel du contenu ciblé.
 * Un agent qui confondrait deux types de contenus obtient un refus
 * explicite au lieu d'une suppression erronée.
 *
 * @param array $input {post_id, post_type, force?}.
 * @return array|WP_Error
 */
function wma_exec_delete_post( $input = array() ) {
	$post_id = absint( $input['post_id'] ?? 0 );
	$post    = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error(
			'wma_post_not_found',
			"Post {$post_id} not found."
		);
	}

	// Garde-fou : les types de contenus non publics exigent l'accès aux
	// contenus non publics.
	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	// Garde-fou : la suppression d'un contenu non publié exige le rôle admin.
	if ( wma_is_nonpublic_post( $post ) && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_post_forbidden',
			'Deleting non-public content (status: ' . $post->post_status . ') requires the administrator role.'
		);
	}

	// Garde-fou : le type fourni doit correspondre au type réel du contenu.
	$expected_type = (string) ( $input['post_type'] ?? '' );
	if ( $expected_type !== $post->post_type ) {
		return new WP_Error(
			'wma_type_mismatch',
			sprintf(
				'Safety check failed: post %1$d ("%2$s") is of type "%3$s" (%4$s), but you requested deletion of a "%5$s". Nothing was deleted. If this is really the content you want to delete, call again with post_type="%3$s".',
				$post_id,
				get_the_title( $post ),
				$post->post_type,
				wma_type_label( $post->post_type ),
				$expected_type
			)
		);
	}

	$type_label = wma_type_label( $post->post_type );
	$force      = ! empty( $input['force'] );

	if ( $force ) {
		$result  = wp_delete_post( $post_id, true );
		$status  = 'deleted';
		$message = sprintf( 'Post %1$d "%2$s" (%3$s) permanently deleted.', $post_id, get_the_title( $post ), $type_label );
	} else {
		$result  = wp_trash_post( $post_id );
		$status  = 'trashed';
		$message = sprintf( 'Post %1$d "%2$s" (%3$s) moved to trash. Use force=true for permanent deletion.', $post_id, get_the_title( $post ), $type_label );
	}

	if ( ! $result ) {
		return new WP_Error(
			'wma_delete_failed',
			"Failed to delete post {$post_id}."
		);
	}

	return array(
		'success'    => true,
		'id'         => $post_id,
		'type'       => (string) $post->post_type,
		'type_label' => $type_label,
		'title'      => (string) get_the_title( $post ),
		'status'     => $status,
		'message'    => $message,
	);
}

/**
 * site/get-media — liste la médiathèque.
 *
 * @param array $input {search?, mime?, limit?, offset?}.
 * @return array
 */
function wma_exec_get_media( $input = array() ): array {
	$limit  = min( 50, max( 1, (int) ( $input['limit'] ?? 10 ) ) );
	$offset = max( 0, (int) ( $input['offset'] ?? 0 ) );

	$args = array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'posts_per_page' => $limit,
		'offset'         => $offset,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);

	if ( ! empty( $input['search'] ) ) {
		$args['s'] = (string) $input['search'];
	}
	if ( ! empty( $input['mime'] ) ) {
		$args['post_mime_type'] = sanitize_mime_type( (string) $input['mime'] ) ?: (string) $input['mime'];
	}

	$query = new WP_Query( $args );

	$items = array();
	foreach ( $query->posts as $attachment ) {
		$meta = wp_get_attachment_metadata( $attachment->ID );
		$meta = is_array( $meta ) ? $meta : array();

		$items[] = array(
			'id'          => (int) $attachment->ID,
			'title'       => (string) get_the_title( $attachment ),
			'slug'        => (string) $attachment->post_name,
			'mime_type'   => (string) $attachment->post_mime_type,
			'url'         => (string) wp_get_attachment_url( $attachment->ID ),
			'alt_text'    => (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			'caption'     => (string) $attachment->post_excerpt,
			'description' => (string) $attachment->post_content,
			'width'       => (int) ( $meta['width'] ?? 0 ),
			'height'      => (int) ( $meta['height'] ?? 0 ),
			'filesize'    => (int) ( $meta['filesize'] ?? 0 ),
			'date'        => $attachment->post_date ? (string) mysql2date( 'c', $attachment->post_date ) : '',
		);
	}

	return array(
		'items'  => $items,
		'total'  => (int) $query->found_posts,
		'limit'  => $limit,
		'offset' => $offset,
	);
}

/**
 * site/upload-media — importe un média (base64 ou URL distante).
 *
 * Deux modes d'import :
 *  - "data"    : contenu du fichier encodé en base64 (+ "filename" requis) ;
 *  - "url"     : fichier distant que le site télécharge lui-même (sideload).
 * Les types de fichiers non autorisés par le site sont refusés par WordPress.
 *
 * @param array $input {filename?, data?|url?, title?, alt_text?, caption?, description?}.
 * @return array|WP_Error
 */
function wma_exec_upload_media( $input = array() ) {
	if ( ! function_exists( 'media_handle_sideload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$data     = isset( $input['data'] ) ? (string) $input['data'] : '';
	$url      = isset( $input['url'] ) ? (string) $input['url'] : '';
	$filename = isset( $input['filename'] ) ? sanitize_file_name( (string) $input['filename'] ) : '';

	if ( '' === $data && '' === $url ) {
		return new WP_Error(
			'wma_no_file',
			'Provide either "data" (base64 file content + "filename") or "url" (remote file to import).'
		);
	}

	$max_bytes = (int) wp_max_upload_size();

	// Champs de description du média.
	$post_data = array();
	if ( ! empty( $input['title'] ) ) {
		$post_data['post_title'] = sanitize_text_field( (string) $input['title'] );
	}
	if ( ! empty( $input['caption'] ) ) {
		$post_data['post_excerpt'] = sanitize_text_field( (string) $input['caption'] );
	}
	if ( ! empty( $input['description'] ) ) {
		$post_data['post_content'] = sanitize_text_field( (string) $input['description'] );
	}

	$attach_id = 0;

	if ( '' !== $data ) {
		// Mode base64 : le paramètre "filename" est requis.
		if ( '' === $filename ) {
			return new WP_Error(
				'wma_filename_required',
				'The "filename" parameter (with extension) is required with base64 "data".'
			);
		}

		// Tolérance : data-URI ("data:image/png;base64,…") et espaces/retours ligne.
		$pos = strpos( $data, 'base64,' );
		if ( 0 === strpos( $data, 'data:' ) && false !== $pos ) {
			$data = substr( $data, $pos + 7 );
		}
		$data = preg_replace( '/\s+/', '', $data );

		$bits = base64_decode( $data, true );
		if ( false === $bits ) {
			return new WP_Error( 'wma_invalid_base64', 'The "data" parameter is not valid base64 content.' );
		}

		if ( $max_bytes && strlen( $bits ) > $max_bytes ) {
			return new WP_Error(
				'wma_file_too_large',
				sprintf( 'File exceeds the maximum upload size of this site (%s).', size_format( $max_bytes ) )
			);
		}

		$upload = wp_upload_bits( $filename, null, $bits );

		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'wma_upload_failed', (string) $upload['error'] );
		}

		$filetype = wp_check_filetype_and_ext( $upload['file'], $filename );
		$mime     = ! empty( $filetype['type'] ) ? (string) $filetype['type'] : (string) $upload['type'];

		if ( empty( $post_data['post_title'] ) ) {
			$post_data['post_title'] = sanitize_text_field( preg_replace( '/\.[^.]+$/', '', wp_basename( $filename ) ) );
		}

		$attach_id = wp_insert_attachment(
			array_merge(
				array(
					'post_mime_type' => $mime,
					'guid'          => (string) $upload['url'],
					'post_status'   => 'inherit',
				),
				$post_data
			),
			$upload['file'],
			0,
			true
		);

		if ( is_wp_error( $attach_id ) ) {
			return $attach_id;
		}

		wp_update_attachment_metadata( $attach_id, wp_generate_attachment_metadata( $attach_id, $upload['file'] ) );
	} else {
		// Mode URL : le site télécharge le fichier lui-même (sideload).
		if ( ! apply_filters( 'wma_allow_url_sideload', true ) ) {
			return new WP_Error(
				'wma_sideload_disabled',
				'Remote URL imports are disabled on this site.'
			);
		}

		$host_check = wma_check_remote_host( $url );
		if ( is_wp_error( $host_check ) ) {
			return $host_check;
		}

		$tmp = download_url( $url );

		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'wma_download_failed', 'Could not download the remote file: ' . $tmp->get_error_message() );
		}

		if ( $max_bytes && (int) @filesize( $tmp ) > $max_bytes ) {
			@unlink( $tmp );
			return new WP_Error(
				'wma_file_too_large',
				sprintf( 'File exceeds the maximum upload size of this site (%s).', size_format( $max_bytes ) )
			);
		}

		// Nom de fichier : paramètre ou déduit de l'URL (extension requise).
		$name = '' !== $filename ? $filename : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( '' === $name || false === strpos( $name, '.' ) ) {
			@unlink( $tmp );
			return new WP_Error(
				'wma_filename_required',
				'Could not determine a valid file name with extension from the URL. Provide the "filename" parameter (e.g. "image.jpg").'
			);
		}

		$file_array = array(
			'name'     => sanitize_file_name( $name ),
			'tmp_name' => $tmp,
		);

		$attach_id = media_handle_sideload( $file_array, 0, null, $post_data );

		if ( is_wp_error( $attach_id ) ) {
			@unlink( $tmp );
			return new WP_Error( 'wma_sideload_failed', 'Media import failed: ' . $attach_id->get_error_message() );
		}
	}

	// Texte alternatif (accessibilité — images en particulier).
	if ( ! empty( $input['alt_text'] ) ) {
		update_post_meta( $attach_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $input['alt_text'] ) );
	}

	return wma_media_response( (int) $attach_id, 'Media uploaded successfully.' );
}

/**
 * site/delete-media — supprime un média, avec garde-fou sur le type.
 *
 * Seuls les médias (post type « attachment ») peuvent être supprimés :
 * tout autre ID de contenu est explicitement refusé.
 *
 * @param array $input {media_id, force?}.
 * @return array|WP_Error
 */
function wma_exec_delete_media( $input = array() ) {
	$media_id = absint( $input['media_id'] ?? 0 );
	$media    = get_post( $media_id );

	if ( ! $media ) {
		return new WP_Error(
			'wma_media_not_found',
			"Media {$media_id} not found."
		);
	}

	// Garde-fou : seul un média (« attachment ») peut être supprimé ici.
	if ( 'attachment' !== $media->post_type ) {
		return new WP_Error(
			'wma_not_media',
			sprintf(
				'Safety check failed: post %1$d ("%2$s") is of type "%3$s" — only media ("attachment") can be deleted with this tool. If you really intend to delete this content, use site/delete-post with post_type="%3$s".',
				$media_id,
				get_the_title( $media ),
				$media->post_type
			)
		);
	}

	$force = ! empty( $input['force'] );

	if ( $force ) {
		$result = wp_delete_attachment( $media_id, true );
		$status = 'deleted';
	} else {
		// Corbeille des médias si activée sur le site, sinon suppression définitive.
		$result = wp_delete_attachment( $media_id );
		$status = ( 'trash' === get_post_status( $media_id ) ) ? 'trashed' : 'deleted';
	}

	if ( ! $result ) {
		return new WP_Error(
			'wma_delete_failed',
			"Failed to delete media {$media_id}."
		);
	}

	if ( 'deleted' === $status ) {
		$message = $force
			? sprintf( 'Media %1$d ("%2$s") permanently deleted.', $media_id, get_the_title( $media ) )
			: sprintf( 'Media %1$d ("%2$s") permanently deleted (media trash is not enabled on this site).', $media_id, get_the_title( $media ) );
	} else {
		$message = sprintf( 'Media %1$d ("%2$s") moved to trash. Use force=true for permanent deletion.', $media_id, get_the_title( $media ) );
	}

	return array(
		'success'   => true,
		'id'        => $media_id,
		'title'     => (string) get_the_title( $media ),
		'mime_type' => (string) $media->post_mime_type,
		'status'    => $status,
		'message'   => $message,
	);
}


/**
 * site/list-taxonomies — liste les taxonomies autorisées.
 *
 * @param array $input (ignoré).
 * @return array
 */
function wma_exec_list_taxonomies( $input = array() ): array {
	$out = array();

	foreach ( wma_taxonomies() as $taxonomy_slug ) {
		$taxonomy = get_taxonomy( $taxonomy_slug );
		if ( ! $taxonomy ) {
			continue;
		}
		$out[] = array(
			'name'         => $taxonomy_slug,
			'label'        => (string) $taxonomy->label,
			'description'  => (string) $taxonomy->description,
			'public'       => (bool) $taxonomy->public,
			'hierarchical' => (bool) $taxonomy->hierarchical,
			'object_types' => array_values( (array) $taxonomy->object_type ),
			'acf_fields'   => wma_acf_field_list( 'taxonomy', $taxonomy_slug ),
		);
	}

	return array( 'taxonomies' => $out );
}

/**
 * site/list-terms — liste les termes d'une taxonomie.
 *
 * @param array $input {taxonomy, search?, limit?, offset?}.
 * @return array|WP_Error
 */
function wma_exec_list_terms( $input = array() ) {
	$taxonomy = (string) ( $input['taxonomy'] ?? '' );

	if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
		return new WP_Error(
			'wma_invalid_taxonomy',
			'Invalid taxonomy. Allowed: ' . implode( ', ', wma_taxonomies() )
		);
	}

	$limit  = min( 100, max( 1, (int) ( $input['limit'] ?? 50 ) ) );
	$offset = max( 0, (int) ( $input['offset'] ?? 0 ) );
	$search = (string) ( $input['search'] ?? '' );

	$args = array(
		'taxonomy'   => $taxonomy,
		'hide_empty' => false,
		'number'     => $limit,
		'offset'     => $offset,
	);
	if ( '' !== $search ) {
		$args['search'] = $search;
	}

	$terms = get_terms( $args );

	if ( is_wp_error( $terms ) ) {
		return $terms;
	}

	$total_args = array(
		'taxonomy'   => $taxonomy,
		'hide_empty' => false,
		'fields'     => 'count',
	);
	if ( '' !== $search ) {
		$total_args['search'] = $search;
	}
	$total = (int) get_terms( $total_args );

	$include_fields = ! empty( $input['include_fields'] );

	$out = array();
	foreach ( $terms as $term ) {
		$item = array(
			'term_id' => (int) $term->term_id,
			'name'    => (string) $term->name,
			'slug'    => (string) $term->slug,
			'count'   => (int) $term->count,
			'parent'  => (int) $term->parent,
		);

		if ( $include_fields ) {
			$acf = wma_get_acf_fields( 'term_' . (int) $term->term_id );
			if ( null !== $acf ) {
				$item['fields'] = $acf;
			}
		}

		$out[] = $item;
	}

	return array(
		'terms'  => $out,
		'count'  => count( $out ),
		'total'  => $total,
		'offset' => $offset,
	);
}

/**
 * site/set-post-terms — assigne des termes à un contenu.
 *
 * @param array $input {post_id, taxonomy, term_ids?|term_names?, append?}.
 * @return array|WP_Error
 */
function wma_exec_set_post_terms( $input = array() ) {
	$post_id  = absint( $input['post_id'] ?? 0 );
	$taxonomy = (string) ( $input['taxonomy'] ?? '' );
	$post     = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error(
			'wma_post_not_found',
			"Post {$post_id} not found."
		);
	}

	// Garde-fou : les types de contenus non publics exigent l'accès aux
	// contenus non publics.
	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	// Garde-fou : la modification des termes d'un contenu non publié exige le rôle admin.
	if ( wma_is_nonpublic_post( $post ) && ! wma_can_access_nonpublic() ) {
		return new WP_Error(
			'wma_post_forbidden',
			'Assigning terms to non-public content (status: ' . $post->post_status . ') requires the administrator role.'
		);
	}

	if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
		return new WP_Error(
			'wma_invalid_taxonomy',
			'Invalid taxonomy. Allowed: ' . implode( ', ', wma_taxonomies() )
		);
	}

	$term_ids   = isset( $input['term_ids'] ) ? array_map( 'absint', (array) $input['term_ids'] ) : array();
	$term_names = isset( $input['term_names'] ) ? array_map( 'sanitize_text_field', (array) $input['term_names'] ) : array();
	$append     = ! array_key_exists( 'append', (array) $input ) ? true : (bool) $input['append'];

	if ( empty( $term_ids ) && empty( $term_names ) ) {
		return new WP_Error(
			'wma_no_terms',
			'Provide term_ids or term_names.'
		);
	}

	// Priorité aux IDs, sinon création/assignation par noms.
	$terms = ! empty( $term_ids ) ? $term_ids : $term_names;

	$result = wp_set_object_terms( $post_id, $terms, $taxonomy, $append );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$result = array_map( 'intval', (array) $result );
	sort( $result );

	return array(
		'success'  => true,
		'post_id'  => $post_id,
		'taxonomy' => $taxonomy,
		'term_ids' => $result,
		'message'  => sprintf(
			'Assigned %d term(s) to post %d in taxonomy "%s"%s.',
			count( $result ),
			$post_id,
			$taxonomy,
			$append ? ' (appended)' : ' (replaced)'
		),
	);
}

/**
 * Clés de post meta protégées : jamais modifiables via le connecteur
 * (comptabilité interne du cœur). Étensible via le filtre
 * wma_protected_post_meta_keys (ajout OU retrait selon le site).
 *
 * @return string[]
 */
function wma_protected_post_meta_keys(): array {
	$keys = array(
		'_edit_lock',           // Verrou d'édition de l'admin.
		'_edit_last',           // Dernier éditeur.
		'_wp_old_slug',         // Historique de slugs (redirections).
		'_wp_old_date',         // Historique de dates.
		'_wp_trash_meta_time',   // Métadonnées de corbeille.
		'_wp_trash_meta_status',
	);

	return (array) apply_filters( 'wma_protected_post_meta_keys', $keys );
}

/**
 * site/get-post-meta — lit la post meta brute d'un contenu (admin).
 *
 * @param array $input {post_id, keys?}.
 * @return array|WP_Error
 */
function wma_exec_get_post_meta( $input = array() ) {
	$post_id = absint( $input['post_id'] ?? 0 );
	$post    = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error(
			'wma_post_not_found',
			'Post not found: provide a valid "post_id".'
		);
	}

	// Garde-fou : type exposé par le connecteur (mêmes règles que get-post).
	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	$all  = get_post_meta( $post_id, '', false ); // Clé => tableau de valeurs.
	$only = isset( $input['keys'] ) ? array_map( 'strval', (array) $input['keys'] ) : null;
	$meta = array();

	foreach ( $all as $key => $values ) {
		if ( is_array( $only ) && ! in_array( $key, $only, true ) ) {
			continue;
		}

		// get_post_meta( $id, '', false ) rend les valeurs BRUTES : la méta
		// structurée (tableaux sérialisés — CF7 « _messages », « _mail »…)
		// doit être désérialisée explicitement.
		if ( is_array( $values ) && 1 === count( $values ) ) {
			$meta[ $key ] = maybe_unserialize( $values[0] );
		} else {
			$meta[ $key ] = array_map( 'maybe_unserialize', (array) $values );
		}
	}

	return array(
		'post_id' => $post_id,
		'meta'    => $meta,
		'count'   => count( $meta ),
	);
}

/**
 * site/update-post-meta — crée ou remplace de la post meta (admin).
 *
 * Une valeur null supprime la clé ; les clés internes du cœur sont
 * refusées (wma_protected_post_meta_keys). Lire d'abord via
 * site/get-post-meta et réécrire l'objet COMPLET (ex. tout « _messages »)
 * pour ne pas perdre les clés voisines.
 *
 * @param array $input {post_id, meta}.
 * @return array|WP_Error
 */
function wma_exec_update_post_meta( $input = array() ) {
	$post_id = absint( $input['post_id'] ?? 0 );
	$post    = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error(
			'wma_post_not_found',
			'Post not found: provide a valid "post_id".'
		);
	}

	// Garde-fou : type exposé par le connecteur (mêmes règles que les
	// autres abilities d'écriture).
	$type_gate = wma_post_type_gate( $post->post_type );
	if ( is_wp_error( $type_gate ) ) {
		return $type_gate;
	}

	$meta = (array) ( $input['meta'] ?? array() );
	if ( empty( $meta ) ) {
		return new WP_Error(
			'wma_nothing_to_update',
			'Nothing to update: provide at least one meta key.'
		);
	}

	$protected = wma_protected_post_meta_keys();
	$applied   = array();
	$refused   = array();

	foreach ( $meta as $raw_key => $value ) {
		$key = trim( (string) $raw_key );

		if ( '' === $key ) {
			$refused[] = '(empty meta key)';
			continue;
		}

		if ( in_array( $key, $protected, true ) ) {
			$refused[] = $key . ' (protected core key)';
			continue;
		}

		if ( null === $value ) {
			delete_post_meta( $post_id, $key );
			$applied[] = $key . ' (deleted)';
			continue;
		}

		update_post_meta( $post_id, $key, $value );
		$applied[] = $key;
	}

	return array(
		'success' => true,
		'post_id' => $post_id,
		'applied' => $applied,
		'refused' => $refused,
	);
}

/**
 * site/create-term — crée un terme dans une taxonomie autorisée.
 *
 * @param array $input {taxonomy, name, slug?, description?, parent?}.
 * @return array|WP_Error
 */
function wma_exec_create_term( $input = array() ) {
	$taxonomy = (string) ( $input['taxonomy'] ?? '' );

	if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
		return new WP_Error(
			'wma_invalid_taxonomy',
			'Invalid taxonomy. Allowed: ' . implode( ', ', wma_taxonomies() )
		);
	}

	$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
	if ( '' === $name ) {
		return new WP_Error( 'wma_invalid_term_name', 'Term name cannot be empty.' );
	}

	// Le nom ne doit pas déjà exister dans cette taxonomie.
	$existing = get_term_by( 'name', $name, $taxonomy );
	if ( $existing && ! is_wp_error( $existing ) ) {
		return new WP_Error(
			'wma_term_exists',
			sprintf(
				'Term "%s" already exists in taxonomy "%s" (term_id %d). Use ' . wma_category() . '/update-term to modify it.',
				$name,
				$taxonomy,
				(int) $existing->term_id
			)
		);
	}

	$args = array();
	if ( ! empty( $input['slug'] ) ) {
		$args['slug'] = sanitize_title( (string) $input['slug'] );
	}
	if ( array_key_exists( 'description', (array) $input ) ) {
		$args['description'] = wma_kses_content( (string) $input['description'] );
	}
	if ( ! empty( $input['parent'] ) ) {
		$parent_id = absint( $input['parent'] );
		$tax_obj  = get_taxonomy( $taxonomy );
		if ( ! $tax_obj || ! $tax_obj->hierarchical ) {
			return new WP_Error(
				'wma_taxonomy_not_hierarchical',
				sprintf( 'Taxonomy "%s" is not hierarchical: the parent parameter is not allowed.', $taxonomy )
			);
		}
		if ( ! get_term_by( 'id', $parent_id, $taxonomy ) ) {
			return new WP_Error(
				'wma_parent_not_found',
				sprintf( 'Parent term %d does not exist in taxonomy "%s".', $parent_id, $taxonomy )
			);
		}
		$args['parent'] = $parent_id;
	}

	// Champs personnalisés ACF : validation AVANT création (liste blanche).
	$acf_error = wma_validate_acf_fields( $input['fields'] ?? null, 'taxonomy', $taxonomy );
	if ( is_wp_error( $acf_error ) ) {
		return $acf_error;
	}

	$result = wp_insert_term( $name, $taxonomy, $args );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$term_id = (int) $result['term_id'];
	$term    = get_term_by( 'id', $term_id, $taxonomy );

	$applied = wma_apply_acf_fields( $input['fields'] ?? null, 'term_' . $term_id );

	return array(
		'success'        => true,
		'term_id'        => $term_id,
		'taxonomy'       => $taxonomy,
		'name'           => (string) ( $term ? $term->name : $name ),
		'slug'           => (string) ( $term ? $term->slug : '' ),
		'fields_applied' => $applied,
	);
}

/**
 * site/update-term — met à jour un terme, taxonomie vérifiée.
 *
 * @param array $input {taxonomy, term_id, name?, slug?, description?, parent?}.
 * @return array|WP_Error
 */
function wma_exec_update_term( $input = array() ) {
	$taxonomy = (string) ( $input['taxonomy'] ?? '' );
	$term_id  = absint( $input['term_id'] ?? 0 );

	if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
		return new WP_Error(
			'wma_invalid_taxonomy',
			'Invalid taxonomy. Allowed: ' . implode( ', ', wma_taxonomies() )
		);
	}

	$term = get_term_by( 'id', $term_id, $taxonomy );

	if ( ! $term || is_wp_error( $term ) ) {
		return new WP_Error(
			'wma_term_not_found',
			sprintf( 'Term %d not found in taxonomy "%s".', $term_id, $taxonomy )
		);
	}

	$args = array();

	if ( ! empty( $input['name'] ) ) {
		$new_name = sanitize_text_field( (string) $input['name'] );

		// Garde-fou : pas de collision avec un autre terme de la même taxonomie.
		if ( $new_name !== $term->name ) {
			$existing = get_term_by( 'name', $new_name, $taxonomy );
			if ( $existing && ! is_wp_error( $existing ) && (int) $existing->term_id !== $term_id ) {
				return new WP_Error(
					'wma_term_exists',
					sprintf(
						'Cannot rename: term "%s" (term_id %d) already exists in taxonomy "%s".',
						$new_name,
						(int) $existing->term_id,
						$taxonomy
					)
				);
			}
		}

		$args['name'] = $new_name;
	}
	if ( ! empty( $input['slug'] ) ) {
		$args['slug'] = sanitize_title( (string) $input['slug'] );
	}
	if ( array_key_exists( 'description', (array) $input ) ) {
		$args['description'] = wma_kses_content( (string) $input['description'] );
	}
	if ( array_key_exists( 'parent', (array) $input ) ) {
		$parent_id = absint( $input['parent'] );
		$tax_obj  = get_taxonomy( $taxonomy );
		if ( ! $tax_obj || ! $tax_obj->hierarchical ) {
			return new WP_Error(
				'wma_taxonomy_not_hierarchical',
				sprintf( 'Taxonomy "%s" is not hierarchical: the parent parameter is not allowed.', $taxonomy )
			);
		}
		if ( 0 !== $parent_id ) {
			if ( $parent_id === $term_id ) {
				return new WP_Error( 'wma_invalid_parent', 'A term cannot be its own parent.' );
			}
			$parent = get_term_by( 'id', $parent_id, $taxonomy );
			if ( ! $parent || is_wp_error( $parent ) ) {
				return new WP_Error(
					'wma_parent_not_found',
					sprintf( 'Parent term %d does not exist in taxonomy "%s".', $parent_id, $taxonomy )
				);
			}
		}
		$args['parent'] = $parent_id;
	}

	if ( empty( $args ) && empty( $input['fields'] ) ) {
		return new WP_Error(
			'wma_nothing_to_update',
			'Nothing to update: provide at least one field among name, slug, description, parent, or ACF fields.'
		);
	}

	if ( ! empty( $args ) ) {
		$result = wp_update_term( $term_id, $taxonomy, $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
	} else {
		$result = array( 'term_id' => $term_id );
	}

	$applied = wma_apply_acf_fields( $input['fields'] ?? null, 'term_' . (int) $result['term_id'] );

	return array(
		'success'        => true,
		'term_id'        => (int) $result['term_id'],
		'taxonomy'       => $taxonomy,
		'fields_applied' => $applied,
	);
}

/**
 * site/delete-term — supprime un terme, avec garde-fou d'usage.
 *
 * Refuse la suppression si le terme est encore assigné à des contenus
 * (count > 0), sauf si force=true est explicitement fourni.
 *
 * @param array $input {taxonomy, term_id, force?}.
 * @return array|WP_Error
 */
function wma_exec_delete_term( $input = array() ) {
	$taxonomy = (string) ( $input['taxonomy'] ?? '' );
	$term_id  = absint( $input['term_id'] ?? 0 );

	if ( ! in_array( $taxonomy, wma_taxonomies(), true ) ) {
		return new WP_Error(
			'wma_invalid_taxonomy',
			'Invalid taxonomy. Allowed: ' . implode( ', ', wma_taxonomies() )
		);
	}

	$term = get_term_by( 'id', $term_id, $taxonomy );

	if ( ! $term || is_wp_error( $term ) ) {
		return new WP_Error(
			'wma_term_not_found',
			sprintf( 'Term %d not found in taxonomy "%s".', $term_id, $taxonomy )
		);
	}

	$force = ! empty( $input['force'] );

	// Garde-fou : refuser la suppression d'un terme encore assigné.
	if ( (int) $term->count > 0 && ! $force ) {
		return array(
			'success'  => false,
			'term_id'  => $term_id,
			'taxonomy' => $taxonomy,
			'status'   => 'refused',
			'message'  => sprintf(
				'Term "%s" (id %d, taxonomy "%s") is still assigned to %d content item(s). Deletion REFUSED. Use force=true to delete anyway (assignments are removed from contents, contents are NOT deleted).',
				$term->name,
				$term_id,
				$taxonomy,
				(int) $term->count
			),
		);
	}

	$result = wp_delete_term( $term_id, $taxonomy );

	if ( ! $result || is_wp_error( $result ) ) {
		$error = is_wp_error( $result ) ? $result : new WP_Error( 'wma_delete_failed', "Failed to delete term {$term_id}." );
		return $error;
	}

	return array(
		'success'  => true,
		'term_id'  => $term_id,
		'taxonomy' => $taxonomy,
		'status'   => 'deleted',
		'message'  => sprintf( 'Term "%s" (id %d) deleted from taxonomy "%s"%s.', $term->name, $term_id, $taxonomy, $force && (int) $term->count > 0 ? ' (was assigned to ' . (int) $term->count . ' content item(s))' : '' ),
	);
}