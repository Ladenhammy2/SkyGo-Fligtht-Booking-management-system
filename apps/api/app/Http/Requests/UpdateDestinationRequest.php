<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDestinationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $destination = $this->route('destination');

        return [
            'airport_id' => ['sometimes', Rule::exists('airports', 'id')],
            'city_id' => ['nullable', Rule::exists('cities', 'id')],
            'slug' => ['sometimes', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('destinations', 'slug')->ignore($destination)],
            'name' => ['sometimes', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sections' => ['nullable', 'array'],
            'sections.*.type' => ['required_with:sections', 'string', 'max:32'],
            'sections.*.heading' => ['nullable', 'string', 'max:160'],
            'sections.*.items' => ['required_with:sections', 'array', 'min:1'],
            'sections.*.items.*.name' => ['required_with:sections', 'string', 'max:160'],
            'sections.*.items.*.text' => ['nullable', 'string', 'max:2000'],
            'sections.*.items.*.image' => ['nullable', 'string', 'max:255'],
            'hero_media_id' => ['nullable', Rule::exists('media_files', 'id')],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:255'],
            'published' => ['sometimes', 'boolean'],
            'featured_order' => ['sometimes', 'integer', 'min:0'],
            'visible_from' => ['nullable', 'date'],
            'visible_until' => ['nullable', 'date', 'after:visible_from'],
        ];
    }
}
