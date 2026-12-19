<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserAbonnement extends Model
{
    use HasFactory;

    protected $table = 'user_abonnements';

    protected $fillable = [
        'user_id',
        'abonnement_id',
        'date_debut',
        // date_fin, status, stripe_* : forceFill côté code de confiance
        // uniquement (G12).
    ];

    protected $casts = [
        'date_debut' => 'datetime:Y-m-d',
        'date_fin' => 'datetime:Y-m-d',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];


    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function abonnement()
    {
        return $this->belongsTo(Abonnement::class);
    }

    public function getEffectiveStatusAttribute(): string
    {
        if ($this->status === 'Annulé') {
            return 'Annulé';
        }

        if ($this->status === 'En attente') {
            return 'En attente';
        }

        if ($this->date_fin && $this->date_fin->isPast()) {
            return 'Expiré';
        }

        return 'Actif';
    }

    /**
     * Abonnement donnant accès maintenant : « Actif », ou « Annulé » en
     * libre-service dont le terme déjà payé (date_fin) n'est pas atteint.
     */
    public function scopeCurrent($query)
    {
        return $query
            ->whereIn('status', ['Actif', 'Annulé'])
            ->whereDate('date_debut', '<=', now())
            ->whereDate('date_fin', '>=', now());
    }

        public function getStatusColorAttribute()
    {
        return match ($this->effective_status) {
            'Actif' => 'bg-success-light text-success-dark',
            'Expiré' => 'bg-error-light text-error-dark',
            'Annulé' => 'bg-error-light text-error-dark',
            'En attente' => 'bg-warning-light text-warning-dark',
            default => 'bg-surface-container text-on-surface-variant',
        };
    }
}
