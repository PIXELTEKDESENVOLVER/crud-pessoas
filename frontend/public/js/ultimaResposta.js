/**
 * Marca de "resposta que chegou tarde demais". Quem chama compara com ela e
 * não desenha nada: a tela já pertence a um pedido mais novo.
 */
export const OBSOLETA = Symbol('resposta obsoleta');

/**
 * Embrulha uma função assíncrona para que só valha o resultado do pedido mais
 * recente. A rede não garante ordem: a busca por "ma" pode responder depois da
 * busca por "mar", e sem isto a tabela mostraria "ma" com o campo dizendo "mar".
 * Resultado ou erro de um pedido antigo vira OBSOLETA.
 */
export function apenasAUltima(funcao) {
  let ultimo = 0;

  return async (...argumentos) => {
    const meu = ++ultimo;

    try {
      const valor = await funcao(...argumentos);

      return meu === ultimo ? valor : OBSOLETA;
    } catch (erro) {
      if (meu !== ultimo) {
        return OBSOLETA;
      }

      throw erro;
    }
  };
}
