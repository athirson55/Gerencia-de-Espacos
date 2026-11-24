<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quem pode alterar é conferido no controller (só o dono da reserva)
    }

    /** PATCH: todos os campos são opcionais, mas os enviados precisam ser válidos. */
    public function rules(): array
    {
        return [
            'space_id' => ['prohibited'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'start_time' => ['sometimes', 'required', 'date_format:H:i'],
            'end_time' => ['sometimes', 'required', 'date_format:H:i'],
            'activity' => ['sometimes', 'required', 'string', 'max:255'],
            'attendees' => ['sometimes', 'required', 'integer', 'min:1'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'space_id.prohibited' => 'Não é possível trocar o espaço. Cancele esta reserva e faça uma nova.',
            'date.date_format' => 'Data inválida. Use o formato YYYY-MM-DD.',
            'start_time.date_format' => 'Horário inválido. Use o formato HH:MM.',
            'end_time.date_format' => 'Horário inválido. Use o formato HH:MM.',
            'activity.required' => 'Informe a finalidade da reserva.',
            'attendees.required' => 'Informe quantas pessoas vão usar o espaço.',
            'attendees.integer' => 'A quantidade de pessoas deve ser um número inteiro.',
            'attendees.min' => 'A quantidade de pessoas deve ser de pelo menos 1.',
        ];
    }
}   