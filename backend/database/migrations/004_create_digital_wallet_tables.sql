ALTER TABLE usuario
    ADD COLUMN saldo_digital DECIMAL(12,2) NOT NULL DEFAULT 10000000.00,
    ADD CONSTRAINT chk_usuario_saldo CHECK (saldo_digital >= 0);

CREATE TABLE IF NOT EXISTS transaccion_digital (
    id_transaccion INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_pedido INT NULL,
    tipo ENUM('RECARGA', 'PAGO', 'REEMBOLSO') NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    saldo_anterior DECIMAL(12,2) NOT NULL,
    saldo_posterior DECIMAL(12,2) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_transaccion_monto CHECK (monto > 0),
    CONSTRAINT fk_transaccion_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transaccion_pedido
        FOREIGN KEY (id_pedido) REFERENCES pedido (id_pedido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_transaccion_usuario (id_usuario),
    INDEX idx_transaccion_pedido (id_pedido)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS comprobante (
    id_comprobante INT AUTO_INCREMENT PRIMARY KEY,
    numero VARCHAR(20) NULL UNIQUE,
    id_pedido INT NOT NULL,
    id_usuario INT NOT NULL,
    id_transaccion INT NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comprobante_pedido
        FOREIGN KEY (id_pedido) REFERENCES pedido (id_pedido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_comprobante_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_comprobante_transaccion
        FOREIGN KEY (id_transaccion) REFERENCES transaccion_digital (id_transaccion)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    UNIQUE KEY uq_comprobante_pedido (id_pedido)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
