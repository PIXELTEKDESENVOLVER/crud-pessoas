import { formatarDataHora } from '../formatos.js';
import { calcularResumo } from '../resumo.js';

/**
 * Cards do painel: total, cadastros de hoje e último cadastro.
 * Só escreve com textContent (sem innerHTML), como a tabela.
 */

function texto(seletor, valor) {
  document.querySelector(seletor).textContent = valor;
}

export function exibirPainelCarregando() {
  texto('#painel-total', '…');
  texto('#painel-hoje', '…');
  texto('#painel-ultimo', '…');
  texto('#painel-ultimo-data', '');
}

export function renderizarPainel(pacientes) {
  const resumo = calcularResumo(pacientes);

  texto('#painel-total', String(resumo.total));
  texto('#painel-hoje', String(resumo.hoje));

  if (resumo.ultimo === null) {
    texto('#painel-ultimo', 'Nenhum ainda');
    texto('#painel-ultimo-data', '');
    return;
  }

  texto('#painel-ultimo', resumo.ultimo.nome);
  texto('#painel-ultimo-data', formatarDataHora(resumo.ultimo.criadoEm));
}
