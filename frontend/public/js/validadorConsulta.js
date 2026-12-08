/**
 * Validação da consulta nova no cliente, com as frases do ConsultaValidator.php.
 * Só o que dá para checar sem a API: obrigatórios, formato e tamanho. Grade,
 * passado, médico ativo e conflitos ficam com a API.
 */

const MAX_OBSERVACAO = 500;

function texto(valor) {
  return String(valor ?? '').trim();
}

function validarDataHora(valor) {
  const [data = '', hora = ''] = texto(valor).split(' ');

  if (data === '' || hora === '') {
    return 'A data e o horário são obrigatórios.';
  }

  return /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:00)?$/.test(texto(valor))
    ? null
    : 'Informe a data e o horário no formato AAAA-MM-DD HH:MM.';
}

/** `dados`: { paciente_id, medico_id, data_hora: 'YYYY-MM-DD HH:MM', observacao }. */
export function validarConsulta(dados) {
  const erros = {
    paciente_id: texto(dados.paciente_id) === '' ? 'Escolha um paciente.' : null,
    medico_id: texto(dados.medico_id) === '' ? 'Escolha um médico.' : null,
    data_hora: validarDataHora(dados.data_hora),
    observacao: [...texto(dados.observacao)].length > MAX_OBSERVACAO
      ? 'A observação pode ter no máximo 500 caracteres.'
      : null,
  };

  return Object.fromEntries(Object.entries(erros).filter(([, mensagem]) => mensagem !== null));
}
