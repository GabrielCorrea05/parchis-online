<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['username', 'email'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $data[$field] = mb_strtolower(trim($value));
            }
        }

        $this->merge($data);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[a-z0-9_]+$/', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.required' => 'Elige un nombre de usuario.',
            'username.min' => 'El nombre de usuario debe tener al menos 3 caracteres.',
            'username.max' => 'El nombre de usuario no puede superar los 20 caracteres.',
            'username.regex' => 'Usa solo letras minúsculas, números y guiones bajos.',
            'username.unique' => 'Ese nombre de usuario ya está registrado.',
            'email.required' => 'Escribe tu correo electrónico.',
            'email.email' => 'Ese correo electrónico no es válido.',
            'email.unique' => 'Ese correo electrónico ya está registrado.',
            'password.required' => 'Elige una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ];
    }
}
