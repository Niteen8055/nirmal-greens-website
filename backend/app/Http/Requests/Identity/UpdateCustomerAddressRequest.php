<?php

namespace App\Http\Requests\Identity;

use App\Domain\Identity\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('contact_phone')) {
            $this->merge([
                'contact_phone' => PhoneNormalizer::normalize(
                    $this->input('contact_phone'),
                    'contact_phone',
                ),
            ]);
        }

        if ($this->has('country_code')) {
            $this->merge([
                'country_code' => strtoupper((string) $this->input('country_code')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:50'],
            'contact_name' => ['sometimes', 'required', 'string', 'max:150'],
            'contact_phone' => ['sometimes', 'required', 'string', 'max:20'],
            'address_line_1' => ['sometimes', 'required', 'string', 'max:255'],
            'address_line_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'landmark' => ['sometimes', 'nullable', 'string', 'max:150'],
            'area' => ['sometimes', 'required', 'string', 'max:120'],
            'city' => ['sometimes', 'required', 'string', 'max:120'],
            'state' => ['sometimes', 'required', 'string', 'max:120'],
            'postal_code' => ['sometimes', 'required', 'regex:/^[1-9][0-9]{5}$/'],
            'country_code' => ['sometimes', 'required', 'size:2'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
