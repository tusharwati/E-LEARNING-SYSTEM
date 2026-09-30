ALTER TABLE users
    ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN verification_token VARCHAR(255) DEFAULT NULL,
    ADD COLUMN verification_expires DATETIME DEFAULT NULL;

UPDATE users SET email_verified = 1 WHERE email_verified = 0 AND verification_token IS NULL;

ALTER TABLE users
    ADD UNIQUE KEY users_verification_token_unique (verification_token);
