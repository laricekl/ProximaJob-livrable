<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Documents personnels (CV, lettres, extraits RCCM) : stockés sur le disque
 * privé, servis uniquement par des routes authentifiées et autorisées.
 *
 * Les chemins en base gardent leur format historique (« assets/cvs/… »,
 * « personalized-cvs/… », « cover-letters/… », « cvs-source/… ») ; seul
 * l'emplacement physique change. resolve() cherche d'abord dans le privé,
 * puis retombe sur les anciens emplacements publics le temps que la
 * commande documents:migrer-prives déplace l'existant.
 */
class PrivateDocuments
{
    public static function disk(): string
    {
        return 'private';
    }

    public static function exists(?string $path): bool
    {
        return $path !== null && $path !== '' && self::resolve($path) !== null;
    }

    /**
     * Chemin absolu du fichier, ou null s'il est introuvable.
     */
    public static function resolve(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (str_starts_with($relative, 'storage/')) {
            $relative = substr($relative, strlen('storage/'));
        }
        // Aucune traversée de répertoire depuis un chemin en base.
        if (str_contains($relative, '..')) {
            return null;
        }

        $candidates = [
            Storage::disk('private')->path($relative),
            Storage::disk('public')->path($relative),
            public_path($relative),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Supprime le document où qu'il soit (privé ou ancien emplacement public).
     */
    public static function delete(?string $path): void
    {
        if ($path === null || trim($path) === '') {
            return;
        }

        $relative = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (str_starts_with($relative, 'storage/')) {
            $relative = substr($relative, strlen('storage/'));
        }
        if (str_contains($relative, '..')) {
            return;
        }

        Storage::disk('private')->delete($relative);
        Storage::disk('public')->delete($relative);

        $publicFile = public_path($relative);
        if (is_file($publicFile)) {
            @unlink($publicFile);
        }
    }
}
