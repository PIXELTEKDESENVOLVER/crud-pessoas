<?php

declare(strict_types=1);

namespace App\Domain;

/** Lista fixa de especialidades da clínica (alimenta os selects via GET /especialidades). */
final class Especialidades
{
    public const TODAS = [
        'Clínica Geral',
        'Cardiologia',
        'Pediatria',
        'Dermatologia',
        'Ortopedia',
        'Ginecologia',
        'Neurologia',
        'Psiquiatria',
    ];
}
