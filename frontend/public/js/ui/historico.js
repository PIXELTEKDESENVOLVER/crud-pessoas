import { formatarDataHoraConsulta } from '../formatos.js';
import { criarEtiquetaStatus } from './agenda.js';

/**
 * O "Histórico" do paciente: as consultas dele, a mais recente em cima.
 * A API devolve em ordem de data; aqui a ordem é invertida.
 */

function elemento(seletor) {
  return document.querySelector(seletor);
}

function celula(conteudo) {
  const td = document.createElement('td');
  td.append(conteudo);

  return td;
}

export function renderizarHistorico(nome, consultas) {
  const linhas = [...consultas].reverse().map((consulta) => {
    const linha = document.createElement('tr');
    linha.append(
      celula(formatarDataHoraConsulta(consulta.data_hora)),
      celula(consulta.medico.nome),
      celula(consulta.medico.especialidade),
      celula(criarEtiquetaStatus(consulta.status)),
    );

    return linha;
  });

  elemento('#titulo-historico').textContent = `Histórico de ${nome}`;
  elemento('#corpo-historico').replaceChildren(...linhas);
  elemento('#historico-vazio').hidden = consultas.length > 0;

  const secao = elemento('#historico');
  secao.hidden = false;
  secao.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

export function fecharHistorico() {
  elemento('#historico').hidden = true;
}
