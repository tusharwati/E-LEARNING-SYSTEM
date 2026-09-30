ALTER TABLE users
    ADD COLUMN password_reset_token CHAR(64) DEFAULT NULL,
    ADD COLUMN password_reset_expires DATETIME DEFAULT NULL,
    ADD UNIQUE KEY users_password_reset_token_unique (password_reset_token);