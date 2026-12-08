/**
 * Números do painel calculados a partir da lista de pacientes.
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
 * @param {Array<{id:number, nome:string, criado_em?:string|null}>} pacientes
 * @param {Date} agora
 * @returns {{ total:number, hoje:number, ultimo:{ nome:string, criadoEm:Date|null }|null }}
 */
export function calcularResumo(pacientes, agora = new Date()) {
  const lista = Array.isArray(pacientes) ? pacientes : [];

  const hoje = lista.filter((paciente) => {
    const data = lerData(paciente.criado_em);

    return data !== null && mesmoDia(data, agora);
  }).length;

  // O id cresce a cada cadastro: o maior id é o cadastro mais recente.
  const ultima = lista.reduce(
    (maior, paciente) => (maior === null || paciente.id > maior.id ? paciente : maior),
    null,
  );

  return {
    total: lista.length,
    hoje,
    ultimo: ultima === null ? null : { nome: ultima.nome, criadoEm: lerData(ultima.criado_em) },
  };
}
