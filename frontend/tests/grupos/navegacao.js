import { PAGINAS, itensDoMenu, paginaAtual } from '../../public/js/navegacao.js';
import { afirmar, afirmarIgual } from '../assertivas.js';

/**
 * Qual página do menu está aberta, a partir do caminho da URL.
 * A marcação usa só o nome do arquivo: pasta, raiz, consulta e âncora não importam.
 */
export function testeNavegacao() {
  const casos = [
    ['/', 'painel', 'raiz é o Painel'],
    ['/index.html', 'painel', 'index.html é o Painel'],
    ['/pasta/', 'painel', 'pasta com barra final é o Painel'],
    ['/agenda.html', 'agenda', 'agenda.html é a Agenda'],
    ['/pasta/medicos.html', 'medicos', 'página dentro de pasta'],
    ['/qualquer.html', null, 'caminho desconhecido não marca nada'],
    ['/pacientes.html?x=1#topo', 'pacientes', 'consulta e âncora são ignoradas'],
    ['/PACIENTES.HTML', 'pacientes', 'maiúsculas não importam'],
  ];

  for (const [caminho, esperado, descricao] of casos) {
    afirmarIgual(esperado, paginaAtual(caminho), descricao);
  }

  afirmarIgual(
    [false, true, false, false],
    itensDoMenu('/agenda.html').map((item) => item.atual),
    'só a Agenda fica marcada',
  );
  afirmar('desconhecido: nenhum item marcado', itensDoMenu('/qualquer.html').every((item) => !item.atual));
  afirmarIgual(
    ['Painel', 'Agenda', 'Pacientes', 'Médicos'],
    itensDoMenu('/').map((item) => item.rotulo),
    'rótulos na ordem do menu',
  );
  afirmar('PAGINAS é congelada', Object.isFrozen(PAGINAS));

  return casos.length + 4;
}
