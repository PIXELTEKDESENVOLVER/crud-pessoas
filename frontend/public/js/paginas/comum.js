import { autenticacaoApi } from '../api.js';
import { sessao } from '../sessao.js';
import { montarMenu } from '../ui/menu.js';

/** Sai no servidor (o token deixa de valer) e, dê certo ou não, esquece a sessão aqui. */
async function sair() {
  try {
    await autenticacaoApi.sair();
  } catch (erro) {
    console.error(erro);
  } finally {
    sessao.apagar();
    location.assign('login.html');
  }
}

/**
 * O que toda página protegida faz primeiro (Etapa 6): sem login, vai para a
 * tela de login e devolve false, para a página não pedir nada à API.
 * Com login, monta o menu com ela marcada, o nome de quem entrou e "Sair".
 */
export function iniciarPagina() {
  if (!sessao.token()) {
    location.replace('login.html');

    return false;
  }

  montarMenu(document, document.getElementById('menu'), location.pathname, sessao.usuario() ?? { nome: '' }, sair);

  return true;
}
