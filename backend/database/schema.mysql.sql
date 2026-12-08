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

-- Etapa 3: médicos. O CRM é o par (número, UF).
CREATE TABLE IF NOT EXISTS medicos (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nome           VARCHAR(120) NOT NULL,
    nome_busca     VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    crm_numero     VARCHAR(7) NOT NULL,
    crm_uf         CHAR(2) NOT NULL,
    especialidade  VARCHAR(40) NOT NULL,
    ativo          TINYINT(1) NOT NULL DEFAULT 1,
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_medicos_crm (crm_numero, crm_uf),
    KEY idx_medicos_nome_busca (nome_busca)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Etapa 4: consultas. horario_ativo = data_hora enquanto ativa, NULL quando
-- cancelada: os dois UNIQUE garantem no banco que médico e paciente não têm
-- duas consultas ativas no mesmo horário (o MySQL não tem índice parcial, mas
-- aceita vários NULL num UNIQUE). As chaves têm horario_ativo no nome porque o
-- MySQL cita a chave, e não as colunas, na mensagem de erro.
CREATE TABLE IF NOT EXISTS consultas (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id    INT NOT NULL,
    medico_id      INT NOT NULL,
    data_hora      DATETIME NOT NULL,
    horario_ativo  DATETIME NULL,
    status         VARCHAR(10) NOT NULL,
    observacao     VARCHAR(500) NOT NULL DEFAULT '',
    criado_em      VARCHAR(20) NOT NULL,
    atualizado_em  VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_consultas_medico_horario_ativo (medico_id, horario_ativo),
    UNIQUE KEY uk_consultas_paciente_horario_ativo (paciente_id, horario_ativo),
    KEY idx_consultas_data_hora (data_hora),
    CONSTRAINT fk_consultas_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes (id) ON DELETE RESTRICT,
    CONSTRAINT fk_consultas_medico FOREIGN KEY (medico_id) REFERENCES medicos (id) ON DELETE RESTRICT,
    CONSTRAINT ck_consultas_status CHECK (status IN ('agendada', 'confirmada', 'realizada', 'cancelada', 'faltou'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Etapa 6: login. A senha só existe como password_hash; a sessão guarda o
-- hash SHA-256 do token (o token mesmo só o navegador tem). expira_em em UTC
-- ISO, como os outros carimbos: a comparação de texto ordena como data.
CREATE TABLE IF NOT EXISTS usuarios (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    nome           VARCHAR(120) NOT NULL,
    email          VARCHAR(120) NOT NULL,
    senha_hash     VARCHAR(255) NOT NULL,
    criado_em      VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS sessoes (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id     INT NOT NULL,
    token_hash     CHAR(64) NOT NULL,
    expira_em      VARCHAR(20) NOT NULL,
    criado_em      VARCHAR(20) NOT NULL,
    UNIQUE KEY uk_sessoes_token_hash (token_hash),
    CONSTRAINT fk_sessoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
