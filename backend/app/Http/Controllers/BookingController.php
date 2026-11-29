<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Http\Requests\Booking\UpdateBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\AuditLog;
use App\Models\Profile;
use App\Models\Space;
use App\Services\BookingService;
use App\Support\AccessPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    /** POST /api/reservas */
    public function store(StoreBookingRequest $request, BookingService $service): JsonResponse
    {
        $booking = $service->create($request->user(), $request->validated());

        $this->audit($request, 'booking.create', $booking);

        return (new BookingResource($booking->load('space:id,name,location')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /api/minhas-reservas
     *   ?status=ativas     reservas que ainda vão acontecer (pendente, confirmada, em andamento)
     *   ?status=historico  já passaram, ou foram canceladas/recusadas
     *   (sem status: todas)   ?per_page=15
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['ativas', 'historico'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $request->user()->bookings()->with('space:id,name,location');

        match ($filters['status'] ?? null) {
            'ativas' => $query->active()->orderBy('date')->orderBy('start_time'),
            'historico' => $query->history()->orderByDesc('date')->orderByDesc('start_time'),
            default => $query->orderByDesc('date')->orderByDesc('start_time'),
        };

        return BookingResource::collection(
            $query->paginate($filters['per_page'] ?? 15)->withQueryString()
        );
    }

    /** PATCH /api/reservas/{id}: só quem fez a reserva pode alterar. */
    public function update(UpdateBookingRequest $request, Booking $booking, BookingService $service): BookingResource
    {
        if ((int) $booking->user_id !== (int) $request->user()->id) {
            abort(403, 'Você só pode alterar as suas próprias reservas.');
        }

        $booking = $service->update($booking, $request->validated());

        $this->audit($request, 'booking.update', $booking);

        return new BookingResource($booking->load('space:id,name,location'));
    }

    /**
     * DELETE /api/reservas/{id}: cancela (status "cancelada"), não apaga.
     * Pode cancelar quem fez a reserva ou o responsável por aquele espaço.
     */
    public function destroy(Request $request, Booking $booking, BookingService $service): BookingResource
    {
        $user = $request->user();

        $isOwner = (int) $booking->user_id === (int) $user->id;

        $isSpaceManager = ($user->currentAccessToken()->can(Profile::RESPONSAVEL)
            || ($user->currentAccessToken()->can(Profile::FUNCIONARIO) && $user->hasPermission(AccessPermission::BOOKINGS_CANCEL)))
            && Space::withTrashed()
                ->whereKey($booking->space_id)
                ->where('responsible_id', $user->id)
                ->exists();

        if (! $isOwner && ! $isSpaceManager) {
            abort(403, 'Você não tem permissão para cancelar esta reserva.');
        }

        $booking = $service->cancel($booking, $user);

        $this->audit($request, 'booking.cancel', $booking, ['by_owner' => $isOwner]);

        return new BookingResource($booking->load('space:id,name,location'));
    }

        /** PATCH /api/reservas/{id}/aprovar: só o responsável pelo espaço. */
    public function approve(Request $request, Booking $booking, BookingService $service): BookingResource
    {
        $this->authorizeReview($request, $booking);

        $booking = $service->approve($booking, $request->user());

        $this->audit($request, 'booking.approve', $booking);

        return new BookingResource($booking->load(['space:id,name,location', 'user:id,name']));
    }

    /** PATCH /api/reservas/{id}/recusar: só o responsável pelo espaço. */
    public function reject(Request $request, Booking $booking, BookingService $service): BookingResource
    {
        $this->authorizeReview($request, $booking);

        $booking = $service->reject($booking, $request->user());

        $this->audit($request, 'booking.reject', $booking);

        return new BookingResource($booking->load(['space:id,name,location', 'user:id,name']));
    }

        /**
     * Registra a ação na auditoria. Só guarda identificadores, data e horário:
     * nada de nome, observações ou outros dados pessoais.
     */
    private function audit(Request $request, string $action, Booking $booking, array $extra = []): void
    {
        AuditLog::record($request, $action, [
            'booking_id' => $booking->id,
            'space_id' => $booking->space_id,
            'space' => $booking->space?->name, // o nome pode mudar depois, então fica registrado
            'date' => $booking->date->toDateString(),
            'start_time' => substr((string) $booking->start_time, 0, 5),
            'end_time' => substr((string) $booking->end_time, 0, 5),
            'status' => $booking->status->value,
        ] + $extra);
    }

    private function authorizeReview(Request $request, Booking $booking): void
    {
        $manages = Space::withTrashed()
            ->whereKey($booking->space_id)
            ->where('responsible_id', $request->user()->id)
            ->exists();

        $allowedRole = $request->user()->currentAccessToken()->can(Profile::RESPONSAVEL)
            || ($request->user()->currentAccessToken()->can(Profile::FUNCIONARIO)
                && $request->user()->hasPermission(AccessPermission::BOOKINGS_REVIEW));

        if (! $manages || ! $allowedRole) {
            abort(403, 'Você não é o responsável por este espaço.');
        }
    }

    /**
     * GET /api/reservas/recentes (painel web)
     * Gestor vê todas; responsável vê só as dos espaços pelos quais responde.
     * Ordem: mais recém-criadas primeiro.
     *   ?from=YYYY-MM-DD&to=YYYY-MM-DD   período, pela data da reserva (calendário Mês/Semana/Dia)
     *   ?status=pendente|confirmada|...  ?space_id=1  ?per_page=15 (máx. 200)
     */
    public function recent(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'space_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $user = $request->user();

        $query = Booking::query()->with(['space:id,name,location', 'user:id,name']);

        if (! $user->currentAccessToken()->can(Profile::GESTOR)) {
            $query->whereIn('space_id', Space::withTrashed()->where('responsible_id', $user->id)->select('id'));
        }

        $query
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('date', '<=', $d))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['space_id'] ?? null, fn ($q, $id) => $q->where('space_id', $id))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return BookingResource::collection(
            $query->paginate($filters['per_page'] ?? 15)->withQueryString()
        );
    }
}
