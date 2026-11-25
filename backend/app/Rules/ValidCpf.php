<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCpf implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid((string) $value)) {
            $fail('CPF inválido.');
        }
    }

    /** CPF só com dígitos: 11 dígitos, não repetidos, com os dois dígitos verificadores corretos. */
    public static function isValid(string $cpf): bool
    {
        if (! ctype_digit($cpf) || strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $cpf[$i] * (($t + 1) - $i);
            }

            if ((int) $cpf[$t] !== (($sum * 10) % 11) % 10) {
                return false;
            }
        }

        return true;
    }
}