# FileBird Admin Shortcuts

Version actuelle : **1.1.0**

Extension WordPress indépendante (développée par [Hylbee](https://hylbee.com/)) qui ajoute un ou plusieurs boutons dans le menu d’administration. Chaque bouton peut pointer vers :

- un dossier FileBird de la médiathèque ;
- une autre page de l’administration, par exemple `options-general.php?page=democracy-poll` ;
- une URL du site ou une URL externe en http(s).

## Installation

1. Compresser le dossier `filebird-admin-shortcuts` en ZIP (ou utiliser le fichier `filebird-admin-shortcuts.zip` fourni).
2. Dans WordPress : **Extensions > Ajouter une extension > Téléverser une extension**.
3. Sélectionner le ZIP, installer puis activer.
4. Aller dans **Réglages > Raccourcis FileBird**.
5. Cliquer sur **+ Ajouter un raccourci**, choisir le type de destination, renseigner le libellé et la cible, puis enregistrer.

## Configuration d’un raccourci

| Champ | Description |
| --- | --- |
| Libellé | Texte affiché dans le menu (ex. « Espaces Élus » ou « Democracy Poll »). |
| Type | **Dossier FileBird** ou **Lien personnalisé**. |
| Dossier FileBird | Dossier cible dans la médiathèque. Les sous-dossiers sont indentés. |
| Lien personnalisé | `options-general.php?page=democracy-poll`, `/une-page/` ou `https://example.com`. |
| Icône | Icône Dashicons. L’aperçu suit le rendu exact du menu WordPress, y compris les SVG de WordPress 7.2+. |
| Capacité | Capacité WordPress requise. Pour un dossier FileBird, `upload_files` est aussi nécessaire. |
| Position | Position dans le menu. `11` = juste après « Médias » ; `25` = après « Pages/Commentaires » selon l’installation. |
| Actif | Permet de masquer le bouton sans le supprimer. |

## Fonctionnement

Pour un dossier FileBird, le bouton redirige vers `upload.php` avec le dossier demandé. En mode grille, un script attend le rendu de l’arbre FileBird, déplie les parents si nécessaire et sélectionne le dossier. En mode liste, FileBird gère nativement la sélection via son paramètre `fbv`.

Pour un lien personnalisé, le bouton redirige vers la page ou l’URL configurée. Les chemins relatifs sont interprétés depuis l’administration, les chemins commençant par `/` depuis la racine du site, et les URL http(s) sont acceptées telles quelles.

Si une destination n’est plus valide, le bouton est masqué du menu et signalé dans les réglages.

## Prérequis

- WordPress 6.0+
- PHP 7.4+
- FileBird (Lite ou Pro) actif uniquement pour les raccourcis de type dossier FileBird. Les liens personnalisés fonctionnent sans FileBird.

## Correction de l’enregistrement

La version 1.1.0 corrige le problème où le tableau restait vide après enregistrement. WordPress peut appeler deux fois le callback d’assainissement lors du premier enregistrement (`update_option()` puis `add_option()`). L’ancien code exigeait un champ marqueur qui disparaissait au second passage, ce qui renvoyait l’ancienne valeur vide. Le callback est désormais idempotent et les notifications d’erreur sont dédupliquées.

## Structure

```text
filebird-admin-shortcuts/
├── filebird-admin-shortcuts.php
├── includes/
│   ├── class-fbas-filebird.php
│   ├── class-fbas-shortcuts.php
│   ├── class-fbas-settings.php
│   └── class-fbas-assets.php
├── assets/
│   ├── css/settings.css
│   └── js/
│       ├── settings.js
│       └── media-folder.js
├── languages/
├── readme.txt
└── uninstall.php
```

## Licence

GPL-2.0-or-later. Voir le fichier [LICENSE](LICENSE).
