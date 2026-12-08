<?php

declare(strict_types=1);

namespace App\Database;

use App\Domain\Cpf;
use App\Domain\Paciente;
use App\Repository\PacienteRepository;

/**
 * Dados de demonstração, para o sistema não abrir vazio na apresentação.
 * Todos fictícios (LGPD): os CPFs passam no dígito verificador, mas não
 * pertencem a ninguém deste cadastro. Só grava quando o banco está vazio.
 */
final class Semeador
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> nome, CPF, RG, nome da mãe */
    private const PACIENTES = [
        ['Maria da Silva', '52998224725', 'MG-12.345.678', 'Ana da Silva'],
        ['João Pereira', '11144477735', 'SP-23.456.789', 'Rita Pereira'],
        ['Carla Souza', '12345678909', 'RJ-34.567.890', 'Lúcia Souza'],
        ['José Ávila', '39053344705', 'BA-45.678.901', 'Helena Ávila'],
        ['Beatriz Nogueira', '98765432100', 'PE-56.789.012', 'Sônia Nogueira'],
        ['Rafael Lima', '74682489070', 'RS-67.890.123', 'Cláudia Lima'],
    ];

    public function __construct(private readonly PacienteRepository $pacientes)
    {
    }

    /** @return int quantos pacientes foram criados (0 se o banco já tinha alguém) */
    public function semear(): int
    {
        if ($this->pacientes->todos() !== []) {
            return 0;
        }

        foreach (self::PACIENTES as [$nome, $cpf, $rg, $mae]) {
            $this->pacientes->criar(new Paciente(null, $nome, new Cpf($cpf), $rg, $mae));
        }

        return count(self::PACIENTES);
    }
}
