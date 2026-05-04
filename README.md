# 🥚 SheepDragon - Événement Dragon Egg

Plugin PocketMine-MP (API 5.0.0) pour un événement **Dragon Egg** totalement configurable.

## Fonctionnement

- Un Dragon Egg apparaît aléatoirement dans la warzone.
- Les joueurs doivent le taper pour monter dans le classement.
- Tous les **20 coups** (configurable), l'œuf :
  - se téléporte aux alentours,
  - gagne **+100% multiplicateur** (configurable).
- Après **7 téléportations** (configurable), l'événement se termine.
- L'œuf peut apparaître sous 2 formes :
  - Classique
  - Doré (**75%** par défaut, configurable)
- À la fin, **Top 5** récompensé via **commandes console** configurables.

## Commande admin

`/sheepdragon <start|stop|reload|status>`

- `start` : lance l'événement
- `stop` : stoppe l'événement en cours
- `reload` : recharge la configuration
- `status` : affiche l'état actuel

Permission: `sheepdragon.command.admin`

## Auto-lancement

Dans `resources/config.yml`:

```yml
event:
  auto-start-interval-seconds: -1
```

- `-1` (ou `<= 0`) = **désactivé**
- `> 0` = lancement automatique toutes les X secondes

## Récompenses (comme Pinata)

Les récompenses sont exécutées via commandes avec `{player}` remplacé automatiquement:

```yml
top-rewards:
  "1":
    - "money add {player} 500"
    - "eco give {player} 25000"
```

Tu peux brancher n'importe quelle économie / points / token en modifiant les commandes.

## Fichiers du plugin

- `plugin.yml` : metadata + commande/permission
- `resources/config.yml` : configuration complète
- `src/SheepDragon/Main.php` : bootstrap plugin
- `src/SheepDragon/manager/DragonEggManager.php` : logique événement
- `src/SheepDragon/listener/DragonEggListener.php` : gestion des hits
- `src/SheepDragon/command/SheepDragonCommand.php` : commande admin
- `src/SheepDragon/entity/DragonEggEntity.php` : entité Dragon Egg
# SheepDragon
