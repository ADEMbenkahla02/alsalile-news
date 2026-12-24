# Dépendances, accès et clés API

| Module | Dépendances à décider / obtenir | Solution manuelle de lancement |
|---|---|---|
| Assistance IA | Fournisseur approuvé, compte, clé secrète, modèle, région, politique de conservation et droits sur les contenus | Rédaction, résumé et correction manuels |
| Sport | Fournisseur/licence, compétitions couvertes, clé API, quotas, attribution, fraîcheur des scores | Saisie contrôlée des calendriers, scores et classements avec source et horodatage |
| Marchés | Fournisseur financier autorisé, instruments, délai temps réel/différé, clé, attribution et licence d’affichage | Valeurs saisies manuellement, horodatées, sourcées et clairement marquées comme non temps réel |
| Direct | Fournisseur/plateforme, URL de flux, droits territoriaux et temporels, lecteur/format, modération | Liens vers flux dont l’autorisation a été vérifiée; aucune retransmission non licenciée |
| PDF / Flipbook | Fichiers PDF fournis, droits de distribution, hébergement, règles d’archivage et éventuel lecteur tiers | Publication de PDF autorisés et téléchargement direct |
| Médias | Sources, consentements, licences, crédits, stockage et limites de taille | Téléversement éditorial avec validation et attribution |

## Éléments manquants
Aucun fournisseur ni compte, clé, licence, budget, région, quota ou SLA n’a été communiqué. Aucune intégration n’est réputée disponible. Les secrets devront rester côté serveur et hors dépôt; jamais dans les maquettes ou le frontend. Définir responsables de renouvellement, rotation, alertes de quota, politique de panne et mentions de source avant intégration.
