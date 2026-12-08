import { ESPECIALIDADES, UFS, validarMedico } from '../../public/js/validadorMedico.js';
import { afirmarIgual } from '../assertivas.js';

function dadosValidos(troca = {}) {
  return {
    nome: 'Carlos Pereira',
    crm_numero: '123456',
    crm_uf: 'SP',
    especialidade: 'Cardiologia',
    ...troca,
  };
}

/** As mesmas regras e frases do MedicoValidator.php. */
export function testeValidacaoMedico() {
  let casos = 0;

  afirmarIgual(
    ['Clínica Geral', 'Cardiologia', 'Pediatria', 'Dermatologia', 'Ortopedia', 'Ginecologia', 'Neurologia', 'Psiquiatria'],
    ESPECIALIDADES,
    'mesma lista de especialidades da API',
  );
  afirmarIgual(27, UFS.length, 'as 27 UFs');
  casos += 2;

  afirmarIgual({}, validarMedico(dadosValidos()), 'aceita um médico válido');
  afirmarIgual({}, validarMedico(dadosValidos({ crm_uf: ' sp ', crm_numero: '0123' })), 'aceita UF minúscula e zero à esquerda');
  casos += 2;

  const recusas = [
    ['nome vazio', { nome: '' }, 'nome', 'O nome é obrigatório.'],
    ['nome com número', { nome: 'Carlos 2' }, 'nome', 'O nome contém caracteres inválidos.'],
    ['CRM vazio', { crm_numero: '' }, 'crm_numero', 'O número do CRM é obrigatório.'],
    ['CRM com 3 dígitos', { crm_numero: '123' }, 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
    ['CRM com 8 dígitos', { crm_numero: '12345678' }, 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
    ['CRM com espaço no meio', { crm_numero: '12 34' }, 'crm_numero', 'O número do CRM deve ter de 4 a 7 dígitos.'],
    ['UF vazia', { crm_uf: '' }, 'crm_uf', 'A UF do CRM é obrigatória.'],
    ['UF inexistente', { crm_uf: 'XX' }, 'crm_uf', 'Informe uma UF válida.'],
    ['especialidade vazia', { especialidade: '' }, 'especialidade', 'A especialidade é obrigatória.'],
    ['especialidade fora da lista', { especialidade: 'Urologia' }, 'especialidade', 'Escolha uma especialidade da lista.'],
  ];

  recusas.forEach(([descricao, troca, campo, mensagem]) => {
    afirmarIgual({ [campo]: mensagem }, validarMedico(dadosValidos(troca)), `recusa ${descricao}`);
    casos += 1;
  });

  afirmarIgual(
    ['nome', 'crm_numero', 'crm_uf', 'especialidade'],
    Object.keys(validarMedico({})),
    'um erro por campo',
  );
  casos += 1;

  return casos;
}
