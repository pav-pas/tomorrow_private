-- ask7 schema (MySQL 5.7+ / 8.x)
-- Чистая установка: одно секретное поле auth_key (в UI/CLI = key).
-- Lookup запроса: LEFT(SHA2(auth_key, 256), 16) = kid из JSON.

CREATE TABLE IF NOT EXISTS accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(191) NOT NULL,
  auth_key VARCHAR(128) NOT NULL COMMENT 'user key for extension + AES',
  active TINYINT(1) NOT NULL DEFAULT 1,
  balance DECIMAL(14, 6) NOT NULL DEFAULT 0.000000,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_auth_key (auth_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id INT UNSIGNED NOT NULL,
  type ENUM('topup', 'usage', 'adjust') NOT NULL,
  amount DECIMAL(14, 6) NOT NULL COMMENT '+ topup, - usage',
  balance_after DECIMAL(14, 6) NOT NULL,
  note VARCHAR(255) NULL,
  meta_json JSON NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_account_created (account_id, created_at),
  CONSTRAINT fk_tx_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id INT UNSIGNED NOT NULL,
  mode VARCHAR(16) NOT NULL DEFAULT 'api' COMMENT 'api|test',
  prompt_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  completion_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  total_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  cost_usd DECIMAL(14, 6) NOT NULL DEFAULT 0.000000 COMMENT 'after multiplier',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_req_account_created (account_id, created_at),
  CONSTRAINT fk_req_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
