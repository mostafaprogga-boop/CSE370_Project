CREATE TABLE IF NOT EXISTS account_recovery_challenge (
    phone_hash CHAR(64) NOT NULL PRIMARY KEY,
    nonce_hash CHAR(64) NOT NULL,
    account_type VARCHAR(10) NOT NULL,
    account_id INT NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at BIGINT NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    window_start BIGINT NOT NULL,
    requests INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
