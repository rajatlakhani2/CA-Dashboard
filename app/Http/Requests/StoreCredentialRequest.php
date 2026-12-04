<?php

namespace App\Http\Requests;

use App\Models\ClientCredential;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'firm' => 'nullable|boolean',
            'client_id' => 'required_unless:firm,1|nullable|exists:clients,id',
            'portal_name' => 'required|string|max:255',
            'category' => ['nullable', 'string', Rule::in(ClientCredential::CATEGORIES)],
            'username' => 'nullable|string|max:255',
            'password' => 'nullable|string',
            'notes' => 'nullable|string',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $username = trim((string) $this->input('username', ''));
            $password = trim((string) $this->input('password', ''));

            if ($username === '' && $password === '') {
                $validator->errors()->add('username', 'Enter a user ID or password (or both).');
            }
        });
    }
}
