import { ApiError, pacientesApi } from '../api.js';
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

    ui.renderizarTabela(pacientes, { aoEditar: iniciarEdicao, aoRemover: excluirPaciente }, busca);
  } catch (erro) {
    ui.renderizarTabela([], { aoEditar: iniciarEdicao, aoRemover: excluirPaciente }, buscaAtual);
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
  iniciarPagina();
  ui.aoSubmeter(salvar);
  ui.aoCancelarEdicao(() => {
    ui.limparFormulario();
    ui.exibirMensagem('Edição cancelada.', 'info');
  });
  ui.configurarEventosDeFormulario();
  configurarBusca();
  carregarPacientes();
}

iniciar();
