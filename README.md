# SysGuard CLI — Automatisation & Maintenance Système (PHP 8.4)

Outil en ligne de commande (CLI) développé en **PHP 8.4** avec **Symfony Console** permettant d'automatiser l'audit système, la sauvegarde compressée de bases MySQL et l'optimisation d'images WebP par lots.

## Fonctionnalités
- `app:system:audit` : Vérification de l'environnement PHP, de l'espace disque disponible et inventaire des fichiers.
- `app:db:backup <database>` : Export SQL via `mysqldump`, compression ZIP horodatée et rotation automatique des anciennes sauvegardes.
- `app:images:optimize <source>` : Conversion en masse au format WebP, redimensionnement intelligent et suivi via barre de progression (`Intervention Image v4`).
- `app:maintenance:run` : Orchestrateur exécutant l'ensemble de la routine de maintenance avec journalisation structurée (`Monolog`).

## Installation
```bash
git clone [https://github.com/votre-profil/sysguard-cli.git](https://github.com/votre-profil/sysguard-cli.git)
cd sysguard-cli
composer install
cp .env.example .env
php bin/console list