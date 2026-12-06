<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id', 'cms_content_id', 'revision', 'title', 'slug',
    'payload', 'status', 'saved_by',
])]
class CmsContentRevision extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<CmsContent, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(CmsContent::class, 'cms_content_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saved_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
