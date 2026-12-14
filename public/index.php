<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use Jonathan\SysguardCli\Command\DbBackupCommand;
use Jonathan\SysguardCli\Command\MaintenanceRunCommand;
use Jonathan\SysguardCli\Command\OptimizeImagesCommand;
use Jonathan\SysguardCli\Command\SystemAuditCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

$rootDir = dirname(__DIR__);

if (file_exists($rootDir . '/.env')) {
    Dotenv::createImmutable($rootDir)->safeLoad();
}

$commandOutput = null;
$executedCommand = null;

// Exécution d'une commande CLI depuis l'interface Web
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $application = new Application('SysGuard CLI', '1.0.0');
    $application->setAutoExit(false);
    $application->addCommand(new SystemAuditCommand());
    $application->addCommand(new DbBackupCommand());
    $application->addCommand(new OptimizeImagesCommand());
    $application->addCommand(new MaintenanceRunCommand());

    $outputBuffer = new BufferedOutput();
    $action = (string) $_POST['action'];

    try {
        $input = match ($action) {
            'audit' => new ArrayInput(['command' => 'app:system:audit', 'path' => $rootDir]),
            'backup' => new ArrayInput(['command' => 'app:db:backup', 'database' => 'phpmyadmin']),
            'optimize' => new ArrayInput(['command' => 'app:images:optimize', 'source' => $rootDir . '/storage/test-images']),
            'maintenance' => new ArrayInput([
                'command' => 'app:maintenance:run',
                '--db' => 'phpmyadmin',
                '--images-dir' => $rootDir . '/storage/test-images',
            ]),
            default => null,
        };

        if ($input !== null) {
            $executedCommand = $action;
            $application->run($input, $outputBuffer);
            $commandOutput = $outputBuffer->fetch();
        }
    } catch (\Throwable $e) {
        $commandOutput = 'Erreur : ' . $e->getMessage();
    }
}

// Lecture des métriques système
$freeBytes = disk_free_space($rootDir) ?: 0;
$totalBytes = disk_total_space($rootDir) ?: 1;
$freeGb = round($freeBytes / (1024 ** 3), 2);
$totalGb = round($totalBytes / (1024 ** 3), 2);
$usedPercent = round((1 - ($freeBytes / $totalBytes)) * 100, 1);

// Liste des sauvegardes ZIP
$backups = [];
foreach (glob($rootDir . '/storage/backups/*.zip') ?: [] as $zipFile) {
    $backups[] = [
        'name' => basename($zipFile),
        'size' => round((filesize($zipFile) ?: 0) / 1024, 2) . ' Ko',
        'date' => date('d/m/Y H:i:s', filemtime($zipFile) ?: time()),
    ];
}
$backups = array_reverse($backups);

// Lecture des 10 dernières lignes du journal Monolog
$logFile = $rootDir . '/storage/logs/sysguard.log';
$logs = file_exists($logFile) ? array_slice(file($logFile, FILE_IGNORE_NEW_LINES) ?: [], -10) : [];
$logs = array_reverse($logs);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SysGuard — Tableau de bord d'administration</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen font-sans">
    <div class="max-w-6xl mx-auto px-6 py-10">
        <!-- En-tête -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between border-b border-slate-800 pb-6 mb-8">
            <div>
                <span class="text-xs font-semibold uppercase tracking-wider text-cyan-400">PHP <?= PHP_VERSION ?> • Symfony Console</span>
                <h1 class="text-3xl font-bold mt-1">SysGuard Control Center</h1>
                <p class="text-slate-400 text-sm mt-1">Interface d'administration et d'exécution des tâches système automatisées.</p>
            </div>
            <div class="mt-4 md:mt-0 flex items-center gap-2 bg-slate-900 border border-slate-800 px-4 py-2 rounded-lg">
                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                <span class="text-sm text-slate-300">Système opérationnel (<?= PHP_OS_FAMILY ?>)</span>
            </div>
        </div>

        <!-- Cartes de statut -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
                <p class="text-slate-400 text-xs uppercase font-semibold">Espace Disque Libre</p>
                <p class="text-2xl font-bold mt-2 text-cyan-400"><?= $freeGb ?> Go <span class="text-sm font-normal text-slate-500">/ <?= $totalGb ?> Go</span></p>
                <div class="w-full bg-slate-800 h-2 rounded-full mt-3 overflow-hidden">
                    <div class="bg-cyan-500 h-2" style="width: <?= $usedPercent ?>%"></div>
                </div>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
                <p class="text-slate-400 text-xs uppercase font-semibold">Sauvegardes MySQL</p>
                <p class="text-2xl font-bold mt-2 text-emerald-400"><?= count($backups) ?> archive(s)</p>
                <p class="text-xs text-slate-500 mt-3">Format ZIP horodaté (Rétention <?= $_ENV['BACKUP_RETENTION_DAYS'] ?? 7 ?>j)</p>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
                <p class="text-slate-400 text-xs uppercase font-semibold">Moteur d'exécution</p>
                <p class="text-2xl font-bold mt-2 text-indigo-400">PHP <?= PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION ?></p>
                <p class="text-xs text-slate-500 mt-3">GD WebP & ZipArchive actifs</p>
            </div>
        </div>

        <!-- Panneau de déclenchement des commandes -->
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-6 mb-8">
            <h2 class="text-lg font-semibold mb-4">Exécuter une tâche de maintenance</h2>
            <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <button type="submit" name="action" value="audit" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-left p-4 rounded-lg transition">
                    <div class="font-semibold text-cyan-400">1. Audit Système</div>
                    <div class="text-xs text-slate-400 mt-1">Analyse disque & fichiers</div>
                </button>
                <button type="submit" name="action" value="backup" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-left p-4 rounded-lg transition">
                    <div class="font-semibold text-emerald-400">2. Backup MySQL</div>
                    <div class="text-xs text-slate-400 mt-1">Export SQL + compression ZIP</div>
                </button>
                <button type="submit" name="action" value="optimize" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-left p-4 rounded-lg transition">
                    <div class="font-semibold text-amber-400">3. Optimiser Images</div>
                    <div class="text-xs text-slate-400 mt-1">Conversion batch en WebP</div>
                </button>
                <button type="submit" name="action" value="maintenance" class="bg-cyan-600 hover:bg-cyan-500 text-slate-950 font-bold text-left p-4 rounded-lg transition">
                    <div>4. Routine Complète</div>
                    <div class="text-xs text-slate-900 mt-1">Exécuter les 3 tâches à la suite</div>
                </button>
            </form>

            <?php if ($commandOutput !== null): ?>
                <div class="mt-6">
                    <div class="text-xs uppercase tracking-wider text-slate-400 mb-2">Sortie du terminal (action : <?= htmlspecialchars((string) $executedCommand) ?>)</div>
                    <pre class="bg-black text-emerald-400 text-xs p-4 rounded-lg overflow-x-auto border border-slate-800 leading-relaxed"><?= htmlspecialchars($commandOutput) ?></pre>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sauvegardes et Logs -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-6">
                <h2 class="text-lg font-semibold mb-4">Archives MySQL disponibles</h2>
                <?php if ($backups === []): ?>
                    <p class="text-sm text-slate-500">Aucune sauvegarde générée pour le moment.</p>
                <?php else: ?>
                    <ul class="divide-y divide-slate-800 text-sm">
                        <?php foreach ($backups as $backup): ?>
                            <li class="py-3 flex justify-between items-center">
                                <div>
                                    <p class="font-medium text-slate-200"><?= htmlspecialchars($backup['name']) ?></p>
                                    <p class="text-xs text-slate-500"><?= $backup['date'] ?></p>
                                </div>
                                <span class="bg-slate-800 text-emerald-400 text-xs px-2.5 py-1 rounded"><?= $backup['size'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-xl p-6">
                <h2 class="text-lg font-semibold mb-4">Journal d'activité (Monolog)</h2>
                <?php if ($logs === []): ?>
                    <p class="text-sm text-slate-500">Aucune entrée dans le journal.</p>
                <?php else: ?>
                    <div class="space-y-2 text-xs font-mono">
                        <?php foreach ($logs as $line): ?>
                            <div class="bg-slate-950 p-2.5 rounded border border-slate-800/80 text-slate-300 break-all">
                                <?= htmlspecialchars($line) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>