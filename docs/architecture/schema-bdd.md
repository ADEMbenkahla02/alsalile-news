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
