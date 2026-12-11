=== FileBird Admin Shortcuts ===
Contributors: hylbee
Tags: filebird, media, admin menu, shortcuts, links
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ajoute des raccourcis dans le menu d’administration vers des dossiers FileBird ou des liens personnalisés.

== Description ==

FileBird Admin Shortcuts permet de créer un ou plusieurs boutons dans la navigation du backoffice WordPress. Chaque bouton peut ouvrir :

* un dossier FileBird de la médiathèque ;
* une autre page de l’administration, par exemple `options-general.php?page=democracy-poll` ;
* une URL du site ou une URL externe en http(s).

Développé par [Hylbee](https://hylbee.com/). Extension indépendante, non affiliée à Ninja Team.

Fonctionnalités :

* Autant de raccourcis que nécessaire.
* Deux types de destination : dossier FileBird ou lien personnalisé.
* Choix du dossier FileBird dans une liste hiérarchique.
* Libellé, icône Dashicons, capacité et position personnalisables.
* Activation/désactivation de chaque raccourci.
* Ouverture directe du dossier dans la médiathèque, avec sélection automatique dans l’arbre FileBird.
* Compatibilité avec les modes grille et liste de la médiathèque.
* Aperçu des icônes aligné sur le rendu du menu WordPress, y compris les icônes SVG de WordPress 7.2+.

== Installation ==

1. Téléversez le dossier `filebird-admin-shortcuts` dans `wp-content/plugins/`, ou installez le fichier ZIP depuis « Extensions > Ajouter ».
2. Activez l’extension.
3. Allez dans « Réglages > Raccourcis FileBird ».
4. Cliquez sur « + Ajouter un raccourci ».
5. Choisissez le type de destination, renseignez le libellé et la cible.
6. Enregistrez. Le bouton apparaît dans le menu d’administration, généralement juste après « Médias » si la position est 11.

== Configuration ==

* **Libellé** : texte affiché dans le menu.
* **Type** :
  * **Dossier FileBird** : ouvre un dossier de la médiathèque.
  * **Lien personnalisé** : ouvre une page interne, une URL du site ou une URL externe.
* **Dossier FileBird** : dossier cible. Les sous-dossiers sont indentés dans la liste.
* **Lien personnalisé** : par exemple `options-general.php?page=democracy-poll`, `/une-page/` ou `https://example.com`.
* **Icône** : icône Dashicons affichée dans le menu. L’aperçu utilise le même rendu que WordPress, y compris les SVG de la 7.2.
* **Capacité** : capacité WordPress requise pour voir le bouton. Pour un dossier FileBird, l’utilisateur doit aussi pouvoir accéder à la médiathèque (`upload_files`). Pour un lien, utilisez la capacité requise par la page cible.
* **Position** : position dans le menu. `11` place le bouton juste après « Médias » (position 10) ; `25` le place après « Pages/Commentaires » selon l’installation.
* **Actif** : permet de masquer temporairement un raccourci sans le supprimer.

== Comment ça fonctionne ==

Pour un dossier FileBird, le raccourci redirige vers `upload.php` avec les paramètres `fbv` et `fbv_folder`. FileBird utilise `fbv` pour filtrer les médias. Un script léger attend le rendu de l’arbre FileBird, déplie les dossiers parents si besoin, puis sélectionne le dossier cible. En mode liste, FileBird gère nativement la sélection via `fbv`.

Pour un lien personnalisé, le raccourci redirige vers l’URL configurée. Les chemins relatifs sont interprétés depuis l’administration (`options-general.php?page=…`), les chemins commençant par `/` depuis la racine du site, et les URL http(s) sont acceptées telles quelles.

Si un dossier ou un lien n’est plus valide, le raccourci est masqué du menu et signalé dans les réglages.

== FAQ ==

= Faut-il FileBird Pro ? =

Non, FileBird Lite suffit. L’extension lit la table `{prefix}fbv` de FileBird. Les raccourcis de type lien personnalisé fonctionnent même sans FileBird.

= Puis-je créer plusieurs boutons vers le même dossier ? =

Oui, il suffit de créer plusieurs raccourcis avec des libellés différents.

= Puis-je pointer vers n’importe quelle page ? =

Oui. Les pages internes de l’administration, les URL du site et les URL externes en http(s) sont acceptées.

= Le dossier a été renommé, le raccourci fonctionne-t-il toujours ? =

Oui : le raccourci pointe vers l’identifiant du dossier, pas vers son nom. Le nom est conservé en secours si l’identifiant n’est plus disponible.

= Le bouton n’apparaît pas =

Vérifiez que le raccourci est actif, que la cible existe encore et que votre utilisateur possède la capacité renseignée. Pour un dossier FileBird, il faut aussi la capacité `upload_files`.

= Pourquoi l’aperçu de l’icône a-t-il changé avec WordPress 7.2 ? =

WordPress 7.2 remplace certaines Dashicons par des SVG dans le menu. L’aperçu du plugin utilise la même API et affiche donc désormais exactement le même rendu que le menu.

== Changelog ==

= 1.1.0 =
* Ajout des raccourcis de type lien personnalisé (page interne, URL du site ou URL externe).
* Aperçu des icônes aligné sur le rendu SVG de WordPress 7.2+.
* Correction de l’enregistrement : le callback d’assainissement est désormais idempotent et compatible avec le double appel de WordPress lors du premier enregistrement.
* Notifications d’erreur dédupliquées.

= 1.0.0 =
* Version initiale.
* Page de réglages avec raccourcis multiples.
* Redirection vers le dossier FileBird et sélection automatique dans l’arbre.
