import { API_BASE_URL } from './config.js';
import { sessao } from './sessao.js';

/**
 * Erro de API com status HTTP e erros por campo (quando houver).
 */
export class ApiError extends Error {
  constructor(message, status, fields = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.fields = fields;
  }
}

/** A explicação de um campo, quando a API mandou uma; senão a mensagem geral do erro. */
export function mensagemDoCampo(erro, campo) {
  return erro.fields?.[campo] ?? erro.message;
}

async function lerJson(response) {
  try {
    return await response.json();
  } catch {
    return null;
  }
}

/**
 * Cria a função que fala com a API: JSON de ida e volta e erros como ApiError.
 *
 * `baseUrl` e `fetchImpl` entram por parâmetro para permitir testes
 * sem rede e sem depender de globais (inversão de dependência).
 *
 * Etapa 6: `lerToken` dá o token do login, que vai como Authorization: Bearer.
 * Um 401 fora do /login quer dizer sessão vencida ou ausente: chama
 * `aoNaoAutenticado` (por padrão, esquece a sessão e abre a tela de login).
 */
function sairParaOLogin() {
  sessao.apagar();
  globalThis.location?.assign('login.html');
}

function criarRequisicao({
  baseUrl = API_BASE_URL,
  fetchImpl = (entrada, opcoes) => globalThis.fetch(entrada, opcoes),
  lerToken = () => sessao.token(),
  aoNaoAutenticado = sairParaOLogin,
} = {}) {
  return async function request(path, { method = 'GET', body } = {}) {
    const options = {
      method,
      headers: { Accept: 'application/json' },
    };
    const token = lerToken();

    if (token) {
      options.headers.Authorization = `Bearer ${token}`;
    }

    if (body !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }

    let response;

    try {
      response = await fetchImpl(`${baseUrl}${path}`, options);
    } catch {
      throw new ApiError(
        'Não foi possível conectar ao servidor. Verifique se o backend está em execução.',
        0,
      );
    }

    if (response.status === 204) {
      return null;
    }

    const payload = await lerJson(response);

    if (!response.ok) {
      const erro = payload?.error;

      if (response.status === 401 && path !== '/login') {
        aoNaoAutenticado();
      }

      throw new ApiError(
        erro?.message ?? `Erro inesperado (HTTP ${response.status}).`,
        response.status,
        erro?.fields ?? {},
      );
    }

    // 2xx sem JSON: um proxy devolvendo HTML, um redirecionamento para a página
    // de login etc. Sem esta checagem, o chamador receberia null e quebraria
    // em "Cannot read properties of null (reading 'data')".
    if (payload === null) {
      throw new ApiError(
        `Resposta inesperada do servidor (HTTP ${response.status}): o corpo não é JSON.`,
        response.status,
      );
    }

    return payload;
  };
}

/** Cliente de /pacientes. */
export function criarPacientesApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    listar: async (busca = '') => {
      const termo = String(busca).trim();

      return (await request(termo === '' ? '/pacientes' : `/pacientes?busca=${encodeURIComponent(termo)}`)).data;
    },

    buscar: async (id) => (await request(`/pacientes/${id}`)).data,

    criar: async (dados) => (await request('/pacientes', { method: 'POST', body: dados })).data,

    atualizar: async (id, dados) => (await request(`/pacientes/${id}`, { method: 'PUT', body: dados })).data,

    remover: async (id) => request(`/pacientes/${id}`, { method: 'DELETE' }),
  };
}

/** Cliente de /medicos. `listar(true)` traz só os ativos. */
export function criarMedicosApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    listar: async (somenteAtivos = false) => (await request(somenteAtivos ? '/medicos?ativos=1' : '/medicos')).data,

    buscar: async (id) => (await request(`/medicos/${id}`)).data,

    criar: async (dados) => (await request('/medicos', { method: 'POST', body: dados })).data,

    atualizar: async (id, dados) => (await request(`/medicos/${id}`, { method: 'PUT', body: dados })).data,

    remover: async (id) => request(`/medicos/${id}`, { method: 'DELETE' }),
  };
}

/** A lista fixa de especialidades, para os selects. */
export function criarEspecialidadesApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    listar: async () => (await request('/especialidades')).data,
  };
}

/** Ordem fixa dos filtros na query string de /consultas. */
const FILTROS_DE_CONSULTA = ['data', 'medico_id', 'paciente_id', 'status'];

/** Cliente de /consultas: filtros vazios ficam fora da URL; o status muda por PATCH. */
export function criarConsultasApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    listar: async (filtros = {}) => {
      const partes = FILTROS_DE_CONSULTA
        .filter((nome) => filtros[nome] !== undefined && filtros[nome] !== null && String(filtros[nome]).trim() !== '')
        .map((nome) => `${nome}=${encodeURIComponent(String(filtros[nome]).trim())}`);

      return (await request(partes.length === 0 ? '/consultas' : `/consultas?${partes.join('&')}`)).data;
    },

    buscar: async (id) => (await request(`/consultas/${id}`)).data,

    criar: async (dados) => (await request('/consultas', { method: 'POST', body: dados })).data,

    mudarStatus: async (id, status) => (await request(`/consultas/${id}/status`, { method: 'PATCH', body: { status } })).data,
  };
}

/** Cliente de /painel: os números do dashboard num GET só. */
export function criarPainelApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    buscar: async () => (await request('/painel')).data,
  };
}

/** Cliente de /login e /logout. */
export function criarAutenticacaoApi(opcoes = {}) {
  const request = criarRequisicao(opcoes);

  return {
    entrar: async (email, senha) => (await request('/login', { method: 'POST', body: { email, senha } })).data,

    sair: async () => request('/logout', { method: 'POST' }),
  };
}

/** Instâncias usadas pela aplicação, com a configuração padrão. */
export const pacientesApi = criarPacientesApi();
export const medicosApi = criarMedicosApi();
export const especialidadesApi = criarEspecialidadesApi();
export const consultasApi = criarConsultasApi();
export const painelApi = criarPainelApi();
export const autenticacaoApi = criarAutenticacaoApi();

