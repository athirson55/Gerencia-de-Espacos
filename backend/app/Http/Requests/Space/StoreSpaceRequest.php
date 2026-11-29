<?php

namespace App\Http\Requests\Space;

use App\Enums\SpaceCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use App\Models\Profile;
use App\Models\User;

class StoreSpaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // o acesso é controlado pelo middleware profile:gestor
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('spaces', 'name')->whereNull('deleted_at')],
            'category' => ['required', Rule::enum(SpaceCategory::class)],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'responsible_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],

            'opens_at' => ['required', 'date_format:H:i'],
            'closes_at' => ['required', 'date_format:H:i', 'after:opens_at'],
            'available_days' => ['required', 'array', 'min:1'],
            'available_days.*' => ['integer', 'between:1,7', 'distinct'],
            'min_advance_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_duration_hours' => ['required', 'integer', 'min:1', 'max:24'],
            'requires_approval' => ['required', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],

            'amenities' => ['sometimes', 'array'],              // ids dos recursos
            'amenities.*' => ['integer', 'distinct', Rule::exists('amenities', 'id')],
            'rules' => ['sometimes', 'array'],                  // textos das regras de uso
            'rules.*' => ['string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $responsible = User::with('profiles')->find($this->input('responsible_id'));
            if ($responsible && ! $responsible->profiles->contains(fn ($profile) =>
                in_array($profile->slug, [Profile::RESPONSAVEL, Profile::FUNCIONARIO], true))) {
                $validator->errors()->add('responsible_id', 'A pessoa responsável precisa ter perfil de responsável ou funcionário autorizado.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do espaço.',
            'category.required' => 'Informe a categoria do espaço.',
            'category.enum' => 'Categoria inválida.',
            'capacity.required' => 'Informe a capacidade do espaço.',
            'capacity.min' => 'A capacidade deve ser de pelo menos 1 pessoa.',
            'location.required' => 'Informe a localização do espaço.',
            'responsible_id.required' => 'Informe o responsável pelo espaço.',
            'responsible_id.exists' => 'Responsável não encontrado.',
            'closes_at.after' => 'O horário de fechamento deve ser depois do de abertura.',
            'available_days.required' => 'Informe os dias disponíveis.',
            'available_days.*.between' => 'Dias disponíveis devem ir de 1 (segunda) a 7 (domingo).',
            'amenities.*.exists' => 'Recurso não encontrado.',
        ];
    }
}
