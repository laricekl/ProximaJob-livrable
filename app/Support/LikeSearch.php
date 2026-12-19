<?php

namespace App\Support;

/**
 * Échappement des jokers LIKE (% et _) dans les termes de recherche
 * saisis par l'utilisateur : sans cela, « % » ou « _ » agissent comme
 * des motifs et faussent (ou élargissent) la recherche.
 *
 * Le caractère d'échappement est l'antislash, défaut de PostgreSQL
 * (production) et MySQL. SQLite (tests) n'a pas de défaut : y ajouter
 * « ESCAPE '\' » si un motif doit y être exercé tel quel.
 */
final class LikeSearch
{
    public static function escape(string $term): string
    {
        return addcslashes($term, '%_\\');
    }

    /** Motif « contient » sûr pour un where(..., 'like', ...). */
    public static function contains(string $term): string
    {
        return '%'.self::escape($term).'%';
    }
}
