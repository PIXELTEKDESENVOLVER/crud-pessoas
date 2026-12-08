/**
 * Documento falso mínimo para testar código de DOM no Node (sem navegador).
 * Só o que ui/menu.js usa. O setter de innerHTML lança erro: prova que o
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
    set innerHTML(_valor) {
      throw new Error('innerHTML não deve ser usado');
    },
  };
}

export function criarDocumentoFalso() {
  return { createElement: criarElemento };
}
