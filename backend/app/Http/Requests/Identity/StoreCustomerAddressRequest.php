<?php

namespace App\Http\Requests\Identity;

use App\Domain\Identity\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_phone' => PhoneNormalizer::normalize(
                $this->input('contact_phone'),
                'contact_phone',
            ),
            'country_code' => strtoupper((string) $this->input('country_code', 'IN')),
        ]);
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:50'],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:20'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:150'],
            'area' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['required', 'string', 'max:120'],
            'postal_code' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            'country_code' => ['required', 'size:2'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
