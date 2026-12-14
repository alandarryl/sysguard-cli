# 🛡️ SysGuard — Automatisation & Tableau de Bord de Maintenance Système (PHP 8.4)

**SysGuard** est une application hybride (CLI + Interface Web) développée en **PHP 8.4** avec **Symfony Console**. Elle permet d'automatiser les tâches critiques d'administration d'un environnement serveur ou de développement : audit des ressources disque, sauvegarde compressée de bases de données MySQL, optimisation d'images par lots au format WebP et journalisation complète des opérations.

---

## 🎯 Pourquoi ce projet ?

Dans un environnement de développement ou sur un serveur web, les tâches de maintenance (sauvegarder les bases de données, surveiller l'espace disque, compresser les images trop lourdes) sont souvent répétitives et sujettes à l'oubli. 

**SysGuard** résout ce problème avec une double approche :
1. **Un moteur en ligne de commande (CLI) automatisable** : exécutable manuellement ou planifiable via le *Planificateur de tâches Windows* ou *Cron* sous Linux.
2. **Une interface Web d'administration (*Control Center*)** : permettant à un utilisateur non technique de déclencher ces mêmes commandes système en un clic, de visualiser la sortie du terminal en direct et de consulter les journaux d'activité.

---

## ✨ Fonctionnalités détaillées

| Commande CLI | Bouton Web associé | Description technique |
| :--- | :--- | :--- |
| `app:system:audit [path]` | **1. Audit Système** | Analyse la version PHP active, l'OS, l'espace disque libre/total et calcule le nombre et le poids total des fichiers d'un répertoire. |
| `app:db:backup <database>` | **2. Backup MySQL** | Exporte la base MySQL ciblée via `mysqldump`, compresse le fichier `.sql` en archive `.zip` horodatée et supprime automatiquement les sauvegardes dépassant la durée de rétention configurée. |
| `app:images:optimize <source>` | **3. Optimiser Images** | Parcourt un dossier d'images (`JPG`, `PNG`), les redimensionne si elles dépassent la largeur maximale (`--max-width`), les convertit en **WebP** (`Intervention Image v4`) et affiche l'espace économisé. |
| `app:maintenance:run` | **4. Routine Complète** | Orchestrateur qui exécute séquentiellement l'audit système, la sauvegarde MySQL et l'optimisation d'images, puis mesure le temps total d'exécution. |

### Fonctionnalités transverses
* **Journalisation structurée (`Monolog`)** : Chaque exécution, réussite ou erreur (ex. image corrompue, échec SQL) est enregistrée avec horodatage dans `storage/logs/sysguard.log`.
* **Architecture découplée** : L'interface Web (`public/index.php`) ne duplique aucun code métier ; elle pilote directement les commandes Symfony Console via `BufferedOutput`.
* **Qualité de code garantie** : Typage strict (`declare(strict_types=1);`) et validation par analyse statique avec **PHPStan (Niveau 6)**.

---

## 🏗️ Architecture du projet

```text
sysguard-cli/
├── bin/
│   └── console                  # Point d'entrée de l'application en ligne de commande (CLI)
├── public/
│   └── index.php                # Interface Web d'administration (SysGuard Control Center)
├── src/
│   └── Command/
│       ├── SystemAuditCommand.php     # Logique d'audit disque et fichiers
│       ├── DbBackupCommand.php        # Logique d'export mysqldump, compression ZIP et rotation
│       ├── OptimizeImagesCommand.php  # Logique de conversion WebP via Intervention Image v4
│       └── MaintenanceRunCommand.php  # Orchestrateur global des 3 tâches
├── storage/
│   ├── backups/                 # Archives ZIP des bases de données sauvegardées
│   ├── logs/                    # Journaux d'exécution générés par Monolog
│   └── test-images/             # Dossier de démonstration pour l'optimisation d'images
├── .env.example                 # Modèle des variables d'environnement
├── composer.json                # Dépendances et autoloading PSR-4
└── README.md                    # Documentation du projet



# 1. Cloner le dépôt
git clone [https://github.com/votre-utilisateur/sysguard-cli.git](https://github.com/votre-utilisateur/sysguard-cli.git)
cd sysguard-cli

# 2. Installer les dépendances PHP
composer install

# 3. Créer le fichier de configuration environnementale
copy .env.example .env




## 💻 Guide d'utilisation


### Mode 1 : En ligne de commande (Terminal)


# Afficher toutes les commandes disponibles
php bin/console list

# Auditer l'espace disque et les fichiers du dossier courant
php bin/console app:system:audit

# Sauvegarder une base de données spécifique (ex: phpmyadmin)
php bin/console app:db:backup phpmyadmin

# Optimiser toutes les images d'un dossier en WebP (qualité 85%, largeur max 1600px)
php bin/console app:images:optimize storage/test-images --quality=85 --max-width=1600

# Lancer la maintenance complète automatisée
php bin/console app:maintenance:run --db=phpmyadmin --images-dir=storage/test-images




### Mode 2 : Via l'interface Web (Control Center)


php -S localhost:8000 -t public
