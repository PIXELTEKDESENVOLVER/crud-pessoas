<?php

declare(strict_types=1);

namespace App\Database;

use App\Domain\Consulta;
use App\Domain\Cpf;
use App\Domain\FiltroConsultas;
use App\Domain\Horario;
use App\Domain\Medico;
use App\Domain\Paciente;
use App\Repository\ConsultaRepository;
use App\Repository\MedicoRepository;
use App\Repository\PacienteRepository;
use App\Tempo\Relogio;
use DateTimeImmutable;

/**
 * Dados de demonstração, para o sistema não abrir vazio na apresentação.
 * Todos fictícios (LGPD): os CPFs passam no dígito verificador, mas não
 * pertencem a ninguém deste cadastro. Cada tabela só é semeada quando está
 * vazia, independente das outras (um banco da 2b ganha os médicos sem duplicar
 * pacientes; um banco da Etapa 3 ganha as consultas).
 *
 * As consultas são geradas sem sorteio, a partir do relógio: de hoje − 30 a
 * hoje + 14 dias, uma por médico ativo por dia e três hoje, na grade da
 * clínica (segunda a sábado, 07:00–18:30, de 30 em 30 minutos), com o status
 * que combina com o tempo. Num domingo a clínica não abre: não há consultas hoje.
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
        ['Ana Beatriz Rocha', '20531700003', 'SP-10.100.200', 'Juliana Rocha', '2019-06-14', '11991230001', 'Unimed'],
        ['Pedro Henrique Alves', '20532491963', 'SP-11.107.213', 'Camila Alves', '2016-03-02', '11991230002', ''],
        ['Lívia Martins', '20533283809', 'RJ-12.114.226', 'Patrícia Martins', '2022-09-25', '21991230003', 'Amil'],
        ['Miguel Carvalho', '20534075738', 'MG-13.121.239', 'Fernanda Carvalho', '2024-01-17', '31991230004', 'SulAmérica'],
        ['Antônio Ferreira', '20534867677', 'SP-14.128.252', 'Maria Ferreira', '1941-08-09', '1133330005', ''],
        ['Conceição Batista', '20535659504', 'PE-15.135.265', 'Josefa Batista', '1938-12-24', '8133330006', 'Hapvida'],
        ['Sebastião Moreira', '20536451486', 'BA-16.142.278', 'Ana Moreira', '1952-05-30', '7133330007', ''],
        ['Terezinha Gomes', '20537243313', 'GO-17.149.291', 'Rosa Gomes', '1947-02-11', '6233330008', 'Bradesco Saúde'],
        ['Lucas Oliveira', '20538035250', 'SP-18.156.304', 'Sandra Oliveira', '1999-10-03', '11991230009', 'Unimed'],
        ['Gabriela Costa', '20538827190', 'RJ-19.163.317', 'Mônica Costa', '1995-07-19', '21991230010', ''],
        ['Thiago Ribeiro', '20539619027', 'PR-20.170.330', 'Eliane Ribeiro', '1987-11-28', '41991230011', 'Amil'],
        ['Larissa Mendes', '20540410926', 'RS-21.177.343', 'Cristina Mendes', '2003-04-06', '51991230012', 'SulAmérica'],
        ['Felipe Araújo', '20541202863', 'DF-22.184.356', 'Regina Araújo', '1983-01-21', '61991230013', ''],
        ['Juliana Barros', '20541994786', 'CE-23.191.369', 'Márcia Barros', '1990-08-15', '85991230014', 'Hapvida'],
        ['Rodrigo Cardoso', '20542786613', 'SP-24.198.382', 'Vera Cardoso', '1976-12-01', '11991230015', 'Bradesco Saúde'],
        ['Fernanda Teixeira', '20543578550', 'MG-25.205.395', 'Lúcia Teixeira', '1981-03-27', '31991230016', 'Unimed'],
        ['Marcelo Dias', '20544370422', 'SP-26.212.408', 'Neide Dias', '1969-06-08', '1133330017', ''],
        ['Patrícia Nunes', '20545162360', 'RJ-27.219.421', 'Irene Nunes', '1973-09-12', '21991230018', 'Amil'],
        ['Eduardo Pinto', '20545954207', 'PR-28.226.434', 'Célia Pinto', '1960-02-14', '4133330019', 'SulAmérica'],
        ['Renata Vieira', '20546746136', 'SC-29.233.447', 'Glória Vieira', '1985-05-05', '48991230020', ''],
        ['Vinícius Lopes', '20547538073', 'SP-30.240.460', 'Tânia Lopes', '2008-10-30', '11991230021', 'Unimed'],
        ['Isabela Freitas', '20548329958', 'SP-31.247.473', 'Denise Freitas', '2011-07-07', '19991230022', 'Bradesco Saúde'],
        ['Gustavo Castro', '20549121820', 'ES-32.254.486', 'Sílvia Castro', '1993-12-19', '27991230023', ''],
        ['Camila Duarte', '20549913769', 'PE-33.261.499', 'Valéria Duarte', '1998-01-29', '81991230024', 'Hapvida'],
        ['Diego Correia', '20550705686', 'AM-34.268.512', 'Lourdes Correia', '1979-04-16', '92991230025', 'Amil'],
        ['Aline Monteiro', '20551497505', 'PA-35.275.525', 'Rita Monteiro', '1989-09-09', '91991230026', ''],
        ['Raimundo Sales', '20552289434', 'MA-36.282.538', 'Francisca Sales', '1955-11-11', '9833330027', 'Hapvida'],
        ['Júlia Cavalcanti', '20553081306', 'PB-37.289.551', 'Helena Cavalcanti', '2014-05-23', '83991230028', 'Unimed'],
        ['Otávio Brandão', '20553873245', 'MS-38.296.564', 'Laura Brandão', '1964-03-03', '6733330029', ''],
        ['Sofia Campos', '20554665182', 'SP-39.303.577', 'Bianca Campos', '2020-12-12', '11991230030', 'SulAmérica'],
        ['Benedito Assis', '20555457010', 'MG-40.310.590', 'Luzia Assis', '1931-06-20', '3133330031', 'Bradesco Saúde'],
        ['Letícia Ramos', '20556248902', 'RJ-41.317.603', 'Adriana Ramos', '2001-02-17', '21991230032', 'Amil'],
        ['Caio Fonseca', '20557040876', 'SP-42.324.616', 'Beatriz Fonseca', '1997-08-26', '11991230033', ''],
        ['Heloísa Prado', '20557832705', 'SP-43.331.629', 'Marta Prado', '1944-10-04', '1933330034', 'Unimed'],
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: bool}> nome, CRM, UF, especialidade, ativo */
    private const MEDICOS = [
        ['Renata Albuquerque', '112233', 'SP', 'Clínica Geral', true],
        ['Eduardo Tavares', '54321', 'MG', 'Cardiologia', true],
        ['Juliana Prado', '287654', 'RJ', 'Pediatria', true],
        ['Fernanda Queiroz', '98765', 'PR', 'Dermatologia', true],
        ['Gustavo Menezes', '3456789', 'RS', 'Ortopedia', true],
        ['Patrícia Lacerda', '76543', 'BA', 'Ginecologia', true],
        ['Ricardo Barros', '445566', 'PE', 'Neurologia', true],
        // Inativo de propósito: a tela de médicos mostra os dois estados.
        ['Sílvia Moura', '23456', 'SC', 'Psiquiatria', false],
    ];

    private const DIAS_ATRAS = 30;
    private const DIAS_A_FRENTE = 14;

    /** 07:00 a 18:30, de 30 em 30 minutos: 24 vagas por dia. */
    private const VAGAS_POR_DIA = 24;

    /** Status por fase, em rodízio. */
    private const STATUS_PASSADO = ['realizada', 'realizada', 'realizada', 'faltou', 'cancelada'];
    private const STATUS_HOJE_JA_PASSOU = ['realizada', 'faltou', 'confirmada'];
    private const STATUS_HOJE_AINDA_VEM = ['agendada', 'confirmada'];
    private const STATUS_FUTURO = ['agendada', 'agendada', 'agendada', 'cancelada'];

    public function __construct(
        private readonly PacienteRepository $pacientes,
        private readonly MedicoRepository $medicos,
        private readonly ConsultaRepository $consultas,
        private readonly Relogio $relogio,
    ) {
    }

    /** @return array{pacientes: int, medicos: int, consultas: int} quantos de cada foram criados */
    public function semear(): array
    {
        return [
            'pacientes' => $this->semearPacientes(),
            'medicos' => $this->semearMedicos(),
            'consultas' => $this->semearConsultas(),
        ];
    }

    private function semearConsultas(): int
    {
        $pacientes = $this->pacientes->todos();
        $medicos = $this->medicos->todos(true);

        if ($this->consultas->listar(new FiltroConsultas()) !== [] || $pacientes === [] || $medicos === []) {
            return 0;
        }

        $agora = $this->relogio->agora();
        $hoje = $agora->setTime(0, 0);
        $contador = 0;
        $criadas = 0;

        for ($deslocamento = -self::DIAS_ATRAS; $deslocamento <= self::DIAS_A_FRENTE; $deslocamento++) {
            $dia = $hoje->modify(sprintf('%+d days', $deslocamento));

            if ($dia->format('N') === '7') {
                continue;
            }

            foreach (array_values($medicos) as $indice => $medico) {
                foreach (self::vagasDoMedico($deslocamento, $indice) as $vaga) {
                    $horario = Horario::de($dia->modify(sprintf('+%d minutes', 7 * 60 + $vaga * 30))->format('Y-m-d H:i'));
                    $paciente = $pacientes[$contador % count($pacientes)];
                    $status = self::statusPara($deslocamento, $horario->momento() < $agora, $contador);
                    $contador++;

                    // Com poucos pacientes cadastrados, o rodízio pode repetir alguém na mesma vaga.
                    if ($this->consultas->pacienteOcupado((int) $paciente->id(), $horario)) {
                        continue;
                    }

                    $this->consultas->criar(new Consulta(null, (int) $paciente->id(), (int) $medico->id(), $horario, $status));
                    $criadas++;
                }
            }
        }

        return $criadas;
    }

    /**
     * Índices de vaga (0 = 07:00, 23 = 18:30). Hoje são três por médico, uma em cada
     * período (manhã cedo, fim da manhã, tarde), deslocadas meia hora por médico;
     * nos outros dias, uma só, espalhada pela grade.
     *
     * @return list<int>
     */
    private static function vagasDoMedico(int $deslocamento, int $indice): array
    {
        if ($deslocamento === 0) {
            return [1 + $indice, 8 + $indice, 14 + $indice];
        }

        return [(($deslocamento + self::DIAS_ATRAS) * 5 + $indice * 7) % self::VAGAS_POR_DIA];
    }

    private static function statusPara(int $deslocamento, bool $jaPassou, int $contador): string
    {
        $opcoes = match (true) {
            $deslocamento < 0 => self::STATUS_PASSADO,
            $deslocamento > 0 => self::STATUS_FUTURO,
            $jaPassou => self::STATUS_HOJE_JA_PASSOU,
            default => self::STATUS_HOJE_AINDA_VEM,
        };

        return $opcoes[$contador % count($opcoes)];
    }

    private function semearMedicos(): int
    {
        if ($this->medicos->todos() !== []) {
            return 0;
        }

        foreach (self::MEDICOS as [$nome, $crm, $uf, $especialidade, $ativo]) {
            $this->medicos->criar(new Medico(null, $nome, $crm, $uf, $especialidade, $ativo));
        }

        return count(self::MEDICOS);
    }

    private function semearPacientes(): int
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
