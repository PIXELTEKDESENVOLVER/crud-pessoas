import { validarPaciente } from '../../public/js/validador.js';
import { afirmarIgual } from '../assertivas.js';

function dadosValidos(troca = {}) {
  return {
    nome: 'Maria da Silva',
    cpf: '111.444.777-35',
    rg: 'MG-1234',
    nome_genitora: 'Ana Lima',
    data_nascimento: '1990-05-10',
    telefone: '(11) 98765-4321',
    convenio: '',
    ...troca,
  };
}

/**
 * Validação do formulário: mesmas regras e mesmas mensagens do backend.
 * Se as duas camadas divergirem, o usuário vê o erro só depois do POST.
 */
/** Mesmo "hoje" do relógio de teste do backend. */
const HOJE = new Date(2026, 11, 7);

export function testeValidacao() {
  let casos = 0;

  afirmarIgual({}, validarPaciente(dadosValidos(), HOJE), 'aceita os quatro campos válidos');
  casos += 1;
  afirmarIgual({}, validarPaciente(dadosValidos({
    nome: '  Maria   da   Silva  ',
    nome_genitora: ' Ana\tLima ',
  }), HOJE), 'colapsa espaços repetidos nos nomes');
  casos += 1;

  const recusas = [
    ['nome vazio', { nome: '' }, 'nome', 'O nome é obrigatório.'],
    ['nome curto', { nome: 'Jo' }, 'nome', 'O nome deve ter no mínimo 3 caracteres.'],
    ['nome com número', { nome: 'Maria 2' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['nome longo demais', { nome: 'a'.repeat(121) }, 'nome', 'O nome deve ter no máximo 120 caracteres.'],
    ['cpf vazio', { cpf: '' }, 'cpf', 'O CPF é obrigatório.'],
    ['cpf curto', { cpf: '123' }, 'cpf', 'O CPF deve conter 11 dígitos.'],
    ['cpf com verificador errado', { cpf: '111.444.777-36' }, 'cpf', 'O CPF informado é inválido.'],
    ['rg vazio', { rg: '' }, 'rg', 'O RG é obrigatório.'],
    ['rg curto', { rg: '123' }, 'rg', 'O RG deve ter entre 4 e 20 caracteres.'],
    ['rg com símbolo', { rg: 'MG@1234' }, 'rg', 'O RG contém caracteres inválidos.'],
    ['genitora vazia', { nome_genitora: '' }, 'nome_genitora', 'O nome da genitora é obrigatório.'],
    ['genitora curta', { nome_genitora: 'Al' }, 'nome_genitora', 'O nome da genitora deve ter no mínimo 3 caracteres.'],
    ['nascimento vazio', { data_nascimento: '' }, 'data_nascimento', 'A data de nascimento é obrigatória.'],
    ['29 de fevereiro inexistente', { data_nascimento: '2023-02-29' }, 'data_nascimento', 'Informe a data de nascimento no formato AAAA-MM-DD.'],
    ['mês 13', { data_nascimento: '1990-13-01' }, 'data_nascimento', 'Informe a data de nascimento no formato AAAA-MM-DD.'],
    ['data com barras', { data_nascimento: '10/05/1990' }, 'data_nascimento', 'Informe a data de nascimento no formato AAAA-MM-DD.'],
    ['data sem zeros', { data_nascimento: '1990-5-1' }, 'data_nascimento', 'Informe a data de nascimento no formato AAAA-MM-DD.'],
    ['nascimento amanhã', { data_nascimento: '2026-12-08' }, 'data_nascimento', 'A data de nascimento não pode ser no futuro.'],
    ['130 anos e um dia', { data_nascimento: '1896-12-06' }, 'data_nascimento', 'A data de nascimento não pode ser de mais de 130 anos atrás.'],
    ['telefone vazio', { telefone: '' }, 'telefone', 'O telefone é obrigatório.'],
    ['telefone com 9 dígitos', { telefone: '119876543' }, 'telefone', 'Informe o telefone com DDD (10 ou 11 dígitos).'],
    ['telefone com +55', { telefone: '+55 11 98765-4321' }, 'telefone', 'Informe o telefone com DDD (10 ou 11 dígitos).'],
    ['DDD começando com 0', { telefone: '(01) 98765-4321' }, 'telefone', 'Informe o telefone com DDD (10 ou 11 dígitos).'],
    ['convênio com 61 caracteres', { convenio: 'a'.repeat(61) }, 'convenio', 'O convênio deve ter no máximo 60 caracteres.'],
  ];

  recusas.forEach(([descricao, troca, campo, mensagem]) => {
    afirmarIgual({ [campo]: mensagem }, validarPaciente(dadosValidos(troca), HOJE), `recusa ${descricao}`);
    casos += 1;
  });

  const aceitos = [
    ['nascido hoje', { data_nascimento: '2026-12-07' }],
    ['130 anos exatos', { data_nascimento: '1896-12-07' }],
    ['telefone fixo com 10 dígitos', { telefone: '1198765432' }],
    ['convênio com 60 caracteres', { convenio: 'a'.repeat(60) }],
  ];

  aceitos.forEach(([descricao, troca]) => {
    afirmarIgual({}, validarPaciente(dadosValidos(troca), HOJE), `aceita ${descricao}`);
    casos += 1;
  });

  const tudoErrado = validarPaciente({ nome: '', cpf: '', rg: '', nome_genitora: '' }, HOJE);

  afirmarIgual(
    ['nome', 'cpf', 'rg', 'nome_genitora', 'data_nascimento', 'telefone'],
    Object.keys(tudoErrado),
    'devolve um erro por campo obrigatório, todos os seis',
  );
  casos += 1;

  return casos;
}
