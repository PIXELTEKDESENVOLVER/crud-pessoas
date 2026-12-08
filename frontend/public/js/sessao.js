/**
 * A sessão do navegador (Etapa 6): o token do login e quem entrou.
 * Fica no sessionStorage, que some ao fechar a aba: ninguém herda o login
 * de outra pessoa num computador da recepção.
 */
const CHAVE_TOKEN = 'clinica.token';
const CHAVE_USUARIO = 'clinica.usuario';

/** Memória simples para quando não há sessionStorage (Node, testes). */
function armazenamentoEmMemoria() {
  const dados = new Map();

  return {
    getItem: (chave) => (dados.has(chave) ? dados.get(chave) : null),
    setItem: (chave, valor) => dados.set(chave, String(valor)),
    removeItem: (chave) => dados.delete(chave),
  };
}

export function criarSessao(armazenamento = globalThis.sessionStorage ?? armazenamentoEmMemoria()) {
  return {
    guardar({ token, usuario }) {
      armazenamento.setItem(CHAVE_TOKEN, token);
      armazenamento.setItem(CHAVE_USUARIO, JSON.stringify(usuario));
    },

    token: () => armazenamento.getItem(CHAVE_TOKEN),

    usuario() {
      try {
        return JSON.parse(armazenamento.getItem(CHAVE_USUARIO) ?? 'null');
      } catch {
        return null;
      }
    },

    apagar() {
      armazenamento.removeItem(CHAVE_TOKEN);
      armazenamento.removeItem(CHAVE_USUARIO);
    },
  };
}

/** A sessão usada pela aplicação. */
export const sessao = criarSessao();
