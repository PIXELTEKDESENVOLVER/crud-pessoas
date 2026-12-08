import { ApiError, especialidadesApi, medicosApi } from '../api.js';
import { exibirMensagem } from '../ui/mensagens.js';
import * as ui from '../ui/medicos.js';
import { OBSOLETA, apenasAUltima } from '../ultimaResposta.js';
import { UFS, validarMedico } from '../validadorMedico.js';
import { iniciarPagina } from './comum.js';

/** Mesma trava de envio da tela de pacientes: dois cliques não geram dois POSTs. */
let enviando = false;

/** Só a resposta do último pedido desenha a tabela. */
const listarMedicos = apenasAUltima(() => medicosApi.listar());

const acoes = { aoEditar: iniciarEdicao, aoAlternarAtivo: alternarAtivo, aoRemover: excluirMedico };

function tratarErro(erro, mensagemPadrao) {
  if (erro instanceof ApiError) {
    ui.mostrarErros(erro.fields);
    exibirMensagem(erro.message, 'erro');
    return;
  }

  console.error(erro);
  exibirMensagem(mensagemPadrao, 'erro');
}

async function carregarMedicos() {
  ui.exibirCarregando();

  try {
    const medicos = await listarMedicos();

    if (medicos !== OBSOLETA) {
      ui.renderizarTabela(medicos, acoes);
    }
  } catch (erro) {
    ui.renderizarTabela([], acoes);
    tratarErro(erro, 'Não foi possível carregar os médicos.');
  }
}

function iniciarEdicao(medico) {
  ui.iniciarEdicao(medico);
  exibirMensagem(`Editando o cadastro de ${medico.nome}.`, 'info');
}

async function salvar(evento) {
  evento.preventDefault();

  if (enviando) {
    return;
  }

  const dados = ui.obterDadosFormulario();
  const erros = validarMedico(dados);

  if (Object.keys(erros).length > 0) {
    ui.mostrarErros(erros);
    exibirMensagem('Revise os campos destacados antes de enviar.', 'erro');
    return;
  }

  ui.limparErros();
  const id = ui.obterIdEmEdicao();
  enviando = true;
  ui.definirEnvioEmAndamento(true);

  try {
    if (id === null) {
      await medicosApi.criar(dados);
      exibirMensagem('Médico cadastrado com sucesso.', 'sucesso');
    } else {
      // Sem `ativo` no corpo: a edição não muda a situação do médico.
      await medicosApi.atualizar(id, dados);
      exibirMensagem('Cadastro atualizado com sucesso.', 'sucesso');
    }

    ui.limparFormulario();
    await carregarMedicos();
  } catch (erro) {
    tratarErro(erro, 'Não foi possível salvar o cadastro.');
  } finally {
    enviando = false;
    ui.definirEnvioEmAndamento(false);
  }
}

async function alternarAtivo(medico) {
  const { nome, crm_numero, crm_uf, especialidade } = medico;

  try {
    await medicosApi.atualizar(medico.id, { nome, crm_numero, crm_uf, especialidade, ativo: !medico.ativo });
    exibirMensagem(medico.ativo ? `${nome} foi desativado.` : `${nome} foi reativado.`, 'sucesso');
    await carregarMedicos();
  } catch (erro) {
    // 409 medico_com_consultas_pendentes chega aqui com a frase da API.
    exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível mudar a situação.', 'erro');
  }
}

async function excluirMedico(medico) {
  if (!window.confirm(`Excluir o cadastro de "${medico.nome}"?`)) {
    return;
  }

  try {
    await medicosApi.remover(medico.id);

    if (ui.obterIdEmEdicao() === medico.id) {
      ui.limparFormulario();
    }

    exibirMensagem('Cadastro excluído com sucesso.', 'sucesso');
    await carregarMedicos();
  } catch (erro) {
    // 409 medico_com_consultas: a API explica que o caminho é desativar.
    exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível excluir o cadastro.', 'erro');
  }
}

async function carregarEspecialidades() {
  try {
    ui.preencherOpcoes('#especialidade', await especialidadesApi.listar());
  } catch (erro) {
    tratarErro(erro, 'Não foi possível carregar as especialidades.');
  }
}

function iniciar() {
  if (!iniciarPagina()) {
    return;
  }

  ui.preencherOpcoes('#crm_uf', UFS);
  document.querySelector('#form-medico').addEventListener('submit', salvar);
  document.querySelector('#botao-cancelar').addEventListener('click', () => {
    ui.limparFormulario();
    exibirMensagem('Edição cancelada.', 'info');
  });
  carregarEspecialidades();
  carregarMedicos();
}

iniciar();
