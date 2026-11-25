<?php

namespace App\Http\Requests\User;

use App\Models\Profile;
use App\Rules\ValidCpf;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // acesso controlado pelo middleware profile:gestor
    }

    protected function prepareForValidation(): void
    {
        $digits = preg_replace('/\D/', '', (string) $this->input('cpf'));

        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'cpf' => $digits === '' ? null : $digits,   // aceita 000.000.000-00
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'cpf' => ['nullable', 'string', 'size:11', new ValidCpf(), Rule::unique('users', 'cpf')],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'profiles' => ['required', 'array', 'min:1'],
            // O perfil de gestor não é concedido pela API
            'profiles.*' => ['string', 'distinct', Rule::in([Profile::VOLUNTARIO, Profile::RESPONSAVEL])],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'E-mail inválido.',
            'email.unique' => 'Este e-mail já está cadastrado.',
            'cpf.size' => 'O CPF deve ter 11 dígitos.',
            'cpf.unique' => 'Este CPF já está cadastrado.',
            'password.required' => 'Informe a senha inicial.',
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'profiles.required' => 'Escolha pelo menos um perfil.',
            'profiles.min' => 'Escolha pelo menos um perfil.',
            'profiles.*.in' => 'Perfil inválido. Só é possível cadastrar voluntários e responsáveis.',
            'profiles.*.distinct' => 'Perfil repetido.',
        ];
    }
}