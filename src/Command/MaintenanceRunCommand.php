<?php

declare(strict_types=1);

namespace Jonathan\SysguardCli\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:maintenance:run',
    description: 'Exécute la routine complète de maintenance (audit + backup MySQL + optimisation images).'
)]
final class MaintenanceRunCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('db', null, InputOption::VALUE_OPTIONAL, 'Base de données MySQL à sauvegarder', 'phpmyadmin')
            ->addOption('images-dir', null, InputOption::VALUE_OPTIONAL, 'Dossier d\'images à optimiser', 'storage/test-images');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $application = $this->getApplication();

        if ($application === null) {
            return Command::FAILURE;
        }

        $startTime = microtime(true);
        $io->block('DÉMARRAGE DE LA ROUTINE COMPLÈTE SYSGUARD CLI', null, 'fg=black;bg=cyan', ' ', true);

        // 1. Audit système
        $auditCode = $application->find('app:system:audit')->run(new ArrayInput([]), $output);

        // 2. Sauvegarde MySQL
        $dbName = (string) $input->getOption('db');
        $backupCode = $application->find('app:db:backup')->run(new ArrayInput(['database' => $dbName]), $output);

        // 3. Optimisation d'images
        $imagesDir = (string) $input->getOption('images-dir');
        $imagesCode = Command::SUCCESS;
        if (is_dir($imagesDir)) {
            $imagesCode = $application->find('app:images:optimize')->run(new ArrayInput(['source' => $imagesDir]), $output);
        }

        $duration = round(microtime(true) - $startTime, 2);

        if ($auditCode !== Command::SUCCESS || $backupCode !== Command::SUCCESS || $imagesCode !== Command::SUCCESS) {
            $io->error(sprintf('Routine terminée avec des erreurs en %.2f secondes. Consultez storage/logs/sysguard.log.', $duration));
            return Command::FAILURE;
        }

        $io->success(sprintf('Routine de maintenance complète terminée avec succès en %.2f secondes !', $duration));
        return Command::SUCCESS;
    }
}