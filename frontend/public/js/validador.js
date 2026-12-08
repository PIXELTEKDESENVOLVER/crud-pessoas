import { cpfValido, somenteDigitos } from './cpf.js';

const NOME_MINIMO = 3;
const NOME_MAXIMO = 120;
const RG_MINIMO = 4;
const RG_MAXIMO = 20;
const PADRAO_NOME = /^[\p{L}][\p{L} '.-]*$/u;
const PADRAO_RG = /^[A-Za-z0-9./\- ]+$/;
const CONVENIO_MAXIMO = 60;
const IDADE_MAXIMA = 130;

function normalizar(valor) {
  return String(valor ?? '').trim().replace(/\s+/g, ' ');
}

export function validarNome(valor, rotulo) {
  if (valor === '') {
    return `O ${rotulo} é obrigatório.`;
  }

  if (valor.length < NOME_MINIMO) {
    return `O ${rotulo} deve ter no mínimo ${NOME_MINIMO} caracteres.`;
  }

  if (valor.length > NOME_MAXIMO) {
    return `O ${rotulo} deve ter no máximo ${NOME_MAXIMO} caracteres.`;
  }

  if (!PADRAO_NOME.test(valor)) {
    return `O ${rotulo} contém caracteres inválidos.`;
  }

  return null;
}

function validarCpf(valor) {
  const digitos = somenteDigitos(valor);

  if (digitos === '') {
    return 'O CPF é obrigatório.';
  }

  if (digitos.length !== 11) {
    return 'O CPF deve conter 11 dígitos.';
  }

  if (!cpfValido(digitos)) {
    return 'O CPF informado é inválido.';
  }

  return null;
}

function validarRg(valor) {
  if (valor === '') {
    return 'O RG é obrigatório.';
  }

  if (valor.length < RG_MINIMO || valor.length > RG_MAXIMO) {
    return `O RG deve ter entre ${RG_MINIMO} e ${RG_MAXIMO} caracteres.`;
  }

  if (!PADRAO_RG.test(valor)) {
    return 'O RG contém caracteres inválidos.';
  }

  return null;
}

/** 'YYYY-MM-DD' do dia local de uma Date. */
function textoDoDia(data) {
  const mes = String(data.getMonth() + 1).padStart(2, '0');
  const dia = String(data.getDate()).padStart(2, '0');

  return `${data.getFullYear()}-${mes}-${dia}`;
}

function validarNascimento(valor, hoje) {
  if (valor === '') {
    return 'A data de nascimento é obrigatória.';
  }

  const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(valor);
  // new Date "ajeita" 2023-02-29 para 1º de março; conferir de volta recusa isso.
  const data = partes ? new Date(Number(partes[1]), Number(partes[2]) - 1, Number(partes[3])) : null;

  if (data === null || textoDoDia(data) !== valor) {
    return 'Informe a data de nascimento no formato AAAA-MM-DD.';
  }

  // Comparar 'YYYY-MM-DD' como texto é comparar datas.
  if (valor > textoDoDia(hoje)) {
    return 'A data de nascimento não pode ser no futuro.';
  }

  const limite = new Date(hoje.getFullYear() - IDADE_MAXIMA, hoje.getMonth(), hoje.getDate());

  if (valor < textoDoDia(limite)) {
    return `A data de nascimento não pode ser de mais de ${IDADE_MAXIMA} anos atrás.`;
  }

  return null;
}

function validarTelefone(valor) {
  const digitos = somenteDigitos(valor);

  if (digitos === '') {
    return 'O telefone é obrigatório.';
  }

  if (!/^[1-9]\d{9,10}$/.test(digitos)) {
    return 'Informe o telefone com DDD (10 ou 11 dígitos).';
  }

  return null;
}

/**
 * Valida o formulário no navegador.
 * Devolve um objeto { campo: mensagem } — o mesmo formato usado pela API.
 */
export function validarPaciente(dados, hoje = new Date()) {
  const erros = {};
  const validacoes = {
    nome: validarNome(normalizar(dados.nome), 'nome'),
    cpf: validarCpf(dados.cpf),
    rg: validarRg(String(dados.rg ?? '').trim()),
    nome_genitora: validarNome(normalizar(dados.nome_genitora), 'nome da genitora'),
    data_nascimento: validarNascimento(String(dados.data_nascimento ?? '').trim(), hoje),
    telefone: validarTelefone(dados.telefone),
    convenio: normalizar(dados.convenio).length > CONVENIO_MAXIMO
      ? `O convênio deve ter no máximo ${CONVENIO_MAXIMO} caracteres.`
      : null,
  };

  Object.entries(validacoes).forEach(([campo, mensagem]) => {
    if (mensagem !== null) {
      erros[campo] = mensagem;
    }
  });

  return erros;
}
