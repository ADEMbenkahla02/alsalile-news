# Matrice des droits - Tâche 03

| Fonctionnalité | Visiteur public | Journaliste | Rédacteur en chef | Administrateur |
|---|---|---|---|
| Consulter les articles publiés | Autorisé | Autorisé | Autorisé |
| Accéder à la rédaction | Refusé | Autorisé | Autorisé | Refusé |
| Créer un article | Refusé | Autorisé | Autorisé | Refusé |
| Modifier son propre article | Refusé | Autorisé selon statut et permission; pas après approbation | Autorisé | Refusé |
| Modifier l'article d'un autre journaliste | Refusé | Refusé | Autorisé | Refusé |
| Consulter l'article d'un autre journaliste | Refusé | Refusé | Autorisé | Refusé |
| Supprimer l'article d'un autre journaliste | Refusé | Refusé | Autorisé | Refusé |
| Publier directement | Refusé | Refusé sans délégation active | Autorisé sans délégation, après approbation courante | Refusé |
| Publier avec délégation active | Refusé | Autorisé si auteur, actif et dans le périmètre | Autorisé | Refusé |
| Approuver, rejeter ou demander des corrections | Refusé | Refusé | Autorisé | Refusé |
| Gérer les comptes journalistes et rédacteurs en chef | Refusé | Refusé | Refusé | Autorisé |
| Gérer les délégations | Refusé | Refusé | Autorisé | Refusé |
| Consulter les journaux d'audit | Refusé | Refusé | Autorisé | Refusé |
| Gérer les rubriques et sous-rubriques | Refusé | Refusé | Autorisé avec `catalog.manage` | Refusé |
| Téléverser des médias | Refusé | Autorisé avec `media.create` | Autorisé | Refusé |
| Modifier les métadonnées de ses médias | Refusé | Autorisé avec `media.update` | Autorisé | Refusé |
| Consulter/restaurer les versions de son article | Refusé | Autorisé selon l'accès/mise à jour de l'article | Autorisé | Refusé |
| Gérer les rubriques éditoriales et publier des articles | Refusé | Refusé | Autorisé selon les permissions T03/T04 | Refusé |

## Précisions

- Un journaliste ne peut voir, modifier, soumettre ou supprimer que ses propres articles. Les publications publiées ne sont pas modifiables par le propriétaire.
- La liste de rédaction filtre toujours les articles par auteur pour un journaliste; un identifiant de journaliste fourni par le client ne peut pas étendre cette liste.
- La publication sans délégation est refusée côté serveur, même si un rôle secondaire a la permission `articles.publish`. Le rédacteur en chef publie librement.
- Une délégation doit être active, non révoquée, démarrée, non expirée et correspondre à l'article.
- Une portée globale doit être explicitement exprimée par `global: true`. Une portée restreinte exige au moins une liste non vide de rubriques ou de catégories; si les deux sont fournies, les deux doivent correspondre.
- Une approbation est liée à une empreinte de la version éditoriale. Toute modification de contenu invalide l'empreinte; un article soumis, approuvé ou rejeté modifié repasse à `submitted` et doit être approuvé de nouveau. La publication compare l'empreinte actuelle avec celle de la dernière approbation.
- Les réponses publiques des articles exposent uniquement l'identifiant public de signature et le nom de l'auteur, jamais son e-mail ou l'état interne de son compte.
- Seul le rédacteur en chef peut approuver, rejeter ou demander des corrections.
- L'administrateur principal est le seul rôle autorisé à créer, modifier, désactiver, réactiver ou réinitialiser les comptes éditoriaux. Il ne dispose pas des permissions de revue, de publication ou de gestion du catalogue.
- Les connexions utilisent des guards de session distincts (`admin` et `web`) et une connexion réussie déconnecte l'autre guard. Les comptes temporaires doivent changer leur mot de passe avant d'accéder aux espaces web ou à l'API.
- Le journaliste reçoit `articles.create`, `articles.update`, `articles.submit` et les permissions `media.read`, `media.create`, `media.update`. Il ne reçoit pas `catalog.manage`, ni les permissions de revue ou de publication.
- Le rédacteur en chef conserve `articles.review`, `articles.publish`, `delegations.manage`, `audit.view` et `catalog.manage`; il ne reçoit pas `journalists.manage` ni `users.manage`.
- Le rôle `admin` reçoit `journalists.manage` et `users.manage`, sans permission éditoriale de contenu.
- Un compte désactivé ou retiré est immédiatement refusé par le middleware Sanctum et ne peut pas ouvrir une nouvelle session.
- Le retrait utilise un soft delete: les articles et leurs relations d'auteur restent disponibles avec la signature historique.
- Les journaux sont append-only par le modèle, son query builder Eloquent et les triggers de base de données; un administrateur capable de modifier le schéma peut neutraliser les triggers.


## Complément T05 — revue et programmation

- La file et les décisions de revue sont réservées au rôle rédacteur en chef; les journalistes ne peuvent ni prendre en charge, approuver, refuser, programmer sans délégation, ni archiver.
- Les journalistes peuvent lire l’historique et les commentaires de leurs propres articles, y compris après refus, correction, publication ou archivage. La lecture d’un article d’un autre journaliste reste refusée.
- Une programmation utilise le droit de publication déjà défini en T03, saisit l’heure `Africa/Tunis`, et passe par le worker Laravel. Elle ne change aucune attribution de rôle ou permission T03/T04.
- L’archivage est réservé au rédacteur en chef avec la permission existante `articles.delete`; un refus ou un article à corriger ne peut pas être publié.
- Le public ne voit qu’un article au statut `published` dont `published_at` est atteint.