<?php

namespace App\Http\Controllers;

use App\Http\Requests\Report\ReportRequest;
use App\Models\AuditLog;
use App\Models\Profile;
use App\Services\ReportService;
use App\Support\AccessPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * GET /api/relatorios/{tipo}        (tipo: reservas | ocupacao)
     * "Simulação": pré-visualização em JSON, com resumo, antes de baixar.
     *   ?from=YYYY-MM-DD&to=YYYY-MM-DD   período (padrão: mês atual; máximo de 366 dias)
     *   ?status=confirmada ...           só no relatório de reservas
     *   ?space_id=1  ?per_page=25&page=1 (a paginação vale só para o relatório de reservas)
     */
    public function preview(ReportRequest $request, string $tipo, ReportService $reports): JsonResponse
    {
        [$from, $to] = $request->period();
        $scope = $this->scope($request);
        $filters = $request->validated();

        $data = [
            'type' => $tipo,
            'title' => ReportService::TITLES[$tipo],
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'generated_at' => now()->toIso8601String(),
            'columns' => collect($reports->columns($tipo))
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])
                ->values()
                ->all(),
        ];

        if ($tipo === 'reservas') {
            $query = $reports->bookingsQuery($scope, $filters, $from, $to);

            // O resumo é calculado antes de paginar, para valer para o filtro inteiro
            $data['summary'] = $reports->bookingsSummary($query);

            $page = $query->paginate($filters['per_page'] ?? 25);
            $canSeePeople = $this->canSeePeople($request);
            $data['rows'] = $page->getCollection()->map(function ($booking) use ($reports, $canSeePeople) {
                $row = $reports->bookingRow($booking);
                if (! $canSeePeople) {
                    $row['requester'] = null;
                    $row['activity'] = null;
                }

                return $row;
            })->all();
            $meta = [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ];
        } else {
            $rows = $reports->occupancyRows($scope, $filters, $from, $to);
            $data['summary'] = $reports->occupancySummary($rows);
            $data['rows'] = $rows;
            $meta = ['total' => count($rows)];
        }

        return response()->json(['data' => $data, 'meta' => $meta]);
    }

    /**
     * GET /api/relatorios/{tipo}/exportar   mesmos filtros; devolve um arquivo CSV.
     * Cada download fica registrado na auditoria.
     */
    public function export(ReportRequest $request, string $tipo, ReportService $reports): StreamedResponse
    {
        [$from, $to] = $request->period();
        $scope = $this->scope($request);
        $filters = $request->validated();

        AuditLog::record($request, 'report.export', [
            'type' => $tipo,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'status' => $filters['status'] ?? null,
            'space_id' => $filters['space_id'] ?? null,
        ]);

        $columns = $reports->columns($tipo);

        $canSeePeople = $this->canSeePeople($request);
        $rows = $tipo === 'reservas'
            ? $reports->bookingsQuery($scope, $filters, $from, $to)
                ->lazy(500)
                ->map(function ($booking) use ($reports, $canSeePeople) {
                    $row = $reports->bookingRow($booking);
                    if (! $canSeePeople) {
                        $row['requester'] = null;
                        $row['activity'] = null;
                    }

                    return $row;
                })
            : LazyCollection::make($reports->occupancyRows($scope, $filters, $from, $to));

        $filename = "relatorio-{$tipo}-{$from->toDateString()}_a_{$to->toDateString()}.csv";

        return response()->streamDownload(function () use ($columns, $rows, $reports) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: o Excel abre os acentos corretamente

            fputcsv($out, array_values($columns), ';', '"', '\\');

            foreach ($rows as $row) {
                $line = [];
                foreach (array_keys($columns) as $key) {
                    $line[] = $reports->csvCell($row[$key] ?? '');
                }
                fputcsv($out, $line, ';', '"', '\\');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Gestor: todos os espaços (null). Responsável: só os espaços dele. */
    private function scope(ReportRequest $request): ?int
    {
        $user = $request->user();

        return $user->currentAccessToken()->can(Profile::GESTOR) ? null : $user->id;
    }

    private function canSeePeople(ReportRequest $request): bool
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        return $token->can(Profile::GESTOR)
            || $token->can(Profile::RESPONSAVEL)
            || ($token->can(Profile::FUNCIONARIO)
                && $user->hasPermission(AccessPermission::BOOKINGS_PEOPLE_VIEW));
    }
}
