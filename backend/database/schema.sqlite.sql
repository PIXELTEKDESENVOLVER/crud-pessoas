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
