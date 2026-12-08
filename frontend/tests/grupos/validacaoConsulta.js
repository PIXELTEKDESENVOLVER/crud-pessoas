import { validarConsulta } from '../../public/js/validadorConsulta.js';
import { afirmarIgual } from '../assertivas.js';

function dadosValidos(troca = {}) {
  return { paciente_id: '1', medico_id: '2', data_hora: '2026-12-08 14:30', observacao: '', ...troca };
}

/** As mesmas frases do ConsultaValidator.php para o que o cliente consegue checar sozinho. */
export function testeValidacaoConsulta() {
  let casos = 0;

  afirmarIgual({}, validarConsulta(dadosValidos()), 'aceita uma consulta válida');
  afirmarIgual({}, validarConsulta(dadosValidos({ observacao: 'é'.repeat(500) })), '500 caracteres de observação passam');
  casos += 2;

  const recusas = [
    [{ paciente_id: '' }, 'paciente_id', 'Escolha um paciente.'],
    [{ medico_id: '' }, 'medico_id', 'Escolha um médico.'],
    [{ data_hora: '' }, 'data_hora', 'A data e o horário são obrigatórios.'],
    [{ data_hora: '2026-12-08 ' }, 'data_hora', 'A data e o horário são obrigatórios.'],
    [{ data_hora: ' 14:30' }, 'data_hora', 'A data e o horário são obrigatórios.'],
    [{ data_hora: '08/12/2026 14:30' }, 'data_hora', 'Informe a data e o horário no formato AAAA-MM-DD HH:MM.'],
    [{ observacao: 'x'.repeat(501) }, 'observacao', 'A observação pode ter no máximo 500 caracteres.'],
  ];

  for (const [troca, campo, mensagem] of recusas) {
    afirmarIgual(mensagem, validarConsulta(dadosValidos(troca))[campo], `${campo}: ${JSON.stringify(troca)}`);
    casos += 1;
  }

  afirmarIgual(
    ['paciente_id', 'medico_id', 'data_hora'],
    Object.keys(validarConsulta({})),
    'tudo vazio: um erro por campo obrigatório',
  );
  casos += 1;

  return casos;
}
