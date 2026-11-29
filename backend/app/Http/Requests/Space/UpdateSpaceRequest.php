<?php

namespace App\Http\Requests\Space;

use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;
use App\Models\Profile;
use App\Models\User;

class UpdateSpaceRequest extends StoreSpaceRequest
{
    /** Mesmas regras do cadastro, mas todos os campos são opcionais (PATCH parcial). */
    public function rules(): array
    {
        return collect(parent::rules())
            ->map(function (array $rules, string $field) {
                if ($field === 'closes_at') {
                    // "after:opens_at" falharia se só closes_at fosse enviado; checamos em withValidator()
                    $rules = array_values(array_filter($rules, fn ($r) => $r !== 'after:opens_at'));
                }

                if ($field === 'name') {
                    $rules = array_map(
                        fn ($rule) => $rule instanceof \Illuminate\Validation\Rules\Unique
                            ? Rule::unique('spaces', 'name')->whereNull('deleted_at')->ignore($this->route('space')->id)
                            : $rule,
                        $rules,
                    );
                }

                return in_array('required', $rules, true) ? array_merge(['sometimes'], $rules) : $rules;
            })
            ->all();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->hasAny(['opens_at', 'closes_at'])) {
                return;
            }

            $space = $this->route('space');
            $opens = $this->input('opens_at', substr((string) $space->opens_at, 0, 5));
            $closes = $this->input('closes_at', substr((string) $space->closes_at, 0, 5));

            if ($opens === '' || $closes === '') {
                return;
            }

            if ($opens >= $closes) {
                $v->errors()->add('closes_at', 'O horário de fechamento deve ser depois do de abertura.');
            }

            if ($this->filled('responsible_id')) {
                $responsible = User::with('profiles')->find($this->input('responsible_id'));
                if ($responsible && (! $responsible->is_active || ! $responsible->profiles->contains(fn ($profile) =>
                    in_array($profile->slug, [Profile::RESPONSAVEL, Profile::FUNCIONARIO], true)))) {
                    $v->errors()->add('responsible_id', 'A pessoa responsável precisa ter perfil ativo de responsável ou funcionário autorizado.');
                }
            }
        });
    }
}
