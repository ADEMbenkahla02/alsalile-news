# Schéma relationnel

```mermaid
erDiagram
 USERS ||--o{ ARTICLES : authors
 USERS ||--o{ MEDIA : uploads
 USERS }o--o{ ROLES : assigned
 ROLES }o--o{ PERMISSIONS : grants
 SECTIONS ||--o{ CATEGORIES : groups
 CATEGORIES ||--o{ CATEGORIES : parent
 SECTIONS ||--o{ ARTICLES : contains
 ARTICLES ||--o{ ARTICLE_VERSIONS : revisions
 ARTICLES }o--o{ TAGS : tagged
 ARTICLES }o--o{ MEDIA : attached
 ARTICLES }o--o{ ARTICLES : related
 NEWSPAPER_EDITIONS ||--o{ EDITION_PAGES : contains
 SPORTS ||--o{ COMPETITIONS : has
 COMPETITIONS ||--o{ SEASONS : has
 SEASONS }o--o{ TEAMS : includes
 SEASONS ||--o{ SPORTS_MATCHES : schedules
 TEAMS ||--o{ PLAYERS : fields
 SEASONS ||--o{ STANDINGS : ranks
 TEAMS ||--o{ STANDINGS : receives
```

Les associations N:N passent par des tables pivot. Les fichiers médias restent sur le disque; la base stocke leurs chemins et métadonnées.

La colonne nullable `articles.approved_content_hash` conserve l'empreinte du contenu éditorial approuvé. Les articles approuvés avant l'ajout de cette colonne doivent être réapprouvés avant publication.

La migration T04 ajoute aux articles le titre arabe, la signature éditoriale, les mots-clés, l'URL canonique et les dates éditoriales, ainsi qu'une relation ordonnée vers des articles connexes. Chaque création/sauvegarde crée un `article_versions.snapshot`; restaurer une version ajoute une nouvelle entrée sans effacer l'historique. La médiathèque conserve crédits, légendes, textes alternatifs et chemins dérivés WebP/AVIF facultatifs.
