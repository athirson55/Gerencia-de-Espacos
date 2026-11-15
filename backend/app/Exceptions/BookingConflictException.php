<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingConflictException extends Exception
{
    public function __construct(
        string $message = 'Este horário já foi reservado. Escolha outro horário.',
        private array $conflicts = [],
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'conflicts' => $this->conflicts,
        ], 409);
    }
}