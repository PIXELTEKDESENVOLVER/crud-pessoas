import { montarMenu } from '../../public/js/ui/menu.js';
import { criarDocumentoFalso } from '../apoio/domFalso.js';
import { afirmar, afirmarIgual } from '../assertivas.js';

/** Menu lateral montado com createElement, com a página atual marcada. */
export function testeMenu() {
  let casos = 0;
  const documento = criarDocumentoFalso();
  const container = documento.createElement('aside');

  montarMenu(documento, container, '/pacientes.html');

  afirmarIgual(2, container.children.length, 'container tem a marca e o nav');
  casos++;
  const [marca, nav] = container.children;
  afirmarIgual(['A', 'Clínica', 'index.html'], [marca.tagName, marca.textContent, marca.getAttribute('href')], 'marca leva ao Painel');
  casos++;
  afirmarIgual(['NAV', 'Menu principal'], [nav.tagName, nav.getAttribute('aria-label')], 'nav com rótulo acessível');
  casos++;

  const itens = nav.children[0].children;
  const links = itens.map((li) => li.children[0]);
  afirmarIgual(4, itens.length, 'quatro itens na lista');
  casos++;
  afirmarIgual(
    ['index.html', 'agenda.html', 'pacientes.html', 'medicos.html'],
    links.map((a) => a.getAttribute('href')),
    'links na ordem do menu',
  );
  casos++;
  afirmarIgual(
    [null, null, 'page', null],
    links.map((a) => a.getAttribute('aria-current')),
    'só Pacientes tem aria-current',
  );
  casos++;
  afirmar('Pacientes tem a classe de atual', links[2].className.includes('menu-link--atual'));
  casos++;
  afirmar('os outros não têm', links.filter((_, i) => i !== 2).every((a) => !a.className.includes('menu-link--atual')));
  casos++;
  afirmarIgual('Médicos', links[3].textContent, 'texto entra por textContent, intacto');
  casos++;

  montarMenu(documento, container, '/pacientes.html');
  afirmarIgual(2, container.children.length, 'montar de novo não duplica');
  casos++;

  // Etapa 6: com usuário, um rodapé com o nome e o botão Sair.
  let saidas = 0;
  montarMenu(documento, container, '/index.html', { nome: 'Recepção', email: 'r@c.l' }, () => { saidas++; });
  afirmarIgual(3, container.children.length, 'com usuário: marca, nav e rodapé');
  const rodape = container.children[2];
  const [nome, sair] = rodape.children;
  afirmarIgual(['Recepção', 'BUTTON', 'Sair', 'button'], [nome.textContent, sair.tagName, sair.textContent, sair.getAttribute('type')], 'rodapé com o nome e o botão Sair');
  sair.disparar('click');
  afirmarIgual(1, saidas, 'clicar em Sair chama aoSair');
  casos += 3;

  return casos;
}
