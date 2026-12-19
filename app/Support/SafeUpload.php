<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Noms de fichiers téléversés sûrs : l'extension stockée vient du type MIME
 * réel du contenu, jamais du nom fourni par le client (un polyglotte nommé
 * « .php » ou « .html » ne doit pas atterrir sous la racine web).
 */
class SafeUpload
{
    private const MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'text/plain' => 'txt',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    /**
     * Extension dérivée du contenu, restreinte à la liste permise.
     *
     * @param  string[]  $allowed
     */
    public static function extension(UploadedFile $file, array $allowed): string
    {
        $allowed = array_map(fn ($e) => $e === 'jpeg' ? 'jpg' : strtolower($e), $allowed);

        $guessed = strtolower((string) $file->extension());
        if ($guessed === 'jpeg') {
            $guessed = 'jpg';
        }
        if ($guessed !== '' && in_array($guessed, $allowed, true)) {
            return $guessed;
        }

        $byMime = self::MIME_EXTENSIONS[strtolower((string) $file->getMimeType())] ?? null;
        if ($byMime && in_array($byMime, $allowed, true)) {
            return $byMime;
        }

        throw new InvalidArgumentException('Type de fichier non permis : '.($file->getMimeType() ?: 'inconnu'));
    }

    /**
     * Nom aléatoire non prédictible avec extension sûre.
     *
     * @param  string[]  $allowed
     */
    public static function filename(UploadedFile $file, array $allowed, string $prefix = ''): string
    {
        return $prefix.Str::uuid()->toString().'.'.self::extension($file, $allowed);
    }
}
