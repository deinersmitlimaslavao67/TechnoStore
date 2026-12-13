CREATE TABLE IF NOT EXISTS token_recuperacion (
    token_hash CHAR(64) PRIMARY KEY,
    id_usuario INT NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_en DATETIME NOT NULL,
    usado_en DATETIME NULL,
    INDEX idx_token_recuperacion_usuario (id_usuario),
    CONSTRAINT fk_token_recuperacion_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS restablecimiento_contrasena (
    token_hash CHAR(64) NOT NULL PRIMARY KEY,
    id_usuario INT NOT NULL,
    vence DATETIME NOT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reset_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_reset_usuario_vence (id_usuario, vence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
