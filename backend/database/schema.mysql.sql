-- Esquema do banco (MySQL 8.4): o banco da entrega, no Docker.
-- Executado por bin/init-db.php (Esquema::aplicar); é idempotente.
-- Mesmas colunas e restrições do schema.sqlite.sql; as datas vêm do PHP.

CREATE TABLE IF NOT EXISTS pacientes (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nome           VARCHAR(120) NOT NULL,
    -- utf8mb4_bin: ordena pelos bytes, como o SQLite (sem "dobrar" Ł, ß, ø...).
    nome_busca     VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    cpf            CHAR(11) NOT NULL,
    rg             VARCHAR(20) NOT NULL,
    nome_genitora  VARCHAR(120) NOT NULL,
    data_nascimento DATE NOT NULL,
    telefone       VARCHAR(11) NOT NULL,
    convenio       VARCHAR(60) NOT NULL DEFAULT '',
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_pacientes_cpf (cpf),
    KEY idx_pacientes_nome_busca (nome_busca)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
