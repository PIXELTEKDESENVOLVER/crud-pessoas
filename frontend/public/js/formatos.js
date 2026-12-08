import { somenteDigitos } from './cpf.js';

/**
 * Formatos de exibição do paciente. Módulo puro: sem DOM e sem relógio
 * escondido (quem precisa de "hoje" recebe a data por parâmetro).
 */

/**
 * Máscara progressiva: (11) 9, (11) 3456-7890, (11) 98765-4321.
 * Mais de 11 dígitos (ex.: "+55 11 98765-4321" colado) não é cortado: cortar
 * viraria outro telefone válido, "(55) 11987-6543". Os dígitos voltam sem
 * máscara e o validador recusa.
 */
export function formatarTelefone(valor) {
  const d = somenteDigitos(valor);

  if (d === '' || d.length > 11) {
    return d;
  }

  if (d.length <= 2) {
    return `(${d}`;
  }

  const ddd = `(${d.slice(0, 2)}) `;
  const numero = d.slice(2);
  // Com 11 dígitos o número tem 9 (celular): 5 + 4. Até 10, 4 + 4.
  const corte = d.length === 11 ? 5 : 4;

  return numero.length <= corte ? ddd + numero : `${ddd}${numero.slice(0, corte)}-${numero.slice(corte)}`;
}

/**
 * Anos completos entre 'YYYY-MM-DD' e o dia local de `hoje`.
 * Quem nasceu em 29/02 completa ano em 01/03 nos anos não bissextos.
 */
export function calcularIdade(dataNascimento, hoje) {
  const [ano, mes, dia] = dataNascimento.split('-').map(Number);
  const hojeMes = hoje.getMonth() + 1;
  const hojeDia = hoje.getDate();
  const jaFezAnos = hojeMes > mes || (hojeMes === mes && hojeDia >= dia);

  return hoje.getFullYear() - ano - (jaFezAnos ? 0 : 1);
}

/** Convênio vazio é atendimento particular. */
export function exibirConvenio(convenio) {
  const nome = String(convenio ?? '').trim();

  return nome === '' ? 'Particular' : nome;
}

/** CRM como aparece na tabela: CRM/SP 123456. */
export function formatarCrm(numero, uf) {
  return `CRM/${String(uf ?? '').toUpperCase()} ${numero}`;
}

const ROTULOS_DE_STATUS = {
  agendada: 'Agendada',
  confirmada: 'Confirmada',
  realizada: 'Realizada',
  cancelada: 'Cancelada',
  faltou: 'Faltou',
};

/** Texto do status, que sempre acompanha a cor da etiqueta. */
export function rotuloStatus(status) {
  return ROTULOS_DE_STATUS[status] ?? status;
}

/** '2026-12-08 14:30:00' → '14:30'. */
export function formatarHora(dataHora) {
  return String(dataHora).slice(11, 16);
}

/** '2026-12-08 14:30:00' → '08/12/2026 14:30'. */
export function formatarDataHoraConsulta(dataHora) {
  const [data] = String(dataHora).split(' ');
  const [ano, mes, dia] = data.split('-');

  return `${dia}/${mes}/${ano} ${formatarHora(dataHora)}`;
}

/** Taxa de faltas (fração da API) em "16,7%"; sem base, um traço. */
export function formatarTaxa(taxa) {
  if (typeof taxa !== 'number' || Number.isNaN(taxa)) {
    return '—';
  }

  return `${(taxa * 100).toFixed(1).replace('.', ',')}%`;
}

/** "06/12/2026 às 20:56" no fuso do navegador (criado_em vem em UTC); traço quando não há data. */
export function formatarDataHora(valor) {
  const data = valor instanceof Date ? valor : new Date(typeof valor === 'string' && valor !== '' ? valor : NaN);

  if (Number.isNaN(data.getTime())) {
    return '—';
  }

  const dia = data.toLocaleDateString('pt-BR');
  const hora = data.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

  return `${dia} às ${hora}`;
}
