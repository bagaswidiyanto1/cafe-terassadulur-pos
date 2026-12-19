<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isManager() ?? false;
    }

    public function rules(): array
    {
        $menuId = $this->route('menu')?->id;

        return [
            'name'        => ['required', 'string', 'max:100'],
            'category_id' => ['required', 'exists:categories,id'],
            'price'       => ['required', 'integer', 'min:0', 'max:9999999'],
            'is_active'   => ['boolean'],
            'modifier_groups'   => ['array'],
            'modifier_groups.*' => ['exists:modifier_groups,id'],
        ];
    }
}
