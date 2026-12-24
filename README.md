<p align="center">
  <img src="docs/images/banner.svg" alt="RegistrArc, le module de greffe pour I@nseo" width="100%">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/module-I%40nseo-1b497c" alt="Module I@nseo">
  <img src="https://img.shields.io/badge/version-1.5.7-1b497c" alt="Version 1.5.7">
  <img src="https://img.shields.io/badge/langue-fran%C3%A7ais-1b497c" alt="En français">
  <img src="https://img.shields.io/badge/tir%20%C3%A0%20l'arc-greffe-e3242b" alt="Tir à l'arc, greffe">
</p>

<p align="center">
  <strong>Qui a payé ? Qui est passé au greffe ? Combien reste-t-il à encaisser ?</strong><br>
  RegistrArc répond à ces questions pendant toute la compétition, à l'ordinateur comme sur téléphone.
</p>

<p align="center">
  <a href="#par-où-commencer">Par où commencer</a> ·
  <a href="#2-préparer-le-concours">Préparer</a> ·
  <a href="#3-le-jour-du-concours">Le jour J</a> ·
  <a href="#4-suivre-et-terminer">Suivre et terminer</a> ·
  <a href="#questions-fréquentes">Questions</a> ·
  <a href="#notes-de-version">Nouveautés</a>
</p>

<br>

## Ce que fait RegistrArc

<table>
  <tr>
    <td width="50%" valign="top">
      <strong>Les inscrits et leurs paiements</strong><br>
      Tous les archers du concours avec ce que chacun doit pour chacun de ses départs : tarifs jeunes ou adultes, club organisateur, tarif dégressif, tarifs spéciaux, plafond.
    </td>
    <td width="50%" valign="top">
      <strong>L'encaissement</strong><br>
      À l'ordinateur ou sur téléphone (Kiosk), en espèces, chèque, virement, carte… Remboursement avec son motif, chèque pour plusieurs archers.
    </td>
  </tr>
  <tr>
    <td valign="top">
      <strong>Le passage au greffe</strong><br>
      Chaque archer pointé départ par départ, avec sa cible et son blason ; les absents signalés depuis le téléphone ; les places libres de chaque départ, avec les blasons disponibles quand il en reste peu ; la feuille d'accueil à imprimer ; les feuilles de marque imprimées avec les scores.
    </td>
    <td valign="top">
      <strong>La caisse et la banque</strong><br>
      Chaque opération notée (qui, quand, sur quel appareil), fond de caisse et clôture, bordereau de remise de chèques, factures numérotées pour chaque concours, envoyées par e-mail avec la feuille de marque, bilan financier imprimable.
    </td>
  </tr>
  <tr>
    <td valign="top">
      <strong>Le tableau de bord</strong><br>
      Une vue Greffe, une vue Trésorier et une vue Envois : chiffres clés, points à vérifier, graphiques, carte des clubs, suivi des e-mails.
    </td>
    <td valign="top">
      <strong>Un seul fichier pour tout</strong><br>
      Paramètres, paiements et sauvegarde du concours dans un fichier .zip, à garder ou à recopier sur un autre ordinateur.
    </td>
  </tr>
</table>

RegistrArc ne modifie jamais les inscriptions dans I@nseo : il les lit et garde ses propres informations à part. Ce mode d'emploi est aussi dans le module, même sans internet : bouton **? Aide**.

## Par où commencer

| Quand | Quoi faire | Où |
|---|---|---|
| **Une fois pour toutes** | [Installer le module](#1-installer-le-module) | dossier `Modules/Custom` d'I@nseo |
| **Avant le concours** | [Ranger les catégories](#jeunes-et-adultes), [régler les prix](#le-prix-des-inscriptions) et [les moyens de paiement](#les-moyens-de-paiement) | **⚙ Paramètres** |
| | Reprendre les réglages d'un autre concours ou les paiements d'un autre ordinateur | [**⚙ Paramètres**, partie 4](#sauvegarder-recopier-sur-un-autre-ordinateur) |
| **Le jour du concours** | [Encaisser à l'ordinateur](#encaisser-à-lordinateur) ou [sur un téléphone](#encaisser-sur-un-téléphone-kiosk) | liste des engagements, **Kiosk** |
| | [Pointer les archers au greffe](#pointer-le-passage-au-greffe), [suivre les absents](#les-archers-absents) | liste, vue **Par archer** |
| | [Imprimer les feuilles de marque](#imprimer-les-feuilles-de-marque) | liste, vue **FdM** |
| **Pendant et après** | [Clôturer la caisse](#la-caisse), [déposer les chèques](#la-remise-de-chèques), [faire les factures](#les-factures) | **Tableau de bord**, liste |
| **À la fin** | [Imprimer le bilan financier](#le-bilan-financier), [sauvegarder](#sauvegarder-recopier-sur-un-autre-ordinateur), puis [clôturer le concours](#clôturer-le-concours) | **Tableau de bord**, **⚙ Paramètres** |

> [!TIP]
> Les parties qui se replient s'ouvrent d'un clic sur leur titre. Dans l'aide du module, **Tout déplier** les ouvre toutes.

---

## 1. Installer le module

1. Copiez le dossier **RegistrArc** dans le dossier **Modules/Custom** de votre I@nseo.
2. Ouvrez un concours dans I@nseo : RegistrArc apparaît dans le menu **Participants → Greffe**.
3. Si un message indique que le module ne peut pas enregistrer ses informations, voir les [questions fréquentes](#questions-fréquentes).

Les mises à jour s'installent ensuite d'un clic : voir [mettre à jour le module](#mettre-à-jour-le-module).

<details>
<summary><strong>Qui peut faire quoi ?</strong></summary>

<br>

| Action | Qui peut la faire |
|---|---|
| Voir le menu Greffe et consulter les pages | les personnes qui ont accès aux participants dans I@nseo |
| Encaisser, pointer, modifier les tarifs, importer | les personnes qui peuvent modifier les participants |
| Installer une mise à jour du module | l'administrateur d'I@nseo |

Une personne qui a seulement le droit de consulter voit toutes les pages, mais les boutons pour encaisser ou modifier n'apparaissent pas.

</details>

## 2. Préparer le concours

Tout se règle dans **⚙ Paramètres**, une fois par concours. Le numéro du concours est rappelé sous le titre de la page. La page a quatre parties numérotées :

| Partie | Ce qu'on y règle |
|:-:|---|
| **1** | **Catégories** : celles qui paient le tarif jeunes, celles qui paient le tarif adultes |
| **2** | **Tarifs d'inscription** : le tarif simple par départ, le plafond par archer, les tarifs spéciaux |
| **3** | **Paiements et factures** : les moyens de paiement acceptés, le pointage au greffe à l'encaissement et, en bas, la [structure qui émet les factures](#les-factures) et l'[envoi par e-mail](#envoyer-par-e-mail) |
| **4** | **Export / Import du concours** : un seul fichier pour tout sauvegarder ou tout reprendre |

Toutes les parties sont repliées à l'ouverture de la page : un clic sur un bandeau ouvre ou replie sa partie. Celles que vous ouvrez restent ouvertes tant que l'onglet du navigateur reste ouvert (après un enregistrement, par exemple).

> [!IMPORTANT]
> Pensez à cliquer sur **Enregistrer les paramètres** : le bouton reste toujours visible en bas de l'écran.

### Jeunes et adultes

<img src="docs/images/parametres-classes-age.png" alt="Catégories jeunes et adultes" width="100%">

Les catégories du concours sont rangées en deux colonnes : **Jeunes** à gauche, **Adultes** à droite. Pour en changer une de colonne, faites-la glisser ou cliquez sur sa flèche.

Au départ, les catégories en dessous de U21 (U11, U13, U15, U18) sont dans les Jeunes ; U21 et les seniors dans les Adultes.

### Le prix des inscriptions

<img src="docs/images/parametres-tarifs-regles.png" alt="Tarifs d'inscription" width="100%">

Pour les archers du club organisateur et pour ceux des autres clubs, jeunes et adultes, indiquez **le prix d'un départ** : au départ, **chaque départ coûte ce prix** (8 € pour un jeune et 10 € pour un adulte d'un autre club, gratuit pour le club organisateur). Les montants acceptent les **centimes** (par exemple 8,50 €), comme le plafond et les tarifs spéciaux.

Pour un **tarif dégressif**, le bouton bleu **+** ajoute le **2e départ** avec son propre supplément, puis le 3e, le 4e…, jusqu'au nombre de départs du concours dans I@nseo (rappelé au-dessus du tableau) ; le bouton **−** retire le dernier. Au-delà du dernier départ du tableau, chaque départ coûte le dernier supplément. La colonne **Total** se met à jour pendant la saisie.

| Exemple | 1 départ | 2 départs | 3 départs | 4 départs |
|---|:-:|:-:|:-:|:-:|
| Un seul prix (au départ) : 10 € chaque départ | 10 € | 20 € | 30 € | 40 € |
| Dégressif (avec **+**) : 10 €, + 7 € le 2e, + 4 € les suivants | 10 € | 17 € | 21 € | 25 € |
| Club organisateur (gratuit au départ) | 0 € | 0 € | 0 € | 0 € |

Le club organisateur est celui indiqué dans les informations du concours, dans I@nseo. Les départs d'un même archer sont reconnus grâce à son numéro de licence.

### Les tarifs spéciaux et le plafond

Les **tarifs personnalisés** donnent un prix spécial à certains archers : tarif découverte, finale, gratuité… Pour chaque règle, indiquez un **nom** (affiché dans la liste et sur la facture), **ce que la règle regarde**, la **valeur** à reconnaître, le **prix**, et si elle est **active**.

<details>
<summary><strong>Ce qu'une règle peut regarder</strong></summary>

<br>

| La règle regarde… | Elle s'applique quand… | Exemple |
|---|---|:-:|
| Catégorie | la catégorie de l'archer contient la valeur | `U11` |
| Région | le numéro du club commence par ces 2 chiffres | `10` |
| Département | le numéro du club contient ces chiffres en 3e et 4e position | `69` |
| Qualification individuelle ou par équipe | l'archer y participe (`OUI`) ou non (`NON`) | `OUI` |
| Finale individuelle, par équipe, double mixte | pareil ; proposé seulement si une épreuve du concours a des phases finales. En individuel, l'archer compte comme finaliste si sa catégorie est dans une épreuve avec phases finales | `OUI` |

- Le prix d'une règle **remplace** le prix normal.
- Si plusieurs règles concernent le même archer, leurs prix **s'ajoutent**.
- Une règle à **0 €** rend l'inscription gratuite.

</details>

**Plafond par archer** (0 pour ne pas s'en servir) : un archer ne paie jamais plus que ce montant pour l'ensemble de ses départs.

### Les moyens de paiement

<img src="docs/images/parametres-modes-paiement.png" alt="Moyens de paiement" width="100%">

- Espèces, Chèque, Virement et Gratuit sont proposés au départ. Vous pouvez en ajouter (Carte bancaire, HelloAsso, Chèques-vacances…) ou les renommer.
- Chaque mode a son **logo**, choisi d'après son code : pièces pour `ESP`, chèque pour `CHQ`, flèches pour `VIR`, carte pour `CB`, cœur pour `HA` (paiement en ligne), ticket pour `ANCV`, cadeau pour `GRA`. Un autre code reçoit un logo neutre.
- Seuls les paiements par **chèque** vont sur la remise de chèques.
- **Gratuit, c'est 0 €** : un départ à 0 € (club organisateur, règle à 0 €) n'a rien à payer et n'est pas compté parmi les archers à encaisser ; un départ validé en mode Gratuit est aussi à 0 €.

> [!TIP]
> **Pointer en encaissant** : l'option « Valider un paiement pointe aussi l'archer au greffe » est cochée par défaut. Chaque paiement validé depuis la liste ou le Kiosk pointe alors l'archer pour ce départ, sans clic de plus. Décochez-la pour pointer à part.

### Sauvegarder, recopier sur un autre ordinateur

<img src="docs/images/parametres-export-import.png" alt="Export et import du concours" width="100%">

Tout le concours tient dans **un seul fichier .zip** : les paramètres, les paiements des engagements (payé, remboursé, non payé) et une sauvegarde complète (caisse, remises, clôtures, fond de caisse, notes, pointages, factures). Partie **4. Export / Import du concours** :

- **Exporter** crée le fichier : à garder en lieu sûr, ou à recopier sur un autre ordinateur (par exemple de l'ordinateur des pré-inscriptions vers celui du greffe). Inutile de l'ouvrir.
- **Importer** ouvre le choix du fichier ; l'import se fait dès que le fichier est choisi et **remplace** les données du concours :

| Où l'on importe | Ce qui est remplacé |
|---|---|
| Même concours, même ordinateur | Les paramètres et tout le concours tel qu'il était à l'export. |
| Autre ordinateur | Les paramètres et les paiements, reconnus par licence, catégorie, départ et cible. Un engagement payé ici mais non payé, ou absent, dans le fichier redevient non payé ; un chèque déjà déposé reste tel quel. La caisse, les remises, les clôtures, les notes et les factures ne sont pas reprises. |

Si le fichier vient **d'un autre concours**, rien n'est importé tout de suite : RegistrArc le signale et propose **Importer quand même** ou **Annuler**.

<img src="docs/images/import-autre-concours.png" alt="Fichier d'un autre concours : importer quand même ou annuler" width="100%">

> [!WARNING]
> **L'import remplace les données du concours.** Un message résume ce qui a changé, chaque changement de paiement est noté dans la caisse, et les anciens fichiers sont gardés en copie de secours (`.bak` dans le dossier `data/` du module).

Les fichiers `.json` des versions précédentes (paramètres, paiements, sauvegarde) s'importent de la même façon.

---

## 3. Le jour du concours

### La liste des engagements

<img src="docs/images/liste-engagements.png" alt="La liste des engagements : filtres, actions sur les lignes cochées, archers absents, une ligne par départ" width="100%">

C'est l'écran principal. Chaque ligne est un départ d'un archer : licence, nom, club, catégorie, départ, cible, tarif, montant et état du paiement.

- **Chercher** : par club (repéré par son numéro de structure, affiché en petit après le nom : deux clubs au même nom restent distincts), catégorie, départ, statut (payés, non payés, gratuits, remboursés, absents) ou en tapant un nom, une licence, un club. La liste suit la frappe. Pour **plusieurs archers à la fois**, séparez les recherches par un point-virgule : `terrieur ; 812137B ; dupont`. La **croix rouge** ✕ remet tous les filtres à zéro.
- **Trier** : cliquez sur le titre d'une colonne, puis à nouveau pour inverser l'ordre.
- **Récapitulatif toujours visible** : le nombre de lignes et le montant total restent collés en bas de l'écran pendant que la liste défile, comme la barre du Kiosk.
- **Petit écran** : dans les trois vues, si la fenêtre est trop étroite, seul le tableau défile de gauche à droite, avec une barre collée en bas de l'écran, toujours visible sans descendre au dernier archer (ou Maj + molette sur le tableau) ; la page ne s'élargit pas et les boutons restent à l'écran.
- **Trois vues**, avec l'interrupteur à droite du titre « Actions sur les engagements sélectionnés » :

| Vue | Pour |
|---|---|
| **Par engagement** | encaisser, rembourser, facturer (une ligne par départ) |
| **Par archer** | [pointer le passage au greffe](#pointer-le-passage-au-greffe) (une ligne par archer, une colonne par départ) |
| **FdM** | [imprimer les feuilles de marque](#imprimer-les-feuilles-de-marque) |

- **Repères** : « Archer non affecté » signale un archer sans cible ; la colonne **Tarif** indique « Standard », ou le libellé de la règle personnalisée sur une étiquette violette (prix spécial) ; une catégorie en rouge, un archer **surclassé** (au survol : « Surclassé : U15F > U18F »).
- **Opérateur** : tapez votre prénom sous l'interrupteur ; il est retenu sur l'ordinateur et noté avec chaque encaissement dans la [caisse](#la-caisse).

### Encaisser à l'ordinateur

- **Un archer** : sur sa ligne, choisissez le mode de paiement puis **Valider** (vert). La confirmation rappelle le montant (0 € en mode Gratuit). Une fois payé, le mode s'affiche à la même place, dans un champ gris (avec « Déposé (R1) » pour un chèque remis en banque).

Au bout de chaque ligne, toujours au même endroit :

| Bouton | Pour |
|---|---|
| **Actions ▾** | un menu avec ce qui est possible pour la ligne : **Facture**, **Note pour le greffe**, **Présent : retirer l'absence** pour un archer [signalé absent](#les-archers-absents), puis, pour un archer payé, **Rembourser…** et **Annuler le paiement** (en rouge) ; pour un archer remboursé, **Supprimer le paiement**. Payé en mode Gratuit ou à 0 € : rien à rembourser ni à annuler, seulement **Facture** et **Note**, et **Changer le mode de paiement…**, qui corrige une erreur de saisie (voir [rembourser, corriger, noter](#rembourser-corriger-noter)). Sur un chèque déjà déposé, « Annuler le paiement » est grisé : il ne peut plus qu'être remboursé. |
| **Reçu demandé** | le tag orange d'un archer qui attend un reçu : il ouvre sa facture (voir [les factures](#les-factures)) |

- **Plusieurs archers** : cochez leurs lignes, choisissez le mode de paiement en haut de la liste, puis **Valider**. Le nombre de lignes cochées s'affiche devant les boutons, et le total en bas de l'écran devient celui des engagements cochés (« Total sélectionné ») ; sans rien de coché, c'est le total des engagements affichés. **Valider**, **Supprimer le paiement** et **Rembourser** s'activent à partir de 2 engagements cochés ; pour un seul, utilisez les boutons de sa ligne.
- **Un chèque pour plusieurs archers** : en validant au moins 2 archers par chèque, RegistrArc propose un **chèque groupé** ; ils iront ensemble sur la remise de chèques.

Les autres boutons : **Facture** et **Facture groupée** ([les factures](#les-factures)), **Remise de chèque** ([la remise de chèques](#la-remise-de-chèques)), **Accueil greffe** ([la feuille d'accueil du greffe](#la-feuille-daccueil-du-greffe)).

### Rembourser, corriger, noter

<img src="docs/images/liste-rembourser.png" alt="Rembourser un archer : mode et motif" width="480">

- **Rembourser** : sur la ligne d'un archer payé, **Actions ▾** puis **Rembourser…** ; choisissez comment il est remboursé (tous les modes sauf Gratuit : on rend de l'argent) et indiquez le **motif**, obligatoire (blessure, désistement…). Le motif s'affiche sous « Remboursé » et dans la caisse. Le choix n'apparaît que si l'archer a payé plus de 0 € dans un autre mode que Gratuit : il n'y a rien à rembourser sinon. Pour **plusieurs archers**, cochez leurs lignes puis **Rembourser** en haut de la liste : la même fenêtre s'ouvre, avec le nombre d'engagements et le total, un mode et un motif pour tous ; les engagements cochés sans paiement à rembourser sont laissés de côté, et la fenêtre l'indique.
- **Annuler le paiement** (archer payé) ou **Supprimer le paiement** (archer remboursé), dans **Actions ▾**, corrige une erreur : l'archer redevient « Non payé » et n'est plus pointé au greffe pour ce départ ; un remboursement est annulé en même temps. La caisse garde les opérations. Un chèque déjà déposé à la banque ne peut plus être annulé, seulement remboursé.
- **Un paiement gratuit** (mode Gratuit, ou 0 € comme le club organisateur) ne se rembourse pas et ne s'annule pas, ni sur sa ligne ni en masse : **Supprimer le paiement**, en haut de la liste, le laisse tel quel et le message l'indique. Exception : un archer supprimé d'I@nseo, dont le paiement peut être retiré.
- **Paiement gratuit saisi par erreur** : **Actions ▾** puis **Changer le mode de paiement…**, sur la ligne d'un archer payé en mode Gratuit ou à 0 € (un archer du club organisateur validé en espèces, par exemple). La fenêtre rappelle comment il a été validé (« Gratuit », « Espèces à 0 € ») et son tarif, puis propose deux corrections :
  - **L'archer a payé** : choisissez le mode (tous sauf Gratuit) ; son tarif du moment est encaissé. La caisse note les deux opérations, l'ancien paiement annulé puis le nouveau ; le pointage au greffe et une demande de reçu sont gardés. Pour un paiement à 0 €, son mode est proposé d'abord : si le tarif a changé depuis (club corrigé dans I@nseo), il est encaissé dans le même mode ; s'il est toujours de 0 €, il n'y a rien à changer.
  - **Il n'a pas encore payé** : la ligne repasse en « Non payé » (à valider, s'il n'a rien à payer), il paiera plus tard, au Kiosk ou à l'ordinateur. Son pointage au greffe est retiré, comme pour « Annuler le paiement ». C'est le seul cas où un paiement gratuit s'annule.
- **Jamais de remboursement en mode Gratuit**, d'où qu'il soit fait : liste, Kiosk (archer absent), en masse. Rembourser, c'est rendre de l'argent : choisissez espèces, chèque, virement…
- **Note pour le greffe**, dans **Actions ▾** (« Modifier la note » s'il y en a déjà une), ajoute une note visible par tout le greffe (« paiera dimanche », « chèque à l'ordre du club »…). Elle s'affiche en **étiquette jaune** avec un crayon : sous le nom de l'archer dans la liste, et sur toute la largeur de sa carte dans le Kiosk.

### Pointer le passage au greffe

<img src="docs/images/liste-par-archer.png" alt="Vue par archer : passage au greffe" width="100%">

Choisissez la vue **Par archer** : une ligne par archer et une colonne par départ.

| Dans la colonne d'un départ | Ce que cela veut dire | Un clic… |
|:-:|---|---|
| **-** | l'archer ne tire pas ce départ | |
| **✕** rouge | pas encore passé au greffe | le pointe |
| **✓** vert | passé au greffe ; sa cible et son blason s'affichent dessous (blason en rouge s'il n'est pas celui de sa catégorie) | annule le pointage |
| **girophare** et **ABSENT** | [signalé absent](#les-archers-absents) depuis le Kiosk | le pointe s'il arrive finalement |

Sous chaque départ, une pastille compte les **archers encore attendus** (par exemple **8/23**), puis **✓ 23** quand tout le monde est passé. Ces chiffres suivent les filtres et la recherche.

### La feuille d'accueil du greffe

<img src="docs/images/accueil-greffe.png" alt="Feuille d'accueil du greffe : un bandeau par lettre, tarif appliqué, prix, paiement, cases Prés. et Reçu" width="100%">

Pour tenir le greffe sur papier : choisissez le départ dans le filtre **Départ**, puis cliquez **Accueil greffe**. Le PDF s'ouvre dans un nouvel onglet ; avec « Tous les départs », chaque départ commence sur une nouvelle page.

La feuille reprend la liste alphabétique des participants d'I@nseo (même en-tête, un bandeau par lettre) et ajoute pour chaque engagement :

| Colonne | Ce qu'elle montre |
|---|---|
| **Tarif appliqué** | « Standard », ou le libellé de la [règle personnalisée](#les-tarifs-spéciaux-et-le-plafond) en italique |
| **Prix** | le prix de l'engagement, en gras s'il reste à payer |
| **Paiement** | « Payé · Chèque » en vert, « Gratuit » ou « Remboursé » ; vide s'il reste à payer |
| **Prés.** | la case à cocher au passage de l'archer, déjà cochée s'il est [pointé](#pointer-le-passage-au-greffe) ; **ABS** s'il est [signalé absent](#les-archers-absents) |
| **Reçu** | une case vide, à cocher à la main |

Comme à l'écran, une catégorie en rouge signale un archer surclassé, un blason en rouge un blason qui n'est pas celui de sa catégorie ; un archer absent a son nom barré et sa ligne en gris. La feuille ne modifie rien : les paiements et les pointages se valident toujours dans RegistrArc.

### Les archers absents

<img src="docs/images/liste-absents.png" alt="Archers signalés absents" width="100%">

Un archer manque à l'appel ? Signalez-le depuis le [Kiosk](#encaisser-sur-un-téléphone-kiosk) avec le bouton **Absent**. Dans la liste des engagements :

- **en haut de la liste**, quelle que soit la vue : un bouton par archer absent, avec un petit girophare, **ABSENT**, son nom et sa cible. Un clic l'affiche dans la liste et vaut prise en compte par le greffe : son bouton quitte le bandeau. Il reste signalé absent partout ailleurs (nom barré, statut **Absents**, mention sur la facture) ; signalé de nouveau plus tard, il revient dans le bandeau ;
- son **nom est barré** ;
- le statut **Absents** du filtre **Statut paiement** les montre tous ensemble ;
- il est finalement là (en retard, erreur de signalement) : dans la vue **Par engagement**, **Actions ▾** puis **Présent : retirer l'absence**, sur sa ligne. Son nom n'est plus barré et sa place redevient occupée dans le Kiosk ; son paiement ne change pas (un remboursement « Archer absent » se défait avec **Supprimer le paiement**). Le badge **ABSENT** sous son nom fait la même chose.

Pointer l'archer, ou **Présent** dans le Kiosk, retire aussi le signalement. Le tableau de bord compte les absents dans « À vérifier ».

> [!NOTE]
> Un archer **payé puis supprimé d'I@nseo** n'est plus affiché dans la liste, mais RegistrArc garde son engagement et son paiement : l'argent encaissé ne disparaît pas. Il apparaît avec le statut **Absents**, marqué « Absent · supprimé d'I@nseo », pour être remboursé si besoin.

### Encaisser sur un téléphone (Kiosk)

Le bouton **Kiosk** ouvre un écran fait pour encaisser debout, avec un téléphone ou une tablette connecté au même réseau que l'ordinateur I@nseo.

<table>
  <tr>
    <td align="center" width="33%"><img src="docs/images/kiosk.png" alt="Kiosk : places libres par départ, blasons libres quand il en reste peu" width="100%"></td>
    <td align="center" width="33%"><img src="docs/images/kiosk-encaissement.png" alt="Encaissement" width="100%"></td>
    <td align="center" width="33%"><img src="docs/images/kiosk-absent.png" alt="Signaler un absent" width="100%"></td>
  </tr>
  <tr>
    <td align="center">1. Trouver l'archer</td>
    <td align="center">2. Encaisser</td>
    <td align="center">Signaler un absent</td>
  </tr>
</table>

1. **Trouvez l'archer** : nom, licence ou club dans la recherche, ou choix du départ. Seuls les archers qui doivent encore payer sont affichés ; l'interrupteur **payés / gratuits**, en haut, montre tout le monde. La **croix rouge** à côté de la recherche efface la recherche et remet tous les filtres : tous les départs, payés et gratuits masqués.
2. **Touchez sa ligne**, ou plusieurs. **Tout sélectionner**, à côté de la recherche, coche toutes les lignes affichées (le nombre est écrit dessous). Le total apparaît en bas.
3. **Choisissez le mode de paiement**, cochez **Reçu demandé** si besoin, puis **Encaisser**. En mode **Gratuit**, le total et le bouton indiquent **0 €**.

**Un reçu après avoir payé** : affichez les payés (interrupteur en haut), cochez les archers. Quand tous les archers cochés ont déjà payé, la barre du bas affiche « déjà payé(s) · rien à encaisser » et propose **Demander un reçu** à la place des modes de paiement ; **Retirer le reçu** si tous l'ont déjà demandé. Rien ne bouge dans la caisse, même pour un chèque déjà remis en banque. Le trésorier voit la demande dans la [liste des engagements](#les-factures). Un archer déjà payé ou remboursé n'est jamais réencaissé : coché avec d'autres, il est laissé tel quel.

**En haut de l'écran** : **←** revient à la liste complète ; votre prénom, à droite, est retenu sur le téléphone et noté avec chaque paiement. Dessous, les archers à encaisser, la somme restante, les reçus demandés (pas encore faits), et les payés / gratuits avec leur interrupteur.

**Les départs** : chaque bouton porte le **nom du départ saisi dans I@nseo** (« Samedi - 14h », « Dimanche Matin - 9h »), sur deux ou trois lignes s'il est long ; « Départ 1 », « Départ 2 »… s'il n'a pas de nom. Chaque archer de la liste porte aussi le nom de son départ, sur sa propre ligne au-dessus de sa catégorie et de son club. Dessous chaque bouton, le nombre de places encore libres, en vert, en orange à 10 places ou moins, et « complet » en rouge. Les places d'un départ sont celles réglées dans I@nseo (nombre de cibles × archers par cible) ; un archer signalé absent libère la sienne. Quand les départs ne tiennent pas sur la largeur de l'écran, les flèches **‹ ›** font défiler la rangée.

**Un départ qui a commencé n'affiche plus de places libres** sous son bouton, et sort de la carte des places : dès la **3e volée de la distance 1** reçue de l'ISK ou saisie flèche par flèche dans I@nseo, ou dès un score saisi en total dans I@nseo. Son bouton et ses archers restent dans le Kiosk.

**La butte de tir**, au bout de la rangée des départs, ouvre ou referme la carte des places ; elle est repliée à l'ouverture du Kiosk. La carte ne montre que les départs choisis qui ont **10 places libres ou moins** : leurs cibles restantes et leur blason, pour placer un archer de dernière minute, par exemple « 2 × Trispot · 40 cm · cible 5 ». Un départ complet, ou avec plus de 10 places, n'y figure pas : le nombre sous son bouton suffit. Sans aucun départ à 10 places ou moins, la butte n'apparaît pas.

Une **pastille rouge** sur la butte signale qu'une place s'est libérée sur un de ces départs à 10 places ou moins : un archer signalé absent, ou un engagement supprimé d'I@nseo. La carte l'indique sous le départ concerné, par exemple « 2 places libérées : 1 absent, 1 supprimé d'I@nseo ». Sur un départ qui a plus de places, la place libérée s'ajoute simplement au nombre de places libres.

Le blason d'une place libre est celui de sa cible, c'est-à-dire celui des archers déjà placés dessus. Une cible sans aucun archer est indiquée « Cible vide, tout blason ». Les archers du départ qui n'ont pas encore de cible sont signalés sous la liste.

**Absent** : touchez la ligne de l'archer puis **Absent** (le bouton au girophare). Sa place redevient libre. S'il a déjà payé, RegistrArc demande s'il faut **rembourser son départ**, dans le mode de son paiement ou dans un autre (virement, chèque… jamais Gratuit), avec le motif « Archer absent ». Quand tous les archers cochés sont déjà signalés, le bouton devient **Présent** et retire le signalement.

<details>
<summary><strong>Les repères en rouge : blason, surclassement</strong></summary>

<br>

Chaque ligne montre la cible, le nom de l'archer avec son départ, sa catégorie et son club, son **blason** (image, nom, diamètre, par exemple « Trispot · 40 cm ») et le montant. Deux cas sont en **rouge**, pour vérifier avant les tirs :

| En rouge | Ce que cela veut dire |
|---|---|
| **Le blason** | L'archer n'a pas le blason prévu par défaut pour sa catégorie dans I@nseo. |
| **La catégorie** | L'archer est **surclassé** : sa catégorie d'âge n'est pas sa catégorie de classement. |

Gardez le doigt appuyé (ou passez la souris) pour voir le détail. Taper **surclassé** dans la recherche liste tous les archers surclassés. Ces repères ne changent ni le prix ni l'inscription : pour corriger, passez par I@nseo.

</details>

### Retrouver un archer avec un QR code

<img src="docs/images/qrcodes.png" alt="Planche de QR codes" width="80%">

Dans le tableau de bord (vue Greffe, **Outils du greffe**), **Imprimer les QR codes** prépare une planche d'étiquettes, une par archer, à coller sur la feuille de marque ou la fiche d'inscription. Scanné avec l'appareil photo d'un téléphone connecté au même réseau, le QR code ouvre le Kiosk directement sur cet archer.

Si l'ordinateur du greffe ouvre I@nseo par une adresse « localhost », indiquez en haut de la page l'adresse du serveur sur le réseau (par exemple `http://192.168.1.10/…`), sinon les téléphones ne pourront pas l'ouvrir.

### Imprimer les feuilles de marque

<img src="docs/images/liste-fdm.png" alt="Vue FdM : feuilles de marque" width="100%">

Choisissez la vue **FdM** : une ligne par départ de chaque archer, avec sa cible et le **score déjà saisi** dans I@nseo.

- **Imprimer**, au bout d'une ligne, ouvre la feuille de cet archer.
- Pour **plusieurs**, cochez-les (ou la case du titre pour tout prendre), puis **Imprimer les feuilles cochées** : un **seul PDF**, prêt à imprimer.

La feuille est celle d'I@nseo : **chaque flèche saisie**, le total de chaque volée, le **cumul**, les 10 et les X, le **drapeau ou logo du club**, les cases de signature. Un archer sans score a une feuille vierge à son nom. Il faut, dans I@nseo, le droit de consulter les qualifications. En parcours ou en 3D, imprimez les feuilles une par une.

### Les paiements en ligne (HelloAsso)

Dans le tableau de bord (vue Trésorier, **Banque et factures**), **Importer des paiements HelloAsso** :

1. envoyez le fichier exporté depuis HelloAsso (liste des participants ou des commandes, format tableur) ;
2. vérifiez les colonnes de la licence, du nom, du prénom, du montant et du statut, que RegistrArc devine d'après leurs titres ;
3. contrôlez les correspondances : chaque archer est retrouvé par sa licence, sinon par son nom. Les lignes cochées sont marquées payées ; un montant inférieur au dû est signalé et décoché.

Les paiements importés apparaissent dans la caisse avec l'origine « HelloAsso » ; ils ne pointent personne au greffe.

---

## 4. Suivre et terminer

### Le tableau de bord

<img src="docs/images/tableau-de-bord.png" alt="Tableau de bord, vue Greffe" width="100%">

En haut, choisissez la **vue** de votre rôle, **Greffe**, **Trésorier** ou **Envois**, et éventuellement un **départ** : tous les chiffres suivent. Chaque vue est découpée en parties numérotées, toutes repliées à l'ouverture : un clic sur un bandeau ouvre la partie, qui reste ouverte tant que l'onglet du navigateur reste ouvert. Les graphiques montrent toutes les lignes : tous les clubs, toutes les catégories.

| Vue | Ses parties |
|---|---|
| **Greffe** | 1. **En bref** : archers, engagements (dont archers sur plusieurs départs), **passés au greffe**, **places occupées** et places libres pour un engagement sur place, **non payés** (montant à encaisser, signalés s'ils sont déjà passés au greffe), **à vérifier** (sans cible, surclassés, absents, notes pour le greffe) · 2. **Passage au greffe** : départ par départ (passés, attendus, absents), et **affluence** par quart d'heure avec l'heure de pointe, pour prévoir les bénévoles · 3. **Départs et blasons** : places prises et libres de chaque départ, **blasons à préparer** (archers présents par blason) · 4. **Qui vient ?** : **armes** (femmes et hommes), catégories, clubs, **carte des clubs** · 5. **Outils du greffe** : QR codes, villes des clubs, liste pour le tableur |
| **Trésorier** | 1. **En bref** : encaissé, reste dû, **chèques à déposer**, **écart de caisse** · 2. **[Caisse](#la-caisse)** · 3. **Recettes** : par mode, par départ, **reste dû par club** · 4. **Banque et factures** : remises, clôtures, factures émises, fichiers pour le tableur, import HelloAsso · 5. **[Fin du concours](#clôturer-le-concours)** |
| **Envois** (preview) | 1. **En bref** : réglage de l'envoi, demandes **à envoyer**, **adresse manquante**, **attendent le tir**, envoyées, **échecs** · 2. **Demandes** : une ligne par engagement, facture et feuille de marque, adresse à compléter, **Envoyer** · 3. **Journal des envois**. Voir [envoyer par e-mail](#envoyer-par-e-mail) |

- Les tuiles marquées **⚠** signalent un point à vérifier.
- Le survol d'une barre donne le détail ; cliquer sur un départ le sélectionne pour toute la page. Chaque graphique a un bouton **Tableau**.

<p align="center">
  <img src="docs/images/tableau-de-bord-tresorier.png" alt="Vue Trésorier" width="70%"><br>
  <strong>Vue Trésorier</strong>
</p>

<details>
<summary><strong>La carte des clubs et les villes des clubs</strong></summary>

<br>

<img src="docs/images/carte-clubs.jpg" alt="Carte des clubs : une bulle par club sur sa ville" width="100%">

La carte place une bulle par club, sur sa ville. I@nseo ne connaissant pas la ville des clubs, RegistrArc la cherche dans le nom du club, parmi les communes de son département (3e et 4e chiffres du numéro de club FFTA). La taille de la bulle suit le nombre d'archers ; le survol donne le club, ses archers, ses engagements, son reste dû et sa ville. Une bulle **pâle en pointillé** signale un club dont la ville n'a pas été trouvée : il est placé au centre de son département.

**Villes des clubs** (lien sous la carte, ou bouton dans « Outils du greffe ») : la liste des clubs avec la ville trouvée ; tapez une autre commune pour corriger. La correction est retenue pour les concours suivants ; laissez le champ vide pour revenir à la ville trouvée. Le fond de carte vient d'OpenStreetMap et demande internet : sans internet, les bulles restent sur un fond vide.

</details>

### La caisse

<img src="docs/images/caisse.png" alt="Caisse" width="100%">

La caisse est dans le **Tableau de bord**, vue **Trésorier**, partie **2. Caisse**. Elle montre tout ce qui a été encaissé, annulé ou remboursé depuis la dernière clôture : total par mode de paiement et opérations, avec l'heure, l'opérateur et l'appareil. **Imprimer** ouvre la caisse en cours sur une page à imprimer.

**Le fond de caisse** est la monnaie mise dans la caisse avant d'ouvrir : **simplifié** (un seul montant, choisi par défaut) ou **détaillé** (nombre de pièces et de billets de chaque valeur), puis **Enregistrer le fond de caisse**. Les espèces attendues comprennent ce fond ; il reste le même d'une clôture à l'autre.

**Clôturer la caisse** (fin de matinée, de journée…) :

1. comptez les pièces et les billets présents dans la caisse, fond compris ;
2. tapez le comptage, **détaillé** valeur par valeur ou **simplifié** en un seul montant ;
3. **Clôturer la caisse**.

RegistrArc affiche l'écart avec les espèces attendues et la somme **à retirer en laissant le fond**. Chaque clôture reste consultable dans **Clôtures précédentes** (**Voir / imprimer**).

### La remise de chèques

<img src="docs/images/remise-cheques.png" alt="Remise de chèques" width="100%">

Le bouton **Remise de chèque** de la liste prépare le bordereau à déposer avec les chèques : tous les chèques du concours, ou seulement ceux des lignes cochées. Un **chèque groupé** reste toujours un seul chèque, avec tous ses engagements, même si une seule de ses lignes est cochée. Il indique le nombre de chèques, d'inscriptions et le total ; il reste à écrire le numéro et la banque de chaque chèque.

Une fois déposés, **Enregistrer comme déposée** : la remise reçoit un numéro (R1, R2…), ses chèques sont marqués « Déposé » et ne reviennent plus sur les bordereaux suivants. Les remises restent réimprimables ; une remise enregistrée par erreur peut être annulée. Les chèques groupés se tiennent à jour tout seuls.

### Les factures

<img src="docs/images/facture.png" alt="Facture" width="100%">

- **Pour un archer** : **Actions ▾** puis **Facture**, au bout de sa ligne.
- **Pour plusieurs** (par exemple tout un club) : cochez leurs lignes, puis **Facture groupée**. Pour envoyer plutôt à chacun sa propre facture : le bouton **enveloppe Preview**, juste à côté (voir [envoyer par e-mail](#envoyer-par-e-mail)).
- **Reçu demandé** : un archer a demandé un reçu, au paiement ou plus tard depuis le [Kiosk](#encaisser-sur-un-téléphone-kiosk). Le tag orange **Reçu demandé**, au bout de sa ligne, ouvre la facture de tous ses départs en attente de reçu. Dès que vous l'émettez, la demande s'efface : le tag disparaît de la liste et la mention du Kiosk aussi. Si une facture a déjà été émise pour ces départs, l'aperçu propose **Reçu remis** pour effacer la demande sans en émettre une autre.

La facture s'ouvre en **aperçu** dans un nouvel onglet : en haut, la structure qui l'émet ; puis le concours, les archers regroupés par club, le détail de chaque départ et le total. Un archer qui a payé puis a été signalé absent y figure toujours, avec la mention **Absent** sous son nom. **Émettre la facture** lui donne un numéro définitif, propre au concours : code du concours, numéro d'ordre qui repart à 001 pour chaque concours, puis date et heure d'émission (par exemple `DEMO26-003-20261212-1405` : 3e facture du concours DEMO26, émise le 12/12/2026 à 14 h 05) ; elle se réimprime ensuite à l'identique depuis le tableau de bord. Les factures émises avec une version précédente gardent leur numéro (2026-0012). **Imprimer / Enregistrer en PDF** pour l'imprimer ; **Envoyer par e-mail…** pour l'envoyer directement, l'adresse étant demandée avant l'envoi (voir [envoyer par e-mail](#envoyer-par-e-mail)).

**La structure qui émet les factures** se règle dans **⚙ Paramètres**, partie **3. Paiements et factures**, tout en bas : nom, adresse, téléphone, email, contact (nom et fonction, « Alain TERRIEUR, trésorier ») et son téléphone s'il est différent. Elle s'affiche en haut à gauche de chaque facture ; ce qui reste vide n'apparaît pas. Pour un nouveau concours, elle est reprise du dernier concours de ce poste, sinon le nom vient de l'organisateur saisi dans I@nseo : vérifiez-la, puis **Enregistrer les paramètres**. Elle part avec l'export du concours.

### Envoyer par e-mail

> [!NOTE]
> **Preview** : cette fonction est nouvelle et encore en test. Faites d'abord un essai avec votre propre adresse, et [signalez tout problème](#signaler-un-problème-ou-proposer-une-idée).

La facture et la feuille de marque d'un archer partent en pièce jointe (PDF), depuis la boîte mail du club.

**Régler l'envoi, une seule fois** : **⚙ Paramètres**, partie **3. Paiements et factures**, carte **Envoi par e-mail**. Choisissez votre messagerie (Gmail, Orange, Free, SFR, La Poste, le serveur de votre club ou une autre), saisissez l'adresse d'envoi et son mot de passe, puis **Enregistrer les paramètres** (bouton vert en bas de la page) et **Envoyer un e-mail de test** : un e-mail part vers votre propre adresse. Ce réglage vaut pour tous les concours de cet ordinateur.

- **Gmail** demande un **mot de passe d'application** (16 lettres), pas votre mot de passe habituel : voir [obtenir un mot de passe d'application](#obtenir-un-mot-de-passe-dapplication), à la fin de cette partie. Gmail accepte jusqu'à 500 e-mails par jour.
- **Outlook / Hotmail** : incompatible pour le moment.
- **Envoyer un e-mail de test** essaie le réglage enregistré, sans rien modifier ; tant qu'un changement n'est pas enregistré, il reste grisé.
- **Oublier le mot de passe** efface le mot de passe enregistré sur cet ordinateur, par exemple à la fin du concours sur un ordinateur prêté. Pour Gmail, supprimez-le aussi dans votre compte Google, page **Mots de passe des applications**.
- **M'envoyer une copie de chaque e-mail** (décoché au départ) : cochée, une copie cachée de chaque envoi arrive à l'adresse d'envoi, pour les archives du club.
- **L'objet et le texte** se modifient ; `{archer}`, `{concours}`, `{pieces}` et `{structure}` y sont remplacés à l'envoi ; pour un e-mail qui concerne plusieurs archers, `{archer}` devient leur club, ou « Madame, Monsieur ».

<img src="docs/images/parametres-envoi-mail.png" alt="Réglage de l'envoi par e-mail : messagerie, adresse d'envoi, mot de passe d'application, message envoyé" width="80%">

**Pour un archer** : dans la liste, **Actions ▾** puis **Envoyer par e-mail…**. Vérifiez l'adresse (celle saisie dans I@nseo est proposée) et cochez les pièces jointes :

- **Facture** : l'envoyer émet la facture de l'archer (numéro définitif), comme **Émettre la facture** ; si une facture existe déjà pour lui, c'est elle qui part. Le tag **Reçu demandé** disparaît.
- **Feuille de marque** : cochée d'office seulement quand toutes les flèches de l'archer sont saisies dans I@nseo ; avant le tir, la fenêtre propose donc la facture seule. Cochée avant la fin du tir, la demande est notée et attend : envoyez-la ensuite depuis le tableau de bord.
- **Une adresse saisie ici** est gardée pour l'archer dans RegistrArc, si la case est cochée ; I@nseo n'est pas modifié.

**Pour plusieurs départs ou plusieurs archers à la fois** : cochez leurs lignes dans la liste, puis le bouton **enveloppe Preview**, dans les actions sur les engagements sélectionnés (à côté de **Facture groupée** ; comme lui, ce bouton apparaît dès 2 engagements cochés, pour un seul passez par **Actions ▾** de sa ligne). La fenêtre rappelle les archers cochés et leurs départs, et demande **une seule adresse** : celle du club, d'un parent ou de l'archer (les adresses connues des archers cochés sont proposées ; si tous ont la même, elle est déjà remplie). Cochez les pièces jointes, puis **Envoyer** :

- **Un seul e-mail** part à cette adresse, avec **une seule facture** pour tous les départs cochés (facture groupée s'ils sont de plusieurs archers), émise à l'envoi. Une facture déjà émise pour un départ est jointe telle quelle : un départ n'est jamais facturé deux fois.
- **Feuilles de marque** : cochées d'office seulement quand tous les tirs cochés sont finis. Seules les feuilles des tirs finis sont jointes ; les autres ne sont ni jointes ni notées : renvoyez-les à la fin du tir.
- **Un seul archer coché** : son adresse peut être gardée dans RegistrArc, comme pour une ligne.
- **En cas d'échec** (pas d'internet, mot de passe refusé), rien n'est parti : le message le dit en haut de la liste, il suffit de réessayer. L'échec est noté au journal des envois.

<table>
  <tr>
    <td align="center" width="50%"><img src="docs/images/liste-envoi-mail.png" alt="Envoyer par e-mail pour un archer : adresse, facture, feuille de marque" width="100%"></td>
    <td align="center" width="50%"><img src="docs/images/liste-envoi-selection.png" alt="Envoyer par e-mail pour plusieurs archers : une seule adresse, un seul e-mail" width="100%"></td>
  </tr>
  <tr>
    <td align="center">Pour un archer (menu Actions ▾)</td>
    <td align="center">Pour plusieurs départs ou archers cochés</td>
  </tr>
</table>

**Depuis la facture** : sous la facture ouverte, individuelle ou groupée, **Envoyer par e-mail…** demande l'adresse du destinataire (celle de l'archer est proposée pour une facture individuelle ; pour une facture groupée, l'adresse du club par exemple), puis envoie la facture en PDF. Une facture encore en aperçu est d'abord émise (**Émettre et envoyer**) ; une facture déjà émise part telle quelle. Le message en haut de la page dit si elle est partie ; en cas d'échec, la fenêtre se rouvre avec l'adresse tapée.

<img src="docs/images/facture-envoi-mail.png" alt="Envoyer la facture par e-mail : l'adresse est demandée avant l'envoi" width="420">

**Suivre les envois** : **Tableau de bord**, vue **Envois**. Chaque demande de facture (reçus demandés au Kiosk compris) et de feuille de marque y a son état : **Prête**, **Adresse manquante**, **Attend la fin du tir**, **Envoyée** (heure et opérateur) ou **Échec** (avec la raison). Complétez une adresse, **Envoyer** une ligne ou **Envoyer les demandes prêtes** d'un coup ; le **journal des envois** garde la trace de chacun. Les filtres et le choix du départ, en haut, restreignent la liste.

<img src="docs/images/tableau-de-bord-envois.png" alt="Tableau de bord, vue Envois : demandes, état, adresses à compléter" width="100%">

#### Obtenir un mot de passe d'application

**Gmail** refuse le mot de passe habituel du compte : il faut un **mot de passe d'application**, un code de 16 lettres créé pour RegistrArc. À faire une seule fois, avec le compte Google de l'adresse d'envoi :

1. Ouvrez [votre compte Google](https://myaccount.google.com/security), partie **Sécurité**.
2. Activez la **validation en deux étapes** (un code par SMS, ou une confirmation sur le téléphone). Sans elle, Google ne propose pas de mot de passe d'application.
3. Ouvrez la page [Mots de passe des applications](https://myaccount.google.com/apppasswords) ; vous pouvez aussi taper « mots de passe des applications » dans la recherche du compte Google.
4. Donnez un nom, par exemple « RegistrArc », puis **Créer** : Google affiche un code de 16 lettres, en quatre groupes.
5. Copiez ce code dans **Mot de passe d'application**, carte **Envoi par e-mail** des paramètres (les espaces sont retirées toutes seules), puis **Enregistrer les paramètres** et **Envoyer un e-mail de test**.

> [!TIP]
> Le code ne s'affiche qu'une fois. S'il est perdu, supprimez-le sur la même page et créez-en un autre. Changer le mot de passe du compte Google annule les mots de passe d'application : créez-en alors un nouveau.

Si Google indique que ce réglage n'est pas disponible, le compte est géré par une organisation (Google Workspace) dont l'administrateur ne l'autorise pas, ou il est protégé seulement par des clés de sécurité : voyez avec la personne qui gère le compte.

**Orange** : le mot de passe habituel de la messagerie suffit. Si vous avez créé un mot de passe d'application dans votre compte Orange, saisissez-le à la place.

**Free, SFR, La Poste** : pas de code à créer, le mot de passe de la messagerie suffit.

### Le bilan financier

<img src="docs/images/bilan.png" alt="Bilan financier du concours" width="100%">

Tout l'argent du concours sur une seule page, pour les comptes du club : **Tableau de bord**, vue **Trésorier**, partie **5. Fin du concours**, **Ouvrir le bilan**.

- **En haut** : le total attendu, l'encaissé, le reste dû et les remboursements, avec le nombre d'engagements payés, gratuits, remboursés et à payer.
- **Encaissé par mode de paiement** et **Remboursements**.
- **Mouvements de caisse** : chaque encaissement, annulation et remboursement du journal, par mode de paiement.
- **Remises de chèques** (avec les chèques qui restent à déposer) et **Clôtures de caisse** (avec l'écart des espèces).
- **Factures émises** et **Reste dû par club**.

**Imprimer / Enregistrer en PDF** le met sur une page A4, avec en bas « Établi par », la date et la signature.

> [!NOTE]
> Tant que le concours n'est pas clôturé, le bilan le signale : les chiffres peuvent encore changer.

### Clôturer le concours

Une fois les comptes faits : **Tableau de bord**, vue **Trésorier**, partie **5. Fin du concours**, **Clôturer le concours**. Plus personne ne peut encaisser ni modifier ; **Rouvrir le concours**, au même endroit, le permet de nouveau.

> [!TIP]
> Avant de clôturer, imprimez le [bilan financier](#le-bilan-financier) et faites une dernière sauvegarde : **⚙ Paramètres**, partie 4, **Exporter**.

---

## Questions fréquentes

<details>
<summary>Un message dit que le module ne peut pas enregistrer ses informations</summary>

<br>

L'ordinateur n'autorise pas RegistrArc à écrire dans son dossier. Demandez à la personne qui gère l'ordinateur I@nseo d'autoriser l'écriture dans le dossier **RegistrArc** (et son dossier **data**). Le message indique l'emplacement exact.

</details>

<details>
<summary>Un archer n'a pas le bon prix</summary>

<br>

Dans **⚙ Paramètres**, vérifiez que sa catégorie est dans la bonne colonne (Jeunes ou Adultes), que son club est bien le club organisateur s'il doit avoir ce tarif, et qu'aucune règle active ne le concerne par erreur.

</details>

<details>
<summary>Je me suis trompé de mode de paiement ou d'archer</summary>

<br>

**Annuler** sur la ligne remet l'archer en « Non payé » ; encaissez ensuite correctement. Les deux opérations restent visibles dans la caisse. Un chèque déjà déposé ne peut plus être annulé : utilisez **Rembourser**.

</details>

<details>
<summary>Un archer qui avait payé a été supprimé d'I@nseo</summary>

<br>

RegistrArc garde son engagement avec son paiement, tel qu'il était au dernier paiement enregistré : l'argent encaissé ne disparaît ni de la caisse ni du tableau de bord. Choisissez le statut **Absents** dans le filtre **Statut paiement** : il y est marqué « Absent · supprimé d'I@nseo ». **Rembourser** le rembourse ; **Supprimer le paiement** le retire définitivement. Il n'apparaît plus dans le Kiosk, la vue Par archer, les feuilles de marque, les QR codes ni la carte des clubs.

</details>

<details>
<summary>Un blason ou une catégorie est en rouge dans le Kiosk</summary>

<br>

Ce n'est pas une erreur, mais un point à vérifier : **blason en rouge**, l'archer n'a pas le blason par défaut de sa catégorie dans I@nseo ; **catégorie en rouge**, il est surclassé. Si c'est voulu, il n'y a rien à faire ; sinon, corrigez l'archer dans I@nseo.

</details>

<details>
<summary>« Formulaire expiré ou invalide »</summary>

<br>

La page était ouverte depuis longtemps. Rechargez-la et recommencez : rien n'a été enregistré.

</details>

<details>
<summary>« Le tournoi ouvert a changé depuis l'affichage de cette page »</summary>

<br>

Un autre concours a été ouvert dans I@nseo entre-temps (dans un même navigateur, il change pour tous les onglets). Rechargez la page : elle affichera le concours ouvert. Rien n'a été enregistré au mauvais endroit.

</details>

<details>
<summary>Je ne peux plus encaisser : « le concours est clôturé »</summary>

<br>

Le concours a été clôturé depuis le tableau de bord. Rouvrez-le au même endroit (vue Trésorier, partie « Fin du concours ») si des modifications sont encore nécessaires.

</details>

<details>
<summary>L'e-mail de test ou un envoi échoue</summary>

<br>

Le message en donne la raison :

- **Identifiant ou mot de passe refusé** : vérifiez l'adresse d'envoi et le mot de passe dans **⚙ Paramètres**, partie 3, carte **Envoi par e-mail**. Pour Gmail, il faut un mot de passe d'application, pas le mot de passe habituel : voir [obtenir un mot de passe d'application](#obtenir-un-mot-de-passe-dapplication).
- **Pas de connexion à internet, ou serveur d'envoi injoignable** : vérifiez la connexion de l'ordinateur, puis renvoyez.
- **Connexion chiffrée impossible** ou **le serveur refuse STARTTLS** : vérifiez le serveur, le port et la sécurité (ils se règlent tout seuls pour les messageries de la liste).

Rien n'est perdu : la demande reste dans le tableau de bord, vue **Envois**, marquée **Échec**, et se renvoie d'un clic.

</details>

<details>
<summary>Comment changer d'ordinateur en cours de concours ?</summary>

<br>

Sur l'ancien ordinateur : **⚙ Paramètres**, partie 4, **Exporter**. Sur le nouveau, dans le même concours ouvert dans I@nseo : **Importer** ce fichier. Les paramètres et les paiements sont repris ; voir [sauvegarder, recopier sur un autre ordinateur](#sauvegarder-recopier-sur-un-autre-ordinateur).

</details>

## Sécurité de vos informations

- **Chaque concours a ses propres paiements et réglages**, sans mélange.
- **Plusieurs personnes peuvent encaisser en même temps** (l'ordinateur du greffe et des téléphones) sans s'effacer mutuellement.
- **Chaque opération est notée** dans le journal de la caisse : rien ne s'efface.
- **Une copie de secours** de chaque fichier est gardée avant chaque modification (`.bak` dans le dossier `data/`).
- **Les fichiers pour le tableur sont protégés** : un nom ou une note qui ressemblerait à une formule n'est pas exécuté à l'ouverture dans Excel ou LibreOffice.
- **Pour sauvegarder**, **⚙ Paramètres**, partie 4, **Exporter** : un seul fichier .zip avec tout le concours.
- **Le mot de passe de la boîte mail reste sur cet ordinateur** : il n'est ni affiché, ni exporté avec le concours, ni gardé dans une copie de secours. **Oublier le mot de passe** (⚙ Paramètres, partie 3) l'efface.

> [!WARNING]
> **Attention aux onglets.** Dans un même navigateur, ouvrir un autre concours dans I@nseo change le concours de tous les onglets. Si vous encaissez depuis un onglet resté sur l'ancien concours, RegistrArc refuse et demande de recharger la page.

## Aide intégrée et suggestions

Ce mode d'emploi est disponible dans RegistrArc, même sans internet : bouton **? Aide** en haut des pages.

<img src="docs/images/aide.png" alt="L'aide dans le module, avec son sommaire" width="100%">

- Le **sommaire**, à droite, suit votre lecture ; sur téléphone, il s'ouvre avec le bouton **Sommaire**.
- Ses parties se replient : la partie en cours de lecture s'ouvre toute seule, et le **chevron** devant chaque partie l'ouvre ou la ferme.
- **Tout déplier**, **Tout replier** et **Imprimer** sont en haut de la page.
- Depuis les paramètres, l'aide s'ouvre directement sur la partie qui les concerne.

### Signaler un problème ou proposer une idée

Un bug, un écran pas clair, une idée pour le greffe ? Déposez un ticket (une « issue ») sur le dépôt GitHub du module, ou cliquez sur **Signaler un problème** en haut de l'aide :

**[github.com/Musica405archery/RegistrArc/issues](https://github.com/Musica405archery/RegistrArc/issues)**

1. Créez un compte GitHub gratuit si besoin, puis **New issue**.
2. Donnez un titre court, par exemple « La caisse n'affiche pas le fond de caisse ».
3. Expliquez ce que vous avez fait, ce que vous attendiez et ce qui s'est passé, avec la version de RegistrArc (en bas de la page **⚙ Paramètres**).
4. Une capture d'écran aide beaucoup.

> [!WARNING]
> Les tickets sont **publics**. N'y mettez pas de noms d'archers, de numéros de licence ni de données de paiement : masquez-les sur les captures d'écran.

## Mettre à jour le module

Quand une nouvelle version existe, un bouton vert **⬆ Mise à jour** apparaît en haut de la liste. Seul l'administrateur d'I@nseo le voit.

<img src="docs/images/bouton-mise-a-jour.png" alt="Bouton de mise à jour" width="100%">

Le bouton ouvre une page avec la version installée, la nouvelle version et ses nouveautés : cliquez sur **Installer la version…**. Seules les nouveautés de la dernière version sont affichées ; si vous sautez des versions, elles sont citées en dessous.

<img src="docs/images/mise-a-jour.png" alt="Page de mise à jour" width="100%">

- Vos paiements et vos réglages ne sont pas touchés.
- Une fois la mise à jour faite, **📖 Voir les nouveautés de la version…** ouvre les [notes de version](#notes-de-version) de l'aide, celles des versions sautées comprises.
- Chaque fichier téléchargé est vérifié avant d'être installé ; si un seul ne correspond pas, ou si l'installation échoue, rien n'est changé.
- La mise à jour installe toujours la dernière version publiée, tous ses fichiers ensemble.
- Le module vérifie s'il existe une nouvelle version toutes les 6 heures ; pour vérifier tout de suite, l'administrateur ouvre `update.php?force=1`.
- Sans internet, RegistrArc fonctionne normalement : le bouton n'apparaît simplement pas.

<details>
<summary>Quelle version est installée ? Pourquoi le bouton n'apparaît-il pas ?</summary>

<br>

La version est indiquée en petit en bas de la page **⚙ Paramètres** (par exemple « RegistrArc 1.5.7 ») et dans le sous-titre de l'aide. Le bouton de mise à jour n'apparaît que pour l'administrateur d'I@nseo, quand l'ordinateur a accès à internet et qu'une nouvelle version existe.

</details>

## Notes de version

Ce qui change pour vous à chaque nouvelle version. La version installée est écrite en petit, en bas de la page **⚙ Paramètres**.

### Version 1.5.7

- **Compatible avec la nouvelle version d'I@nseo** (2026-10-26, rev 127, mise à jour de décembre) : fonctions, base de données, menu, PDF et affichage vérifiés, rien ne change dans l'utilisation.
- **Nouvelle apparence, à la charte du nouvel I@nseo** : bandeau en carte au dégradé bleu marine avec des boutons en pastilles, cartes à bordure claire et coins arrondis, champs et boutons à bordure de 2 px, titres et en-têtes de colonnes en bleu. Même charte dans le Kiosk, les factures, la remise de chèques, les QR codes et les PDF.
- **Largeur des pages rétablie dans le nouvel I@nseo** : la liste, le tableau de bord et les paramètres avaient perdu 32 px ; la tuile **À vérifier** du tableau de bord passait à la ligne.
- **Page de mise à jour du module** : bandeau commun, comme les autres pages.
- **Aide** : captures d'écran refaites avec la nouvelle apparence.

<details>
<summary><strong>Version 1.5.6</strong></summary>

<br>

Avec les nouveautés de la 1.5.5, publiée le même jour.

- **Kiosk : tous les départs sont de nouveau affichés**, même ceux qui ont commencé, avec leurs archers. La 1.5.3 les masquait.
- **Kiosk : plus de places libres sous un départ commencé**, dès la 3e volée de la distance 1 reçue de l'ISK ou saisie flèche par flèche dans I@nseo, ou dès un score saisi en total ; il sort aussi de la carte des places. Voir [encaisser sur un téléphone](#encaisser-sur-un-téléphone-kiosk).
- **Factures : mention Absent** sous le nom d'un archer signalé absent, à l'écran comme dans le PDF envoyé par e-mail. Il reste sur la facture avec son paiement. Voir [les factures](#les-factures).
- **Liste : bandeau « Signalés absents »** : un clic sur un archer vaut prise en compte par le greffe, son bouton quitte le bandeau. Il reste signalé absent dans la liste et sur les factures. Voir [les archers absents](#les-archers-absents).
- **Liste : barre d'actions resserrée**, elle tient sur une ligne dès un écran de 1 280 px ; l'envoi par e-mail des engagements cochés est réduit à une enveloppe et au badge **Preview**.
- **Liste : total des engagements cochés** : dès qu'un engagement est coché, le total et le nombre en bas de la liste sont ceux de la sélection, plus ceux des engagements affichés. Voir [encaisser à l'ordinateur](#encaisser-à-lordinateur).
- **Tableau de bord : graphique « Encaissé au fil du temps » retiré** de la vue Trésorier ; les opérations restent dans la [caisse](#la-caisse).
- **Bandeau du haut identique sur toutes les pages** : même taille partout, sauf dans le Kiosk qui garde le sien (liste, tableau de bord, paramètres, aide, caisse…) ; les boutons restent à la même place d'une page à l'autre et celui de la page ouverte est en blanc, **Liste** compris. Ordre des boutons : Liste, Kiosk, Tableau de bord, ⚙ Paramètres, ? Aide.
- **Liste : récapitulatif toujours visible** : le nombre de lignes et le montant total restent collés en bas de l'écran pendant que la liste défile, comme la barre du Kiosk, dans les trois vues.
- **Kiosk : croix rouge à côté de la recherche**, comme dans la liste : elle efface la recherche et remet tous les filtres (tous les départs, payés et gratuits masqués). Voir [encaisser sur un téléphone](#encaisser-sur-un-téléphone-kiosk).
- **Kiosk : en-tête bleu sur toute la largeur de l'écran** ; la recherche et les archers restent dans la colonne du milieu.

</details>

<details>
<summary><strong>Version 1.5.4</strong></summary>

<br>

- **Mise à jour du module : seules les nouveautés de la dernière version** sont affichées avant l'installation ; les versions sautées sont citées en dessous. Une fois la mise à jour faite, un bouton ouvre ces notes de version. Visible dès la mise à jour suivante. Voir [mettre à jour le module](#mettre-à-jour-le-module).

</details>

<details>
<summary><strong>Version 1.5.3</strong></summary>

<br>

- **Kiosk : un départ qui a commencé disparaît**, son bouton et ses archers, dès la **3e volée de la distance 1** reçue de l'ISK ou saisie flèche par flèche dans I@nseo, ou dès un score saisi en total dans I@nseo. Ses archers restent dans la liste des engagements. Voir [encaisser sur un téléphone](#encaisser-sur-un-téléphone-kiosk).

</details>

<details>
<summary><strong>Version 1.5.2</strong></summary>

<br>

**Tableau de bord et paramètres**

- **Toutes les parties repliées à l'ouverture**, dans le tableau de bord comme dans les paramètres : un clic sur un bandeau ouvre la partie, qui reste ouverte tant que l'onglet du navigateur reste ouvert.
- **Vue Greffe, nouveaux indicateurs** dans **En bref** : **places occupées** et places libres pour un engagement sur place, **non payés** (montant à encaisser, signalés s'ils sont déjà passés au greffe), archers sur plusieurs départs, notes pour le greffe dans **À vérifier**.
- **Affluence au greffe** : les passages par quart d'heure et l'heure de pointe, pour prévoir les bénévoles ; les absents apparaissent dans le graphique de chaque départ.
- **Départs et blasons**, nouvelle partie : places prises et libres de chaque départ, **blasons à préparer** (archers présents par blason).
- **Engagements par arme**, femmes et hommes, dans **Qui vient ?**
- **Toutes les lignes** dans les graphiques : plus de regroupement « Autres clubs » ou « Autres catégories ».

**Envoi par e-mail** (preview)

- **Envoyer un e-mail de test** devient un bouton à part : **Enregistrer les paramètres** n'envoie plus d'e-mail.
- **Oublier le mot de passe** efface le mot de passe d'envoi de cet ordinateur.
- Plus aucune copie de secours du réglage d'envoi, qui pouvait garder un ancien mot de passe.

</details>

<details>
<summary><strong>Version 1.5.1</strong></summary>

<br>

- **Mot de passe d'application** : l'aide explique comment l'obtenir, pas à pas pour Gmail, et ce qu'il faut pour Orange, Free, SFR et La Poste. Sous la carte **Envoi par e-mail** des paramètres, **Comment obtenir ce mot de passe ?** ouvre cette partie de l'aide. Voir [obtenir un mot de passe d'application](#obtenir-un-mot-de-passe-dapplication).

</details>

<details>
<summary><strong>Version 1.5.0</strong></summary>

<br>


**Envoi par e-mail** (preview : fonction nouvelle, encore en test)

- **La facture et la feuille de marque par e-mail**, en PDF, depuis la boîte mail du club : Gmail, Orange, Free, SFR, La Poste ou le serveur du club. Réglage dans **⚙ Paramètres**, partie **3. Paiements et factures**, avec un e-mail de test. Outlook / Hotmail : incompatible pour le moment. Voir [envoyer par e-mail](#envoyer-par-e-mail).
- **Dans la liste** et **sous chaque facture** : **Envoyer par e-mail…**, dans le menu **Actions ▾** ou à côté d'**Imprimer** ; l'adresse est demandée avant l'envoi. La feuille de marque, cochée d'office seulement quand toutes les flèches de l'archer sont saisies, part à la fin du tir ; avant, la demande attend.
- **Plusieurs départs ou archers depuis la liste** : cochez-les, puis **Envoyer par e-mail…** à côté de **Facture groupée** (dès 2 engagements cochés). Une seule adresse, un seul e-mail, avec une seule facture pour les départs cochés et les feuilles de marque des tirs finis.
- **Copie à l'adresse d'envoi** décochée au départ (Paramètres, partie 3).
- **Tableau de bord, nouvelle vue Envois** : les demandes de facture (reçus demandés au Kiosk compris) et de feuille de marque, avec leur état, l'adresse à compléter, l'envoi d'une ligne ou de toutes les demandes prêtes, et le journal des envois.

**Factures**

- **La structure qui émet les factures** (nom, adresse, téléphone, e-mail, contact et son téléphone) se règle en bas de **⚙ Paramètres**, partie **3. Paiements et factures**, et s'affiche en haut de chaque facture ; un nouveau concours reprend celle du dernier. La mention Registr'Arc passe en pied de page. Voir [les factures](#les-factures).

**Dans la liste des engagements**

- **Note pour le greffe bien visible** : une étiquette jaune au crayon sous le nom de l'archer, au lieu du petit texte gris ; dans le Kiosk, sur toute la largeur de sa carte.
- **Archer absent finalement là** : **Présent : retirer l'absence**, dans le menu **Actions ▾** de sa ligne. Voir [les archers absents](#les-archers-absents).
- **Paiement gratuit saisi par erreur** (mode Gratuit ou 0 €) : **Changer le mode de paiement…**, dans le menu **Actions ▾**, encaisse le tarif de l'archer dans le bon mode, ou repasse la ligne en « Non payé » s'il n'a pas encore payé.

**Dans le Kiosk**

- **Les départs par leur nom** : chaque bouton porte le nom saisi dans I@nseo (« Samedi - 14h »), ou « Départ 1 » s'il n'en a pas ; le même nom sur la ligne de chaque archer, au-dessus de sa catégorie.
- **La butte de tir** n'ouvre plus que la carte des départs choisis qui ont 10 places ou moins.

</details>

<details>
<summary><strong>Version 1.4.0</strong></summary>

<br>


**Dans le Kiosk** (le « mode Kiosk » s'appelle maintenant simplement **Kiosk**)

- **Un écran refait** : en haut, **←** pour revenir à la liste et le prénom de l'opérateur, plus grands ; les chiffres en tuiles ; un interrupteur **payés / gratuits** pour afficher tout le monde ; **Tout sélectionner** à côté de la recherche. Voir [encaisser sur un téléphone](#encaisser-sur-un-téléphone-kiosk).
- **Places libres de chaque départ**, sous son nom : en vert, en orange à 10 places ou moins, « complet » en rouge. Elles viennent des réglages d'I@nseo (cibles × archers par cible) ; un archer signalé absent libère la sienne. Au-delà de 4 départs, des flèches **‹ ›** font défiler la rangée.
- **La butte de tir** ouvre la carte des places des départs choisis. À 10 places ou moins, elle donne les cibles restantes et leur blason, pour placer un archer de dernière minute (« 2 × Trispot · 40 cm · cible 5 »).
- **Pastille rouge** sur la butte quand un archer absent, ou un engagement supprimé d'I@nseo, libère une place sur un départ qui en a 10 ou moins ; la carte le précise (« 1 place libérée : 1 absent »). Au-delà de 10 places, rien ne s'affiche : la place s'ajoute simplement aux places libres.
- **Un reçu après avoir payé** : cochez des archers déjà payés, la barre du bas propose **Demander un reçu** (ou **Retirer le reçu**). La caisse ne bouge pas.
- **Jamais encaissé deux fois** : un archer déjà payé ou remboursé, coché avec d'autres, est laissé tel quel.

**Dans la liste des engagements**

- **Fin de ligne refaite** : le mode de paiement et **Valider** en vert ; une fois payé, le mode reste à la même place dans un champ gris. Le reste est dans le menu **Actions ▾** : **Facture**, **Note pour le greffe**, **Rembourser…**, **Annuler le paiement** (en rouge). Voir [encaisser à l'ordinateur](#encaisser-à-lordinateur).
- **Tag Reçu demandé** au bout de la ligne d'un archer qui attend un reçu : il ouvre sa facture.
- **Paiement gratuit** (mode Gratuit ou 0 €) : ni remboursé, ni annulé, à l'unité comme en masse ; son menu ne propose que **Facture** et **Note**.
- **Jamais de remboursement en mode Gratuit**, ni dans la liste, ni dans le Kiosk. Un fichier d'un autre poste encore en ancienne version, avec un remboursement « en Gratuit », est repris dans le mode du paiement. Voir [rembourser, corriger, noter](#rembourser-corriger-noter).

**Factures**

- **Reçu demandé** : émettre la facture efface la demande, dans la liste comme dans le Kiosk. Si une facture existe déjà pour ces départs, **Reçu remis** efface la demande sans en émettre une autre. Voir [les factures](#les-factures).
- **Chaque concours range ses factures à part.** Les factures déjà émises y sont réparties toutes seules à la première ouverture, avec leur numéro ; la numérotation continue.

</details>

<details>
<summary><strong>Version 1.3.0</strong></summary>

<br>


**Au greffe**

- **Feuille d'accueil du greffe** : le bouton **Accueil greffe** de la liste (à la place de « Liste Greffe ») ouvre un PDF par départ, rangé par lettre comme la liste alphabétique d'I@nseo : licence, club, cible, catégorie, blason, **tarif appliqué**, prix, paiement, et deux cases à cocher, **Prés.** et **Reçu**. Voir [la feuille d'accueil du greffe](#la-feuille-daccueil-du-greffe).

**Dans la liste des engagements**

- **Colonne Tarif** : « Standard », ou le libellé de la règle personnalisée appliquée à l'archer.
- **Filtre Club par numéro de structure** : le numéro s'affiche en petit, en italique gris, après le nom ; deux clubs au même nom restent distincts.
- **Rembourser** n'est proposé que si l'archer a payé plus de 0 € dans un autre mode que Gratuit. **En masse**, la même fenêtre qu'à l'unité (mode et motif), avec le nombre d'engagements et le total. Voir [rembourser, corriger, noter](#rembourser-corriger-noter).
- **Petit écran** : colonnes Catégorie et Statut resserrées ; si la fenêtre est trop étroite, seul le tableau défile de gauche à droite, avec une barre collée en bas de l'écran. Dans les trois vues.

**Factures**

- **Un numéro propre à chaque concours** : code du concours, numéro d'ordre qui repart à 001 pour chaque concours, puis date et heure d'émission, par exemple `DEMO26-003-20261212-1405`. Les factures déjà émises gardent leur numéro ; l'export / import du concours reprend le compteur. Voir [les factures](#les-factures).

**Dans l'aide**

- **Captures d'écran refaites**, chacune dans la partie du mode d'emploi qu'elle illustre.

</details>

<details>
<summary><strong>Version 1.2.9</strong></summary>

<br>

**Fin du concours**

- **Bilan financier** : une nouvelle page rassemble tout l'argent du concours, à imprimer ou enregistrer en PDF sur une page A4 : attendu, encaissé, reste dû, remboursements, mouvements de caisse, remises de chèques, clôtures, factures et reste dû par club. **Tableau de bord**, vue **Trésorier**, partie **5. Fin du concours**, **Ouvrir le bilan**. Voir [le bilan financier](#le-bilan-financier).

**Caisse**

- **Fond de caisse simplifié par défaut** : un seul montant à saisir ; le détail par pièces et billets reste au choix. Un fond déjà saisi pièce par pièce ne change pas.
- **Fond de caisse et clôture côte à côte**, à la même hauteur (l'un sous l'autre sur téléphone).
- **Remise de chèques** : un chèque qui paie plusieurs engagements reste bien regroupé dans le bordereau quand on coche ses engagements avec d'autres.

**Paramètres**

- **Un seul prix par défaut** : le prix du départ vaut pour chaque départ ; le bouton **+** ajoute le 2e départ pour un tarif dégressif. Voir [le prix des inscriptions](#le-prix-des-inscriptions).
- **Les centimes sont acceptés** dans les tarifs (8,50 €), le plafond par archer et les tarifs spéciaux.
- **Catégories en couleur** : rose pour celles qui finissent par F ou W, bleu pour H ou M, arc-en-ciel pour les autres.

**Dans l'aide**

- **Sommaire repliable** : à droite, chaque partie se replie ou se déplie d'un clic sur son chevron ; la partie en cours de lecture s'ouvre toute seule.

</details>

<details>
<summary><strong>Version 1.2.8</strong></summary>

<br>

**Sauvegarder et changer d'ordinateur**

- **Un seul fichier pour tout le concours** : dans **⚙ Paramètres**, partie 4, **Exporter** crée un fichier .zip avec les paramètres, les paiements et la sauvegarde complète (caisse, remises, clôtures, notes, pointages, factures). **Importer** le reprend aussitôt, sur le même ordinateur comme sur un autre. Voir [sauvegarder, recopier sur un autre ordinateur](#sauvegarder-recopier-sur-un-autre-ordinateur).
- **Un fichier d'un autre concours** n'est pas importé sans votre accord : RegistrArc propose **Importer quand même** ou **Annuler**.
- Les anciens boutons Exporter / Importer de la liste et la sauvegarde du tableau de bord disparaissent : tout se fait dans les paramètres. Les anciens fichiers .json s'importent toujours.

**Dans l'aide**

- **Un mode d'emploi réorganisé** : un tableau « Par où commencer », puis quatre étapes (installer, préparer le concours, le jour du concours, suivre et terminer), une partie par tâche, et de nouvelles captures d'écran (absents, remboursement, export / import, QR codes).

</details>

<details>
<summary><strong>Version 1.2.7</strong></summary>

<br>


**Au greffe**

- **Archer absent** : dans le Kiosk, le bouton **Absent** (au petit girophare) signale l'archer au greffe. S'il a déjà payé, RegistrArc demande s'il faut rembourser son départ (motif « Archer absent », dans le mode de son paiement ou le mode choisi). **Présent** retire le signalement. Voir [encaisser sur un téléphone](#encaisser-sur-un-téléphone-kiosk).
- **Les absents dans la liste** : un bouton par archer absent en haut de la liste (girophare, **ABSENT**, nom, prénom, cible), son nom barré, et le statut **Absents** dans le filtre pour les voir tous. Pointer l'archer qui arrive finalement retire le signalement. Le tableau de bord les compte dans « À vérifier ».
- **Archer payé puis supprimé d'I@nseo** : son engagement et son paiement sont gardés, l'argent encaissé ne disparaît pas. Il n'est visible qu'avec le statut **Absents**, pour être remboursé si besoin.
- **Gratuit, c'est 0 €** : un départ gratuit ou offert affiche 0 € dans le Kiosk ; en mode Gratuit, le total, le bouton et les confirmations indiquent 0 €.

**Imports**

- **Importer des paramètres** remplace tous les réglages du concours : RegistrArc le dit avant l'import et le confirme après, avec une copie de secours de l'ancien réglage.
- **Importer les paiements d'un autre poste** : les paiements du fichier remplacent ceux de l'ordinateur (tous pour un fichier exporté sans filtre, seulement les siens pour un fichier filtré), remboursements compris. RegistrArc annonce ce qui va changer, puis le résume.

</details>

<details>
<summary><strong>Version 1.2.6</strong></summary>

<br>

**Au greffe**

- **Encaisser pointe l'archer** : valider un paiement depuis la liste ou le Kiosk note aussi l'archer comme passé au greffe pour ce départ. C'est réglé par défaut ; l'option se décoche dans **⚙ Paramètres**, partie **Paiements**.
- **Supprimer le paiement défait tout** : l'engagement redevient à payer, le remboursement éventuel est annulé, et l'archer n'est plus pointé au greffe.
- **Un remboursement demande toujours un motif** (forfait, erreur d'inscription…), noté dans la caisse.
- **Les boutons groupés** (Valider, Supprimer le paiement, Rembourser) ne s'activent qu'à partir de 2 engagements cochés ; pour un seul, utilisez les boutons de sa ligne. Le nombre d'engagements cochés s'affiche une fois, devant les boutons.
- **Le choix de la vue** (Par engagement, Par archer, FdM) est à droite du titre « Actions sur les engagements sélectionnés », le champ **Opérateur** juste dessous.
- **Plus d'inscription tardive** : la case et la majoration disparaissent.

**Pour le trésorier**

- **Un tableau de bord plus clair**, en deux vues : **Greffe** (en bref, passage au greffe départ par départ, qui vient, outils) et **Trésorier** (en bref, caisse, recettes, banque et factures, sauvegarde et fin du concours). Chaque partie se replie d'un clic sur son bandeau. Voir [le tableau de bord](#le-tableau-de-bord).
- **Clôture de caisse simplifiée** : à chaque clôture, comptez pièce par pièce ou tapez un seul montant, quel que soit le type du fond de caisse.
- **Des logos pour les moyens de paiement** (pièces, chèque, carte, virement…), dans les paramètres et le Kiosk.

**Dans les paramètres**

- **Une page en quatre parties numérotées** : catégories, tarifs, paiements, export / import. Chaque partie se replie, et **Enregistrer les paramètres** reste toujours visible en bas de l'écran.
- **Le numéro du concours** est rappelé sous le titre, pour retrouver ses fichiers.
- **Finales** : un archer compte comme finaliste individuel seulement si sa catégorie est dans une épreuve qui a des phases finales.

</details>

<details>
<summary><strong>Version 1.2.5</strong></summary>

<br>

**Au greffe**

- **Imprimer les feuilles de marque** : choisissez **FdM** au-dessus du champ Opérateur. La liste montre chaque archer avec sa cible et le score déjà saisi. **Imprimer** sort la feuille d'un archer ; cochez-en plusieurs pour les avoir toutes dans un seul PDF. La feuille est celle d'I@nseo : chaque flèche, le total de chaque volée, le cumul, et le logo du club. Voir [imprimer les feuilles de marque](#imprimer-les-feuilles-de-marque).
- **La page Terrain du tableau de bord disparaît** : le suivi du comptoir se fait dans la liste, vue **Par archer**. Le tableau de bord garde ses pages Greffe et Trésorier.

**Dans l'aide**

- **Signaler un problème** : un bouton en haut de l'aide ouvre GitHub pour décrire un bug ou proposer une idée. Voir [signaler un problème](#signaler-un-problème-ou-proposer-une-idée).
- **Ces notes de version**, écrites simplement, et tout ce qui concerne les mises à jour regroupé à la fin de l'aide.

</details>

<details>
<summary><strong>Version 1.2.4</strong></summary>

<br>

**Au greffe**

- **Pointer les archers qui arrivent** : choisissez **Par archer** au-dessus du champ Opérateur. La liste montre une ligne par archer et une colonne par départ. Quand un archer se présente, cliquez sur la **croix rouge** : elle devient une **coche verte**, et sa cible et son blason s'affichent. Sous chaque départ, un petit compteur indique combien d'archers il reste à accueillir (par exemple **8/25**). Voir [le passage au greffe](#pointer-le-passage-au-greffe).
- **Chercher plus vite** : la liste se met à jour pendant que vous tapez, sans bouton à cliquer. La **croix rouge** à côté de la recherche efface tous les filtres.
- **Plusieurs archers d'un coup** : séparez les noms par un point-virgule, par exemple `terrieur ; dupont`.
- **Archer surclassé** : quand un archer tire dans une catégorie plus âgée que la sienne, sa catégorie s'affiche en rouge, comme dans le Kiosk.

**Pour le trésorier**

- **La caisse a déménagé** : elle se trouve maintenant dans le **Tableau de bord**, page **Trésorier**, sous les graphiques. Le bouton « Caisse » du menu a disparu.
- **Fond de caisse** : notez la monnaie mise dans la caisse avant d'ouvrir, au choix pièce par pièce et billet par billet, ou en un seul montant. Il est compté dans les espèces attendues.
- **Clôture** : comptez la caisse de la même façon. RegistrArc affiche l'écart éventuel et la somme à retirer en laissant le fond dans la caisse.

**Pour régler les tarifs**

- **Un prix par départ** : chaque départ peut avoir son propre supplément, par exemple 10 € le premier, + 7 € le deuxième, + 4 € le troisième. Le bouton bleu **+** ajoute un départ, jusqu'au nombre de départs du concours.
- **Club organisateur gratuit par défaut** : changez les montants si votre club fait payer ses propres archers.
- **Plus de majoration pour inscription tardive.**

</details>

<details>
<summary><strong>Version 1.2.3</strong></summary>

<br>

- Le bouton **Mise à jour** installe toujours la toute dernière version, sans délai d'attente après sa sortie. Rien ne change dans l'utilisation du module.

</details>

<details>
<summary><strong>Versions 1.2.0 à 1.2.2</strong></summary>

<br>

- **L'aide dans le module** : ce mode d'emploi s'ouvre avec le bouton **? Aide**, même sans internet.
- **Un tableau de bord en trois pages** (Greffe, Trésorier, Terrain), avec les chiffres utiles et des graphiques, et les points à vérifier signalés ⚠.
- **La carte des clubs** montre d'où viennent les archers.
- **Dans le Kiosk** : le blason de chaque archer, et en rouge ce qui mérite un coup d'œil (blason inhabituel, archer surclassé). Un archer remboursé n'est plus compté dans ce qui reste à encaisser.
- **Des mises à jour plus sûres** : chaque fichier est vérifié avant d'être installé.
- **Des exports pour tableur plus sûrs** : une valeur saisie ne peut plus être prise pour une formule par Excel ou LibreOffice.
- La version installée s'affiche en bas de la page **⚙ Paramètres**.

</details>

---

<p align="center">
  <sub>
    Informations techniques (fichiers, stockage, publication d'une version) : <a href="docs/MAINTENANCE.md">docs/MAINTENANCE.md</a><br>
    Module développé pour la gestion des compétitions de tir à l'arc avec I@nseo · Made with &lt;3 avec Open WebUI
  </sub>
</p>
