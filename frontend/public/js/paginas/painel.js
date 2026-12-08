import { ApiError, consultasApi, mensagemDoCampo, painelApi } from '../api.js';
import { formatarHora } from '../formatos.js';
import * as ui from '../ui/painel.js';
import { exibirMensagem } from '../ui/mensagens.js';
import { OBSOLETA, apenasAUltima } from '../ultimaResposta.js';
import { iniciarPagina } from './comum.js';

/** Recarregar depois de uma ação rápida: só a resposta do último pedido desenha o painel. */
const buscarPainel = apenasAUltima(() => painelApi.buscar());

async function carregarPainel() {
  try {
    const painel = await buscarPainel();

    if (painel !== OBSOLETA) {
      ui.renderizarPainel(painel, mudarStatus, new Date());
    }
  } catch (erro) {
    ui.exibirIndisponivel();
    exibirMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível carregar o painel.', 'erro');
  }
}

/** Ação rápida (confirmar chegada ou concluir); a API decide, e o painel recarrega com os números novos. */
async function mudarStatus(consulta, novoStatus) {
  const hora = formatarHora(consulta.data_hora);

  try {
    await consultasApi.mudarStatus(consulta.id, novoStatus);
    exibirMensagem(`Consulta de ${consulta.paciente.nome} às ${hora} atualizada.`, 'sucesso');
  } catch (erro) {
    exibirMensagem(erro instanceof ApiError ? mensagemDoCampo(erro, 'status') : 'Não foi possível mudar o status.', 'erro');
  }

  await carregarPainel();
}

if (iniciarPagina()) {
  ui.exibirCarregando();
  carregarPainel();
}
