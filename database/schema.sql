CREATE DATABASE IF NOT EXISTS eventos_escolares
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eventos_escolares;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('aluno', 'organizador') NOT NULL DEFAULT 'aluno',
    turma VARCHAR(30) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(150) NOT NULL,
    descricao TEXT NOT NULL,
    local VARCHAR(150) NOT NULL,
    inicio DATETIME NOT NULL,
    fim DATETIME NOT NULL,
    vagas INT UNSIGNED NOT NULL,
    status ENUM('aberto', 'encerrado', 'cancelado') NOT NULL DEFAULT 'aberto',
    organizador_id INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_eventos_organizador FOREIGN KEY (organizador_id)
        REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_eventos_inicio (inicio),
    INDEX idx_eventos_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inscricoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id INT UNSIGNED NOT NULL,
    evento_id INT UNSIGNED NOT NULL,
    data_inscricao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('confirmada', 'cancelada', 'presente') NOT NULL DEFAULT 'confirmada',
    CONSTRAINT fk_inscricoes_aluno FOREIGN KEY (aluno_id)
        REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_inscricoes_evento FOREIGN KEY (evento_id)
        REFERENCES eventos(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT uq_aluno_evento UNIQUE (aluno_id, evento_id),
    INDEX idx_inscricoes_evento_status (evento_id, status),
    INDEX idx_inscricoes_aluno_status (aluno_id, status)
) ENGINE=InnoDB;
