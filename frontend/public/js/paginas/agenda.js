import { ApiError, consultasApi, medicosApi, mensagemDoCampo, pacientesApi } from '../api.js';
import { formatarHora } from '../formatos.js';
import { dataLocalISO, horariosDoDia } from '../horarios.js';
import * as ui from '../ui/agenda.js';
import { exibirMensagem } from '../ui/mensagens.js';
import { OBSOLETA, apenasAUltima } from '../ultimaResposta.js';
import { validarConsulta } from '../validadorConsulta.js';
import { iniciarPagina } from './comum.js';

/** Mesma trava de envio das outras telas: dois cliques não marcam duas consultas. */
let enviando = false;

/** Trocar de dia ou de médico depressa: só a resposta do último pedido desenha a lista. */
const listarConsultas = apenasAUltima((filtros) => consultasApi.listar(filtros));

function campo(seletor) {
  return document.querySelector(seletor);
}

function tratarErro(erro, mensagemPadrao) {
  if (erro instanceof ApiError) {
    ui.mostrarErros(erro.fields);
    exibirMensagem(erro.message, 'erro');
    return;
  }

  console.error(erro);
  exibirMensagem(mensagemPadrao, 'erro');
}

async function carregarAgenda() {
  ui.exibirCarregando();

  try {
    const consultas = await listarConsultas({ data: campo('#filtro-dia').value, medico_id: campo('#filtro-medico').value });

    if (consultas !== OBSOLETA) {
      ui.renderizarLista(consultas, mudarStatus, new Date());
    }
  } catch (erro) {
    ui.renderizarLista([], mudarStatus, new Date());
    exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível carregar a agenda.', 'erro');
  }
}

async function mudarStatus(consulta, novoStatus) {
  const hora = formatarHora(consulta.data_hora);

  if (novoStatus === 'cancelada' && !window.confirm(`Cancelar a consulta de ${consulta.paciente.nome} às ${hora}?`)) {
    return;
  }

  try {
    await consultasApi.mudarStatus(consulta.id, novoStatus);
    exibirMensagem(`Consulta de ${consulta.paciente.nome} às ${hora} atualizada.`, 'sucesso');
  } catch (erro) {
    // 422 traz o motivo em fields.status (tela desatualizada, relógio); 409 status_alterado vem na message.
    exibirMensagem(erro instanceof ApiError ? mensagemDoCampo(erro, 'status') : 'Não foi possível mudar o status.', 'erro');
  }

  await carregarAgenda();
}

function atualizarHorarios() {
  ui.preencherHorarios(horariosDoDia(campo('#data').value, new Date()));
}

async function salvar(evento) {
  evento.preventDefault();

  if (enviando) {
    return;
  }

  const dados = ui.obterDadosFormulario();
  const erros = validarConsulta(dados);

  if (Object.keys(erros).length > 0) {
    ui.mostrarErros(erros);
    exibirMensagem('Revise os campos destacados antes de enviar.', 'erro');
    return;
  }

  ui.limparErros();
  enviando = true;
  ui.definirEnvioEmAndamento(true);

  try {
    await consultasApi.criar(ui.paraApi(dados));
    exibirMensagem('Consulta marcada.', 'sucesso');
    ui.limparFormulario();
    // A lista passa a mostrar o dia da consulta marcada.
    campo('#filtro-dia').value = campo('#data').value;
    atualizarHorarios();
    await carregarAgenda();
  } catch (erro) {
    // Conflito (422 ou 409 horario_conflito) aparece embaixo do Horário.
    tratarErro(erro, 'Não foi possível marcar a consulta.');
  } finally {
    enviando = false;
    ui.definirEnvioEmAndamento(false);
  }
}

async function carregarSelects() {
  try {
    const [pacientes, medicos] = await Promise.all([pacientesApi.listar(), medicosApi.listar(true)]);
    const opcoesDeMedico = medicos.map((m) => ({ valor: String(m.id), texto: `${m.nome} — ${m.especialidade}` }));

    ui.preencherSelect('#paciente_id', pacientes.map((p) => ({ valor: String(p.id), texto: p.nome })));
    ui.preencherSelect('#medico_id', opcoesDeMedico);
    ui.preencherSelect('#filtro-medico', opcoesDeMedico);
  } catch (erro) {
    exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível carregar pacientes e médicos.', 'erro');
  }
}

function iniciar() {
  if (!iniciarPagina()) {
    return;
  }

  const hoje = dataLocalISO(new Date());
  campo('#filtro-dia').value = hoje;
  campo('#data').value = hoje;
  campo('#data').min = hoje;
  atualizarHorarios();

  campo('#filtro-dia').addEventListener('change', carregarAgenda);
  campo('#filtro-medico').addEventListener('change', carregarAgenda);
  campo('#data').addEventListener('change', atualizarHorarios);
  campo('#form-consulta').addEventListener('submit', salvar);

  carregarSelects();
  carregarAgenda();
}

iniciar();
