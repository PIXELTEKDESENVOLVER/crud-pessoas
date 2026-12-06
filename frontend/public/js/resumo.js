/**
 * Números do painel calculados a partir da lista de pessoas.
 * Módulo puro: sem DOM e sem rede, por isso testável no Node.
 */

/** Mesmo dia no fuso do navegador (a API grava criado_em em UTC). */
function mesmoDia(a, b) {
  return a.getFullYear() === b.getFullYear()
    && a.getMonth() === b.getMonth()
    && a.getDate() === b.getDate();
}

function lerData(valor) {
  if (typeof valor !== 'string' || valor === '') {
    return null;
  }

  const data = new Date(valor);

  return Number.isNaN(data.getTime()) ? null : data;
}

/**
 * @param {Array<{id:number, nome:string, criado_em?:string|null}>} pessoas
 * @param {Date} agora
 * @returns {{ total:number, hoje:number, ultimo:{ nome:string, criadoEm:Date|null }|null }}
 */
export function calcularResumo(pessoas, agora = new Date()) {
  const lista = Array.isArray(pessoas) ? pessoas : [];

  const hoje = lista.filter((pessoa) => {
    const data = lerData(pessoa.criado_em);

    return data !== null && mesmoDia(data, agora);
  }).length;

  // O id cresce a cada cadastro: o maior id é o cadastro mais recente.
  const ultima = lista.reduce(
    (maior, pessoa) => (maior === null || pessoa.id > maior.id ? pessoa : maior),
    null,
  );

  return {
    total: lista.length,
    hoje,
    ultimo: ultima === null ? null : { nome: ultima.nome, criadoEm: lerData(ultima.criado_em) },
  };
}

/** "06/12/2026 às 20:56" no fuso do navegador; traço quando não há data. */
export function formatarDataHora(valor) {
  const data = valor instanceof Date ? valor : lerData(valor);

  if (data === null) {
    return '—';
  }

  const dia = data.toLocaleDateString('pt-BR');
  const hora = data.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

  return `${dia} às ${hora}`;
}
