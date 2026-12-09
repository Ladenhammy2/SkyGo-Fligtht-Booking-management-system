<?php

namespace App\Http\Resources;

use App\Models\Destination;
use Illuminate\Http\Request;

/** @mixin Destination */
class DestinationResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'summary' => $this->summary,
            'description' => $this->description,
            'airport_id' => $this->airport_id,
            'airport' => new AirportResource($this->whenLoaded('airport')),
            'city_id' => $this->city_id,
            'city' => new CityResource($this->whenLoaded('city')),
            'hero_media_id' => $this->hero_media_id,
            'hero' => new MediaFileResource($this->whenLoaded('hero')),
            'sections' => $this->sections,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'published' => $this->published,
            'featured_order' => $this->featured_order,
            'visible_from' => $this->visible_from?->toISOString(),
            'visible_until' => $this->visible_until?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
