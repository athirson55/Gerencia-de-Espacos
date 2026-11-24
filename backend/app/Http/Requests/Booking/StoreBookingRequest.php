<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // acesso controlado pelo middleware profile:voluntario,responsavel
    }

    public function rules(): array
    {
        return [
            'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'activity' => ['required', 'string', 'max:255'],   // "Finalidade / Atividade" da tela
            'attendees' => ['required', 'integer', 'min:1'],     // pessoas previstas
            'notes' => ['nullable', 'string', 'max:1000'],     // "Observações (opcional)"
        ];
    }

    public function messages(): array
    {
        return [
            'space_id.required' => 'Selecione o espaço.',
            'space_id.exists' => 'Espaço não encontrado.',
            'date.required' => 'Informe a data da reserva.',
            'date.date_format' => 'Data inválida. Use o formato YYYY-MM-DD.',
            'start_time.required' => 'Informe o horário de início.',
            'start_time.date_format' => 'Horário inválido. Use o formato HH:MM.',
            'end_time.required' => 'Informe o horário de término.',
            'end_time.date_format' => 'Horário inválido. Use o formato HH:MM.',
            'end_time.after' => 'O horário de término deve ser depois do início.',
            'activity.required' => 'Informe a finalidade da reserva.',
            'attendees.required' => 'Informe quantas pessoas vão usar o espaço.',
            'attendees.integer' => 'A quantidade de pessoas deve ser um número inteiro.',
            'attendees.min' => 'A quantidade de pessoas deve ser de pelo menos 1.',
        ];
    }
}