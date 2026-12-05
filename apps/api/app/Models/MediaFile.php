<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\MediaFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'uuid', 'disk', 'path', 'original_name', 'mime', 'size_bytes',
    'width', 'height', 'variants', 'company_id', 'branch_id', 'created_by',
])]
class MediaFile extends Model
{
    /** @use HasFactory<MediaFileFactory> */
    use Auditable, HasFactory, TracksCompany;

    public function url(?string $variant = null): string
    {
        $path = $variant !== null ? ($this->variants[$variant] ?? $this->path) : $this->path;

        return Storage::disk($this->disk)->url($path);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'variants' => 'array',
        ];
    }
}
