<?php

namespace App\Models;

use App\Enums\ShareRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;

    protected $fillable = ['title', 'content'];

    protected $casts = [
        'version' => 'integer',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->owner_id === (int) $user->id;
    }

    /** The role $user has through a share, or null if not shared with them. */
    public function roleFor(User $user): ?ShareRole
    {
        $share = $this->relationLoaded('shares')
            ? $this->shares->firstWhere('user_id', $user->id)
            : $this->shares()->where('user_id', $user->id)->first();

        return $share?->role;
    }

    /** Documents shared with $user (not owned by them). */
    public function scopeSharedWith(Builder $query, User $user): Builder
    {
        return $query->whereHas('shares', fn (Builder $q) => $q->where('user_id', $user->id));
    }
}
