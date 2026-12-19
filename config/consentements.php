<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Version des conditions d'utilisation / politique de confidentialité
    |--------------------------------------------------------------------------
    |
    | Horodatée sur le compte à l'inscription (users.terms_version) avec
    | users.terms_accepted_at, pour prouver quelle version a été acceptée
    | et quand. À incrémenter (nouvelle date) à chaque modification
    | substantielle des conditions ou de la politique.
    |
    */
    'terms_version' => env('TERMS_VERSION', '2026-12-18'),
];
