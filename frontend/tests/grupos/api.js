import { ApiError, criarAutenticacaoApi, criarConsultasApi, mensagemDoCampo, criarEspecialidadesApi, criarMedicosApi, criarPacientesApi, criarPainelApi } from '../../public/js/api.js';
import { afirmar, afirmarContem, afirmarIgual, capturar } from '../assertivas.js';

const BASE = 'http://api.teste';

/** Resposta mínima no formato do fetch; `json` ausente simula corpo não-JSON. */
function resposta(payload, status = 200) {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => {
      if (payload === undefined) {
        throw new SyntaxError('Unexpected token < in JSON at position 0');
      }

      return payload;
    },
  };
}

function apiCom(fetchImpl) {
  return criarPacientesApi({ baseUrl: BASE, fetchImpl });
}

/**
 * O cliente HTTP: contrato de sucesso, de erro da API e de resposta quebrada.
 * fetch entra por parâmetro, então nada aqui abre socket.
 */
export async function testeApi() {
  let casos = 0;

  const lista = apiCom(async () => resposta({ data: [{ id: 1, nome: 'Maria' }] }));
  afirmarIgual([{ id: 1, nome: 'Maria' }], await lista.listar(), 'listar devolve o array de data');
  casos += 1;

  // Etapa 2b: a busca vai na query string, codificada; vazia não vai.
  const urls = [];
  const busca = apiCom(async (url) => {
    urls.push(url);

    return resposta({ data: [] });
  });
  await busca.listar('josé');
  await busca.listar('');
  await busca.listar();
  afirmarIgual(
    [`${BASE}/pacientes?busca=jos%C3%A9`, `${BASE}/pacientes`, `${BASE}/pacientes`],
    urls,
    'listar(busca) codifica o termo; sem termo, sem query string',
  );
  casos += 1;

  // Etapa 3: médicos e especialidades usam o mesmo cliente.
  const urlsMedicos = [];
  const registrar = async (url, opcoes) => {
    urlsMedicos.push(`${opcoes.method} ${url}`);

    return resposta({ data: [] });
  };
  const medicos = criarMedicosApi({ baseUrl: BASE, fetchImpl: registrar });
  await medicos.listar();
  await medicos.listar(true);
  await medicos.atualizar(3, { ativo: false });
  await criarEspecialidadesApi({ baseUrl: BASE, fetchImpl: registrar }).listar();
  afirmarIgual(
    [`GET ${BASE}/medicos`, `GET ${BASE}/medicos?ativos=1`, `PUT ${BASE}/medicos/3`, `GET ${BASE}/especialidades`],
    urlsMedicos,
    'médicos: lista, só ativos, atualizar; e especialidades',
  );
  casos += 1;

  // Etapa 5: o painel é um GET só, e devolve o "data".
  const pedidosPainel = [];
  const painel = criarPainelApi({
    baseUrl: BASE,
    fetchImpl: async (url, opcoes) => {
      pedidosPainel.push(`${opcoes.method} ${url}`);

      return resposta({ data: { consultas_hoje: 3 } });
    },
  });
  afirmarIgual({ consultas_hoje: 3 }, await painel.buscar(), 'painelApi.buscar devolve o data');
  afirmarIgual([`GET ${BASE}/painel`], pedidosPainel, 'com GET /painel');
  casos += 2;

  // Etapa 4: consultas, com filtros na query (vazios omitidos) e PATCH de status.
  const pedidosConsultas = [];
  const consultas = criarConsultasApi({
    baseUrl: BASE,
    fetchImpl: async (url, opcoes) => {
      pedidosConsultas.push(`${opcoes.method} ${url} ${opcoes.body ?? ''}`.trim());

      return resposta({ data: [] });
    },
  });
  await consultas.listar();
  await consultas.listar({ data: '2026-12-07', medico_id: 3 });
  await consultas.listar({ status: 'agendada', paciente_id: 7, medico_id: '', data: undefined });
  await consultas.mudarStatus(5, 'confirmada');
  await consultas.criar({ paciente_id: 1 });
  await consultas.buscar(9);
  afirmarIgual(
    [
      `GET ${BASE}/consultas`,
      `GET ${BASE}/consultas?data=2026-12-07&medico_id=3`,
      `GET ${BASE}/consultas?paciente_id=7&status=agendada`,
      `PATCH ${BASE}/consultas/5/status {"status":"confirmada"}`,
      `POST ${BASE}/consultas {"paciente_id":1}`,
      `GET ${BASE}/consultas/9`,
    ],
    pedidosConsultas,
    'consultas: filtros na ordem fixa, PATCH de status, criar e buscar',
  );
  casos += 1;

  const conflito = criarMedicosApi({
    baseUrl: BASE,
    fetchImpl: async () => resposta({ error: { code: 'medico_com_consultas', message: 'Desative o cadastro.' } }, 409),
  });
  const erroConflito = await capturar(() => conflito.remover(1));
  afirmarIgual([409, 'Desative o cadastro.'], [erroConflito.status, erroConflito.message], '409 chega com a mensagem da API');
  casos += 1;

  const detalhe = apiCom(async () => resposta({ data: { id: 7, nome: 'Ana' } }));
  afirmarIgual({ id: 7, nome: 'Ana' }, await detalhe.buscar(7), 'buscar devolve o objeto de data');
  casos += 1;

  let pedido;

  const criacao = apiCom(async (url, opcoes) => {
    pedido = { url, opcoes };

    return resposta({ data: { id: 7 } }, 201);
  });

  afirmarIgual({ id: 7 }, await criacao.criar({ nome: 'Maria' }), 'criar devolve o paciente gravado');
  casos += 1;
  afirmarIgual(`${BASE}/pacientes`, pedido.url, 'criar chama POST /pacientes');
  casos += 1;
  afirmarIgual('POST', pedido.opcoes.method, 'com o verbo POST');
  casos += 1;
  afirmarIgual('application/json', pedido.opcoes.headers['Content-Type'], 'e Content-Type JSON');
  casos += 1;
  afirmarIgual({ nome: 'Maria' }, JSON.parse(pedido.opcoes.body), 'enviando os dados serializados');
  casos += 1;

  const remocao = apiCom(async () => resposta(undefined, 204));
  afirmarIgual(null, await remocao.remover(7), '204 devolve null em vez de tentar ler JSON');
  casos += 1;

  const validacao = apiCom(async () => resposta({
    error: {
      code: 'validation_error',
      message: 'Existem campos inválidos na requisição.',
      fields: { cpf: 'Já existe um paciente cadastrado com este CPF.' },
    },
  }, 422));

  const invalido = await capturar(() => validacao.criar({}));

  afirmar('erro da API vira ApiError', invalido instanceof ApiError, `recebi ${invalido?.constructor?.name}`);
  casos += 1;
  afirmarIgual(422, invalido.status, 'com o status HTTP');
  casos += 1;
  afirmarIgual(
    { cpf: 'Já existe um paciente cadastrado com este CPF.' },
    invalido.fields,
    'e os erros por campo, prontos para o formulário',
  );
  casos += 1;

  const html = apiCom(async () => resposta(undefined, 200));
  const quebrada = await capturar(() => html.listar());

  afirmar('2xx sem JSON vira ApiError', quebrada instanceof ApiError, `recebi ${quebrada?.constructor?.name}`);
  casos += 1;
  afirmarIgual(200, quebrada.status, 'com o status recebido');
  casos += 1;
  afirmarContem('não é JSON', quebrada.message, 'e uma mensagem que explica o problema');
  casos += 1;

  const semCorpo = apiCom(async () => resposta(undefined, 500));
  const generico = await capturar(() => semCorpo.listar());

  afirmarIgual(500, generico.status, 'erro sem corpo JSON preserva o status');
  casos += 1;
  afirmarIgual('Erro inesperado (HTTP 500).', generico.message, 'e usa a mensagem genérica');
  casos += 1;

  const semRede = apiCom(async () => {
    throw new TypeError('fetch failed');
  });
  const offline = await capturar(() => semRede.listar());

  afirmarIgual(0, offline.status, 'falha de rede vira ApiError com status 0');
  casos += 1;
  afirmarContem('Não foi possível conectar', offline.message, 'com uma mensagem acionável');
  casos += 1;

  // 422 do PATCH de status: a explicação vem em fields.status, a message é genérica.
  const transicao = new ApiError('Existem campos inválidos na requisição.', 422, {
    status: 'Uma consulta "cancelada" não pode passar para "confirmada".',
  });
  afirmarIgual('Uma consulta "cancelada" não pode passar para "confirmada".', mensagemDoCampo(transicao, 'status'), 'mensagemDoCampo prefere o erro do campo');
  afirmarIgual('A consulta foi alterada por outra pessoa.', mensagemDoCampo(new ApiError('A consulta foi alterada por outra pessoa.', 409), 'status'), 'sem erro no campo, usa a message');
  casos += 2;

  // Etapa 6: o token vai no cabeçalho; 401 fora do /login manda para a tela de login.
  const cabecalhos = [];
  const anotar = async (_url, opcoes) => {
    cabecalhos.push(opcoes.headers.Authorization ?? null);

    return resposta({ data: [] });
  };
  await criarPacientesApi({ baseUrl: BASE, fetchImpl: anotar, lerToken: () => 't1' }).listar();
  await criarPacientesApi({ baseUrl: BASE, fetchImpl: anotar, lerToken: () => null }).listar();
  afirmarIgual(['Bearer t1', null], cabecalhos, 'com token manda Authorization: Bearer; sem token, nada');
  casos += 1;

  let expulsoes = 0;
  const naoAutenticado = { fetchImpl: async () => resposta({ error: { message: 'Faça login para continuar.' } }, 401), aoNaoAutenticado: () => { expulsoes++; } };
  const expulso = await capturar(() => criarPacientesApi({ baseUrl: BASE, lerToken: () => 'velho', ...naoAutenticado }).listar());
  afirmarIgual([401, 1], [expulso.status, expulsoes], '401 em /pacientes chama aoNaoAutenticado uma vez e ainda lança o erro');
  const senhaErrada = await capturar(() => criarAutenticacaoApi({ baseUrl: BASE, lerToken: () => null, ...naoAutenticado }).entrar('a@b.c', 'x'));
  afirmarIgual([401, 1], [senhaErrada.status, expulsoes], '401 no /login (senha errada) não chama aoNaoAutenticado');
  casos += 2;

  const pedidos = [];
  const autenticacao = criarAutenticacaoApi({
    baseUrl: BASE,
    lerToken: () => 't9',
    fetchImpl: async (url, opcoes) => {
      pedidos.push([opcoes.method, url, opcoes.body ?? null]);

      return url.endsWith('/login') ? resposta({ data: { token: 't9', usuario: { nome: 'Recepção' } } }) : resposta(null, 204);
    },
  });
  afirmarIgual('t9', (await autenticacao.entrar('r@c.l', 's3')).token, 'entrar devolve o data do /login');
  await autenticacao.sair();
  afirmarIgual(
    [['POST', `${BASE}/login`, '{"email":"r@c.l","senha":"s3"}'], ['POST', `${BASE}/logout`, null]],
    pedidos,
    'entrar faz POST /login com email e senha; sair faz POST /logout',
  );
  casos += 2;

  return casos;
}
