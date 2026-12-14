<?php

declare(strict_types=1);

namespace Jonathan\SysguardCli\Command;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:images:optimize',
    description: 'Optimise et convertit les images d\'un répertoire en WebP avec barre de progression.'
)]
final class OptimizeImagesCommand extends Command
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
        $this
            ->addArgument('source', InputArgument::REQUIRED, 'Dossier contenant les images sources (JPG, PNG)')
            ->addOption('quality', null, InputOption::VALUE_OPTIONAL, 'Qualité WebP (1 à 100)', '80')
            ->addOption('max-width', null, InputOption::VALUE_OPTIONAL, 'Largeur maximale en pixels', '1920');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sourceDir = (string) $input->getArgument('source');
        $quality = (int) $input->getOption('quality');
        $maxWidth = (int) $input->getOption('max-width');

        $io->title('SysGuard CLI — Optimisation d\'images (WebP)');

        if (!is_dir($sourceDir)) {
            $io->error(sprintf('Le dossier source "%s" n\'existe pas.', $sourceDir));
            return Command::FAILURE;
        }

        $outputDir = rtrim($sourceDir, '/\\') . DIRECTORY_SEPARATOR . 'optimized_webp';
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0777, true);
        }

        $files = glob(rtrim($sourceDir, '/\\') . '/*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [];

        if ($files === []) {
            $io->warning('Aucune image JPG ou PNG trouvée dans ce dossier.');
            return Command::SUCCESS;
        }

        $manager = ImageManager::usingDriver(Driver::class);
        $progressBar = new ProgressBar($output, count($files));
        $progressBar->start();

        $savedBytes = 0;
        $processed = 0;

        foreach ($files as $file) {
            $originalSize = filesize($file) ?: 0;
            $filename = pathinfo($file, PATHINFO_FILENAME) . '.webp';
            $destPath = $outputDir . DIRECTORY_SEPARATOR . $filename;

            try {
                $image = $manager->decodePath($file);
                if ($image->width() > $maxWidth) {
                    $image->scaleDown(width: $maxWidth);
                }

                $image->encodeUsingFormat(Format::WEBP, quality: $quality)->save($destPath);

                $newSize = filesize($destPath) ?: 0;
                $savedBytes += ($originalSize - $newSize);
                $processed++;
            } catch (\Throwable $e) {
                $this->logger->error('Erreur optimisation image', [
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $io->newLine(2);

        $savedMb = round($savedBytes / (1024 ** 2), 2);
        $this->logger->info('Optimisation images terminée', [
            'processed' => $processed,
            'saved_mb' => $savedMb,
        ]);

        $io->success(sprintf(
            "%d image(s) convertie(s) dans : %s\nEspace disque économisé : %.2f Mo",
            $processed,
            $outputDir,
            $savedMb
        ));

        return Command::SUCCESS;
    }
}