import { calcularResumo, formatarDataHora } from '../../public/js/resumo.js';
import { afirmarIgual } from '../assertivas.js';

/**
 * Números do painel: total, cadastros de hoje e último cadastro.
 * "Hoje" é o dia do navegador; por isso as datas do teste são locais.
 */
export function testeResumo() {
  let casos = 0;
  const agora = new Date(2026, 11, 6, 15, 0, 0);
  const hojeCedo = new Date(2026, 11, 6, 8, 30, 0).toISOString();
  const ontem = new Date(2026, 11, 5, 23, 59, 0).toISOString();

  const vazio = calcularResumo([], agora);
  afirmarIgual({ total: 0, hoje: 0, ultimo: null }, vazio, 'lista vazia zera o painel');
  casos += 1;

  afirmarIgual({ total: 0, hoje: 0, ultimo: null }, calcularResumo(null, agora), 'valor que não é lista vira vazio');
  casos += 1;

  const pacientes = [
    { id: 2, nome: 'Bruno', criado_em: hojeCedo },
    { id: 7, nome: 'Carla', criado_em: hojeCedo },
    { id: 1, nome: 'Ana', criado_em: ontem },
    { id: 3, nome: 'Davi', criado_em: null },
  ];
  const resumo = calcularResumo(pacientes, agora);

  afirmarIgual(4, resumo.total, 'total conta todos os pacientes');
  casos += 1;
  afirmarIgual(2, resumo.hoje, 'hoje conta só as do dia, ignorando ontem e data nula');
  casos += 1;
  afirmarIgual('Carla', resumo.ultimo.nome, 'último cadastro é o de maior id, não o último da lista');
  casos += 1;

  afirmarIgual('—', formatarDataHora(null), 'sem data mostra traço');
  casos += 1;
  afirmarIgual('—', formatarDataHora('não é data'), 'data inválida mostra traço');
  casos += 1;
  afirmarIgual('06/12/2026 às 08:30', formatarDataHora(hojeCedo), 'formata dia e hora em pt-BR');
  casos += 1;

  return casos;
}
