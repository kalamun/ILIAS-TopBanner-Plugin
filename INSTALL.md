# Installation : plugin TopBanner (ILIAS 11)

Plugin d'interface (UserInterfaceHook, id `xtopbanner`). Il affiche une bannière en haut des cours, groupes, dossiers et catégories : titre, alignement, logo et jusqu'à 3 images en carrousel, une bannière par langue. Les sous-conteneurs héritent de la bannière de leur parent.

## Prérequis
- ILIAS 11.x, PHP 8.3 ou 8.4, avec les extensions PHP `zip`, `dom` et `fileinfo`.
- Fonctionne avec ou sans le skin dci. Avec le skin dci, la bannière s'insère dans la zone de couverture du cours.

## Installation
Depuis la racine d'ILIAS. **Le dossier doit s'appeler `TopBanner`.**

```bash
git clone -b ilias11 https://gitlab.dci.local/dci-dips/plugin-ilias/ilias-topbanner-plugin.git public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/TopBanner
```

```bash
composer dump-autoload
```

```bash
php cli/setup.php build
```

```bash
php cli/setup.php update
```

Ensuite, dans **Administration > Plugins** : sur la ligne **TopBanner**, faire Actions > Installer, puis Activer.

**`php cli/setup.php build` est obligatoire**, à l'installation comme à chaque mise à jour. Il enregistre :
- l'écouteur d'événements, qui copie la bannière avec le conteneur et la supprime à la suppression définitive ;
- la protection CSRF des formulaires.

Sans lui, la bannière s'affiche, mais n'est ni copiée ni nettoyée.

## Utilisation
1. Sur un cours, un groupe, un dossier ou une catégorie, avec le droit d'écriture : onglet **Contenu**, puis sous-onglet **Top Banner**.
2. Choisir la langue, puis renseigner titre, alignement, logo et images. Formats acceptés : png, jpg, gif, webp, 10 Mo maximum. Le SVG est refusé.
3. **Exporter / Importer** : archive ZIP des bannières du conteneur et de ses sous-conteneurs, pour les reporter ailleurs.

La bannière n'est affichée qu'aux utilisateurs qui ont le droit de lecture sur le conteneur.

## Configuration
Dans **Administration > Plugins > TopBanner > Configurer** : bouton **Nettoyer les bannières orphelines**, réservé aux administrateurs. Il supprime les bannières d'objets disparus et leurs images. Utile après une suppression faite avant l'activation de l'écouteur d'événements.

## Mise à jour

```bash
git -C public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/TopBanner pull
```

Relancer ensuite `composer dump-autoload`, `php cli/setup.php build` et `php cli/setup.php update`. Si l'administration le propose, faire Mettre à jour.

## Désinstallation
Dans **Administration > Plugins > TopBanner**, faire Désactiver, puis Désinstaller.

**Attention :** la désinstallation supprime la table `xtopbanner_lang` et toutes les images de bannière. Faire un export ZIP avant si les bannières doivent être conservées.

Supprimer ensuite le dossier, puis relancer `composer dump-autoload` et `php cli/setup.php build`.
