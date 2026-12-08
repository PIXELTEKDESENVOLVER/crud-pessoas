/**
 * Grade de horários da clínica e botões de status da agenda. Módulo puro: sem
 * DOM e sem relógio escondido (quem precisa de "agora" recebe por parâmetro).
 * As regras são as de 5.2; a API é quem decide, a tela só esconde o que não vale.
 */

const PRIMEIRO_MINUTO = 7 * 60;
const ULTIMO_MINUTO = 18 * 60 + 30;
const INTERVALO = 30;

/** Ordem em que os botões aparecem. */
const DESTINOS = ['confirmada', 'realizada', 'faltou', 'cancelada'];

export const ROTULOS_DE_ACAO = {
  confirmada: 'Confirmar chegada',
  realizada: 'Concluir',
  faltou: 'Registrar falta',
  cancelada: 'Cancelar',
};

const TRANSICOES = {
  agendada: ['confirmada', 'cancelada', 'faltou'],
  confirmada: ['realizada', 'cancelada'],
};

function doisDigitos(numero) {
  return String(numero).padStart(2, '0');
}

/** 'YYYY-MM-DD' do dia local de `data` (toISOString viraria UTC e trocaria o dia à noite). */
export function dataLocalISO(data) {
  return `${data.getFullYear()}-${doisDigitos(data.getMonth() + 1)}-${doisDigitos(data.getDate())}`;
}

/** 'YYYY-MM-DD' ou 'YYYY-MM-DD HH:MM[:SS]' como Date local. */
function lerDataHora(texto) {
  const [data, hora = '00:00'] = texto.split(' ');
  const [ano, mes, dia] = data.split('-').map(Number);
  const [horas, minutos] = hora.split(':').map(Number);

  return new Date(ano, mes - 1, dia, horas, minutos);
}

/**
 * Horários 'HH:MM' livres para marcar no dia: 07:00 a 18:30, de 30 em 30.
 * Domingo e dia passado não têm nenhum; hoje, só os que ainda não começaram.
 */
export function horariosDoDia(dataISO, agora) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(dataISO ?? '')) {
    return [];
  }

  const dia = lerDataHora(dataISO);

  if (dia.getDay() === 0 || dataISO < dataLocalISO(agora)) {
    return [];
  }

  const horarios = [];

  for (let minutos = PRIMEIRO_MINUTO; minutos <= ULTIMO_MINUTO; minutos += INTERVALO) {
    const inicio = new Date(dia.getFullYear(), dia.getMonth(), dia.getDate(), Math.floor(minutos / 60), minutos % 60);

    if (inicio >= agora) {
      horarios.push(`${doisDigitos(inicio.getHours())}:${doisDigitos(inicio.getMinutes())}`);
    }
  }

  return horarios;
}

/** Status para os quais a consulta pode ir agora, na ordem dos botões. */
export function acoesPermitidas(consulta, agora) {
  const permitidos = TRANSICOES[consulta.status] ?? [];
  const inicio = lerDataHora(consulta.data_hora);
  const chegou = agora >= inicio;
  const mesmoDia = dataLocalISO(agora) === dataLocalISO(inicio);

  const regraDeTempo = {
    confirmada: mesmoDia,
    realizada: chegou,
    faltou: chegou,
    cancelada: true,
  };

  return DESTINOS.filter((destino) => permitidos.includes(destino) && regraDeTempo[destino]);
}

/** As ações rápidas do painel: confirmar chegada e concluir, quando valem agora. */
export function acoesRapidas(consulta, agora) {
  return acoesPermitidas(consulta, agora).filter((destino) => destino === 'confirmada' || destino === 'realizada');
}
