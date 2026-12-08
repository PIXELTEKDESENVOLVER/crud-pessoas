import { formatarCpf } from '../cpf.js';
import { calcularIdade, exibirConvenio, formatarTelefone } from '../formatos.js';
import { formatarDataHora } from '../resumo.js';

/**
 * Tabela de cadastros: estado de carregamento e renderização das linhas.
 * Consulta o DOM sob demanda (sem efeito colateral no import).
 */

const TOTAL_COLUNAS = 7;
const VAZIO_SEM_BUSCA = 'Nenhum paciente cadastrado ainda. Use o formulário acima para começar.';

function elemento(seletor) {
  return document.querySelector(seletor);
}

export function exibirCarregando() {
  const corpoTabela = elemento('#corpo-tabela');
  corpoTabela.replaceChildren();

  const linha = document.createElement('tr');
  const celula = document.createElement('td');
  celula.colSpan = TOTAL_COLUNAS;
  celula.className = 'tabela-carregando';
  celula.textContent = 'Carregando cadastros...';
  linha.append(celula);
  corpoTabela.append(linha);

  elemento('#estado-vazio').hidden = true;
  elemento('#contador').textContent = '';
}

/** `busca` é o termo usado (vazio = lista completa); muda só os textos de vazio e de contagem. */
export function renderizarTabela(pacientes, acoes, busca = '') {
  const corpoTabela = elemento('#corpo-tabela');
  corpoTabela.replaceChildren();

  pacientes.forEach((paciente) => {
    corpoTabela.append(criarLinha(paciente, acoes));
  });

  const vazio = elemento('#estado-vazio');
  vazio.hidden = pacientes.length > 0;
  vazio.textContent = busca === '' ? VAZIO_SEM_BUSCA : `Nenhum paciente encontrado para "${busca}".`;

  const verbo = busca === '' ? 'cadastrado' : 'encontrado';
  elemento('#contador').textContent = pacientes.length === 1
    ? `1 paciente ${verbo}.`
    : `${pacientes.length} pacientes ${verbo}s.`;
}

function criarLinha(paciente, acoes) {
  const linha = document.createElement('tr');
  linha.append(
    criarCelula(paciente.nome),
    criarCelula(formatarCpf(paciente.cpf)),
    criarCelula(textoDeIdade(calcularIdade(paciente.data_nascimento, new Date()))),
    criarCelula(formatarTelefone(paciente.telefone)),
    criarCelula(exibirConvenio(paciente.convenio)),
    criarCelula(formatarDataHora(paciente.criado_em)),
    criarCelulaAcoes(paciente, acoes),
  );

  return linha;
}

function textoDeIdade(anos) {
  return anos === 1 ? '1 ano' : `${anos} anos`;
}

function criarCelula(texto) {
  const celula = document.createElement('td');
  celula.textContent = texto;

  return celula;
}

function criarCelulaAcoes(paciente, { aoEditar, aoRemover, aoHistorico }) {
  const celula = document.createElement('td');
  const grupo = document.createElement('div');
  grupo.className = 'grupo-acoes';

  const botaoEditar = document.createElement('button');
  botaoEditar.type = 'button';
  botaoEditar.className = 'botao-acao';
  botaoEditar.textContent = 'Editar';
  botaoEditar.setAttribute('aria-label', `Editar ${paciente.nome}`);
  botaoEditar.addEventListener('click', () => aoEditar(paciente.id));

  const botaoRemover = document.createElement('button');
  botaoRemover.type = 'button';
  botaoRemover.className = 'botao-acao botao-acao--perigo';
  botaoRemover.textContent = 'Excluir';
  botaoRemover.setAttribute('aria-label', `Excluir ${paciente.nome}`);
  botaoRemover.addEventListener('click', () => aoRemover(paciente));

  const botaoHistorico = document.createElement('button');
  botaoHistorico.type = 'button';
  botaoHistorico.className = 'botao-acao';
  botaoHistorico.textContent = 'Histórico';
  botaoHistorico.setAttribute('aria-label', `Histórico de ${paciente.nome}`);
  botaoHistorico.addEventListener('click', () => aoHistorico(paciente));

  grupo.append(botaoEditar, botaoHistorico, botaoRemover);
  celula.append(grupo);

  return celula;
}
