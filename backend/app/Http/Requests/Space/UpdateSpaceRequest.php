<?php

namespace App\Http\Requests\Space;

use Illuminate\Validation\Validator;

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

            if ($opens >= $closes) {
                $v->errors()->add('closes_at', 'O horário de fechamento deve ser depois do de abertura.');
            }
        });
    }
}
