<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Déplace les documents personnels existants (CV, lettres, extraits RCCM)
 * des emplacements publics vers le disque privé, en gardant le même chemin
 * relatif : les valeurs en base restent valides, les URL directes meurent.
 * Idempotent : relancer ne déplace que ce qui reste.
 */
class MigratePrivateDocuments extends Command
{
    protected $signature = 'documents:migrer-prives {--dry-run : Lister sans déplacer}';

    protected $description = 'Déplace les CV/documents personnels publics vers le disque privé';

    /** Répertoires publics à vider, chemin relatif conservé dans le privé. */
    private array $sources = [
        // [racine absolue, préfixe relatif dans le disque privé]
        ['public/assets/cvs', 'assets/cvs'],
        ['public/assets/documents', 'assets/documents'],
        ['storage/app/public/personalized-cvs', 'personalized-cvs'],
        ['storage/app/public/cover-letters', 'cover-letters'],
        ['storage/app/public/cvs-source', 'cvs-source'],
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;
        $skipped = 0;

        foreach ($this->sources as [$relativeRoot, $privatePrefix]) {
            $root = base_path($relativeRoot);
            if (! File::isDirectory($root)) {
                continue;
            }

            foreach (File::allFiles($root) as $file) {
                $relative = $privatePrefix.'/'.str_replace('\\', '/', $file->getRelativePathname());

                if (Storage::disk('private')->exists($relative)) {
                    $skipped++;
                    $this->line("Déjà dans le privé, ignoré : {$relative}");
                    continue;
                }

                if ($dryRun) {
                    $this->line("À déplacer : {$relative}");
                    $moved++;
                    continue;
                }

                $stream = fopen($file->getPathname(), 'rb');
                Storage::disk('private')->put($relative, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
                File::delete($file->getPathname());
                $moved++;
            }
        }

        $this->info($dryRun
            ? "{$moved} fichier(s) à déplacer, {$skipped} déjà privés."
            : "{$moved} fichier(s) déplacé(s) vers le disque privé, {$skipped} déjà privés.");

        return self::SUCCESS;
    }
}
