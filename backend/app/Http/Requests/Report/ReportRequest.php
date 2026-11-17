<?php

namespace App\Http\Requests\Report;

use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // acesso controlado pelo middleware profile:gestor,responsavel
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), ['after_or_equal:from'])],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],   // só vale para o relatório de reservas
            'space_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Período do relatório (pela data da reserva). Sem datas: mês atual. No máximo 366 dias.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(): array
    {
        $anchor = $this->input('from') ?? $this->input('to');
        $base = $anchor ? CarbonImmutable::createFromFormat('!Y-m-d', $anchor) : today()->toImmutable();

        $from = $this->filled('from')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->input('from'))
            : $base->startOfMonth();
        $to = $this->filled('to')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->input('to'))
            : $base->endOfMonth()->startOfDay();

        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => ['O período pode ter no máximo 366 dias.']]);
        }

        return [$from, $to];
    }
}