<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageAuditResult extends Model
{
    protected $guarded = [];

    protected $casts = ['data' => 'array', 'checked_at' => 'datetime', 'in_sitemap' => 'boolean'];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PageAuditRun::class, 'page_audit_run_id');
    }
}
