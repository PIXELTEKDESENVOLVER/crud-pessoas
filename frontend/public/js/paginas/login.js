import { ApiError, autenticacaoApi } from '../api.js';
import { sessao } from '../sessao.js';

/** Tela de login (Etapa 6): valida o vazio aqui, o resto é com a API. */
const formulario = document.querySelector('#form-login');
const botao = document.querySelector('#botao-entrar');
const mensagem = document.querySelector('#mensagem');
const CAMPOS = ['email', 'senha'];
const VAZIO = { email: 'Informe o e-mail.', senha: 'Informe a senha.' };

function mostrarMensagem(texto) {
  mensagem.textContent = texto;
  mensagem.className = 'mensagem mensagem--erro';
  mensagem.hidden = texto === '';
}

function mostrarErros(erros) {
  for (const campo of CAMPOS) {
    const entrada = formulario.elements[campo];
    const area = document.querySelector(`[data-erro-de="${campo}"]`);
    const texto = erros[campo] ?? '';

    area.textContent = texto;
    area.hidden = texto === '';
    entrada.classList.toggle('campo-invalido', texto !== '');
    entrada.toggleAttribute('aria-invalid', texto !== '');
  }

  const primeiro = CAMPOS.find((campo) => erros[campo]);

  if (primeiro) {
    formulario.elements[primeiro].focus();
  }
}

async function entrar(evento) {
  evento.preventDefault();

  if (botao.disabled) {
    return;
  }

  const email = formulario.elements.email.value.trim();
  const senha = formulario.elements.senha.value;
  const vazios = Object.fromEntries(CAMPOS.filter((campo) => (campo === 'email' ? email : senha) === '').map((campo) => [campo, VAZIO[campo]]));

  mostrarMensagem('');
  mostrarErros(vazios);

  if (Object.keys(vazios).length > 0) {
    return;
  }

  botao.disabled = true;
  botao.textContent = 'Entrando…';

  try {
    const { token, usuario } = await autenticacaoApi.entrar(email, senha);
    sessao.guardar({ token, usuario });
    location.replace('index.html');
  } catch (erro) {
    if (!(erro instanceof ApiError)) {
      console.error(erro);
    }

    mostrarErros(erro.fields ?? {});
    mostrarMensagem(erro instanceof ApiError ? erro.message : 'Não foi possível entrar. Tente de novo.');
    formulario.elements.senha.value = '';
    botao.disabled = false;
    botao.textContent = 'Entrar';
  }
}

// Já logado: não há o que fazer aqui.
if (sessao.token()) {
  location.replace('index.html');
}

formulario.addEventListener('submit', entrar);
