<?php

namespace App\Http\Resources;

use App\Models\MediaFile;
use Illuminate\Http\Request;

/** @mixin MediaFile */
class MediaFileResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'url' => $this->url(),
            'urls' => [
                'original' => $this->url(),
                'sm' => $this->url('sm'),
                'md' => $this->url('md'),
                'lg' => $this->url('lg'),
            ],
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
