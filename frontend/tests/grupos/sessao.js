import { criarSessao } from '../../public/js/sessao.js';
import { afirmarIgual } from '../assertivas.js';

/** Armazenamento no formato do sessionStorage, em memória. */
function armazenamentoFalso(inicial = {}) {
  const dados = { ...inicial };

  return {
    dados,
    getItem: (chave) => (chave in dados ? dados[chave] : null),
    setItem: (chave, valor) => {
      dados[chave] = String(valor);
    },
    removeItem: (chave) => {
      delete dados[chave];
    },
  };
}

/** A sessão do navegador (Etapa 6): token e usuário guardados, lidos e apagados. */
export function testeSessao() {
  let casos = 0;
  const armazenamento = armazenamentoFalso();
  const sessao = criarSessao(armazenamento);

  afirmarIgual([null, null], [sessao.token(), sessao.usuario()], 'sem login: sem token e sem usuário');
  casos++;

  sessao.guardar({ token: 't1', usuario: { id: 1, nome: 'Recepção', email: 'r@c.l' } });
  afirmarIgual(['t1', 'Recepção'], [sessao.token(), sessao.usuario()?.nome], 'guarda o token e o usuário');
  afirmarIgual('t1', criarSessao(armazenamento).token(), 'outra instância sobre o mesmo armazenamento lê o mesmo token');
  casos += 2;

  sessao.apagar();
  afirmarIgual([null, null, 0], [sessao.token(), sessao.usuario(), Object.keys(armazenamento.dados).length], 'apagar limpa tudo');
  casos++;

  const quebrada = criarSessao(armazenamentoFalso({ 'clinica.usuario': '{quebrado', 'clinica.token': 't2' }));
  afirmarIgual(['t2', null], [quebrada.token(), quebrada.usuario()], 'JSON quebrado no armazenamento vira usuário null');
  casos++;

  return casos;
}
