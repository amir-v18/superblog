<?php

namespace App\Models;

use App\Support\PublicSite;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'template_id', 'name', 'slug', 'domain', 'description', 'settings', 'status'])]
class Superblog extends Model
{
    /**
     * The public routes bind {superblog:domain} to the request host: PublicSite::resolve() finds the exact saved
     * domain, redirects a www/non-www twin and refuses the central host. Admin routes keep binding by id.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $field === 'domain'
            ? PublicSite::resolve((string) $value)
            : parent::resolveRouteBinding($value, $field);
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if (! $user->canAccessAdmin()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->is_super_admin) {
            return $query;
        }

        return $query->whereHas('staff', fn (Builder $staff) => $staff->whereKey($user->getKey()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function rssSources(): HasMany
    {
        return $this->hasMany(RssSource::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
