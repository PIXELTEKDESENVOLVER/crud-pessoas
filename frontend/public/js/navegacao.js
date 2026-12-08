/**
 * Páginas do sistema, na ordem do menu. Lista pura: o DOM fica em ui/menu.js.
 */
export const PAGINAS = Object.freeze([
  Object.freeze({ id: 'painel', rotulo: 'Painel', href: 'index.html' }),
  Object.freeze({ id: 'agenda', rotulo: 'Agenda', href: 'agenda.html' }),
  Object.freeze({ id: 'pacientes', rotulo: 'Pacientes', href: 'pacientes.html' }),
  Object.freeze({ id: 'medicos', rotulo: 'Médicos', href: 'medicos.html' }),
]);

/**
 * Id da página aberta, pelo nome do arquivo no caminho (pasta, consulta,
 * âncora e maiúsculas não importam). Raiz ou pasta = index.html. Desconhecida = null.
 */
export function paginaAtual(caminho) {
  const semSufixo = String(caminho).split(/[?#]/)[0];
  const arquivo = semSufixo.slice(semSufixo.lastIndexOf('/') + 1).toLowerCase() || 'index.html';

  return PAGINAS.find((pagina) => pagina.href === arquivo)?.id ?? null;
}

/** Itens do menu com a página atual marcada. */
export function itensDoMenu(caminho) {
  const atual = paginaAtual(caminho);

  return PAGINAS.map((pagina) => ({ ...pagina, atual: pagina.id === atual }));
}
