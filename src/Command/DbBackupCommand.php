<?php

declare(strict_types=1);

namespace Jonathan\SysguardCli\Command;

use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:db:backup',
    description: 'Sauvegarde une base de données MySQL XAMPP et la compresse en archive ZIP.'
)]
final class DbBackupCommand extends Command
{
    private Logger $logger;

    public function __construct()
    {
        parent::__construct();
        $this->logger = new Logger('sysguard');
        $logPath = dirname(__DIR__, 2) . '/storage/logs/sysguard.log';
        $this->logger->pushHandler(new StreamHandler($logPath, Level::Info));
    }

    protected function configure(): void
    {
        $this->addArgument(
            'database',
            InputArgument::REQUIRED,
            'Nom de la base de données MySQL à sauvegarder'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dbName = (string) $input->getArgument('database');

        $io->title(sprintf('SysGuard CLI — Sauvegarde MySQL (%s)', $dbName));

        $mysqldump = $_ENV['MYSQLDUMP_PATH'] ?? 'C:\xampp\mysql\bin\mysqldump.exe';
        $host = $_ENV['DB_HOST'] ?? '127.0.0.1';
        $port = $_ENV['DB_PORT'] ?? '3306';
        $user = $_ENV['DB_USER'] ?? 'root';
        $pass = $_ENV['DB_PASS'] ?? '';

        if (!file_exists($mysqldump)) {
            $io->error(sprintf('Exécutable mysqldump introuvable à l\'emplacement : %s', $mysqldump));
            $this->logger->error('mysqldump introuvable', ['path' => $mysqldump]);
            return Command::FAILURE;
        }

        $backupDir = dirname(__DIR__, 2) . '/storage/backups';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0777, true);
        }

        $timestamp = date('Y-m-d_H-i-s');
        $sqlFile = sprintf('%s/%s_%s.sql', $backupDir, $dbName, $timestamp);
        $zipFile = sprintf('%s/%s_%s.zip', $backupDir, $dbName, $timestamp);

        // 1. Export SQL via mysqldump
        $io->text('Exportation des tables en cours...');
        $passArg = $pass !== '' ? sprintf('--password=%s', escapeshellarg($pass)) : '';
        $command = sprintf(
            '"%s" --host=%s --port=%s --user=%s %s --databases %s --result-file="%s" 2>&1',
            $mysqldump,
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($user),
            $passArg,
            escapeshellarg($dbName),
            $sqlFile
        );

        exec($command, $cmdOutput, $exitCode);

        if ($exitCode !== 0 || !file_exists($sqlFile) || filesize($sqlFile) === 0) {
            @unlink($sqlFile);
            $errorMsg = implode("\n", $cmdOutput);
            $io->error("Échec de l'exportation SQL :\n" . $errorMsg);
            $this->logger->error('Échec backup MySQL', ['db' => $dbName, 'error' => $errorMsg]);
            return Command::FAILURE;
        }

        // 2. Compression en ZIP
        $io->text('Compression de l\'archive ZIP...');
        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::CREATE) !== true) {
            $io->error('Impossible de créer l\'archive ZIP.');
            return Command::FAILURE;
        }

        $zip->addFile($sqlFile, basename($sqlFile));
        $zip->close();
        unlink($sqlFile); // Suppression du .sql brut après compression

        // 3. Nettoyage des anciennes sauvegardes
        $retentionDays = (int) ($_ENV['BACKUP_RETENTION_DAYS'] ?? 7);
        $deletedCount = $this->cleanOldBackups($backupDir, $retentionDays);

        $sizeKb = round((filesize($zipFile) ?: 0) / 1024, 2);
        $this->logger->info('Backup MySQL réussi', [
            'db' => $dbName,
            'file' => basename($zipFile),
            'size_kb' => $sizeKb,
        ]);

        $io->success(sprintf(
            "Sauvegarde réussie : %s (%.2f Ko)\nAnciennes archives supprimées : %d",
            basename($zipFile),
            $sizeKb,
            $deletedCount
        ));

        return Command::SUCCESS;
    }

    private function cleanOldBackups(string $directory, int $days): int
    {
        $deleted = 0;
        $threshold = time() - ($days * 86400);

        foreach (glob($directory . '/*.zip') ?: [] as $file) {
            if (filemtime($file) < $threshold) {
                unlink($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}