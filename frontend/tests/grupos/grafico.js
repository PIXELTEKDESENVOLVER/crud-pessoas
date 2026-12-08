import { barrasPorEspecialidade } from '../../public/js/grafico.js';
import { afirmarIgual } from '../assertivas.js';

/** Gráfico do painel: largura de cada barra em % da maior, na ordem que a API mandou. */
export function testeGrafico() {
  const casos = [
    [
      barrasPorEspecialidade([
        { especialidade: 'Pediatria', total: 4 },
        { especialidade: 'Cardiologia', total: 2 },
        { especialidade: 'Dermatologia', total: 1 },
      ]),
      [
        { especialidade: 'Pediatria', total: 4, largura: 100 },
        { especialidade: 'Cardiologia', total: 2, largura: 50 },
        { especialidade: 'Dermatologia', total: 1, largura: 25 },
      ],
      'a maior barra tem 100% e as outras são proporcionais',
    ],
    [barrasPorEspecialidade([{ especialidade: 'Ortopedia', total: 3 }]), [{ especialidade: 'Ortopedia', total: 3, largura: 100 }], 'uma só: 100%'],
    [barrasPorEspecialidade([{ especialidade: 'A', total: 3 }, { especialidade: 'B', total: 1 }]).map((b) => b.largura), [100, 33], 'largura inteira (arredondada)'],
    [barrasPorEspecialidade([]), [], 'lista vazia: nenhuma barra'],
    [barrasPorEspecialidade(null), [], 'valor que não é lista: nenhuma barra'],
  ];

  for (const [recebido, esperado, descricao] of casos) {
    afirmarIgual(esperado, recebido, descricao);
  }

  return casos.length;
}
