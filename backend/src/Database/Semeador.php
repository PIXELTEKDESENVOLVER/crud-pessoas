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
    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}> nome, CPF, RG, mãe, nascimento, telefone, convênio */
    private const PACIENTES = [
        ['Maria da Silva', '52998224725', 'MG-12.345.678', 'Ana da Silva', '1978-04-12', '31987654321', 'Unimed'],
        ['João Pereira', '11144477735', 'SP-23.456.789', 'Rita Pereira', '1965-09-30', '1134567890', ''],
        ['Carla Souza', '12345678909', 'RJ-34.567.890', 'Lúcia Souza', '1992-01-05', '21998765432', 'Amil'],
        ['José Ávila', '39053344705', 'BA-45.678.901', 'Helena Ávila', '1950-07-22', '71987651234', 'Bradesco Saúde'],
        ['Beatriz Nogueira', '98765432100', 'PE-56.789.012', 'Sônia Nogueira', '2018-11-03', '81991234567', 'Hapvida'],
        ['Rafael Lima', '74682489070', 'RS-67.890.123', 'Cláudia Lima', '1988-02-29', '5132104455', ''],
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

        foreach (self::PACIENTES as [$nome, $cpf, $rg, $mae, $nascimento, $telefone, $convenio]) {
            $this->pacientes->criar(
                new Paciente(null, $nome, new Cpf($cpf), $rg, $mae, $nascimento, $telefone, $convenio),
            );
        }

        return count(self::PACIENTES);
    }
}
