import { itensDoMenu } from '../navegacao.js';

/**
 * Monta o menu lateral dentro de `container`, com a página de `caminho` marcada.
 * Usa só createElement e textContent (nunca innerHTML) e substitui o que já
 * houver no container, então chamar de novo não duplica.
 *
 * Etapa 6: com `usuario`, acrescenta um rodapé com o nome e o botão "Sair",
 * que chama `aoSair`.
 */
export function montarMenu(documento, container, caminho, usuario = null, aoSair = null) {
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

  if (!usuario) {
    container.replaceChildren(marca, nav);

    return;
  }

  const rodape = documento.createElement('div');
  rodape.className = 'menu-usuario';

  const nome = documento.createElement('span');
  nome.className = 'menu-usuario-nome';
  nome.textContent = usuario.nome;

  const sair = documento.createElement('button');
  sair.className = 'botao botao--secundario menu-sair';
  sair.setAttribute('type', 'button');
  sair.textContent = 'Sair';
  sair.addEventListener('click', () => aoSair?.());

  rodape.appendChild(nome);
  rodape.appendChild(sair);
  container.replaceChildren(marca, nav, rodape);
}
