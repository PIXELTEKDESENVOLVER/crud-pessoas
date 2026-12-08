import { validarNome } from './validador.js';

/** Mesma lista e mesma ordem de Domain/Especialidades.php. */
export const ESPECIALIDADES = [
  'Clínica Geral',
  'Cardiologia',
  'Pediatria',
  'Dermatologia',
  'Ortopedia',
  'Ginecologia',
  'Neurologia',
  'Psiquiatria',
];

/** As 27 UFs, como em Domain/Ufs.php. */
export const UFS = [
  'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
  'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
];

function texto(valor) {
  return String(valor ?? '').trim();
}

function validarCrm(numero) {
  if (numero === '') {
    return 'O número do CRM é obrigatório.';
  }

  return /^\d{4,7}$/.test(numero) ? null : 'O número do CRM deve ter de 4 a 7 dígitos.';
}

function validarUf(uf) {
  if (uf === '') {
    return 'A UF do CRM é obrigatória.';
  }

  return UFS.includes(uf) ? null : 'Informe uma UF válida.';
}

function validarEspecialidade(especialidade) {
  if (especialidade === '') {
    return 'A especialidade é obrigatória.';
  }

  return ESPECIALIDADES.includes(especialidade) ? null : 'Escolha uma especialidade da lista.';
}

/**
 * Valida o formulário de médico no navegador, com as frases do MedicoValidator.php.
 * Devolve { campo: mensagem }, o mesmo formato dos erros da API.
 */
export function validarMedico(dados) {
  const validacoes = {
    nome: validarNome(texto(dados.nome).replace(/\s+/g, ' '), 'nome'),
    crm_numero: validarCrm(texto(dados.crm_numero)),
    crm_uf: validarUf(texto(dados.crm_uf).toUpperCase()),
    especialidade: validarEspecialidade(texto(dados.especialidade)),
  };

  return Object.fromEntries(Object.entries(validacoes).filter(([, mensagem]) => mensagem !== null));
}
