<?php

declare(strict_types=1);

namespace Jonathan\SysguardCli\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:system:audit',
    description: 'Audite l\'état du système et liste les fichiers volumineux d\'un répertoire.'
)]
final class SystemAuditCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument(
            'path',
            InputArgument::OPTIONAL,
            'Chemin du dossier à analyser',
            getcwd() ?: '.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $targetPath = (string) $input->getArgument('path');

        $io->title('SysGuard CLI — Audit Système');

        if (!is_dir($targetPath)) {
            $io->error(sprintf('Le répertoire "%s" est introuvable.', $targetPath));
            return Command::FAILURE;
        }

        // 1. Informations système
        $freeSpace = disk_free_space($targetPath);
        $totalSpace = disk_total_space($targetPath);
        $freeGb = $freeSpace !== false ? round($freeSpace / (1024 ** 3), 2) : 0;
        $totalGb = $totalSpace !== false ? round($totalSpace / (1024 ** 3), 2) : 0;

        $io->section('État de l\'environnement');
        $io->table(
            ['Paramètre', 'Valeur'],
            [
                ['Version PHP', PHP_VERSION],
                ['Système d\'exploitation', PHP_OS_FAMILY],
                ['Dossier analysé', realpath($targetPath) ?: $targetPath],
                ['Espace disque libre', "{$freeGb} Go / {$totalGb} Go"],
            ]
        );

        // 2. Analyse des fichiers dans le dossier cible
        $io->section('Analyse des fichiers');
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($targetPath, \FilesystemIterator::SKIP_DOTS)
        );

        $fileCount = 0;
        $totalSize = 0;

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $fileCount++;
                $totalSize += $file->getSize();
            }
        }

        $totalMb = round($totalSize / (1024 ** 2), 2);
        $io->success(sprintf(
            'Audit terminé : %d fichiers analysés pour un poids total de %.2f Mo.',
            $fileCount,
            $totalMb
        ));

        return Command::SUCCESS;
    }
}