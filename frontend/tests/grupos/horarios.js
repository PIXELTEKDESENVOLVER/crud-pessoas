import { acoesPermitidas, acoesRapidas, dataLocalISO, horariosDoDia, ROTULOS_DE_ACAO } from '../../public/js/horarios.js';
import { afirmarIgual } from '../assertivas.js';

/** Segunda, 07/12/2026: o mesmo "hoje" dos testes do backend. new Date(ano, mês-1, dia, h, min) é hora local. */
const as10 = new Date(2026, 11, 7, 10, 0);

function consulta(dataHora, status = 'agendada') {
  return { id: 1, data_hora: dataHora, status };
}

/** Grade de horários e botões por status: as mesmas regras de 5.2 que a API aplica. */
export function testeHorarios() {
  let casos = 0;

  const amanha = horariosDoDia('2026-12-08', as10);
  afirmarIgual([24, '07:00', '07:30', '18:30'], [amanha.length, amanha[0], amanha[1], amanha.at(-1)], 'dia futuro: 24 horários de 07:00 a 18:30');
  afirmarIgual('10:00', horariosDoDia('2026-12-07', as10)[0], 'hoje às 10:00 começa em 10:00');
  afirmarIgual('10:30', horariosDoDia('2026-12-07', new Date(2026, 11, 7, 10, 1))[0], 'hoje às 10:01 começa em 10:30');
  afirmarIgual([], horariosDoDia('2026-12-13', as10), 'domingo não tem horários');
  afirmarIgual([], horariosDoDia('2026-12-06', as10), 'data passada não tem horários');
  afirmarIgual([], horariosDoDia('', as10), 'sem data, sem horários');
  afirmarIgual([], horariosDoDia('2026-12-07', new Date(2026, 11, 7, 19, 0)), 'hoje depois das 18:30 não tem horários');
  casos += 7;

  afirmarIgual('2026-12-07', dataLocalISO(as10), 'dataLocalISO usa a data local');
  afirmarIgual('2026-01-05', dataLocalISO(new Date(2026, 0, 5, 23, 59)), 'com zeros à esquerda e sem virar UTC');
  casos += 2;

  const casosDeAcao = [
    [consulta('2026-12-07 14:00:00'), as10, ['confirmada', 'cancelada'], 'agendada hoje às 14:00, vista às 10:00'],
    [consulta('2026-12-07 14:00:00'), new Date(2026, 11, 7, 14, 0), ['confirmada', 'faltou', 'cancelada'], 'agendada vista no horário'],
    [consulta('2026-12-08 14:00:00'), as10, ['cancelada'], 'agendada amanhã só cancela'],
    [consulta('2026-12-06 14:00:00'), as10, ['faltou', 'cancelada'], 'agendada de ontem: falta ou cancela'],
    [consulta('2026-12-07 14:00:00', 'confirmada'), new Date(2026, 11, 7, 14, 30), ['realizada', 'cancelada'], 'confirmada depois do horário conclui'],
    [consulta('2026-12-07 14:00:00', 'confirmada'), as10, ['cancelada'], 'confirmada antes do horário só cancela'],
    [consulta('2026-12-07 09:00:00', 'realizada'), as10, [], 'realizada é final'],
    [consulta('2026-12-07 09:00:00', 'cancelada'), as10, [], 'cancelada é final'],
    [consulta('2026-12-07 09:00:00', 'faltou'), as10, [], 'faltou é final'],
  ];

  for (const [dados, agora, esperado, descricao] of casosDeAcao) {
    afirmarIgual(esperado, acoesPermitidas(dados, agora), descricao);
    casos += 1;
  }

  afirmarIgual(
    { confirmada: 'Confirmar chegada', realizada: 'Concluir', faltou: 'Registrar falta', cancelada: 'Cancelar' },
    ROTULOS_DE_ACAO,
    'rótulos dos botões',
  );
  casos += 1;

  // Painel: só as ações rápidas (confirmar chegada e concluir), com as mesmas regras de tempo.
  afirmarIgual(['confirmada'], acoesRapidas(consulta('2026-12-07 14:00:00'), as10), 'rápidas: agendada hoje só confirma (cancelar fica na agenda)');
  afirmarIgual(['realizada'], acoesRapidas(consulta('2026-12-07 14:00:00', 'confirmada'), new Date(2026, 11, 7, 14, 30)), 'rápidas: confirmada no horário conclui');
  afirmarIgual([], acoesRapidas(consulta('2026-12-06 14:00:00'), as10), 'rápidas: agendada de ontem não tem ação rápida');
  casos += 3;

  return casos;
}
