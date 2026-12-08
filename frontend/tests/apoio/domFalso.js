/**
 * Documento falso mínimo para testar código de DOM no Node (sem navegador).
 * Só o que ui/menu.js usa (inclusive o clique do botão Sair). O setter de innerHTML lança erro: prova que o
 * código monta os elementos um a um, sem interpretar texto como HTML.
 */
function criarElemento(tag) {
  return {
    tagName: tag.toUpperCase(),
    children: [],
    textContent: '',
    className: '',
    attributes: {},
    setAttribute(nome, valor) {
      this.attributes[nome] = String(valor);
    },
    getAttribute(nome) {
      return this.attributes[nome] ?? null;
    },
    appendChild(filho) {
      this.children.push(filho);
      return filho;
    },
    replaceChildren(...filhos) {
      this.children = [...filhos];
    },
    ouvintes: {},
    addEventListener(evento, funcao) {
      (this.ouvintes[evento] ??= []).push(funcao);
    },
    /** Só nos testes: dispara os ouvintes de `evento`. */
    disparar(evento) {
      for (const funcao of this.ouvintes[evento] ?? []) funcao({ preventDefault() {} });
    },
    set innerHTML(_valor) {
      throw new Error('innerHTML não deve ser usado');
    },
  };
}

export function criarDocumentoFalso() {
  return { createElement: criarElemento };
}
