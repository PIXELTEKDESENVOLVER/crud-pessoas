<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A consulta com os nomes que a tela mostra (vindos do JOIN), para o
 * frontend não fazer uma requisição por paciente e por médico.
 */
final class ConsultaListada
{
    public function __construct(
        public readonly Consulta $consulta,
        public readonly string $pacienteNome,
        public readonly string $medicoNome,
        public readonly string $medicoEspecialidade,
    ) {
    }
}
