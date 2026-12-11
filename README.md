# WP MCP Abilities

Connecteur MCP **100 % générique** pour sites WordPress : **un seul fichier** `wp-mcp-abilities.php`, **zéro configuration**. Les types de contenus, taxonomies et descriptions sont **découverts dynamiquement** — utilisable sur n'importe quel site WordPress, idéal avec des custom post types et champs personnalisés ACF.

> **Un fichier, aucun réglage par site.** Déployé tel quel sur tous les sites, il s'adapte automatiquement aux contenus réels de chacun : post types et taxonomies publics, descriptions ACF comprises. Un CPT ajouté dans ACF devient immédiatement utilisable par les agents IA.

---

## Dépendances

| Dépendance | Rôle |
|---|---|
| **WordPress 6.9+** | Fournit l'**Abilities API** native (`wp_register_ability`, hooks `wp_abilities_api_init` / `wp_abilities_api_categories_init`) |
| **[mcp-adapter](https://github.com/WordPress/mcp-adapter)** (plugin officiel WordPress) | Expose les abilities via le protocole **MCP** (tools HTTP/STDIO, serveur par défaut) — doit être installé **et activé** |
| **ACF** | Enregistre les custom post types et taxonomies découverts par le connecteur + expose les champs personnalisés (support conditionnel : sans ACF, aucune erreur, aucun champ exposé) |

Serveur MCP (identique sur tous les sites) :

```
https://{domaine-du-site}/wp-json/mcp/mcp-adapter-default-server
```

Les abilities sont visibles via les méta-tools du serveur par défaut : `mcp-adapter/discover-abilities`, `get-ability-info`, `execute-ability`. Toute ability doit porter `meta.mcp.public = true` pour être exposée — géré automatiquement par ce fichier.

## Découverte automatique

Aucune liste à maintenir, aucun domaine à déclarer :

| Découverte | Règle |
|---|---|
| **Types de contenus** | Tous les post types publics avec interface (`public` + `show_ui`), `attachment` exclu. Les types internes (`wp_block`, `acf-field`, templates…) sont exclus d'office (`public => false`) |
| **Taxonomies** | Toutes les taxonomies publiques avec interface — **tous les termes** sont donc listables (`category`, `post_tag`, taxonomies ACF…) |
| **Description des post types** | La description de chaque type (définie dans **ACF** ou `register_post_type`) est exposée par `site/list-post-types` (champ `description`) **et** reprise dans le texte de contexte injecté dans les descriptions des abilities |
| **Type par défaut** | `post` s'il est disponible, sinon le premier type détecté |

Chaque résultat de lecture porte `type` (slug) et `type_label` (label lisible), quel que soit le site.

## Champs personnalisés (ACF)

Support **conditionnel** : sans ACF, le connecteur ignore simplement les champs personnalisés (aucune erreur, aucun paramètre exposé en pratique).

| Surface | Comportement |
|---|---|
| `site/get-post` | Ajoute `fields` : valeurs ACF du contenu, formatées selon les réglages des champs |
| `site/list-post-types` / `site/list-taxonomies` | Ajoutent `acf_fields` par type/taxonomie : inventaire `name`, `label`, `type`, `required` |
| `site/list-terms` | `include_fields=true` ajoute `fields` par terme (off par défaut — payload plus lourd) |
| `site/create-post` / `site/update-post` | Paramètre d'entrée `fields` (objet `name => value`), appliqué via `update_field()` |
| `site/create-term` / `site/update-term` | Paramètre d'entrée `fields`, appliqué via `update_field( 'term_X' )` |

**Liste blanche stricte** : un nom de champ non déclaré dans ACF pour le type/la taxonomie visé(e) est refusé, avec la liste des champs valides dans le message d'erreur — l'agent ne peut pas créer de metas orphelins. La validation a lieu **avant** toute écriture : rien n'est créé à moitié si un champ est inconnu.

```json
{
  "title": "Nouvelle étude de cas",
  "type": "projets",
  "fields": { "client": "Acme", "annee": 2026 }
}
```

Le retour des écritures inclut `fields_applied` (liste des champs appliqués). Les valeurs suivent les **formats de retour ACF** configurés sur le site (un champ image réglé sur « ID » renvoie un ID, sur « array » un tableau avec l'URL, etc.).

## Les 26 abilities

Préfixe / catégorie neutre : **`site`** — identique sur tous les sites.

| Ability | Type | Description |
|---|---|---|
| `site/list-post-types` | lecture | Types de contenus détectés : labels, descriptions, compteurs publiés, taxonomies attachées, inventaire `acf_fields` |
| `site/get-recent-posts` | lecture | Derniers contenus d'un type (filtre statut, 1–50) |
| `site/search-posts` | lecture | Recherche plein texte, filtrable par type (`any` par défaut) et par statut (`post_status` : publié par défaut, non publics réservés au rôle admin) |
| `site/get-post` | lecture | Détail d'un contenu par ID ou slug (contenu complet + `fields` ACF si actifs) |
| `site/get-post-blocks` | lecture | **Blocs Gutenberg indexés** d'un contenu (path, type, attributes, aperçu texte/HTML) — lecture seule, avant une mise à jour partielle |
| `site/search-post-content` | lecture | **Recherche** dans le contenu d'un item (mode `blocks` ou `raw`) — lecture seule, avec offsets et contexte |
| `site/get-post-content-window` | lecture | **Fenêtre borne** du contenu d'un item (offset explicite ou via ancre) — évite de tout relire |
| `site/list-post-revisions` | lecture | **Révisions** d'un contenu — historique des versions, lecture seule, droit d'édition requis (admin) |
| `site/get-post-revision` | lecture | Détail d'une **révision** par ID (lecture seule, contenu complet), droit d'édition requis |
| `site/get-media` | lecture | Médiathèque : URL, mime, dimensions, alt, légende, taille (pagination) |
| `site/upload-media` | écriture | Import d'un média : base64 (`data` + `filename`) ou URL distante (`url`, sideload serveur) — respecte les mimes autorisés et la taille max du site |
| `site/delete-media` | écriture | Suppression d'un média — **refusée** si l'ID n'est pas un média ; corbeille si activée, sinon définitive (`force=true` pour forcer) |
| `site/list-taxonomies` | lecture | Taxonomies publiques détectées, leurs types de contenus et inventaire `acf_fields` |
| `site/list-terms` | lecture | Termes d'une taxonomie publique (recherche + pagination) — `include_fields=true` pour les valeurs ACF de chaque terme |
| `site/create-post` | écriture | Création de contenu — `draft` par défaut, `parent_id`/`menu_order` pour les types hiérarchiques, `fields` pour les champs ACF, `lang`/`translations` pour Polylang (voir plus bas) |
| `site/update-post` | écriture | Mise à jour (title, content, status, slug, excerpt, parent_id, menu_order, `fields` ACF, `lang`/`translations` Polylang) |
| `site/update-post-block` | écriture | Mise à jour partielle d'un bloc Gutenberg par chemin (`path`, dry-run par défaut, hash obligatoire — attrs/content/replace_text) |
| `site/restore-post-revision` | écriture | Restauration d'une révision par ID (hash requis, dry-run par défaut) |
| `site/insert-post-block` | écriture | Insertion de blocs Gutenberg sans réécrire tout le document (dry-run par défaut) |
| `site/delete-post` | écriture | Suppression — `post_type` **REQUIS** (garde-fou anti-confusion) |
| `site/set-post-terms` | écriture | Assignation de termes (par IDs ou noms, ajout ou remplacement) |
| `site/get-post-meta` | lecture | Post meta brute d'un contenu, réglages de plugins inclus (CF7 `_messages`, `_mail`…) — **admin uniquement** |
| `site/update-post-meta` | écriture | Création/remplacement de post meta, `null` = suppression — **admin uniquement**, clés internes du cœur refusées |
| `site/create-term` | écriture | Création d'un terme (name, slug, description, parent, `fields` ACF) |
| `site/update-term` | écriture | Mise à jour d'un terme (taxonomie vérifiée, `fields` ACF) |
| `site/delete-term` | écriture | Suppression d'un terme — **refusée** si encore assigné (sauf `force=true`) |

## Multilingue (Polylang, optionnel)

Quand **Polylang** est actif, `site/create-post` et `site/update-post` acceptent deux paramètres supplémentaires :

- **`lang`** (string) : code langue Polylang du contenu, ex. `"en"`. Validé contre `pll_languages_list()` (refus explicite si inconnu) — la validation se fait **avant** l'écriture sur create comme sur update.
- **`translations`** (objet `langue => post ID`) : rattache le contenu à son groupe de traductions. C'est la carte **complète** du groupe : le contenu courant est ajouté automatiquement sous sa langue effective (passer `lang` d'abord). Attention : un appel ultérieur avec une carte différente **remplace** le groupe existant.

La réponse de create/update renvoie toujours `lang` (code effectif, vide si Polylang inactif) et `translations` (carte courante) — l'agent peut vérifier le lien sans re-lecture.

Sans Polylang : `lang` est refusé avant écriture avec une erreur explicite (`wma_polylang_missing`), `translations` n'est pas appliqué. Les taxonomies internes de Polylang (`language`, `post_translations`) ne sont pas exposées via `site/set-post-terms`.

## Garde-fous (anti-incident IA)

Hérités de l'incident v3 (un agent avait supprimé des contenus du mauvais type) et généralisés :

- Chaque résultat de lecture porte `type` (slug) **et** `type_label` (lisible) — l'agent doit les vérifier.
- `site/list-post-types` documente les types du site, avec leur description et leur nombre de contenus publiés.
- `site/delete-post` refuse la suppression si le `post_type` fourni ne correspond pas au type réel ; `site/update-post` vérifie le type si fourni.
- `site/delete-term` refuse la suppression d'un terme encore assigné à des contenus (`force=true` pour forcer).
- `site/delete-media` refuse tout ID qui n'est pas un média (`attachment`) : impossible de supprimer un contenu via l'outil média.
- Écriture des champs ACF : liste blanche stricte — seuls les champs déclarés pour le type/la taxonomie sont acceptés, validation avant toute écriture.
- **Révisions** : `site/list-post-revisions` et `site/get-post-revision` (lecture seule, droit d'édition requis). Permet de relire l'historique d'un contenu pour re-publier une version antérieure **via un `update-post` explicite** — aucun rollback automatique. Disponibilité = support `revisions` du post type (souvent désactivé dans ACF via *Advanced → Revisions*).
- Contenus non publiés **réservés au rôle admin** (filtre `wma_nonpublic_roles`) : lecture (`get-post`), listing (`get-recent-posts`), recherche (`search-posts` via `post_status`) et écriture (`update-post`, `delete-post`, `set-post-terms`) d'une cible non publiée — les capabilities `edit_posts`/`edit_post` d'un éditeur ne suffisent plus via le connecteur.
- Publication directe refusée sans la capability dédiée au type (`publish_posts`) ; création en `draft` par défaut.
- `parent_id` uniquement pour les types **hiérarchiques** (parent de même type requis) ; `menu_order` ignoré sur les types non concernés.
- Les types **sans éditeur** (supports sans `editor`) stockent automatiquement le paramètre `content` dans l'extrait.
- Le core WP valide les entrées **et** les sorties contre les schémas JSON (`rest_validate_value_from_schema`) : les callbacks retournent exactement les structures déclarées.

## Sécurité

Toutes les abilities exigent un utilisateur **connecté** + la capability adaptée :

| Opération | Vérification |
|---|---|
| Lecture (posts, types, taxonomies) | `read` ; rôle admin pour les statuts non publiés |
| Médiathèque (lire / importer) | `upload_files` |
| Supprimer un média | `delete_post` (sur le média ciblé) |
| Créer | `edit_posts` + `publish_posts` si `publish` |
| Mettre à jour | `edit_post` (sur le contenu ciblé) ; rôle admin pour les statuts non publiés |
| Supprimer | `delete_post` (sur le contenu ciblé) ; rôle admin pour les statuts non publiés |
| Termes | capabilities dédiées de la taxonomie : `assign_terms`, `manage_terms`, `edit_terms`, `delete_terms` |

L'exposition MCP (`meta.mcp.public = true`) ne contourne aucune permission : chaque exécution repasse par le `permission_callback`.

Lectures **status-aware** : un contenu non publié (brouillon, privé, pending) n'est lisible que par un compte capable de l'éditer — `get-post` exige `edit_post` sur le contenu ciblé, et `get-recent-posts` exige `edit_posts` pour tout statut ≠ `publish`.

**Contenus non publics — réservés au rôle admin (v5.6)** : un contenu non publié (brouillon, privé, pending, programmé…) n'est ni découvrable ni éditable par un autre rôle, quelle que soit sa capability `edit_posts`/`edit_post` :

- lecture : `get-post` refuse tout statut ≠ `publish` — avec le **404 générique** (indiscernable d'un contenu inexistant : pas de divulgation d'existence, de statut ni de type ; le slug public est prioritaire sur tout brouillon homonyme) ;
- listing/recherche : `get-recent-posts` et `search-posts` refusent tout statut ≠ `publish` (`search-posts` accepte désormais le paramètre `post_status` — `publish` par défaut, le comportement public reste identique) ;
- écriture sur une cible non publiée : `update-post`, `delete-post` et `set-post-terms` sont refusés ;
- création non publique : `create-post` refuse les statuts `draft`/`pending`/`private` aux non-admins (sinon ils créeraient des brouillons qu'ils ne pourraient plus relire ni éditer) ;
- bascule de statut : `update-post` refuse de passer un contenu vers `draft`/`pending`/`private` (un non-admin ne peut pas dépublier via le connecteur).

Pour élargir la liste des rôles autorisés (ex. un rôle technique dédié), filtrer `wma_nonpublic_roles`.

**Types de contenus non publics — réservés aux mêmes comptes (v5.6.1)** : les types de contenus *non publics* avec interface — typiquement les formulaires Contact Form 7 (`wpcf7_contact_form`) ou les CPT internes de plugins — sont désormais découvrables et éditables via le connecteur, mais **uniquement** par les comptes autorisés à consulter les contenus non publics (rôle admin par défaut, filtre `wma_nonpublic_roles`) :

- `list-post-types` : ces types apparaissent avec `"non_public": true` (absents pour les autres comptes) ;
- lecture : `get-post`, `get-recent-posts` et `search-posts` acceptent ces types (recherche limitée au titre et au contenu du post — pas la méta des plugins) ;
- écriture : `create-post`, `update-post`, `delete-post` et `set-post-terms` fonctionnent sur ces types ;
- les enums `type`/`post_type` disparaissent des schémas : le garde-fou d'exécution `wma_post_type_gate()` valide le type demandé (refus explicite pour les comptes non autorisés) ;
- `attachment` reste réservé aux abilities médias dédiées ; `acf-field` (champ enfant d'un groupe ACF) reste exclu — ajustable via le filtre `wma_nonpublic_post_types` ;
- tout type **hors liste exposée** — `revision`, `nav_menu_item`, types internes sans interface, ou retiré via les filtres — est refusé par `wma_post_type_gate()` : sans ce garde, leurs contenus (statut `inherit`/`publish`) seraient lisibles et contourneraient tous les garde-fous ; sur `get-post`, même les comptes autorisés reçoivent le 404 générique sur ces types ;
- détection **v5.6.2** : tout type non public est exposé (aux comptes autorisés) sauf types techniques explicitement exclus (révisions, menus, customizer, FSE, RGPD, `acf-field`…) — le filtre `show_ui` seul était trop étroit : Contact Form 7 (type **sans** `show_ui`, interface d'admin maison) et Flamingo (`flamingo_inbound` = messages reçus des formulaires) sont donc couverts ; filtre `wma_nonpublic_post_types` pour retirer ou ajouter.

⚠️ Périmètre réel d'édition : un type non public n'a pas toujours les mêmes structures qu'un post classique. Pour Contact Form 7 par exemple, le corps du formulaire vit dans `post_content` (éditable via `update-post`), tandis que les messages de confirmation (`_messages`) et les réglages mails (`_mail`) vivent en *post meta* — lisibles et éditables depuis la v5.7 via `get-post-meta` / `update-post-meta` (réécrire l'objet **complet**, cf. ci-dessous).

**Post meta brute — admin uniquement (v5.7)** : `site/get-post-meta` et `site/update-post-meta` lisent et écrivent la post meta de n'importe quel contenu exposé — y compris les réglages de plugins stockés en méta (messages de confirmation Contact Form 7 `_messages`, réglages mails `_mail`…). Réservées aux comptes autorisés aux contenus non publics (rôle admin par défaut). Garde-fous : type de contenu exposé exigé, clés de comptabilité du cœur refusées (`_edit_lock`, `_wp_old_slug`… — filtre `wma_protected_post_meta_keys`), valeur `null` pour supprimer une clé. **Toujours lire d'abord via `get-post-meta` puis réécrire l'objet complet** (ex. toute la map `_messages`) : `update_post_meta` remplace la valeur entière d'une clé.

Import média par URL : schémas http(s) uniquement, hôte **public** requis (plages privées/boucle locale/réservées refusées avant tout téléchargement) — désactivable via le filtre `wma_allow_url_sideload`. La garde couvre une résolution DNS (pas le DNS rebinding) : pour un cloisonnement strict, désactiver le sideload.

Anonyme : le serveur MCP répond **401 dès le handshake** (`initialize` inclus) — aucune découverte ni exécution sans authentification WordPress (vérifié sur site réel).

Filtrage kses aligné sur le cœur : `wp_kses_post()` n'est appliqué aux contenus (`site/create-post` / `site/update-post`) et aux descriptions de termes (`site/create-term` / `site/update-term`) **que pour les comptes sans** la capability `unfiltered_html`. Les admins conservent via MCP le même périmètre de balisage que depuis l'éditeur d'admin (SVG inline des blocs `wp:html`, iframes…).

## Filtres (optionnels)

Sans toucher au fichier, un petit snippet `mu-plugin` peut ajuster un site particulier :

| Filtre | Rôle | Défaut |
|---|---|---|
| `wma_category` | Préfixe/catégorie des abilities (utile en cas de collision) | `site` |
| `wma_post_types` | Restreindre/étendre les types de contenus exposés | tous les post types publics avec UI |
| `wma_taxonomies` | Restreindre/étendre les taxonomies exposées | toutes les taxonomies publiques avec UI |
| `wma_types_description` | Remplacer le texte de contexte des agents | auto-généré depuis labels + descriptions |
| `wma_allow_url_sideload` | Désactiver l'import média par URL distante (anti-SSRF strict) | `true` |
| `wma_nonpublic_roles` | Rôles autorisés à consulter et éditer les contenus non publiés via le connecteur | `administrator` |
| `wma_nonpublic_post_types` | Types de contenus NON publics (formulaires, CPT internes) ajoutés aux types exposés, pour les comptes autorisés ci-dessus | post types non publics, sauf blacklist technique |
| `wma_protected_post_meta_keys` | Clés de post meta interdites via `update-post-meta` | clés internes du cœur (`_edit_lock`, `_wp_old_slug`…) |

```php
// Ex. masquer le type « post » sur un site de documentation :
add_filter( 'wma_post_types', function ( $types ) {
    return array_values( array_diff( $types, array( 'post' ) ) );
} );
```

## Installation

### Prérequis

| Élément | Détail |
|---|---|
| WordPress **6.9+** | Fournit l'**Abilities API** native (sinon les abilities ne s'enregistrent pas — le fichier reste silencieux) |
| Plugin **mcp-adapter** | [WordPress/mcp-adapter](https://github.com/WordPress/mcp-adapter) — **requis** : ce connecteur ne fait qu'enregistrer des abilities, c'est mcp-adapter qui les expose via le protocole MCP |
| **ACF** (optionnel) | Active la lecture/écriture des champs personnalisés ; sans ACF, aucune erreur, aucun champ exposé |
| PHP **7.4+** | — |

### 1. Installer et activer le plugin mcp-adapter

- **Depuis l'admin WordPress** : `Extensions → Ajouter` → chercher **MCP Adapter** → Installer → **Activer** ;
- ou **depuis GitHub** : [WordPress/mcp-adapter](https://github.com/WordPress/mcp-adapter) → installer le zip manuellement.

Sans ce plugin actif, `wp-mcp-abilities.php` reste inactif côté MCP : les abilities existent dans WordPress mais ne sont jamais exposées.

### 2. Déposer le connecteur en mu-plugin

Copier `wp-mcp-abilities.php` **tel quel** dans `wp-content/mu-plugins/` (créer le dossier s'il n'existe pas) :

```bash
cp wp-mcp-abilities.php {racine-du-site}/wp-content/mu-plugins/
```

Spécificités des mu-plugins :

- **aucune activation** : chargé automatiquement dès le dépôt du fichier ;
- **pas de mise à jour automatique** : mettre à jour = remplacer le fichier ;
- **pas de désactivation** : pour retirer le connecteur, supprimer le fichier.

Le fichier est **identique sur tous les sites** : la découverte automatique s'adapte aux contenus réels de chacun.

### 3. Créer la clé d'authentification (mot de passe d'application)

WordPress n'accepte les **mots de passe d'application** qu'en authentification **HTTP Basic** — jamais en `Bearer`. C'est la cause n° 1 d'échec de connexion (« Authentication failed ») avec n8n ou d'autres clients MCP qui proposent « Bearer auth » par défaut.

#### a. Créer la clé dans WordPress

Dans l'admin : `Utilisateurs → Profil` → section **Mots de passe d'application** → nommer la clé (ex. « n8n ») → **Ajouter une nouvelle clé**. WordPress affiche la clé **une seule fois** : 24 caractères groupés par 4, **espaces inclus** (format `xxxx xxxx xxxx xxxx xxxx xxxx`). Copier la clé **complète, espaces compris**.

#### b. Calculer l'en-tête HTTP Basic

Concaténer l'identifiant du compte et la clé avec un deux-points (`identifiant:clé`), puis encoder en base64 :

```bash
printf 'identifiant:mot-de-passe-application' | base64 -w0; echo
```

La chaîne obtenue est la **valeur** de l'en-tête. Pour un client qui ne gère pas l'auth Basic nativement (n8n…), on l'utilise via une credential **Header Auth** :

| Réglage | Valeur |
|---|---|
| Transport | **Streamable HTTP** (un `GET` simple renvoie 405 : le serveur n'accepte que le POST JSON-RPC) |
| URL | `https://{domaine}/wp-json/mcp/mcp-adapter-default-server` |
| Credential | **Header Auth** (pas « Bearer auth ») |
| Header | `Authorization` |
| Value | `Basic <sortie du base64 ci-dessus>` — préfixe « Basic » + espace obligatoires |

#### c. Vérifier la clé avant de brancher le client

```bash
curl -s -o /dev/null -w "%{http_code}\n" -u "identifiant:mot-de-passe-application" \
  "https://{domaine}/wp-json/wp/v2/users/me"    # 200 = clé valide ; 401 = clé ou format invalide
```

Une fois branché, le client voit trois **méta-tools** : `mcp-adapter/discover-abilities` (liste), `mcp-adapter/get-ability-info` (détail), `mcp-adapter/execute-ability` (exécution). C'est le fonctionnement normal du mcp-adapter : les 16 abilities `site/…` s'utilisent **via ces méta-tools**, pas comme des tools séparés — une liste de 3 tools côté client est donc le comportement attendu.

> **Hygiène de la clé** : si elle a été collée en clair quelque part (ticket, chat…), la **révoquer** et en générer une nouvelle (`Utilisateurs → Profil → Mots de passe d'application`), puis refaire la credential du client avec la même méthode.

### 4. Vérifier l'installation

1. `mcp-adapter/discover-abilities` → les **16 abilities `site/…`** doivent apparaître (catégorie « Site Content »).
2. Exécuter `site/list-post-types` → doit lister les types du site **avec leurs descriptions** (+ inventaire `acf_fields` si ACF actif).
3. Test d'écriture complet : `site/create-post` en `draft` (avec un `fields` ACF), vérifier dans l'admin, puis `site/delete-post` avec le bon `post_type`.

En cas de notice « Ability category "site" is already registered », voir la section [Dépannage](#dépannage).

## Dépannage

### Notice « Ability category "site" is already registered »

Le registre des catégories d'abilities est **global** : si la catégorie `site` est déclarée deux fois dans la même requête, WP 6.9 émet un `_doing_it_wrong`. Le connecteur v5.2.1 est protégé des deux causes :

1. **Double chargement du fichier** (deux copies `.php` dans `mu-plugins/`, ou inclusion par un thème/plugin) — neutralisé par la constante `WMA_VERSION` : une seconde copie s'arrête immédiatement.
2. **Collision avec un autre composant** qui déclarerait aussi `site` — neutralisé par la garde `wp_has_ability_category()` : le connecteur ne redéclare pas, ses abilities rejoignent la catégorie existante (renommables via le filtre `wma_category` au besoin).

Le plugin mcp-adapter n'utilise que la catégorie `mcp-adapter` — il ne peut pas être le coupable. Pour identifier un éventuel autre déclarant sur le site :

```bash
ls -la wp-content/mu-plugins/                                   # copies en double ?
wp plugin list --status=must-use                                # mu-plugins chargés
grep -rn "wp_register_ability_category" wp-content/themes/ \
     wp-content/plugins/ wp-content/mu-plugins/ --include="*.php"   # qui déclare une catégorie ?
grep -rn "wp-mcp-abilities" wp-content/ --include="*.php" \
     | grep -v "mu-plugins/wp-mcp-abilities.php"                 # inclusion ailleurs ?
```

> Si un autre composant déclare `site` **après** le connecteur (les mu-plugins chargent en premier), c'est lui qui déclenche la notice : corriger côté coupable, ou renommer notre catégorie via `add_filter( 'wma_category', fn() => 'wma-content' );`.

### n8n : « Could not connect to your MCP server. Authentication failed. »

Presque toujours un problème d'authentification, dans cet ordre :

1. **Authentification Bearer utilisée** → WordPress n'accepte que l'auth **Basic** pour les mots de passe d'application : basculer sur une credential **Header Auth** avec `Authorization: Basic <base64 identifiant:clé>` (cf. [Créer la clé d'authentification](#3-créer-la-clé-dauthentification-mot-de-passe-dapplication)).
2. **Clé incomplète ou altérée** → les espaces de la clé font partie du secret : copier les 24 caractères tels qu'affichés, ou régénérer la clé.
3. **Transport SSE** au lieu de **Streamable HTTP** → le serveur par défaut du mcp-adapter n'accepte que le POST JSON-RPC.

Contrôle indépendant du client avec curl (attendu : `200`) : `curl -u "identifiant:clé" https://{domaine}/wp-json/wp/v2/users/me`.

## Arborescence

```
wp-mcp-abilities/
├── .gitignore                 ← exclut les références locales
├── README.md                 ← ce fichier
└── wp-mcp-abilities.php      ← connecteur générique v5.8 (à déployer)
```

## Historique

| Version | Fichier | Apport |
|---|---|---|
| v5.0 | `wp-mcp-abilities.php` | Factorisation en un fichier unique (config par domaine) |
| **v5.1** | **`wp-mcp-abilities.php`** | **Connecteur 100 % générique** : découverte automatique des types et taxonomies, descriptions ACF exposées, préfixe neutre unique `site/`, zéro configuration |
| **v5.2** | `wp-mcp-abilities.php` | + `site/upload-media` (base64 ou URL distante — garde-fous : taille max du site, mimes autorisés) et `site/delete-media` (garde-fou : l'ID doit être un média) |
| **v5.2.1** | `wp-mcp-abilities.php` | Fix anti-collision : garde `wp_has_ability_category()` avant l'enregistrement de la catégorie + anti double-chargement du fichier (constante `WMA_VERSION`) |
| **v5.3** | `wp-mcp-abilities.php` | **Champs personnalisés ACF** : lecture (`fields` dans get-post, inventaires `acf_fields`, `include_fields` sur list-terms) et écriture (`fields` sur create/update-post et create/update-term, liste blanche stricte) |
| **v5.4** | `wp-mcp-abilities.php` | **Durcissement sécurité** : lectures status-aware (les non-publiés ne sont lisibles que par qui peut les éditer), garde anti-SSRF sur l'import média par URL (http(s), hôte public) + filtre `wma_allow_url_sideload` |
| **v5.4.1** | `wp-mcp-abilities.php` | **Fix kses conditionnel** : `wp_kses_post()` n'est plus appliqué aux contenus (`create-post` / `update-post`) ni aux descriptions de termes (`create-term` / `update-term`) des comptes disposant de `unfiltered_html` (comportement du cœur) — un admin écrivant via MCP ne perd plus le markup hors liste blanche kses (SVG inline des blocs `wp:html`, iframes…) |
| **v5.5.0** | `wp-mcp-abilities.php` | **Support Polylang (optionnel)** : `lang` (code langue, validé contre `pll_languages_list()` avant écriture) et `translations` (groupe complet langue => ID) sur `create-post` / `update-post`, via `pll_set_post_language()` et `pll_save_post_translations()` ; réponses enrichies (`lang`, `translations`) |
| **v5.5.1** | `wp-mcp-abilities.php` | **Paramètre `date`** : date de publication sur `create-post` / `update-post` (ISO 8601 ou `YYYY-MM-DD HH:MM:SS` à l'heure du site) — `post_date` + `post_date_gmt`, validée avant écriture, dates du futur refusées ; réponses enrichies (`date`) |
| **v5.5.2** | `wp-mcp-abilities.php` | Fix critique : guillemets de fermeture restaurés dans les descriptions create/update-post (parse error introduit par v5.5.1) |
| **v5.6** | `wp-mcp-abilities.php` | **Contenus non publics pour le rôle admin** : `search-posts` accepte `post_status` (défaut `publish`) ; tout statut ≠ `publish` en lecture/recherche et toute cible non publiée en écriture (`update-post`, `delete-post`, `set-post-terms`) exige le rôle admin (filtre `wma_nonpublic_roles`) — les capabilities `edit_posts`/`edit_post` ne suffisent plus pour ces contenus |
| **v5.6.1** | `wp-mcp-abilities.php` | **Types de contenus non publics, admin-only (ex. formulaires Contact Form 7)** : découverte via `list-post-types` (`"non_public": true`) et lecture/écriture (`get-post`, `get-recent-posts`, `search-posts`, `create/update/delete-post`, `set-post-terms`) réservées aux comptes autorisés aux contenus non publics ; enums `type`/`post_type` remplacées par le garde-fou d'exécution `wma_post_type_gate()` ; `attachment` refusé hors abilities médias (filtre `wma_nonpublic_post_types`) — caveat CF7 : corps du formulaire et réglages en post meta, hors périmètre générique. **Revue sécurité intégrée** : types internes hors liste refusés par le garde (sinon lisibles via `inherit`/`publish`), `get-post` sans divulgation d'existence/statut/type (404 identique, slug public prioritaire), `create-post` refuse les statuts non publics aux non-admins (+ enum `private`), `update-post` refuse la bascule vers un statut non public |
| **v5.6.2** | `wp-mcp-abilities.php` | **Fix détection des types non publics** : « show_ui » seul était trop étroit — CF7 enregistre son type sans `show_ui` ni `show_in_menu` et restait invisible. Tout type non public est exposé aux comptes autorisés SAUF exclusion explicite des types techniques (révisions, menus, `custom_css`, customizer, FSE, RGPD, `acf-field`) ; `wpcf7_contact_form` **et** `flamingo_contact`/`flamingo_inbound` (messages reçus) deviennent lisibles/éditables par l'admin via le connecteur (filtre `wma_nonpublic_post_types` pour ajuster) |
| **v5.7** | `wp-mcp-abilities.php` | **Post meta brute (admin-only)** : + `site/get-post-meta` (lecture, filtre optionnel par clés) et `site/update-post-meta` (création/remplacement, `null` = suppression) — réglages de plugins stockés en méta enfin accessibles (messages de confirmation CF7 `_messages`, mails `_mail`…) ; permission = comptes autorisés aux contenus non publics, clés internes du cœur refusées (filtre `wma_protected_post_meta_keys`) |
| **v5.7.1** | `wp-mcp-abilities.php` | Fix `get-post-meta` : la méta structurée (tableaux sérialisés — CF7 `_messages`, `_mail`…) est explicitement désérialisée (`maybe_unserialize`) — l'appel interne à clé vide rendait des chaînes sérialisées brutes |
| **v5.8** | `wp-mcp-abilities.php` | + **historique des versions** : `site/list-post-revisions` (liste des révisions avec date/auteur/extrait/length/is_autosave, paramètre `enabled`, `posts_per_page`/`order`) et `site/get-post-revision` (détail complet d'une révision par ID) — lecture seule, `edit_post` requis, pas de rollback automatique ; availability dépend du support `revisions` du post type |
| **v5.9.0** | `wp-mcp-abilities.php` | + **lecture partielle du contenu** sans relire tout le document : `site/get-post-blocks` (arbre Gutenberg indexé, path stable, aperçu texte/HTML, count descendants, tronqué si besoin), `site/search-post-content` (recherche `blocks` ou `raw` avec offsets/contexte), `site/get-post-content-window` (tranche par offset ou par ancre) — tous en lecture seule pour un lecteur connecté (les contenus non publiés restent réservés à l'admin)
| **v5.9.1** | `wp-mcp-abilities.php` | + **écriture partielle par bloc** : `site/update-post-block` (cible par `path`, `attrs`/`content`/`replace_text`, `expected_content_hash` obligatoire, dry-run par défaut, `confirm=true` pour appliquer) — verrou anti-écrasement concurrent et `replace_text` exactement une occurrence
| **v5.10.0** | `wp-mcp-abilities.php` | + **restauration et insertion bornées** : `site/restore-post-revision`, `site/insert-post-block` — hash obligatoire, dry-run par défaut (26 abilities)
| **v5.10.1** | `wp-mcp-abilities.php` | Fix schémas d'entrée des 3 abilities révisions (`list-post-revisions`, `get-post-revision`, `restore-post-revision`) : l'entrée `enum` du champ `post_type` référençait `$post_types`, variable qui n'existe plus depuis v5.6.1 (enums retirées au profit du garde-fou d'exécution `wma_post_type_gate`) — warning PHP à chaque chargement ; l'enum est supprimée, le contrôle `post_type` reste effectué à l'exécution |

## Licence

Distribué sous licence **GPL-2.0-or-later** — voir [LICENSE](LICENSE).