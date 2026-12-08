import { OBSOLETA, apenasAUltima } from '../../public/js/ultimaResposta.js';
import { afirmarIgual } from '../assertivas.js';

/** Promessa que o teste resolve ou rejeita quando quiser: simula a rede fora de ordem. */
function adiada() {
  let resolver;
  let rejeitar;
  const promessa = new Promise((sim, nao) => {
    resolver = sim;
    rejeitar = nao;
  });

  return { promessa, resolver, rejeitar };
}

/** Só a resposta do último pedido vale; a de um pedido anterior que chega depois é descartada. */
export async function testeUltimaResposta() {
  let casos = 0;

  // "ma" sai primeiro, "mar" depois; a resposta de "mar" chega antes.
  const pedidos = { ma: adiada(), mar: adiada() };
  const buscar = apenasAUltima((termo) => pedidos[termo].promessa);
  const primeira = buscar('ma');
  const segunda = buscar('mar');

  pedidos.mar.resolver(['Mariana']);
  afirmarIgual(['Mariana'], await segunda, 'a resposta do último pedido passa');
  casos++;

  pedidos.ma.resolver(['Maria', 'Mariana', 'Marcos']);
  afirmarIgual(OBSOLETA, await primeira, 'a resposta atrasada de um pedido antigo é descartada');
  casos++;

  // Erro de um pedido antigo também não aparece na tela.
  const erros = { a: adiada(), b: adiada() };
  const carregar = apenasAUltima((chave) => erros[chave].promessa);
  const antiga = carregar('a');
  const nova = carregar('b');
  erros.a.rejeitar(new Error('rede caiu'));
  afirmarIgual(OBSOLETA, await antiga, 'erro de um pedido antigo é descartado');
  casos++;

  erros.b.rejeitar(new Error('rede caiu de novo'));
  let mensagem = '';
  try {
    await nova;
  } catch (erro) {
    mensagem = erro.message;
  }
  afirmarIgual('rede caiu de novo', mensagem, 'erro do último pedido chega a quem chamou');
  casos++;

  // Pedido único, sem concorrência: passa direto.
  const sozinho = apenasAUltima(async (x) => x * 2);
  afirmarIgual(42, await sozinho(21), 'pedido único passa');
  casos++;

  return casos;
}
