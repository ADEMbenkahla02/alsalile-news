# Rapport final — Tâche 1 : cadrage UX/UI

## Livrables réalisés
1. `01-plan-des-ecrans.md` — architecture publique et privée.
2. `02-parcours-utilisateurs.md` — parcours visiteur, journaliste, rédacteur en chef et cycle de vie d’un article.
3. `03-matrice-des-permissions.md` — droits par profil et points à formaliser.
4. `04-maquette-desktop-1440.png` — Une éditoriale RTL, PNG contrôlé, 1440 × 1800 px.
5. `05-maquette-mobile-390.png` — Une mobile RTL empilée, PNG contrôlé, 390 × 3475 px.
6. `06-wireframes-article-lecteur-sport.png` — wireframes Article, Lecteur numérique et Sport, PNG contrôlé, 1440 × 1200 px.
7. `07-dependances-et-cles-api.md` — dépendances IA, Sport, Marchés, Direct, PDF et médias avec solutions manuelles.
8. `08-rapport-final-tache-1.md` — présent rapport.

## Validation des cinq critères
- [x] Cartographie des trois profils et workflow de rédaction, relecture et publication documentés.
- [x] Maquettes desktop et mobile conçues avec hiérarchie RTL, logo, recherche, langues, navigation, alerte et actualité principale.
- [x] Dossiers, Top 5 numéroté, vidéo, publicité distincte, édition numérique, sport et économie représentés; priorité mobile donnée à l’alerte et à la Une.
- [x] Wireframes Article, Lecteur et Sport fournis; AR/FR/EN, RTL/LTR, titres longs et thèmes clair/sombre documentés.
- [x] Dépendances et clés à obtenir pour IA, Sport, Marchés et Direct, avec procédures manuelles, consignées.

## Contrôle des maquettes
Les trois PNG ont été ouverts avec System.Drawing et leurs dimensions relevées. La maquette desktop mesure 1440 px de large; la maquette mobile mesure exactement 390 px de large; le planche de wireframes contient les trois interfaces. Pillow a été installé et utilisé pour valider l’image mobile : format PNG, 390 × 3000 px à la vérification Pillow. Une capture plus récente a été contrôlée par System.Drawing à 390 × 3475 px. Le rendu mobile conserve l’ordre alerte puis article principal et empile les sections.

## À valider avant toute intégration
- Hiérarchie finale de la Une et contenus éditoriaux par la rédaction.
- Fournisseurs, comptes, clés, licences, quotas, régions, délais de données et responsabilités d’exploitation.
- Permissions détaillées, notamment publication directe, délégations, dépublication et administration technique.
- Textes définitifs et traductions AR/FR/EN, crédits et droits des médias.

Cette tâche reste de la conception. Aucun backend, endpoint API ou module éditorial fonctionnel n’a été ajouté.
