import { pessoasApi } from '../api.js';
import * as ui from '../ui.js';
import { iniciarPagina } from './comum.js';

/** Painel: os cards de resumo a partir da lista de pacientes. */
async function carregarResumo() {
  ui.exibirPainelCarregando();

  try {
    ui.renderizarPainel(await pessoasApi.listar());
  } catch (erro) {
    console.error(erro);
    ui.renderizarPainel([]);
    ui.exibirMensagem('Não foi possível carregar o resumo.', 'erro');
  }
}

iniciarPagina();
carregarResumo();
