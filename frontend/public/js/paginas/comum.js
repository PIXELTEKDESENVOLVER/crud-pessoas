import { montarMenu } from '../ui/menu.js';

/** O que toda página faz primeiro: montar o menu com ela marcada. */
export function iniciarPagina() {
  montarMenu(document, document.getElementById('menu'), location.pathname);
}
