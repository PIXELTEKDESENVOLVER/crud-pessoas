/**
 * Gráfico de barras do painel feito com div e CSS: cada barra recebe a largura
 * em % da maior. Módulo puro (sem DOM), testável no Node.
 */

/**
 * @param {Array<{especialidade:string, total:number}>} lista na ordem da API (maior primeiro)
 * @returns {Array<{especialidade:string, total:number, largura:number}>}
 */
export function barrasPorEspecialidade(lista) {
  if (!Array.isArray(lista) || lista.length === 0) {
    return [];
  }

  const maior = Math.max(...lista.map((item) => item.total));

  return lista.map(({ especialidade, total }) => ({
    especialidade,
    total,
    largura: maior > 0 ? Math.round((total / maior) * 100) : 0,
  }));
}
