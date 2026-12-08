import { ApiError, consultasApi, pacientesApi } from '../api.js';
import { fecharHistorico, renderizarHistorico } from '../ui/historico.js';
import { validarPaciente } from '../validador.js';
import * as ui from '../ui.js';
import { OBSOLETA, apenasAUltima } from '../ultimaResposta.js';
import { iniciarPagina } from './comum.js';

/**
 * Trava de envio: a validação roda no cliente, mas o envio é assíncrono,
 * e dois toques no botão (ou Enter repetido) disparariam dois POSTs.
 * Enquanto um envio está em curso, os seguintes são ignorados — não
 * enfileirados — e o botão fica desabilitado para o usuário ver o estado.
 */
let enviando = false;

/** Termo da busca em vigor: recarregar depois de salvar ou excluir mantém o filtro. */
let buscaAtual = '';
let temporizadorDaBusca = null;
const ESPERA_DA_BUSCA_MS = 300;

/** Busca, salvar e excluir recarregam a lista; só a resposta do último pedido desenha a tabela. */
const listarPacientes = apenasAUltima((busca) => pacientesApi.listar(busca));

/** Abrir o histórico de outro paciente antes do primeiro chegar: vale o último. */
const listarHistorico = apenasAUltima((pacienteId) => consultasApi.listar({ paciente_id: pacienteId }));

const acoesDaTabela = { aoEditar: iniciarEdicao, aoRemover: excluirPaciente, aoHistorico: abrirHistorico };

function tratarErro(erro, mensagemPadrao) {
  if (erro instanceof ApiError) {
    ui.mostrarErros(erro.fields);
    ui.exibirMensagem(erro.message, 'erro');
    return;
  }

  console.error(erro);
  ui.exibirMensagem(mensagemPadrao, 'erro');
}

async function carregarPacientes() {
  ui.exibirCarregando();

  try {
    const busca = buscaAtual;
    const pacientes = await listarPacientes(busca);

    if (pacientes === OBSOLETA) {
      return;
    }

    ui.renderizarTabela(pacientes, acoesDaTabela, busca);
  } catch (erro) {
    ui.renderizarTabela([], acoesDaTabela, buscaAtual);
    tratarErro(erro, 'Não foi possível carregar os cadastros.');
  }
}

async function iniciarEdicao(id) {
  try {
    const paciente = await pacientesApi.buscar(id);
    ui.iniciarEdicao(paciente);
    ui.exibirMensagem(`Editando o cadastro de ${paciente.nome}.`, 'info');
  } catch (erro) {
    tratarErro(erro, 'Não foi possível carregar o cadastro.');
  }
}

async function salvar(evento) {
  evento.preventDefault();

  if (enviando) {
    return;
  }

  const dados = ui.obterDadosFormulario();
  const erros = validarPaciente(dados);

  if (Object.keys(erros).length > 0) {
    ui.mostrarErros(erros);
    ui.exibirMensagem('Revise os campos destacados antes de enviar.', 'erro');
    return;
  }

  ui.limparErros();
  const id = ui.obterIdEmEdicao();

  enviando = true;
  ui.definirEnvioEmAndamento(true);

  try {
    if (id === null) {
      await pacientesApi.criar(dados);
      ui.exibirMensagem('Paciente cadastrado com sucesso.', 'sucesso');
    } else {
      await pacientesApi.atualizar(id, dados);
      ui.exibirMensagem('Cadastro atualizado com sucesso.', 'sucesso');
    }

    ui.limparFormulario();
    await carregarPacientes();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o cadastro.');
  } finally {
    enviando = false;
    ui.definirEnvioEmAndamento(false);
  }
}

async function excluirPaciente(paciente) {
  const confirmado = window.confirm(`Excluir o cadastro de "${paciente.nome}"?`);

  if (!confirmado) {
    return;
  }

  try {
    await pacientesApi.remover(paciente.id);

    if (ui.obterIdEmEdicao() === paciente.id) {
      ui.limparFormulario();
    }

    ui.exibirMensagem('Cadastro excluído com sucesso.', 'sucesso');
    await carregarPacientes();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível excluir o cadastro.');
  }
}

async function abrirHistorico(paciente) {
  try {
    const consultas = await listarHistorico(paciente.id);

    if (consultas !== OBSOLETA) {
      renderizarHistorico(paciente.nome, consultas);
    }
  } catch (erro) {
    ui.exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível carregar o histórico.', 'erro');
  }
}

/** Busca só 300 ms depois da última tecla, para não disparar uma requisição por letra. */
function configurarBusca() {
  const campo = document.querySelector('#busca');

  campo.addEventListener('input', () => {
    clearTimeout(temporizadorDaBusca);
    temporizadorDaBusca = setTimeout(() => {
      buscaAtual = campo.value.trim();
      carregarPacientes();
    }, ESPERA_DA_BUSCA_MS);
  });
}

function iniciar() {
  if (!iniciarPagina()) {
    return;
  }

  ui.aoSubmeter(salvar);
  ui.aoCancelarEdicao(() => {
    ui.limparFormulario();
    ui.exibirMensagem('Edição cancelada.', 'info');
  });
  ui.configurarEventosDeFormulario();
  configurarBusca();
  document.querySelector('#fechar-historico').addEventListener('click', fecharHistorico);
  carregarPacientes();
}

iniciar();
