<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PageAuditRun extends Model
{
    protected $guarded = [];

    protected $casts = ['groups' => 'array', 'links' => 'array', 'completed_at' => 'datetime'];

    public function pages(): HasMany
    {
        return $this->hasMany(PageAuditResult::class);
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
