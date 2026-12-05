<?php

namespace App\Http\Requests;

use App\Support\LiveProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListLiveProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'categories' => ['nullable', 'array'],
            'categories.*' => ['required', Rule::enum(LiveProductCategory::class)],
        ];
    }

    /**
     * The asked-for categories; all of them when none were named.
     *
     * @return list<LiveProductCategory>
     */
    public function categories(): array
    {
        $values = $this->validated('categories');

        return $values ? array_map(LiveProductCategory::from(...), array_values(array_unique($values))) : LiveProductCategory::cases();
    }
}
