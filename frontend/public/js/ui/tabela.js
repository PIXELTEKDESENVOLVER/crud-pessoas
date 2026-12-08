import { formatarCpf } from '../cpf.js';
import { formatarDataHora } from '../resumo.js';

/**
 * Tabela de cadastros: estado de carregamento e renderização das linhas.
 * Consulta o DOM sob demanda (sem efeito colateral no import).
 */

const TOTAL_COLUNAS = 6;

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

export function renderizarTabela(pacientes, acoes) {
  const corpoTabela = elemento('#corpo-tabela');
  corpoTabela.replaceChildren();

  pacientes.forEach((paciente) => {
    corpoTabela.append(criarLinha(paciente, acoes));
  });

  elemento('#estado-vazio').hidden = pacientes.length > 0;
  elemento('#contador').textContent = pacientes.length === 1
    ? '1 paciente cadastrado.'
    : `${pacientes.length} pacientes cadastrados.`;
}

function criarLinha(paciente, acoes) {
  const linha = document.createElement('tr');
  linha.append(
    criarCelula(paciente.nome),
    criarCelula(formatarCpf(paciente.cpf)),
    criarCelula(paciente.rg),
    criarCelula(paciente.nome_genitora),
    criarCelula(formatarDataHora(paciente.criado_em)),
    criarCelulaAcoes(paciente, acoes),
  );

  return linha;
}

function criarCelula(texto) {
  const celula = document.createElement('td');
  celula.textContent = texto;

  return celula;
}

function criarCelulaAcoes(paciente, { aoEditar, aoRemover }) {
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

  grupo.append(botaoEditar, botaoRemover);
  celula.append(grupo);

  return celula;
}
