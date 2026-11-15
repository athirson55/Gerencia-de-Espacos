<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pendente = 'pendente';
    case Confirmada = 'confirmada';
    case EmAndamento = 'em_andamento';
    case Recusada = 'recusada';
    case Cancelada = 'cancelada';

    /** Status que ocupam o horário do espaço (usado no bloqueio de conflitos). */
    public static function blocking(): array
    {
        return [self::Pendente, self::Confirmada, self::EmAndamento];
    }
}
