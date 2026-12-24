# Plan des écrans — AL SALIL NEWS

## Périmètre
Document de conception préalable, sans intégration fonctionnelle. Trois langues (arabe RTL, français et anglais LTR), thèmes clair/sombre et points de rupture mobile/desktop.

## Arborescence publique
```
Accueil / Une
├── Actualités
│   ├── Toutes les actualités
│   ├── Nationales / Internationales / Arabe
│   ├── Politique / Économie / Sport / Culture / Technologie / Santé / Société
│   ├── Article (titre, chapô, auteur, date, média, corps, partage, associés)
│   └── Profil journaliste
├── Quotidien numérique
│   ├── Éditions du jour / Archives (date, édition)
│   └── Lecteur PDF / Flipbook (pages, zoom, téléchargement)
├── Sport
│   ├── Centre / Compétitions / Saisons
│   ├── Clubs / Joueurs / Matchs
│   └── Résultats / Classements / Forme / Statistiques
├── Multimédia (vidéos, reportages, photos, podcasts)
├── Direct (flux autorisés)
├── Économie et marchés
├── Jeux et concours / Horoscopes
├── Recherche (résultats filtrables)
└── À propos / Contact
```

## Arborescence privée
```
Connexion
├── Espace journaliste
│   ├── Tableau de bord / Mes articles / Brouillons / Soumis / Corrections
│   └── Article (rédaction, médias, rubrique, aperçu, sauvegarde, soumission)
└── Espace rédacteur en chef
    ├── Tableau de bord / File de relecture / Révision et décision
    ├── Comptes et permissions / Gestion éditoriale
    ├── Une et programmation / Éditions du journal
    └── Paramétrage des modules et contenus
```

## Principes d’écran
- La Une mobile présente alerte puis article principal, avant les blocs secondaires.
- La grille desktop RTL place le récit principal au centre, avec colonnes secondaires distinctes.
- Publicité identifiée et séparée visuellement du contenu rédactionnel.
- Titres longs testés sans troncature abusive; médias avec texte alternatif; focus clavier visible.
- Arabe utilise Tajawal fourni; `dir=rtl` au niveau de la page. Français/anglais utilisent `dir=ltr`.
- Clair/sombre conserve contraste AA visé, hiérarchie et état des composants.

## Ressources inspectées
`assets/images/logo2.png`, `logo3.png`, visuels de rubriques et `assets/fonts/Tajawal-{Regular,Bold}.ttf`. Les images de rubrique servent de visuels éditoriaux de maquette, sans leur attribuer un événement réel.
