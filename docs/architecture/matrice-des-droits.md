# Matrice des droits - Tâche 03

| Fonctionnalité | Visiteur public | Journaliste | Rédacteur en chef |
|---|---|---|---|
| Consulter les articles publiés | Autorisé | Autorisé | Autorisé |
| Accéder à la rédaction | Refusé | Autorisé | Autorisé |
| Créer un article | Refusé | Autorisé | Autorisé |
| Modifier son propre article | Refusé | Autorisé selon statut et permission; pas après approbation | Autorisé |
| Modifier l'article d'un autre journaliste | Refusé | Refusé | Autorisé |
| Consulter l'article d'un autre journaliste | Refusé | Refusé | Autorisé |
| Supprimer l'article d'un autre journaliste | Refusé | Refusé | Autorisé |
| Publier directement | Refusé | Refusé sans délégation active | Autorisé sans délégation, après approbation courante |
| Publier avec délégation active | Refusé | Autorisé si auteur, actif et dans le périmètre | Autorisé |
| Approuver, rejeter ou demander des corrections | Refusé | Refusé | Autorisé |
| Gérer les journalistes | Refusé | Refusé | Autorisé |
| Gérer les délégations | Refusé | Refusé | Autorisé |
| Consulter les journaux d'audit | Refusé | Refusé | Autorisé |

## Précisions

- Un journaliste ne peut voir, modifier, soumettre ou supprimer que ses propres articles. Les publications publiées ne sont pas modifiables par le propriétaire.
- La liste de rédaction filtre toujours les articles par auteur pour un journaliste; un identifiant de journaliste fourni par le client ne peut pas étendre cette liste.
- La publication sans délégation est refusée côté serveur, même si un rôle secondaire a la permission `articles.publish`. Le rédacteur en chef publie librement.
- Une délégation doit être active, non révoquée, démarrée, non expirée et correspondre à l'article.
- Une portée globale doit être explicitement exprimée par `global: true`. Une portée restreinte exige au moins une liste non vide de rubriques ou de catégories; si les deux sont fournies, les deux doivent correspondre.
- Une approbation est liée à une empreinte de la version éditoriale. Toute modification de contenu invalide l'empreinte; un article soumis, approuvé ou rejeté modifié repasse à `submitted` et doit être approuvé de nouveau. La publication compare l'empreinte actuelle avec celle de la dernière approbation.
- Les réponses publiques des articles exposent uniquement l'identifiant public de signature et le nom de l'auteur, jamais son e-mail ou l'état interne de son compte.
- Seul le rédacteur en chef peut approuver, rejeter ou demander des corrections.
- Le journaliste reçoit `articles.create`, `articles.update` et `articles.submit`, en plus des permissions médias existantes. Il ne reçoit pas les permissions d'administration, de revue ou de publication.
- Un compte désactivé ou retiré est immédiatement refusé par le middleware Sanctum et ne peut pas ouvrir une nouvelle session.
- Le retrait utilise un soft delete: les articles et leurs relations d'auteur restent disponibles avec la signature historique.
- Les journaux sont append-only par le modèle, son query builder Eloquent et les triggers de base de données; un administrateur capable de modifier le schéma peut neutraliser les triggers.
