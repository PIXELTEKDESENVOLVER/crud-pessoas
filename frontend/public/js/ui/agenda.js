import { formatarHora, rotuloStatus } from '../formatos.js';
import { ROTULOS_DE_ACAO, acoesPermitidas } from '../horarios.js';

/**
 * DOM da agenda: selects, erros por campo e a lista do dia.
 * Tudo que vem da API entra por textContent (nada de innerHTML).
 */

/** Campos com área de erro; o erro de data_hora aparece embaixo do Horário. */
const CAMPOS_COM_ERRO = { paciente_id: '#paciente_id', medico_id: '#medico_id', data_hora: '#horario', observacao: '#observacao' };
const TOTAL_COLUNAS = 5;

function elemento(seletor) {
  return document.querySelector(seletor);
}

function opcao(valor, texto, desabilitada = false) {
  const item = document.createElement('option');
  item.value = valor;
  item.textContent = texto;
  item.disabled = desabilitada;

  return item;
}

/** Preenche um <select> mantendo a primeira opção ("Escolha..." ou "Todos"). `itens`: [{ valor, texto }]. */
export function preencherSelect(seletor, itens) {
  const select = elemento(seletor);
  const primeira = select.options[0];
  select.replaceChildren(primeira, ...itens.map(({ valor, texto }) => opcao(valor, texto)));
}

/** Os horários livres do dia; sem nenhum, uma opção desabilitada avisa. */
export function preencherHorarios(horarios) {
  const select = elemento('#horario');

  if (horarios.length === 0) {
    select.replaceChildren(opcao('', 'Sem horários neste dia', true));
    select.value = '';

    return;
  }

  select.replaceChildren(opcao('', 'Escolha o horário'), ...horarios.map((hora) => opcao(hora, hora)));
}

export function obterDadosFormulario() {
  const data = elemento('#data').value;
  const horario = elemento('#horario').value;

  return {
    paciente_id: elemento('#paciente_id').value,
    medico_id: elemento('#medico_id').value,
    data_hora: `${data} ${horario}`.trim() === '' ? '' : `${data} ${horario}`,
    observacao: elemento('#observacao').value.trim(),
  };
}

/** Para a API: ids como número. */
export function paraApi(dados) {
  return { ...dados, paciente_id: Number(dados.paciente_id), medico_id: Number(dados.medico_id) };
}

export function limparFormulario() {
  elemento('#paciente_id').value = '';
  elemento('#medico_id').value = '';
  elemento('#horario').value = '';
  elemento('#observacao').value = '';
  limparErros();
}

export function mostrarErros(erros) {
  limparErros();

  Object.entries(erros).forEach(([campo, mensagem]) => {
    const area = elemento(`[data-erro-de="${campo}"]`);
    const entrada = CAMPOS_COM_ERRO[campo] === undefined ? null : elemento(CAMPOS_COM_ERRO[campo]);

    if (area === null || entrada === null) {
      return;
    }

    area.textContent = mensagem;
    area.hidden = false;
    entrada.classList.add('campo-invalido');
    entrada.setAttribute('aria-invalid', 'true');
  });

  const primeiro = Object.keys(CAMPOS_COM_ERRO).find((campo) => campo in erros);

  if (primeiro !== undefined) {
    elemento(CAMPOS_COM_ERRO[primeiro]).focus();
  }
}

export function limparErros() {
  document.querySelectorAll('#form-consulta .erro-campo').forEach((area) => {
    area.textContent = '';
    area.hidden = true;
  });
  Object.values(CAMPOS_COM_ERRO).forEach((seletor) => {
    const entrada = elemento(seletor);
    entrada.classList.remove('campo-invalido');
    entrada.removeAttribute('aria-invalid');
  });
}

export function definirEnvioEmAndamento(emAndamento) {
  elemento('#botao-salvar').disabled = emAndamento;
}

export function exibirCarregando() {
  const linha = document.createElement('tr');
  const celula = document.createElement('td');
  celula.colSpan = TOTAL_COLUNAS;
  celula.className = 'tabela-carregando';
  celula.textContent = 'Carregando consultas...';
  linha.append(celula);
  elemento('#corpo-tabela').replaceChildren(linha);
  elemento('#estado-vazio').hidden = true;
  elemento('#contador').textContent = '';
}

/** Etiqueta de status: a cor sempre acompanha o texto. */
export function criarEtiquetaStatus(status) {
  const etiqueta = document.createElement('span');
  etiqueta.className = `status status--${status}`;
  etiqueta.textContent = rotuloStatus(status);

  return etiqueta;
}

/** `aoMudarStatus(consulta, novoStatus)`; `agora` decide quais botões aparecem. */
export function renderizarLista(consultas, aoMudarStatus, agora) {
  elemento('#corpo-tabela').replaceChildren(
    ...consultas.map((consulta) => criarLinhaConsulta(consulta, acoesPermitidas(consulta, agora), aoMudarStatus)),
  );
  elemento('#estado-vazio').hidden = consultas.length > 0;
  elemento('#contador').textContent = consultas.length === 1 ? '1 consulta neste dia.' : `${consultas.length} consultas neste dia.`;
}

function criarCelula(conteudo) {
  const celula = document.createElement('td');
  celula.append(conteudo);

  return celula;
}

/**
 * Uma linha de consulta (hora, paciente, médico, situação e botões). `acoes` são
 * os status de destino já decididos por quem chama: a agenda passa
 * acoesPermitidas, o painel passa acoesRapidas.
 */
export function criarLinhaConsulta(consulta, acoes, aoMudarStatus) {
  const linha = document.createElement('tr');
  const medico = document.createElement('span');
  medico.textContent = consulta.medico.nome;
  const especialidade = document.createElement('small');
  especialidade.className = 'texto-suave';
  especialidade.textContent = consulta.medico.especialidade;
  const celulaMedico = document.createElement('div');
  celulaMedico.className = 'pilha';
  celulaMedico.append(medico, especialidade);

  linha.append(
    criarCelula(formatarHora(consulta.data_hora)),
    criarCelula(consulta.paciente.nome),
    criarCelula(celulaMedico),
    criarCelula(criarEtiquetaStatus(consulta.status)),
    criarCelulaAcoes(consulta, acoes, aoMudarStatus),
  );

  return linha;
}

function criarCelulaAcoes(consulta, acoes, aoMudarStatus) {
  const grupo = document.createElement('div');
  grupo.className = 'grupo-acoes';

  acoes.forEach((destino) => {
    const botao = document.createElement('button');
    botao.type = 'button';
    botao.className = destino === 'cancelada' ? 'botao-acao botao-acao--perigo' : 'botao-acao';
    botao.textContent = ROTULOS_DE_ACAO[destino];
    botao.setAttribute('aria-label', `${ROTULOS_DE_ACAO[destino]}: ${consulta.paciente.nome} às ${formatarHora(consulta.data_hora)}`);
    botao.addEventListener('click', () => aoMudarStatus(consulta, destino));
    grupo.append(botao);
  });

  return criarCelula(grupo);
}
