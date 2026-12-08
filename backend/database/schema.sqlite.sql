-- Esquema do banco (SQLite): desenvolvimento local e testes.
-- Executado por bin/init-db.php (Esquema::aplicar); é idempotente.
-- Datas são gravadas pelo PHP (UTC, ISO 8601): nada de DEFAULT com função de data,
-- para o comportamento ser o mesmo do MySQL.

CREATE TABLE IF NOT EXISTS pacientes (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    nome           VARCHAR(120) NOT NULL,
    nome_busca     VARCHAR(120) NOT NULL,
    cpf            CHAR(11) NOT NULL,
    rg             VARCHAR(20) NOT NULL,
    nome_genitora  VARCHAR(120) NOT NULL,
    data_nascimento TEXT NOT NULL,
    telefone       VARCHAR(11) NOT NULL,
    convenio       VARCHAR(60) NOT NULL DEFAULT '',
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_pacientes_cpf ON pacientes (cpf);

CREATE INDEX IF NOT EXISTS idx_pacientes_nome_busca ON pacientes (nome_busca);

-- Etapa 3: médicos. O CRM é o par (número, UF). ativo: 1 ou 0.
CREATE TABLE IF NOT EXISTS medicos (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    nome           VARCHAR(120) NOT NULL,
    nome_busca     VARCHAR(120) NOT NULL,
    crm_numero     VARCHAR(7) NOT NULL,
    crm_uf         CHAR(2) NOT NULL,
    especialidade  VARCHAR(40) NOT NULL,
    ativo          INTEGER NOT NULL DEFAULT 1,
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_medicos_crm ON medicos (crm_numero, crm_uf);

CREATE INDEX IF NOT EXISTS idx_medicos_nome_busca ON medicos (nome_busca);

-- Etapa 4: consultas. data_hora é o horário local da clínica ('Y-m-d H:i:00').
-- horario_ativo = data_hora enquanto a consulta não é cancelada, NULL depois:
-- os dois UNIQUE impedem duas consultas ativas no mesmo horário para o mesmo
-- médico ou paciente, mesmo com duas requisições ao mesmo tempo. Vários NULL
-- convivem num UNIQUE, então as canceladas não ocupam a vaga.
CREATE TABLE IF NOT EXISTS consultas (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    paciente_id    INTEGER NOT NULL REFERENCES pacientes (id) ON DELETE RESTRICT,
    medico_id      INTEGER NOT NULL REFERENCES medicos (id) ON DELETE RESTRICT,
    data_hora      TEXT NOT NULL,
    horario_ativo  TEXT NULL,
    status         VARCHAR(10) NOT NULL CHECK (status IN ('agendada', 'confirmada', 'realizada', 'cancelada', 'faltou')),
    observacao     VARCHAR(500) NOT NULL DEFAULT '',
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_consultas_medico_horario_ativo ON consultas (medico_id, horario_ativo);

CREATE UNIQUE INDEX IF NOT EXISTS uk_consultas_paciente_horario_ativo ON consultas (paciente_id, horario_ativo);

CREATE INDEX IF NOT EXISTS idx_consultas_data_hora ON consultas (data_hora);

-- Etapa 6: login. A senha só existe como password_hash; a sessão guarda o
-- hash SHA-256 do token (o token mesmo só o navegador tem). expira_em em UTC
-- ISO, como os outros carimbos: a comparação de texto ordena como data.
CREATE TABLE IF NOT EXISTS usuarios (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    nome           VARCHAR(120) NOT NULL,
    email          VARCHAR(120) NOT NULL,
    senha_hash     VARCHAR(255) NOT NULL,
    criado_em      VARCHAR(20) NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_usuarios_email ON usuarios (email);

CREATE TABLE IF NOT EXISTS sessoes (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id     INTEGER NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    token_hash     CHAR(64) NOT NULL,
    expira_em      VARCHAR(20) NOT NULL,
    criado_em      VARCHAR(20) NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_sessoes_token_hash ON sessoes (token_hash);
