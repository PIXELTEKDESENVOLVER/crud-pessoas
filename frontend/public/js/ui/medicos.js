import { formatarCrm } from '../formatos.js';

/**
 * DOM da tela de médicos: formulário, erros por campo e tabela.
 * Tudo que vem da API entra por textContent (nada de innerHTML).
 */

const CAMPOS = ['nome', 'crm_numero', 'crm_uf', 'especialidade'];
const TOTAL_COLUNAS = 5;

function elemento(seletor) {
  return document.querySelector(seletor);
}

/** Preenche um <select> mantendo a primeira opção ("Escolha..."). */
export function preencherOpcoes(seletor, valores) {
  const select = elemento(seletor);
  const primeira = select.options[0];
  select.replaceChildren(primeira);

  valores.forEach((valor) => {
    const opcao = document.createElement('option');
    opcao.value = valor;
    opcao.textContent = valor;
    select.append(opcao);
  });
}

export function obterDadosFormulario() {
  return Object.fromEntries(CAMPOS.map((campo) => [campo, elemento(`#${campo}`).value.trim()]));
}

export function obterIdEmEdicao() {
  const valor = elemento('#medico-id').value;

  return valor === '' ? null : Number(valor);
}

export function limparFormulario() {
  elemento('#form-medico').reset();
  elemento('#medico-id').value = '';
  elemento('#titulo-formulario').textContent = 'Novo médico';
  elemento('#botao-salvar').textContent = 'Cadastrar';
  elemento('#botao-cancelar').hidden = true;
  limparErros();
}

export function iniciarEdicao(medico) {
  limparErros();
  elemento('#medico-id').value = String(medico.id);
  CAMPOS.forEach((campo) => {
    elemento(`#${campo}`).value = medico[campo];
  });
  elemento('#titulo-formulario').textContent = 'Editar médico';
  elemento('#botao-salvar').textContent = 'Salvar alterações';
  elemento('#botao-cancelar').hidden = false;
  elemento('#nome').focus();
}

export function mostrarErros(erros) {
  limparErros();

  Object.entries(erros).forEach(([campo, mensagem]) => {
    const area = elemento(`[data-erro-de="${campo}"]`);
    const entrada = elemento(`#${campo}`);

    if (area === null || entrada === null) {
      return;
    }

    area.textContent = mensagem;
    area.hidden = false;
    entrada.classList.add('campo-invalido');
    entrada.setAttribute('aria-invalid', 'true');
  });

  const primeiro = CAMPOS.find((campo) => campo in erros);

  if (primeiro !== undefined) {
    elemento(`#${primeiro}`).focus();
  }
}

export function limparErros() {
  document.querySelectorAll('#form-medico .erro-campo').forEach((area) => {
    area.textContent = '';
    area.hidden = true;
  });
  CAMPOS.forEach((campo) => {
    const entrada = elemento(`#${campo}`);
    entrada.classList.remove('campo-invalido');
    entrada.removeAttribute('aria-invalid');
  });
}

export function definirEnvioEmAndamento(emAndamento) {
  elemento('#botao-salvar').disabled = emAndamento;
}

export function exibirCarregando() {
  const linha = document.createElement('tr');
  const celula = document.createElement('td');
  celula.colSpan = TOTAL_COLUNAS;
  celula.className = 'tabela-carregando';
  celula.textContent = 'Carregando médicos...';
  linha.append(celula);
  elemento('#corpo-tabela').replaceChildren(linha);
  elemento('#estado-vazio').hidden = true;
}

/** `acoes`: { aoEditar(medico), aoAlternarAtivo(medico), aoRemover(medico) }. */
export function renderizarTabela(medicos, acoes) {
  elemento('#corpo-tabela').replaceChildren(...medicos.map((medico) => criarLinha(medico, acoes)));
  elemento('#estado-vazio').hidden = medicos.length > 0;
  elemento('#contador').textContent = medicos.length === 1 ? '1 médico cadastrado.' : `${medicos.length} médicos cadastrados.`;
}

function criarLinha(medico, acoes) {
  const linha = document.createElement('tr');
  const situacao = document.createElement('span');
  situacao.className = medico.ativo ? 'situacao situacao--ativo' : 'situacao situacao--inativo';
  situacao.textContent = medico.ativo ? 'Ativo' : 'Inativo';

  linha.append(
    criarCelula(medico.nome),
    criarCelula(formatarCrm(medico.crm_numero, medico.crm_uf)),
    criarCelula(medico.especialidade),
    criarCelula(situacao),
    criarCelulaAcoes(medico, acoes),
  );

  return linha;
}

function criarCelula(conteudo) {
  const celula = document.createElement('td');
  celula.append(conteudo);

  return celula;
}

function criarBotao(texto, rotulo, classe, aoClicar) {
  const botao = document.createElement('button');
  botao.type = 'button';
  botao.className = classe;
  botao.textContent = texto;
  botao.setAttribute('aria-label', rotulo);
  botao.addEventListener('click', aoClicar);

  return botao;
}

function criarCelulaAcoes(medico, { aoEditar, aoAlternarAtivo, aoRemover }) {
  const grupo = document.createElement('div');
  grupo.className = 'grupo-acoes';
  const alternar = medico.ativo ? 'Desativar' : 'Ativar';

  grupo.append(
    criarBotao('Editar', `Editar ${medico.nome}`, 'botao-acao', () => aoEditar(medico)),
    criarBotao(alternar, `${alternar} ${medico.nome}`, 'botao-acao', () => aoAlternarAtivo(medico)),
    criarBotao('Excluir', `Excluir ${medico.nome}`, 'botao-acao botao-acao--perigo', () => aoRemover(medico)),
  );

  return criarCelula(grupo);
}
