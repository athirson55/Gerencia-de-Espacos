<?php

namespace App\Enums;

enum SpaceCategory: string
{
    case SalaDeAula = 'sala_de_aula';
    case Auditorio = 'auditorio';
    case Laboratorio = 'laboratorio';
    case Quadra = 'quadra';
    case Outros = 'outros';
}
