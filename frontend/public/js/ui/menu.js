import { itensDoMenu } from '../navegacao.js';

/**
 * Monta o menu lateral dentro de `container`, com a página de `caminho` marcada.
 * Usa só createElement e textContent (nunca innerHTML) e substitui o que já
 * houver no container, então chamar de novo não duplica.
 */
export function montarMenu(documento, container, caminho) {
  const marca = documento.createElement('a');
  marca.className = 'menu-marca';
  marca.setAttribute('href', 'index.html');
  marca.textContent = 'Clínica';

  const nav = documento.createElement('nav');
  nav.setAttribute('aria-label', 'Menu principal');

  const lista = documento.createElement('ul');
  lista.className = 'menu-lista';

  for (const item of itensDoMenu(caminho)) {
    const link = documento.createElement('a');
    link.className = item.atual ? 'menu-link menu-link--atual' : 'menu-link';
    link.setAttribute('href', item.href);
    link.textContent = item.rotulo;

    if (item.atual) {
      link.setAttribute('aria-current', 'page');
    }

    const li = documento.createElement('li');
    li.appendChild(link);
    lista.appendChild(li);
  }

  nav.appendChild(lista);
  container.replaceChildren(marca, nav);
}
