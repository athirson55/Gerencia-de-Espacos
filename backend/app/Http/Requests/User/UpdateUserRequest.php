<?php

namespace App\Http\Requests\User;

use App\Models\Profile;
use App\Rules\ValidCpf;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // acesso controlado pelo middleware profile:gestor
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('email')) {
            $merge['email'] = mb_strtolower(trim((string) $this->input('email')));
        }

        if ($this->has('cpf')) {
            $digits = preg_replace('/\D/', '', (string) $this->input('cpf'));
            $merge['cpf'] = $digits === '' ? null : $digits;
        }

        $this->merge($merge);
    }

    /** PATCH: todos os campos são opcionais, mas os enviados precisam ser válidos. */
    public function rules(): array
    {
        $id = $this->route('user')->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'cpf' => ['sometimes', 'nullable', 'string', 'size:11', new ValidCpf(), Rule::unique('users', 'cpf')->ignore($id)],
            'password' => ['sometimes', 'required', 'string', 'min:8', 'max:72'],
            'profiles' => ['sometimes', 'required', 'array', 'min:1'],
            'profiles.*' => ['string', 'distinct', Rule::in([Profile::VOLUNTARIO, Profile::RESPONSAVEL])],
            'is_active' => ['sometimes', 'required', 'boolean'],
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
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'profiles.required' => 'Escolha pelo menos um perfil.',
            'profiles.min' => 'Escolha pelo menos um perfil.',
            'profiles.*.in' => 'Perfil inválido. Só é possível conceder voluntário e responsável.',
            'profiles.*.distinct' => 'Perfil repetido.',
            'is_active.boolean' => 'Situação inválida.',
        ];
    }
}