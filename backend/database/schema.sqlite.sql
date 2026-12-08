-- Esquema do banco (SQLite): desenvolvimento local e testes.
-- Executado por bin/init-db.php (Esquema::aplicar); é idempotente.
-- Datas são gravadas pelo PHP (UTC, ISO 8601): nada de DEFAULT com função de data,
-- para o comportamento ser o mesmo do MySQL.

CREATE TABLE IF NOT EXISTS pessoas (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    nome           VARCHAR(120) NOT NULL,
    nome_busca     VARCHAR(120) NOT NULL,
    cpf            CHAR(11) NOT NULL,
    rg             VARCHAR(20) NOT NULL,
    nome_genitora  VARCHAR(120) NOT NULL,
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_pessoas_cpf ON pessoas (cpf);

CREATE INDEX IF NOT EXISTS idx_pessoas_nome_busca ON pessoas (nome_busca);
