<?php

namespace App\Http\Requests\Space;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'data.required' => 'Informe a data da consulta (YYYY-MM-DD).',
            'data.date_format' => 'Data inválida. Use o formato YYYY-MM-DD.',
        ];
    }
}
