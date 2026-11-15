<?php

namespace App\Http\Controllers;

use App\Http\Requests\Booking\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Services\BookingService;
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
}