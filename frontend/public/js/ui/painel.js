import { formatarTaxa } from '../formatos.js';
import { barrasPorEspecialidade } from '../grafico.js';
import { acoesRapidas } from '../horarios.js';
import { criarLinhaConsulta } from './agenda.js';

/**
 * DOM do painel: os quatro cards, a agenda de hoje com ações rápidas e o
 * gráfico por especialidade. Só escreve com createElement e textContent.
 */

const TOTAL_COLUNAS = 5;

function elemento(seletor) {
  return document.querySelector(seletor);
}

function texto(seletor, valor) {
  elemento(seletor).textContent = valor;
}

export function exibirCarregando() {
  ['#painel-consultas-hoje', '#painel-aguardando', '#painel-faltas', '#painel-pacientes'].forEach((seletor) => texto(seletor, '…'));
  texto('#painel-realizadas', '');

  const linha = document.createElement('tr');
  const celula = document.createElement('td');
  celula.colSpan = TOTAL_COLUNAS;
  celula.className = 'tabela-carregando';
  celula.textContent = 'Carregando consultas...';
  linha.append(celula);
  elemento('#corpo-agenda-hoje').replaceChildren(linha);
  elemento('#agenda-vazia').hidden = true;
}

/** Sem resposta da API: traço nos cards, tabela e gráfico vazios. */
export function exibirIndisponivel() {
  ['#painel-consultas-hoje', '#painel-aguardando', '#painel-faltas', '#painel-pacientes'].forEach((seletor) => texto(seletor, '—'));
  texto('#painel-realizadas', '');
  elemento('#corpo-agenda-hoje').replaceChildren();
  elemento('#agenda-vazia').hidden = true;
  elemento('#grafico').replaceChildren();
  elemento('#grafico-vazio').hidden = true;
}

/** `painel` é o "data" de GET /painel; `agora` decide quais ações rápidas aparecem. */
export function renderizarPainel(painel, aoMudarStatus, agora) {
  texto('#painel-consultas-hoje', String(painel.consultas_hoje));
  texto('#painel-realizadas', painel.realizadas_hoje === 1 ? '1 realizada' : `${painel.realizadas_hoje} realizadas`);
  texto('#painel-aguardando', String(painel.aguardando));
  texto('#painel-faltas', formatarTaxa(painel.taxa_faltas_mes));
  texto('#painel-pacientes', String(painel.total_pacientes));

  elemento('#corpo-agenda-hoje').replaceChildren(
    ...painel.agenda_hoje.map((consulta) => criarLinhaConsulta(consulta, acoesRapidas(consulta, agora), aoMudarStatus)),
  );
  elemento('#agenda-vazia').hidden = painel.agenda_hoje.length > 0;

  const barras = barrasPorEspecialidade(painel.por_especialidade);
  elemento('#grafico').replaceChildren(...barras.map(criarBarra));
  elemento('#grafico-vazio').hidden = barras.length > 0;
}

/** Rótulo, trilho com a barra (largura proporcional) e o número em texto: a cor nunca fala sozinha. */
function criarBarra({ especialidade, total, largura }) {
  const item = document.createElement('li');
  item.className = 'grafico-item';

  const rotulo = document.createElement('span');
  rotulo.className = 'grafico-rotulo';
  rotulo.textContent = especialidade;

  const trilho = document.createElement('span');
  trilho.className = 'grafico-trilho';
  trilho.setAttribute('aria-hidden', 'true');
  const barra = document.createElement('span');
  barra.className = 'grafico-barra';
  barra.style.width = `${largura}%`;
  trilho.append(barra);

  const numero = document.createElement('span');
  numero.className = 'grafico-numero';
  numero.textContent = total === 1 ? '1 consulta' : `${total} consultas`;

  item.append(rotulo, trilho, numero);

  return item;
}
