<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SelectProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // slug do perfil: voluntario | responsavel | gestor
            'profile' => ['required', 'string', 'in:voluntario,responsavel,gestor,funcionario'],
        ];
    }

    public function messages(): array
    {
        return [
            'profile.required' => 'Selecione um perfil para continuar.',
            'profile.in' => 'Perfil inválido.',
        ];
    }
}
