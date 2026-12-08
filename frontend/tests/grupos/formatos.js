import {
  calcularIdade, exibirConvenio, formatarCrm, formatarDataHora, formatarDataHoraConsulta, formatarHora, formatarTaxa, formatarTelefone, rotuloStatus,
} from '../../public/js/formatos.js';
import { validarPaciente } from '../../public/js/validador.js';
import { afirmarIgual } from '../assertivas.js';

/** Telefone com máscara, idade em anos completos e convênio vazio = "Particular". */
export function testeFormatos() {
  const casos = [
    [rotuloStatus('agendada'), 'Agendada', 'status agendada'],
    [rotuloStatus('confirmada'), 'Confirmada', 'status confirmada'],
    [rotuloStatus('realizada'), 'Realizada', 'status realizada'],
    [rotuloStatus('cancelada'), 'Cancelada', 'status cancelada'],
    [rotuloStatus('faltou'), 'Faltou', 'status faltou'],
    [formatarHora('2026-12-08 14:30:00'), '14:30', 'hora da consulta'],
    [formatarTaxa(null), '—', 'taxa sem base: traço'],
    [formatarTaxa(0.1667), '16,7%', 'taxa em % com uma casa e vírgula'],
    [formatarTaxa(0), '0,0%', 'taxa zero'],
    [formatarTaxa(1), '100,0%', 'taxa cheia'],
    [formatarDataHora(null), '—', 'sem data mostra traço'],
    [formatarDataHora('não é data'), '—', 'data inválida mostra traço'],
    [formatarDataHora(new Date(2026, 11, 6, 8, 30, 0).toISOString()), '06/12/2026 às 08:30', 'data e hora do cadastro em pt-BR'],
    [formatarDataHoraConsulta('2026-12-08 14:30:00'), '08/12/2026 14:30', 'data e hora da consulta'],
    [formatarCrm('123456', 'SP'), 'CRM/SP 123456', 'CRM exibido como CRM/UF número'],
    [formatarCrm('0123', 'rj'), 'CRM/RJ 0123', 'UF em maiúsculas e zero à esquerda mantido'],
    [formatarTelefone('11987654321'), '(11) 98765-4321', 'celular com 11 dígitos'],
    [formatarTelefone('1134567890'), '(11) 3456-7890', 'fixo com 10 dígitos'],
    [formatarTelefone('119'), '(11) 9', 'máscara progressiva enquanto digita'],
    [formatarTelefone('1'), '(1', 'um dígito só abre o DDD'],
    [formatarTelefone(''), '', 'vazio continua vazio'],
    [formatarTelefone('(11) 98765-4321'), '(11) 98765-4321', 'ignora a máscara que já existe'],
    [formatarTelefone('+55 11 98765-4321'), '5511987654321', 'com mais de 11 dígitos não corta: devolve os dígitos para o validador recusar'],
    [validarPaciente({ telefone: formatarTelefone('+55 11 98765-4321') }, new Date(2026, 11, 7)).telefone,
      'Informe o telefone com DDD (10 ou 11 dígitos).', '+55 colado no campo chega recusado ao validador'],
    [calcularIdade('1990-05-10', new Date(2026, 11, 7)), 36, 'idade em anos completos'],
    [calcularIdade('1990-12-08', new Date(2026, 11, 7)), 35, 'véspera do aniversário'],
    [calcularIdade('1990-12-07', new Date(2026, 11, 7)), 36, 'aniversário hoje conta'],
    [calcularIdade('2000-02-29', new Date(2025, 1, 28)), 24, '29/02 ainda não fez anos em 28/02'],
    [calcularIdade('2000-02-29', new Date(2025, 2, 1)), 25, '29/02 completa em 01/03'],
    [calcularIdade('2026-12-07', new Date(2026, 11, 7)), 0, 'nascido hoje tem 0'],
    [exibirConvenio(''), 'Particular', 'convênio vazio é Particular'],
    [exibirConvenio('   '), 'Particular', 'só espaços também'],
    [exibirConvenio('Unimed'), 'Unimed', 'convênio preenchido aparece'],
  ];

  for (const [recebido, esperado, descricao] of casos) {
    afirmarIgual(esperado, recebido, descricao);
  }

  return casos.length;
}
